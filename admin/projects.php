
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

/*
|--------------------------------------------------------------------------
| PROJECTS MANAGEMENT
|--------------------------------------------------------------------------
| Accessible to:
| - Super Administrator
| - Administrator
| - Editor
|--------------------------------------------------------------------------
*/

requireContentAccess();

$adminRole = currentAdminRole();
$adminName = $_SESSION['admin_name'] ?? $_SESSION['admin_full_name'] ?? 'Administrator';

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function createSlug(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

function isManagedProjectImage(?string $path): bool
{
    return is_string($path)
        && str_starts_with($path, 'assets/uploads/projects/')
        && basename($path) !== ''
        && basename($path) === substr($path, strlen('assets/uploads/projects/'));
}

function deleteManagedProjectImage(?string $path, string $uploadDirectory): void
{
    if (!isManagedProjectImage($path)) {
        return;
    }

    $file = $uploadDirectory . basename($path);

    if (is_file($file)) {
        @unlink($file);
    }
}

/*
|--------------------------------------------------------------------------
| CSRF PROTECTION
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['admin_csrf_token'];

$message = $_SESSION['project_flash'] ?? '';
unset($_SESSION['project_flash']);

$error = '';

/*
|--------------------------------------------------------------------------
| IMAGE UPLOAD SETTINGS
|--------------------------------------------------------------------------
*/

$uploadDirectory = __DIR__ . '/../assets/uploads/projects/';
$uploadWebPath = 'assets/uploads/projects/';
$maxUploadBytes = 2 * 1024 * 1024;

$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

if (
    !is_dir($uploadDirectory)
    && !mkdir($uploadDirectory, 0755, true)
    && !is_dir($uploadDirectory)
) {
    $error = 'The project image upload folder could not be created. Please check folder permissions.';
}

/*
|--------------------------------------------------------------------------
| PROCESS FORM SUBMISSIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token'])
        || !hash_equals($csrfToken, (string)$_POST['csrf_token'])
    ) {
        $error = 'Invalid security token. Please refresh the page.';
    } else {

        $action = $_POST['action'] ?? '';

        try {

            /*
            |--------------------------------------------------------------------------
            | SAVE PROJECT
            |--------------------------------------------------------------------------
            */

            if ($action === 'save') {

                if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                    throw new Exception('The project image upload folder is not writable. Check its permissions.');
                }

                $id = (int)($_POST['id'] ?? 0);

                $title = trim($_POST['project_title'] ?? '');
                $client = trim($_POST['client_name'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $shortDescription = trim($_POST['short_description'] ?? '');
                $description = trim($_POST['project_description'] ?? '');
                $technologies = trim($_POST['technologies_used'] ?? '');
                $url = trim($_POST['project_url'] ?? '');
                $completionDate = trim($_POST['completion_date'] ?? '');

                $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
                $isPublished = isset($_POST['is_published']) ? 1 : 0;

                /*
                |--------------------------------------------------------------------------
                | VALIDATION
                |--------------------------------------------------------------------------
                */

                if ($title === '') {
                    throw new Exception('Project title is required.');
                }

                if (strlen($title) > 200) {
                    throw new Exception('Project title must not exceed 200 characters.');
                }

                if ($shortDescription !== '' && strlen($shortDescription) > 500) {
                    throw new Exception('Short description must not exceed 500 characters.');
                }

                if ($client !== '' && strlen($client) > 180) {
                    throw new Exception('Client name must not exceed 180 characters.');
                }

                if ($category !== '' && strlen($category) > 120) {
                    throw new Exception('Category must not exceed 120 characters.');
                }

                if ($url !== '') {

                    if (
                        !filter_var($url, FILTER_VALIDATE_URL)
                        || !in_array(
                            strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''),
                            ['http', 'https'],
                            true
                        )
                    ) {
                        throw new Exception('Enter a valid project URL beginning with http:// or https://.');
                    }

                    if (strlen($url) > 255) {
                        throw new Exception('Project URL must not exceed 255 characters.');
                    }
                }

                if ($completionDate !== '') {

                    $date = DateTime::createFromFormat('!Y-m-d', $completionDate);

                    if (!$date || $date->format('Y-m-d') !== $completionDate) {
                        throw new Exception('Invalid completion date.');
                    }

                } else {
                    $completionDate = null;
                }

                /*
                |--------------------------------------------------------------------------
                | FETCH EXISTING PROJECT
                |--------------------------------------------------------------------------
                */

                $existingImage = null;

                if ($id > 0) {

                    $existingStmt = $pdo->prepare(
                        'SELECT id, project_image FROM projects WHERE id = ?'
                    );

                    $existingStmt->execute([$id]);

                    $existingProject = $existingStmt->fetch();

                    if (!$existingProject) {
                        throw new Exception('The project you are editing could not be found.');
                    }

                    $existingImage = $existingProject['project_image'] ?: null;
                }

                /*
                |--------------------------------------------------------------------------
                | IMAGE HANDLING
                |--------------------------------------------------------------------------
                */

                $removeCurrentImage = isset($_POST['remove_project_image']);

                if (
                    $removeCurrentImage
                    && !empty($_FILES['project_image_file']['name'])
                ) {
                    throw new Exception(
                        'Please either upload a replacement image or select remove current image, not both.'
                    );
                }

                $image = $removeCurrentImage ? null : $existingImage;

                $newImagePath = null;
                $oldImageToDelete = null;

                if (!empty($_FILES['project_image_file']['name'])) {

                    $file = $_FILES['project_image_file'];

                    if (!isset($file['error']) || is_array($file['error'])) {
                        throw new Exception('Invalid image upload. Please try again.');
                    }

                    if ($file['error'] !== UPLOAD_ERR_OK) {

                        $uploadErrors = [
                            UPLOAD_ERR_INI_SIZE => 'The image exceeds the server upload limit.',
                            UPLOAD_ERR_FORM_SIZE => 'The image exceeds the 2MB upload limit.',
                            UPLOAD_ERR_PARTIAL => 'The image was only partially uploaded. Please try again.',
                            UPLOAD_ERR_NO_FILE => 'No image was selected.',
                            UPLOAD_ERR_NO_TMP_DIR => 'The server temporary upload folder is missing.',
                            UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded image.',
                            UPLOAD_ERR_EXTENSION => 'The server blocked this image upload.'
                        ];

                        throw new Exception(
                            $uploadErrors[$file['error']] ?? 'Image upload failed.'
                        );
                    }

                    if ($file['size'] <= 0 || $file['size'] > $maxUploadBytes) {
                        throw new Exception('Project image must be no larger than 2MB.');
                    }

                    if (!is_uploaded_file($file['tmp_name'])) {
                        throw new Exception('The uploaded image could not be verified.');
                    }

                    $imageInfo = @getimagesize($file['tmp_name']);

                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mimeType = $finfo->file($file['tmp_name']);

                    if (!$imageInfo || !isset($allowedMimeTypes[$mimeType])) {
                        throw new Exception('Only valid JPG, PNG and WEBP images are allowed.');
                    }

                    $filename = bin2hex(random_bytes(16))
                        . '.'
                        . $allowedMimeTypes[$mimeType];

                    $destination = $uploadDirectory . $filename;

                    if (!move_uploaded_file($file['tmp_name'], $destination)) {
                        throw new Exception(
                            'The image could not be saved. Check folder permissions and try again.'
                        );
                    }

                    $newImagePath = $uploadWebPath . $filename;

                    $image = $newImagePath;
                    $oldImageToDelete = $existingImage;

                } elseif ($removeCurrentImage) {

                    $oldImageToDelete = $existingImage;
                }

                if ($image !== null && strlen($image) > 255) {

                    if ($newImagePath !== null) {
                        deleteManagedProjectImage($newImagePath, $uploadDirectory);
                    }

                    throw new Exception('The saved image path is too long.');
                }

                /*
                |--------------------------------------------------------------------------
                | SAVE PROJECT TO DATABASE
                |--------------------------------------------------------------------------
                */

                try {

                    $pdo->beginTransaction();

                    $slug = createSlug($title);

                    if ($slug === '') {
                        throw new Exception('Please enter a valid project title.');
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | ENSURE UNIQUE SLUG
                    |--------------------------------------------------------------------------
                    */

                    $baseSlug = $slug;
                    $counter = 1;

                    while (true) {

                        $checkSql = 'SELECT id FROM projects WHERE slug = ?';

                        $params = [$slug];

                        if ($id > 0) {
                            $checkSql .= ' AND id != ?';
                            $params[] = $id;
                        }

                        $check = $pdo->prepare($checkSql);
                        $check->execute($params);

                        if (!$check->fetch()) {
                            break;
                        }

                        $slug = $baseSlug . '-' . $counter;
                        $counter++;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE EXISTING PROJECT
                    |--------------------------------------------------------------------------
                    */

                    if ($id > 0) {

                        $stmt = $pdo->prepare("
                            UPDATE projects SET
                                project_title = ?,
                                slug = ?,
                                client_name = ?,
                                category = ?,
                                short_description = ?,
                                project_description = ?,
                                technologies_used = ?,
                                project_image = ?,
                                project_url = ?,
                                completion_date = ?,
                                is_featured = ?,
                                is_published = ?
                            WHERE id = ?
                        ");

                        $stmt->execute([
                            $title,
                            $slug,
                            $client ?: null,
                            $category ?: null,
                            $shortDescription ?: null,
                            $description ?: null,
                            $technologies ?: null,
                            $image,
                            $url ?: null,
                            $completionDate,
                            $isFeatured,
                            $isPublished,
                            $id
                        ]);

                        $logAction = 'Project Updated';
                        $logDescription = 'Updated project: ' . $title;

                        $_SESSION['project_flash'] = 'Project updated successfully.';

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | INSERT NEW PROJECT
                        |--------------------------------------------------------------------------
                        */

                        $stmt = $pdo->prepare("
                            INSERT INTO projects (
                                project_title,
                                slug,
                                client_name,
                                category,
                                short_description,
                                project_description,
                                technologies_used,
                                project_image,
                                project_url,
                                completion_date,
                                is_featured,
                                is_published
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $title,
                            $slug,
                            $client ?: null,
                            $category ?: null,
                            $shortDescription ?: null,
                            $description ?: null,
                            $technologies ?: null,
                            $image,
                            $url ?: null,
                            $completionDate,
                            $isFeatured,
                            $isPublished
                        ]);

                        $logAction = 'Project Added';
                        $logDescription = 'Added project: ' . $title;

                        $_SESSION['project_flash'] = 'Project added successfully.';
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | ACTIVITY LOG
                    |--------------------------------------------------------------------------
                    */

                    $log = $pdo->prepare("
                        INSERT INTO activity_logs (
                            admin_id,
                            action,
                            description,
                            ip_address
                        )
                        VALUES (?, ?, ?, ?)
                    ");

                    $log->execute([
                        $_SESSION['admin_id'],
                        $logAction,
                        $logDescription,
                        $_SERVER['REMOTE_ADDR'] ?? null
                    ]);

                    $pdo->commit();

                } catch (Throwable $saveError) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    if ($newImagePath !== null) {
                        deleteManagedProjectImage($newImagePath, $uploadDirectory);
                    }

                    throw $saveError;
                }

                /*
                |--------------------------------------------------------------------------
                | DELETE REPLACED IMAGE AFTER SUCCESSFUL SAVE
                |--------------------------------------------------------------------------
                */

                if (
                    $oldImageToDelete
                    && $oldImageToDelete !== $image
                ) {
                    deleteManagedProjectImage(
                        $oldImageToDelete,
                        $uploadDirectory
                    );
                }

                header('Location: projects.php');
                exit;
            }

            /*
            |--------------------------------------------------------------------------
            | TOGGLE FEATURED / PUBLISHED STATUS
            |--------------------------------------------------------------------------
            */

            if ($action === 'toggle') {

                $id = (int)($_POST['id'] ?? 0);
                $field = $_POST['field'] ?? '';

                if (!in_array($field, ['is_published', 'is_featured'], true)) {
                    throw new Exception('Invalid project action.');
                }

                if ($id <= 0) {
                    throw new Exception('Invalid project selected.');
                }

                $checkProject = $pdo->prepare(
                    'SELECT id FROM projects WHERE id = ?'
                );

                $checkProject->execute([$id]);

                if (!$checkProject->fetch()) {
                    throw new Exception('Project not found.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE projects
                     SET $field = IF($field = 1, 0, 1)
                     WHERE id = ?"
                );

                $stmt->execute([$id]);

                $log = $pdo->prepare("
                    INSERT INTO activity_logs (
                        admin_id,
                        action,
                        description,
                        ip_address
                    )
                    VALUES (?, ?, ?, ?)
                ");

                $log->execute([
                    $_SESSION['admin_id'],
                    'Project Status Changed',
                    "Changed $field for project ID $id",
                    $_SERVER['REMOTE_ADDR'] ?? null
                ]);

                $_SESSION['project_flash'] = 'Project status updated successfully.';

                header('Location: projects.php');
                exit;
            }

            /*
            |--------------------------------------------------------------------------
            | DELETE PROJECT
            |--------------------------------------------------------------------------
            */

            if ($action === 'delete') {

                $id = (int)($_POST['id'] ?? 0);

                if ($id <= 0) {
                    throw new Exception('Invalid project selected.');
                }

                $stmt = $pdo->prepare("
                    SELECT project_title, project_image
                    FROM projects
                    WHERE id = ?
                ");

                $stmt->execute([$id]);

                $project = $stmt->fetch();

                if (!$project) {
                    throw new Exception('Project not found.');
                }

                $pdo->beginTransaction();

                try {

                    $delete = $pdo->prepare(
                        'DELETE FROM projects WHERE id = ?'
                    );

                    $delete->execute([$id]);

                    $log = $pdo->prepare("
                        INSERT INTO activity_logs (
                            admin_id,
                            action,
                            description,
                            ip_address
                        )
                        VALUES (?, ?, ?, ?)
                    ");

                    $log->execute([
                        $_SESSION['admin_id'],
                        'Project Deleted',
                        'Deleted project: ' . $project['project_title'],
                        $_SERVER['REMOTE_ADDR'] ?? null
                    ]);

                    $pdo->commit();

                } catch (Throwable $deleteError) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    throw $deleteError;
                }

                deleteManagedProjectImage(
                    $project['project_image'] ?? null,
                    $uploadDirectory
                );

                $_SESSION['project_flash'] = 'Project deleted successfully.';

                header('Location: projects.php');
                exit;
            }

            throw new Exception('Invalid request.');

        } catch (Throwable $ex) {

            $error = $ex->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| FETCH PROJECT FOR EDITING
|--------------------------------------------------------------------------
*/

$editProject = null;

if (isset($_GET['edit'])) {

    $stmt = $pdo->prepare(
        'SELECT * FROM projects WHERE id = ?'
    );

    $stmt->execute([(int)$_GET['edit']]);

    $editProject = $stmt->fetch();

    if (!$editProject) {
        $error = 'Selected project could not be found.';
    }
}

/*
|--------------------------------------------------------------------------
| SEARCH AND DISPLAY PROJECTS
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $term = '%' . $search . '%';

    $stmt = $pdo->prepare("
        SELECT *
        FROM projects
        WHERE project_title LIKE ?
           OR client_name LIKE ?
           OR category LIKE ?
        ORDER BY id DESC
    ");

    $stmt->execute([$term, $term, $term]);

} else {

    $stmt = $pdo->query(
        'SELECT * FROM projects ORDER BY id DESC'
    );
}

$projects = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| PROJECT STATISTICS
|--------------------------------------------------------------------------
*/

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(is_published = 1), 0) AS published,
        COALESCE(SUM(is_published = 0), 0) AS unpublished,
        COALESCE(SUM(is_featured = 1), 0) AS featured
    FROM projects
")->fetch();

/*
|--------------------------------------------------------------------------
| FORM DATA
|--------------------------------------------------------------------------
*/

$form = $editProject ?: [
    'id' => '',
    'project_title' => '',
    'client_name' => '',
    'category' => '',
    'short_description' => '',
    'project_description' => '',
    'technologies_used' => '',
    'project_image' => '',
    'project_url' => '',
    'completion_date' => '',
    'is_featured' => 0,
    'is_published' => 0
];

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Projects Management | Beryl Digital Technologies</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f3f6fa;
            font-family: Arial, sans-serif;
            color: #172b4d;
        }

        .topbar {
            background: #071b35;
            color: #fff;
            padding: 18px 25px;
        }

        .topbar h4 {
            margin: 0;
            font-weight: 700;
        }

        .page-container {
            max-width: 1450px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .panel,
        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 18px rgba(0,0,0,.05);
            margin-bottom: 25px;
        }

        .stat-number {
            font-size: 28px;
            font-weight: 800;
            color: #087eae;
        }

        .form-label {
            font-weight: 600;
        }

        .btn-primary {
            background: #087eae;
            border-color: #087eae;
        }

        .btn-primary:hover {
            background: #056487;
            border-color: #056487;
        }

        .table th {
            background: #edf3f8;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .project-image {
            width: 70px;
            height: 52px;
            object-fit: cover;
            border-radius: 6px;
            background: #edf3f8;
        }

        .preview-image {
            max-width: 220px;
            max-height: 150px;
            object-fit: contain;
            border: 1px solid #dce4ed;
            border-radius: 8px;
            padding: 4px;
            background: #fff;
        }

        .muted {
            color: #718096;
        }

        .role-label {
            display: inline-block;
            background: #e5f3fa;
            color: #087eae;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .navigation-links {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }

        @media (max-width: 768px) {

            .topbar {
                padding: 15px;
            }

            .page-container {
                margin: 20px auto;
                padding: 0 12px;
            }

            .panel,
            .stat-card {
                padding: 18px;
            }

            .navigation-links {
                width: 100%;
            }

        }

    </style>

</head>

<body>

<!--
|--------------------------------------------------------------------------
| TOP NAVIGATION
|--------------------------------------------------------------------------
-->

<div class="topbar">

    <div class="container-fluid">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

            <div>

                <h4>BERYL DIGITAL TECHNOLOGIES</h4>

                <small>Projects Management</small>

                <div class="mt-2">

                    <span class="role-label">
                        <?= e($adminRole) ?>
                    </span>

                    <small class="ms-2 text-light">
                        Signed in as <?= e($adminName) ?>
                    </small>

                </div>

            </div>

            <div class="navigation-links">

                <a href="dashboard.php" class="btn btn-outline-light btn-sm">
                    Dashboard
                </a>

                <a href="services.php" class="btn btn-outline-light btn-sm">
                    Services
                </a>

                <a href="projects.php" class="btn btn-info btn-sm">
                    Projects
                </a>

                <a href="articles.php" class="btn btn-outline-light btn-sm">
                    Articles
                </a>

                <a href="training.php" class="btn btn-outline-light btn-sm">
                    Training Programmes
                </a>

                <?php if (isAdministrator()): ?>

                    <a href="enquiries.php" class="btn btn-outline-light btn-sm">
                        Enquiries
                    </a>

                <?php endif; ?>

                <?php if (isSuperAdmin()): ?>

                    <a href="manage_admins.php" class="btn btn-outline-warning btn-sm">
                        Administrator Users
                    </a>

                    <a href="settings.php" class="btn btn-outline-warning btn-sm">
                        Website Settings
                    </a>

                <?php endif; ?>

                <a
                    href="../index.php"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-light btn-sm"
                >
                    View Website
                </a>

                <a href="logout.php" class="btn btn-outline-warning btn-sm">
                    Logout
                </a>

            </div>

        </div>

    </div>

</div>

<div class="page-container">

    <div class="mb-4">

        <h2 class="fw-bold mb-1">
            Projects
        </h2>

        <p class="muted">
            Add and manage the company's portfolio of projects.
        </p>

    </div>

    <?php if ($message): ?>

        <div class="alert alert-success">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!--
    |--------------------------------------------------------------------------
    | PROJECT STATISTICS
    |--------------------------------------------------------------------------
    -->

    <div class="row g-3 mb-4">

        <div class="col-md-3">

            <div class="stat-card">

                <div class="muted">
                    Total Projects
                </div>

                <div class="stat-number">
                    <?= (int)$stats['total'] ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="stat-card">

                <div class="muted">
                    Published
                </div>

                <div class="stat-number">
                    <?= (int)$stats['published'] ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="stat-card">

                <div class="muted">
                    Unpublished
                </div>

                <div class="stat-number">
                    <?= (int)$stats['unpublished'] ?>
                </div>

            </div>

        </div>

        <div class="col-md-3">

            <div class="stat-card">

                <div class="muted">
                    Featured Projects
                </div>

                <div class="stat-number">
                    <?= (int)$stats['featured'] ?>
                </div>

            </div>

        </div>

    </div>

    <!--
    |--------------------------------------------------------------------------
    | ADD / EDIT PROJECT FORM
    |--------------------------------------------------------------------------
    -->

    <div class="panel" id="project-form">

        <h5 class="fw-bold mb-4">

            <?= $editProject ? 'Edit Project' : 'Add New Project' ?>

        </h5>

        <form
            method="POST"
            action="projects.php"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="save"
            >

            <input
                type="hidden"
                name="id"
                value="<?= e($form['id']) ?>"
            >

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">
                        Project Title *
                    </label>

                    <input
                        type="text"
                        name="project_title"
                        class="form-control"
                        maxlength="200"
                        value="<?= e($form['project_title']) ?>"
                        required
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Client / Organisation
                    </label>

                    <input
                        type="text"
                        name="client_name"
                        class="form-control"
                        maxlength="180"
                        value="<?= e($form['client_name']) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Project Category
                    </label>

                    <input
                        type="text"
                        name="category"
                        class="form-control"
                        maxlength="120"
                        placeholder="e.g. Web Development, Networking, Cybersecurity"
                        value="<?= e($form['category']) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Completion Date
                    </label>

                    <input
                        type="date"
                        name="completion_date"
                        class="form-control"
                        value="<?= e($form['completion_date']) ?>"
                    >

                </div>

                <div class="col-12">

                    <label class="form-label">
                        Short Description
                    </label>

                    <textarea
                        name="short_description"
                        class="form-control"
                        maxlength="500"
                        rows="2"
                    ><?= e($form['short_description']) ?></textarea>

                    <small class="muted">
                        A brief summary displayed on the public website.
                    </small>

                </div>

                <div class="col-12">

                    <label class="form-label">
                        Full Project Description
                    </label>

                    <textarea
                        name="project_description"
                        class="form-control"
                        rows="5"
                    ><?= e($form['project_description']) ?></textarea>

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Technologies Used
                    </label>

                    <textarea
                        name="technologies_used"
                        class="form-control"
                        rows="2"
                    ><?= e($form['technologies_used']) ?></textarea>

                </div>

                <!-- PROJECT IMAGE -->

                <div class="col-md-6">

                    <label class="form-label" for="project_image_file">
                        Project Image
                    </label>

                    <input
                        type="file"
                        name="project_image_file"
                        id="project_image_file"
                        class="form-control"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <small class="muted">
                        Accepted formats: JPG, PNG and WEBP.
                        Maximum size: 2MB.
                    </small>

                    <div
                        class="mt-3"
                        id="image-preview-wrap"
                        style="display:none;"
                    >

                        <div class="small fw-semibold mb-1">
                            Selected image preview
                        </div>

                        <img
                            src=""
                            alt="Selected project image preview"
                            id="image-preview"
                            class="preview-image"
                        >

                    </div>

                    <?php if (!empty($form['project_image'])): ?>

                        <div class="mt-3" id="current-image-wrap">

                            <div class="small fw-semibold mb-1">
                                Current project image
                            </div>

                            <img
                                src="../<?= e($form['project_image']) ?>"
                                alt="Current project image"
                                class="preview-image"
                            >

                            <div class="form-check mt-2">

                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="remove_project_image"
                                    id="remove_project_image"
                                >

                                <label
                                    class="form-check-label"
                                    for="remove_project_image"
                                >
                                    Remove current image
                                </label>

                            </div>

                            <small class="muted d-block">
                                Choose a new image to replace the current one,
                                or tick the box to remove it.
                            </small>

                        </div>

                    <?php endif; ?>

                </div>

                <div class="col-12">

                    <label class="form-label">
                        Project Website / Link
                    </label>

                    <input
                        type="url"
                        name="project_url"
                        class="form-control"
                        maxlength="255"
                        placeholder="https://example.com"
                        value="<?= e($form['project_url']) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <div class="form-check">

                        <input
                            type="checkbox"
                            class="form-check-input"
                            name="is_featured"
                            id="is_featured"
                            <?= !empty($form['is_featured']) ? 'checked' : '' ?>
                        >

                        <label
                            class="form-check-label"
                            for="is_featured"
                        >
                            Feature this project on the website
                        </label>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="form-check">

                        <input
                            type="checkbox"
                            class="form-check-input"
                            name="is_published"
                            id="is_published"
                            <?= !empty($form['is_published']) ? 'checked' : '' ?>
                        >

                        <label
                            class="form-check-label"
                            for="is_published"
                        >
                            Publish this project on the website
                        </label>

                    </div>

                </div>

                <div class="col-12 mt-4 d-flex gap-2">

                    <button
                        type="submit"
                        class="btn btn-primary px-4"
                    >

                        <?= $editProject ? 'Update Project' : 'Save Project' ?>

                    </button>

                    <?php if ($editProject): ?>

                        <a
                            href="projects.php"
                            class="btn btn-outline-secondary"
                        >
                            Cancel
                        </a>

                    <?php else: ?>

                        <button
                            type="reset"
                            class="btn btn-outline-secondary"
                            id="clear-form"
                        >
                            Clear Form
                        </button>

                    <?php endif; ?>

                </div>

            </div>

        </form>

    </div>

    <!--
    |--------------------------------------------------------------------------
    | ALL PROJECTS
    |--------------------------------------------------------------------------
    -->

    <div class="panel">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <h5 class="fw-bold mb-0">
                All Projects
            </h5>

            <form method="GET" class="d-flex gap-2">

                <input
                    type="search"
                    name="search"
                    class="form-control"
                    placeholder="Search projects..."
                    value="<?= e($search) ?>"
                >

                <button class="btn btn-primary">
                    Search
                </button>

                <?php if ($search !== ''): ?>

                    <a
                        href="projects.php"
                        class="btn btn-outline-secondary"
                    >
                        Clear
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>

                    <tr>
                        <th>Image</th>
                        <th>Project</th>
                        <th>Category</th>
                        <th>Completion Date</th>
                        <th>Featured</th>
                        <th>Publication</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (!$projects): ?>

                    <tr>

                        <td colspan="7" class="text-center py-4 muted">

                            No projects have been added yet.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($projects as $project): ?>

                        <tr>

                            <td>

                                <?php if (!empty($project['project_image'])): ?>

                                    <img
                                        src="../<?= e($project['project_image']) ?>"
                                        class="project-image"
                                        alt="Project image"
                                    >

                                <?php else: ?>

                                    <div class="project-image d-flex align-items-center justify-content-center">

                                        <span class="muted small">
                                            No image
                                        </span>

                                    </div>

                                <?php endif; ?>

                            </td>

                            <td>

                                <strong>
                                    <?= e($project['project_title']) ?>
                                </strong>

                                <?php if (!empty($project['client_name'])): ?>

                                    <br>

                                    <small class="muted">
                                        <?= e($project['client_name']) ?>
                                    </small>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= e($project['category'] ?: '—') ?>
                            </td>

                            <td>
                                <?= e($project['completion_date'] ?: '—') ?>
                            </td>

                            <!-- FEATURED STATUS -->

                            <td>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($csrfToken) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle"
                                    >

                                    <input
                                        type="hidden"
                                        name="field"
                                        value="is_featured"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$project['id'] ?>"
                                    >

                                    <button
                                        class="btn btn-sm <?= $project['is_featured'] ? 'btn-warning' : 'btn-outline-secondary' ?>"
                                    >

                                        <?= $project['is_featured'] ? 'Featured' : 'Not Featured' ?>

                                    </button>

                                </form>

                            </td>

                            <!-- PUBLICATION STATUS -->

                            <td>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($csrfToken) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle"
                                    >

                                    <input
                                        type="hidden"
                                        name="field"
                                        value="is_published"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$project['id'] ?>"
                                    >

                                    <button
                                        class="btn btn-sm <?= $project['is_published'] ? 'btn-success' : 'btn-secondary' ?>"
                                    >

                                        <?= $project['is_published'] ? 'Published' : 'Unpublished' ?>

                                    </button>

                                </form>

                            </td>

                            <!-- PROJECT ACTIONS -->

                            <td>

                                <div class="d-flex gap-1">

                                    <a
                                        href="projects.php?edit=<?= (int)$project['id'] ?>#project-form"
                                        class="btn btn-sm btn-primary"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Are you sure you want to delete this project?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$project['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-outline-danger"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <div class="text-center muted small mb-4">

        &copy; <?= date('Y') ?> Beryl Digital Technologies.
        All rights reserved.

    </div>

</div>

<!--
|--------------------------------------------------------------------------
| IMAGE PREVIEW JAVASCRIPT
|--------------------------------------------------------------------------
-->

<script>

(function () {

    const input = document.getElementById('project_image_file');

    const previewWrap = document.getElementById('image-preview-wrap');

    const preview = document.getElementById('image-preview');

    const removeCheckbox = document.getElementById('remove_project_image');

    const maxBytes = 2 * 1024 * 1024;

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    let previewUrl = null;

    if (input) {

        input.addEventListener('change', function () {

            const file = this.files && this.files[0];

            if (previewUrl) {

                URL.revokeObjectURL(previewUrl);

                previewUrl = null;
            }

            if (!file) {

                previewWrap.style.display = 'none';

                preview.removeAttribute('src');

                return;
            }

            if (!allowedTypes.includes(file.type)) {

                alert('Please select a JPG, PNG or WEBP image.');

                this.value = '';

                previewWrap.style.display = 'none';

                return;
            }

            if (file.size > maxBytes) {

                alert('The selected image is larger than 2MB. Please choose a smaller image.');

                this.value = '';

                previewWrap.style.display = 'none';

                return;
            }

            previewUrl = URL.createObjectURL(file);

            preview.src = previewUrl;

            previewWrap.style.display = 'block';

            if (removeCheckbox) {
                removeCheckbox.checked = false;
            }

        });

    }

    if (removeCheckbox) {

        removeCheckbox.addEventListener('change', function () {

            if (this.checked && input) {

                input.value = '';

                if (previewUrl) {
                    URL.revokeObjectURL(previewUrl);
                }

                previewUrl = null;

                previewWrap.style.display = 'none';

            }

        });

    }

    const clearButton = document.getElementById('clear-form');

    if (clearButton) {

        clearButton.addEventListener('click', function () {

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }

            previewUrl = null;

            previewWrap.style.display = 'none';

        });

    }

})();

</script>

</body>
</html>
