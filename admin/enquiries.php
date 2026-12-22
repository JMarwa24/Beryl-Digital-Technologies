
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| ADMIN ENQUIRY MANAGEMENT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

/*
|--------------------------------------------------------------------------
| ACCESS CONTROL
|--------------------------------------------------------------------------
| Only Super Administrators and Administrators may manage enquiries.
| Editors must not have access to customer enquiries.
*/

requireAdmin();

$adminRole = currentAdminRole();
$adminName = $_SESSION['admin_name'] ?? 'Administrator';
$superAdmin = isSuperAdmin();

function enquiryEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$allowedStatuses = ['New', 'In Progress', 'Responded', 'Closed'];

$successMessage = '';
$errorMessage = '';

$selectedId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$selectedId = $selectedId && $selectedId > 0 ? $selectedId : null;

/*
|--------------------------------------------------------------------------
| HANDLE ENQUIRY UPDATES
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyAdminCsrf()) {
        $errorMessage = 'Your session has expired. Please refresh the page and try again.';

    } else {

        $enquiryId = filter_input(INPUT_POST, 'enquiry_id', FILTER_VALIDATE_INT);
        $newStatus = trim($_POST['status'] ?? '');
        $adminNotes = trim($_POST['admin_notes'] ?? '');

        if (!$enquiryId || $enquiryId < 1) {
            $errorMessage = 'Invalid enquiry selected.';

        } elseif (!in_array($newStatus, $allowedStatuses, true)) {
            $errorMessage = 'Please select a valid enquiry status.';

        } elseif (strlen($adminNotes) > 10000) {
            $errorMessage = 'Administrative notes are too long.';

        } else {

            try {
                $checkStmt = $pdo->prepare("
                    SELECT id, status
                    FROM enquiries
                    WHERE id = :id
                    LIMIT 1
                ");

                $checkStmt->execute([':id' => $enquiryId]);
                $existingEnquiry = $checkStmt->fetch(PDO::FETCH_ASSOC);

                if (!$existingEnquiry) {
                    $errorMessage = 'The selected enquiry could not be found.';

                } else {

                    $respondedAt = $newStatus === 'Responded'
                        ? date('Y-m-d H:i:s')
                        : null;

                    $updateStmt = $pdo->prepare("
                        UPDATE enquiries
                        SET
                            status = :status,
                            admin_notes = :admin_notes,
                            responded_at = CASE
                                WHEN :status_check = 'Responded'
                                THEN COALESCE(responded_at, :responded_at)
                                ELSE responded_at
                            END
                        WHERE id = :id
                    ");

                    $updateStmt->execute([
                        ':status' => $newStatus,
                        ':admin_notes' => $adminNotes !== '' ? $adminNotes : null,
                        ':status_check' => $newStatus,
                        ':responded_at' => $respondedAt,
                        ':id' => $enquiryId
                    ]);

                    // Record activity
                    try {
                        $logStmt = $pdo->prepare("
                            INSERT INTO activity_logs (
                                admin_id,
                                action,
                                description,
                                ip_address
                            ) VALUES (
                                :admin_id,
                                :action,
                                :description,
                                :ip_address
                            )
                        ");

                        $logStmt->execute([
                            ':admin_id' => $_SESSION['admin_id'] ?? null,
                            ':action' => 'Enquiry Updated',
                            ':description' => 'Updated enquiry #' . $enquiryId .
                                ' status from ' . $existingEnquiry['status'] .
                                ' to ' . $newStatus . ' and updated administrative notes.',
                            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
                        ]);

                    } catch (PDOException $logError) {
                        error_log('Enquiry activity log error: ' . $logError->getMessage());
                    }

                    header('Location: enquiries.php?id=' . $enquiryId . '&updated=1');
                    exit;
                }

            } catch (PDOException $e) {
                error_log('Enquiry update error: ' . $e->getMessage());
                $errorMessage = 'Unable to update this enquiry. Please try again.';
            }
        }

        $selectedId = $enquiryId ?: $selectedId;
    }
}

if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $successMessage = 'Enquiry updated successfully.';
}

/*
|--------------------------------------------------------------------------
| SEARCH AND FILTERING
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

if (!in_array($statusFilter, array_merge([''], $allowedStatuses), true)) {
    $statusFilter = '';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| DASHBOARD STATISTICS
|--------------------------------------------------------------------------
*/

$statistics = [
    'total' => 0,
    'new' => 0,
    'in_progress' => 0,
    'responded' => 0,
    'closed' => 0
];

try {
    $statsStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(status = 'New') AS new_count,
            SUM(status = 'In Progress') AS in_progress_count,
            SUM(status = 'Responded') AS responded_count,
            SUM(status = 'Closed') AS closed_count
        FROM enquiries
    ");

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $statistics = [
        'total' => (int)($stats['total'] ?? 0),
        'new' => (int)($stats['new_count'] ?? 0),
        'in_progress' => (int)($stats['in_progress_count'] ?? 0),
        'responded' => (int)($stats['responded_count'] ?? 0),
        'closed' => (int)($stats['closed_count'] ?? 0)
    ];

} catch (PDOException $e) {
    error_log('Enquiry statistics error: ' . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| FETCH SELECTED ENQUIRY
|--------------------------------------------------------------------------
*/

$selectedEnquiry = null;

if ($selectedId) {
    try {
        $detailStmt = $pdo->prepare("
            SELECT *
            FROM enquiries
            WHERE id = :id
            LIMIT 1
        ");

        $detailStmt->execute([':id' => $selectedId]);
        $selectedEnquiry = $detailStmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedEnquiry) {
            $errorMessage = 'The selected enquiry was not found.';
        }

    } catch (PDOException $e) {
        error_log('Enquiry detail error: ' . $e->getMessage());
        $errorMessage = 'Unable to load the selected enquiry.';
    }
}

/*
|--------------------------------------------------------------------------
| BUILD ENQUIRY LIST QUERY
|--------------------------------------------------------------------------
*/

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        full_name LIKE :search_name
        OR email LIKE :search_email
        OR subject LIKE :search_subject
        OR company_name LIKE :search_company
    )";

    $searchValue = '%' . $search . '%';

    $params[':search_name'] = $searchValue;
    $params[':search_email'] = $searchValue;
    $params[':search_subject'] = $searchValue;
    $params[':search_company'] = $searchValue;
}

if ($statusFilter !== '') {
    $where[] = "status = :status";
    $params[':status'] = $statusFilter;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$totalRecords = 0;
$totalPages = 1;
$enquiries = [];

try {
    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM enquiries
        $whereSql
    ");

    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($totalRecords / $perPage));

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $listStmt = $pdo->prepare("
        SELECT *
        FROM enquiries
        $whereSql
        ORDER BY created_at DESC, id DESC
        LIMIT $perPage OFFSET $offset
    ");

    $listStmt->execute($params);
    $enquiries = $listStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Enquiry list error: ' . $e->getMessage());
    $errorMessage = 'Unable to retrieve enquiries at this time.';
}

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function enquiryStatusClass(string $status): string
{
    switch ($status) {
        case 'New':
            return 'status-new';

        case 'In Progress':
            return 'status-progress';

        case 'Responded':
            return 'status-responded';

        case 'Closed':
            return 'status-closed';

        default:
            return 'status-new';
    }
}

function enquiryDate($date): string
{
    if (!$date) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('d M Y, h:i A', $timestamp) : '—';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Enquiry Management | Beryl Digital Technologies</title>

    <style>

        :root {
            --navy: #101c32;
            --navy-light: #1b2d49;
            --cyan: #20b9e6;
            --light: #f4f7fb;
            --white: #fff;
            --text: #536176;
            --border: #e2e8f0;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: var(--light);
            color: var(--navy);
        }

        .sidebar {
            width: 245px;
            height: 100vh;
            background: var(--navy);
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            padding: 28px 18px;
            overflow-y: auto;
        }

        .brand {
            font-size: 21px;
            font-weight: 800;
            letter-spacing: 1px;
            padding: 0 12px;
            margin-bottom: 5px;
        }

        .brand span {
            display: block;
            font-size: 10px;
            color: var(--cyan);
            letter-spacing: 3px;
        }

        .sidebar-label {
            color: #8292a9;
            font-size: 10px;
            letter-spacing: 2px;
            margin: 35px 12px 12px;
            text-transform: uppercase;
        }

        .nav-link {
            display: block;
            color: #d5dfeb;
            padding: 12px;
            margin-bottom: 5px;
            border-radius: 6px;
            font-size: 14px;
            text-decoration: none;
            transition: background .2s, color .2s;
        }

        .nav-link:hover,
        .nav-link.active {
            background: var(--navy-light);
            color: var(--cyan);
        }

        .main {
            margin-left: 245px;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 28px;
        }

        .topbar h1 {
            font-size: 25px;
        }

        .topbar p {
            color: var(--text);
            font-size: 13px;
            margin-top: 5px;
        }

        .admin-info {
            background: white;
            padding: 12px 16px;
            border-radius: 7px;
            border: 1px solid var(--border);
            font-size: 13px;
            line-height: 1.7;
        }

        .admin-info strong {
            color: var(--navy);
        }

        .role-label {
            display: inline-block;
            background: #e5f2ff;
            color: #1760a5;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 700;
            margin-top: 3px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(5, minmax(130px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 9px;
            border: 1px solid var(--border);
            border-left: 4px solid var(--cyan);
        }

        .stat-card p {
            color: var(--text);
            font-size: 12px;
            margin-bottom: 9px;
        }

        .stat-card h2 {
            font-size: 27px;
        }

        .panel {
            background: white;
            border: 1px solid var(--border);
            border-radius: 9px;
            padding: 24px;
            margin-bottom: 25px;
        }

        .panel h2 {
            font-size: 19px;
            margin-bottom: 18px;
        }

        .alert {
            padding: 13px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success {
            background: #e7f8ee;
            color: #176b3b;
        }

        .error {
            background: #fff0f0;
            color: #a12626;
        }

        .filters {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .filters input,
        .filters select,
        .edit-form select,
        .edit-form textarea {
            border: 1px solid var(--border);
            padding: 11px 12px;
            border-radius: 5px;
            font-family: inherit;
            font-size: 13px;
            background: white;
        }

        .filters input {
            flex: 1;
            min-width: 180px;
        }

        .filters select {
            min-width: 150px;
        }

        button,
        .button {
            background: var(--cyan);
            border: none;
            padding: 11px 17px;
            color: var(--navy);
            font-weight: 700;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 13px;
        }

        .button-secondary {
            background: #e8eef5;
            color: var(--navy);
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 760px;
        }

        th,
        td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
            vertical-align: middle;
        }

        th {
            color: var(--text);
            background: #f8fafc;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        td strong {
            color: var(--navy);
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-new {
            background: #e5f2ff;
            color: #1760a5;
        }

        .status-progress {
            background: #fff2d9;
            color: #98600a;
        }

        .status-responded {
            background: #e5f7ed;
            color: #176b3b;
        }

        .status-closed {
            background: #edf0f4;
            color: #536176;
        }

        .view-link {
            color: #087ca8;
            font-weight: 700;
            text-decoration: none;
        }

        .pagination {
            display: flex;
            gap: 8px;
            align-items: center;
            justify-content: center;
            margin-top: 22px;
            flex-wrap: wrap;
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border-radius: 5px;
            background: #edf2f7;
            color: var(--navy);
            text-decoration: none;
            font-size: 13px;
        }

        .pagination .current {
            background: var(--navy);
            color: white;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
            margin-bottom: 20px;
        }

        .detail-item {
            padding: 13px;
            background: #f7f9fc;
            border-radius: 6px;
            overflow-wrap: anywhere;
        }

        .detail-item small {
            display: block;
            color: var(--text);
            margin-bottom: 5px;
            font-size: 11px;
            text-transform: uppercase;
        }

        .message-box {
            background: #f7f9fc;
            padding: 18px;
            border-radius: 6px;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            margin: 15px 0 22px;
            font-size: 14px;
        }

        .edit-form label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin: 17px 0 7px;
        }

        .edit-form select,
        .edit-form textarea {
            width: 100%;
        }

        .edit-form textarea {
            min-height: 130px;
            resize: vertical;
        }

        .muted {
            color: var(--text);
            font-size: 12px;
            margin-top: 8px;
        }

        @media (max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 800px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }

            .sidebar-label {
                margin-top: 18px;
            }

            .main {
                margin-left: 0;
                padding: 20px;
            }
        }

        @media (max-width: 550px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }

            .main {
                padding: 13px;
            }

            .panel {
                padding: 16px;
            }
        }

    </style>

</head>

<body>

<aside class="sidebar">

    <div class="brand">
        BERYL
        <span>DIGITAL TECHNOLOGIES</span>
    </div>

    <div class="sidebar-label">Main Menu</div>

    <a href="dashboard.php" class="nav-link">Dashboard</a>
    <a href="enquiries.php" class="nav-link active">Enquiries</a>

    <div class="sidebar-label">Website Management</div>

    <a href="services.php" class="nav-link">Services</a>
    <a href="projects.php" class="nav-link">Projects</a>
    <a href="articles.php" class="nav-link">Articles</a>
    <a href="training.php" class="nav-link">Training Programmes</a>

    <?php if ($superAdmin): ?>

        <div class="sidebar-label">Administration</div>

        <a href="manage_admins.php" class="nav-link">
            Administrator Users
        </a>

    <?php endif; ?>

    <div class="sidebar-label">Account</div>

    <a href="logout.php" class="nav-link">Logout</a>

</aside>

<main class="main">

    <div class="topbar">

        <div>
            <h1>Enquiry Management</h1>
            <p>View, track and manage enquiries received from website visitors.</p>
        </div>

        <div class="admin-info">

            Signed in as:
            <strong><?= enquiryEscape($adminName) ?></strong>

            <br>

            <span class="role-label">
                <?= enquiryEscape($adminRole) ?>
            </span>

        </div>

    </div>

    <?php if ($successMessage): ?>
        <div class="alert success">
            <?= enquiryEscape($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert error">
            <?= enquiryEscape($errorMessage) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <p>Total Enquiries</p>
            <h2><?= $statistics['total'] ?></h2>
        </div>

        <div class="stat-card">
            <p>New</p>
            <h2><?= $statistics['new'] ?></h2>
        </div>

        <div class="stat-card">
            <p>In Progress</p>
            <h2><?= $statistics['in_progress'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Responded</p>
            <h2><?= $statistics['responded'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Closed</p>
            <h2><?= $statistics['closed'] ?></h2>
        </div>

    </section>

    <?php if ($selectedEnquiry): ?>

        <section class="panel">

            <h2>
                Enquiry Details #<?= (int)$selectedEnquiry['id'] ?>
            </h2>

            <div class="detail-grid">

                <div class="detail-item">
                    <small>Full Name</small>
                    <strong><?= enquiryEscape($selectedEnquiry['full_name']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Email Address</small>
                    <?= enquiryEscape($selectedEnquiry['email']) ?>
                </div>

                <div class="detail-item">
                    <small>Phone Number</small>
                    <?= enquiryEscape($selectedEnquiry['phone'] ?: 'Not provided') ?>
                </div>

                <div class="detail-item">
                    <small>Company / Organisation</small>
                    <?= enquiryEscape($selectedEnquiry['company_name'] ?: 'Not provided') ?>
                </div>

                <div class="detail-item">
                    <small>Service of Interest</small>
                    <?= enquiryEscape($selectedEnquiry['service_interested'] ?: 'Not specified') ?>
                </div>

                <div class="detail-item">
                    <small>Date Received</small>
                    <?= enquiryEscape(enquiryDate($selectedEnquiry['created_at'])) ?>
                </div>

                <div class="detail-item">
                    <small>Subject</small>
                    <?= enquiryEscape($selectedEnquiry['subject']) ?>
                </div>

                <div class="detail-item">
                    <small>Current Status</small>
                    <span class="status <?= enquiryStatusClass($selectedEnquiry['status']) ?>">
                        <?= enquiryEscape($selectedEnquiry['status']) ?>
                    </span>
                </div>

                <div class="detail-item">
                    <small>Responded At</small>
                    <?= enquiryEscape(enquiryDate($selectedEnquiry['responded_at'])) ?>
                </div>

            </div>

            <h3>Visitor's Message</h3>

            <div class="message-box"><?= enquiryEscape($selectedEnquiry['message']) ?></div>

            <h3>Update Enquiry</h3>

            <form method="POST" class="edit-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= enquiryEscape(adminCsrfToken()) ?>"
                >

                <input
                    type="hidden"
                    name="enquiry_id"
                    value="<?= (int)$selectedEnquiry['id'] ?>"
                >

                <label for="status">Enquiry Status</label>

                <select name="status" id="status" required>

                    <?php foreach ($allowedStatuses as $status): ?>

                        <option
                            value="<?= enquiryEscape($status) ?>"
                            <?= $selectedEnquiry['status'] === $status ? 'selected' : '' ?>
                        >
                            <?= enquiryEscape($status) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <label for="admin_notes">Internal Administrative Notes</label>

                <textarea
                    name="admin_notes"
                    id="admin_notes"
                    maxlength="10000"
                    placeholder="Add internal notes about follow-up, discussions or actions taken..."
                ><?= enquiryEscape($selectedEnquiry['admin_notes']) ?></textarea>

                <p class="muted">
                    These notes are for administrators and are not displayed to the website visitor.
                </p>

                <br>

                <button type="submit">Save Enquiry Updates</button>

                <a href="enquiries.php" class="button button-secondary">
                    Back to Enquiries
                </a>

            </form>

        </section>

    <?php endif; ?>

    <section class="panel">

        <h2>All Website Enquiries</h2>

        <form method="GET" class="filters">

            <input
                type="text"
                name="search"
                placeholder="Search name, email, subject or company..."
                value="<?= enquiryEscape($search) ?>"
            >

            <select name="status">

                <option value="">All Statuses</option>

                <?php foreach ($allowedStatuses as $status): ?>

                    <option
                        value="<?= enquiryEscape($status) ?>"
                        <?= $statusFilter === $status ? 'selected' : '' ?>
                    >
                        <?= enquiryEscape($status) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">Search</button>

            <a href="enquiries.php" class="button button-secondary">
                Reset
            </a>

        </form>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Visitor</th>
                        <th>Subject</th>
                        <th>Service</th>
                        <th>Date Received</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($enquiries)): ?>

                        <tr>
                            <td colspan="7" style="text-align:center; padding:35px;">
                                No enquiries found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($enquiries as $enquiry): ?>

                            <tr>

                                <td>#<?= (int)$enquiry['id'] ?></td>

                                <td>
                                    <strong><?= enquiryEscape($enquiry['full_name']) ?></strong>
                                    <br>
                                    <span class="muted">
                                        <?= enquiryEscape($enquiry['email']) ?>
                                    </span>
                                </td>

                                <td><?= enquiryEscape($enquiry['subject']) ?></td>

                                <td>
                                    <?= enquiryEscape($enquiry['service_interested'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= enquiryEscape(enquiryDate($enquiry['created_at'])) ?>
                                </td>

                                <td>
                                    <span class="status <?= enquiryStatusClass($enquiry['status']) ?>">
                                        <?= enquiryEscape($enquiry['status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        class="view-link"
                                        href="enquiries.php?id=<?= (int)$enquiry['id'] ?>"
                                    >
                                        View / Manage
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <?php if ($totalPages > 1): ?>

            <div class="pagination">

                <?php
                $queryParams = [
                    'search' => $search,
                    'status' => $statusFilter
                ];
                ?>

                <?php if ($page > 1): ?>

                    <?php $queryParams['page'] = $page - 1; ?>

                    <a href="?<?= enquiryEscape(http_build_query($queryParams)) ?>">
                        Previous
                    </a>

                <?php endif; ?>

                <span class="current">
                    Page <?= $page ?> of <?= $totalPages ?>
                </span>

                <?php if ($page < $totalPages): ?>

                    <?php $queryParams['page'] = $page + 1; ?>

                    <a href="?<?= enquiryEscape(http_build_query($queryParams)) ?>">
                        Next
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <p class="muted">
            Showing <?= count($enquiries) ?> of <?= $totalRecords ?> enquiries.
        </p>

    </section>

</main>

</body>
</html>
