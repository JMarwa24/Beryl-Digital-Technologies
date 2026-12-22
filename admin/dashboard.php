
<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| ADMINISTRATION DASHBOARD
|--------------------------------------------------------------------------
*/

// Allow all authenticated roles to access the dashboard.
requireContentAccess();

$currentRole = currentAdminRole();

$canManageAdministration = isAdministrator();
$isSuperAdministrator = isSuperAdmin();

$stats = [];

/*
|--------------------------------------------------------------------------
| CONTENT STATISTICS
|--------------------------------------------------------------------------
*/

$stats['services'] = (int)$pdo->query(
    "SELECT COUNT(*) FROM services WHERE is_active = 1"
)->fetchColumn();

$stats['projects'] = (int)$pdo->query(
    "SELECT COUNT(*) FROM projects"
)->fetchColumn();

$stats['articles'] = (int)$pdo->query(
    "SELECT COUNT(*) FROM articles WHERE status = 'Published'"
)->fetchColumn();

$stats['training'] = (int)$pdo->query(
    "SELECT COUNT(*) FROM training_programmes
     WHERE status IN ('Upcoming', 'Ongoing')"
)->fetchColumn();

/*
|--------------------------------------------------------------------------
| ADMINISTRATIVE INFORMATION
|--------------------------------------------------------------------------
| Editors should not access customer enquiries or administrative
| activity records from the dashboard.
|--------------------------------------------------------------------------
*/

$recentEnquiries = [];
$recentActivities = [];

if ($canManageAdministration) {

    $stats['enquiries'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM enquiries WHERE status = 'New'"
    )->fetchColumn();

    $recentEnquiries = $pdo->query("
        SELECT full_name, email, subject, status, created_at
        FROM enquiries
        ORDER BY created_at DESC
        LIMIT 5
    ")->fetchAll();

    $recentActivities = $pdo->query("
        SELECT action, description, created_at
        FROM activity_logs
        ORDER BY created_at DESC
        LIMIT 5
    ")->fetchAll();
}

/*
|--------------------------------------------------------------------------
| ROLE DISPLAY
|--------------------------------------------------------------------------
*/

$roleDescription = match ($currentRole) {
    'Super Administrator' => 'Full System Access',
    'Administrator' => 'Administrative Access',
    'Editor' => 'Content Management Access',
    default => 'Restricted Access'
};

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard | Beryl Digital Technologies</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f5f9;
    color: #1e293b;
}

.sidebar {
    width: 250px;
    min-height: 100vh;
    background: #101c32;
    color: white;
    position: fixed;
    left: 0;
    top: 0;
    padding: 25px 18px;
    overflow-y: auto;
}

.brand {
    text-align: center;
    margin-bottom: 35px;
}

.brand h2 {
    margin: 0;
    letter-spacing: 3px;
}

.brand span {
    color: #38bdf8;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 2px;
}

.sidebar a {
    display: block;
    color: #cbd5e1;
    text-decoration: none;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 5px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #087fba;
    color: white;
}

.menu-heading {
    color: #64748b;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 1.5px;
    margin: 25px 12px 10px;
}

.main {
    margin-left: 250px;
    padding: 30px;
}

.topbar {
    background: white;
    padding: 20px 25px;
    border-radius: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 30px;
}

.topbar h2 {
    margin: 0;
    font-size: 21px;
}

.welcome {
    color: #64748b;
    font-size: 13px;
    margin-top: 7px;
}

.role {
    color: #087fba;
    font-weight: bold;
}

.logout {
    background: #dc2626;
    color: white;
    padding: 10px 16px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 13px;
    white-space: nowrap;
}

.cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 20px;
}

.card {
    background: white;
    padding: 24px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.card p {
    color: #64748b;
    font-size: 13px;
}

.card h2 {
    font-size: 30px;
    margin: 10px 0 0;
    color: #087fba;
}

.section {
    background: white;
    margin-top: 28px;
    padding: 25px;
    border-radius: 10px;
    overflow-x: auto;
}

.section h3 {
    margin-top: 0;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
}

th, td {
    text-align: left;
    padding: 13px;
    border-bottom: 1px solid #e2e8f0;
    font-size: 13px;
}

th {
    color: #64748b;
    background: #f8fafc;
}

.empty {
    color: #94a3b8;
    text-align: center;
}

.dashboard-note {
    background: #e0f2fe;
    border-left: 4px solid #087fba;
    padding: 15px 18px;
    border-radius: 6px;
    margin-bottom: 25px;
    font-size: 13px;
    color: #075985;
}

@media(max-width: 800px) {

    .sidebar {
        position: relative;
        width: 100%;
        min-height: auto;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 15px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .cards {
        grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
    }

}

</style>

</head>

<body>

<aside class="sidebar">

    <div class="brand">
        <h2>BERYL</h2>
        <span>DIGITAL TECHNOLOGIES</span>
    </div>

    <div class="menu-heading">MAIN MENU</div>

    <a href="dashboard.php" class="active">Dashboard</a>

    <div class="menu-heading">CONTENT MANAGEMENT</div>

    <a href="services.php">Services</a>

    <a href="projects.php">Projects</a>

    <a href="articles.php">Articles</a>

    <a href="training.php">Training Programmes</a>

    <?php if ($canManageAdministration): ?>

        <div class="menu-heading">ADMINISTRATION</div>

        <a href="enquiries.php">Customer Enquiries</a>

    <?php endif; ?>

    <?php if ($isSuperAdministrator): ?>

        <div class="menu-heading">SYSTEM ADMINISTRATION</div>

        <a href="manage_admins.php">Administrator Users</a>

        <<a href="/beryl_digital_technologies/admin/settings/index.php">Website Settings
</a>

    <?php endif; ?>

</aside>

<main class="main">

    <div class="topbar">

        <div>

            <h2>Administration Dashboard</h2>

            <div class="welcome">

                Welcome,
                <?= htmlspecialchars($_SESSION['admin_name'] ?? 'Administrator') ?>

                | <span class="role">
                    <?= htmlspecialchars($currentRole) ?>
                </span>

                <br>

                <?= htmlspecialchars($roleDescription) ?>

            </div>

        </div>

        <a class="logout" href="logout.php">
            Logout
        </a>

    </div>

    <?php if (isEditor()): ?>

        <div class="dashboard-note">

            You are logged in as an Editor. You can manage website
            content, including services, projects, articles and
            training programmes. Administrative account management
            and customer enquiries are restricted.

        </div>

    <?php endif; ?>

    <div class="cards">

        <div class="card">
            <p>Active Services</p>
            <h2><?= $stats['services'] ?></h2>
        </div>

        <div class="card">
            <p>Total Projects</p>
            <h2><?= $stats['projects'] ?></h2>
        </div>

        <?php if ($canManageAdministration): ?>

            <div class="card">
                <p>New Customer Enquiries</p>
                <h2><?= $stats['enquiries'] ?></h2>
            </div>

        <?php endif; ?>

        <div class="card">
            <p>Published Articles</p>
            <h2><?= $stats['articles'] ?></h2>
        </div>

        <div class="card">
            <p>Active Training Programmes</p>
            <h2><?= $stats['training'] ?></h2>
        </div>

    </div>

    <?php if ($canManageAdministration): ?>

        <div class="section">

            <h3>Recent Customer Enquiries</h3>

            <table>

                <thead>

                    <tr>
                        <th>Customer</th>
                        <th>Email</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>

                </thead>

                <tbody>

                <?php if ($recentEnquiries): ?>

                    <?php foreach ($recentEnquiries as $enquiry): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars($enquiry['full_name']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($enquiry['email']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($enquiry['subject'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($enquiry['status']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($enquiry['created_at']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No customer enquiries received yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="section">

            <h3>Recent Administrative Activities</h3>

            <table>

                <thead>

                    <tr>
                        <th>Activity</th>
                        <th>Description</th>
                        <th>Date</th>
                    </tr>

                </thead>

                <tbody>

                <?php if ($recentActivities): ?>

                    <?php foreach ($recentActivities as $activity): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars($activity['action']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($activity['description'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($activity['created_at']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="3" class="empty">
                            No activities recorded.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</main>

</body>
</html>
