
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| ADMIN SERVICES MANAGEMENT WITH SECURE IMAGE UPLOADS
| IMPROVED TYPOGRAPHY VERSION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireContentAccess();

function serviceEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function serviceSlug(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value);
    return trim($value, '-');
}

function serviceLog(PDO $pdo, string $action, string $description): void
{
    try {
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs
            (admin_id, action, description, ip_address)
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $_SESSION['admin_id'] ?? null,
            $action,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (PDOException $e) {
        error_log('Service activity log error: ' . $e->getMessage());
    }
}

/*
|--------------------------------------------------------------------------
| IMAGE UPLOAD CONFIGURATION
|--------------------------------------------------------------------------
*/

$uploadDirectory = __DIR__ . '/../assets/uploads/services/';
$uploadWebPath = 'assets/uploads/services/';
$maximumImageSize = 2 * 1024 * 1024;

$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

if (!is_dir($uploadDirectory)) {
    if (!mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        error_log('Unable to create service upload directory.');
    }
}

function deleteServiceImage(?string $imagePath): void
{
    if (!$imagePath) {
        return;
    }

    $prefix = 'assets/uploads/services/';

    if (strpos($imagePath, $prefix) !== 0) {
        return;
    }

    $filename = basename($imagePath);

    if ($filename === '' || $filename !== $imagePath) {
        return;
    }

    $directory = __DIR__ . '/../assets/uploads/services/';
    $fullPath = $directory . $filename;

    if (is_file($fullPath) && !is_link($fullPath)) {
        @unlink($fullPath);
    }
}

function validateServiceImage(
    array $file,
    int $maximumSize,
    array $allowedMimeTypes
): array {

    if (!isset($file['error']) || is_array($file['error'])) {
        return ['error' => 'Invalid image upload.'];
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['error' => null, 'empty' => true];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'The image upload failed. Please try again.'];
    }

    if ($file['size'] <= 0 || $file['size'] > $maximumSize) {
        return ['error' => 'The image must not exceed 2MB.'];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return ['error' => 'Invalid uploaded file.'];
    }

    $imageInfo = @getimagesize($file['tmp_name']);

    if ($imageInfo === false) {
        return ['error' => 'The uploaded file is not a valid image.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedMimeTypes[$mimeType])) {
        return ['error' => 'Only JPG, PNG and WEBP images are allowed.'];
    }

    if (($imageInfo['mime'] ?? '') !== $mimeType) {
        return ['error' => 'The image file type could not be verified.'];
    }

    return [
        'error' => null,
        'empty' => false,
        'extension' => $allowedMimeTypes[$mimeType]
    ];
}

/*
|--------------------------------------------------------------------------
| INITIAL VALUES
|--------------------------------------------------------------------------
*/

$successMessage = '';
$errorMessage = '';

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editId = $editId && $editId > 0 ? $editId : null;

$formData = [
    'service_name' => '',
    'slug' => '',
    'short_description' => '',
    'full_description' => '',
    'icon' => '',
    'image' => '',
    'display_order' => 0,
    'is_active' => 1
];

/*
|--------------------------------------------------------------------------
| HANDLE POST REQUESTS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyAdminCsrf()) {

        $errorMessage = 'Your session has expired. Please refresh the page and try again.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | SAVE SERVICE
        |--------------------------------------------------------------------------
        */

        if ($action === 'save') {

            $serviceId = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT);
            $serviceId = $serviceId && $serviceId > 0 ? $serviceId : null;

            $editId = $serviceId;

            $formData['service_name'] = trim($_POST['service_name'] ?? '');
            $formData['slug'] = trim($_POST['slug'] ?? '');
            $formData['short_description'] = trim($_POST['short_description'] ?? '');
            $formData['full_description'] = trim($_POST['full_description'] ?? '');
            $formData['icon'] = trim($_POST['icon'] ?? '');
            $formData['display_order'] = (int)($_POST['display_order'] ?? 0);
            $formData['is_active'] = isset($_POST['is_active']) ? 1 : 0;

            $removeImage = isset($_POST['remove_image']);

            $existingImage = '';

            if ($serviceId) {

                $existingStmt = $pdo->prepare("
                    SELECT image
                    FROM services
                    WHERE id = ?
                    LIMIT 1
                ");

                $existingStmt->execute([$serviceId]);
                $existingImage = (string)($existingStmt->fetchColumn() ?: '');

                if ($existingImage === '') {
                    $checkStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM services
                        WHERE id = ?
                    ");
                    $checkStmt->execute([$serviceId]);

                    if (!(int)$checkStmt->fetchColumn()) {
                        $errorMessage = 'The service you are editing could not be found.';
                    }
                }
            }

            $formData['image'] = $existingImage;

            if ($formData['service_name'] === '') {
                $errorMessage = 'Please enter the service name.';
            }

            if (
                strlen($formData['service_name']) > 180 ||
                strlen($formData['slug']) > 200 ||
                strlen($formData['short_description']) > 500 ||
                strlen($formData['icon']) > 100
            ) {
                $errorMessage = 'One or more fields exceed the allowed length.';
            }

            $slug = serviceSlug(
                $formData['slug'] !== ''
                    ? $formData['slug']
                    : $formData['service_name']
            );

            $formData['slug'] = $slug;

            if ($slug === '') {
                $errorMessage = 'Please provide a valid service name or slug.';
            }

            /*
            |--------------------------------------------------------------------------
            | CHECK IMAGE
            |--------------------------------------------------------------------------
            */

            $imageValidation = ['error' => null, 'empty' => true];

            if ($errorMessage === '' && isset($_FILES['service_image'])) {

                $imageValidation = validateServiceImage(
                    $_FILES['service_image'],
                    $maximumImageSize,
                    $allowedMimeTypes
                );

                if ($imageValidation['error'] !== null) {
                    $errorMessage = $imageValidation['error'];
                }
            }

            /*
            |--------------------------------------------------------------------------
            | CHECK DUPLICATE SLUG
            |--------------------------------------------------------------------------
            */

            if ($errorMessage === '') {

                $duplicateSql = "
                    SELECT id
                    FROM services
                    WHERE slug = ?
                ";

                $duplicateParams = [$slug];

                if ($serviceId) {
                    $duplicateSql .= " AND id != ?";
                    $duplicateParams[] = $serviceId;
                }

                $duplicateSql .= " LIMIT 1";

                $duplicateStmt = $pdo->prepare($duplicateSql);
                $duplicateStmt->execute($duplicateParams);

                if ($duplicateStmt->fetch()) {
                    $errorMessage = 'This URL slug is already being used by another service.';
                }
            }

            /*
            |--------------------------------------------------------------------------
            | SAVE IMAGE AND DATABASE RECORD
            |--------------------------------------------------------------------------
            */

            $newImagePath = null;
            $finalImagePath = $existingImage;

            if ($removeImage) {
                $finalImagePath = '';
            }

            if ($errorMessage === '') {

                try {

                    if (!$imageValidation['empty']) {

                        if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                            throw new RuntimeException(
                                'The service image upload folder is not writable.'
                            );
                        }

                        $filename = 'service_' .
                            bin2hex(random_bytes(16)) .
                            '.' . $imageValidation['extension'];

                        $destination = $uploadDirectory . $filename;

                        if (!move_uploaded_file(
                            $_FILES['service_image']['tmp_name'],
                            $destination
                        )) {
                            throw new RuntimeException(
                                'Unable to save the uploaded image.'
                            );
                        }

                        $newImagePath = $uploadWebPath . $filename;
                        $finalImagePath = $newImagePath;
                    }

                    if (strlen($finalImagePath) > 255) {
                        throw new RuntimeException('The image path is too long.');
                    }

                    if ($serviceId) {

                        $stmt = $pdo->prepare("
                            UPDATE services
                            SET
                                service_name = ?,
                                slug = ?,
                                short_description = ?,
                                full_description = ?,
                                icon = ?,
                                image = ?,
                                display_order = ?,
                                is_active = ?
                            WHERE id = ?
                        ");

                        $stmt->execute([
                            $formData['service_name'],
                            $slug,
                            $formData['short_description'] ?: null,
                            $formData['full_description'] ?: null,
                            $formData['icon'] ?: null,
                            $finalImagePath ?: null,
                            $formData['display_order'],
                            $formData['is_active'],
                            $serviceId
                        ]);

                        $activityDescription =
                            'Updated service: ' . $formData['service_name'];

                        $successMessage = 'Service updated successfully.';

                    } else {

                        $stmt = $pdo->prepare("
                            INSERT INTO services (
                                service_name,
                                slug,
                                short_description,
                                full_description,
                                icon,
                                image,
                                display_order,
                                is_active
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $formData['service_name'],
                            $slug,
                            $formData['short_description'] ?: null,
                            $formData['full_description'] ?: null,
                            $formData['icon'] ?: null,
                            $finalImagePath ?: null,
                            $formData['display_order'],
                            $formData['is_active']
                        ]);

                        $serviceId = (int)$pdo->lastInsertId();

                        $activityDescription =
                            'Created service: ' . $formData['service_name'];

                        $successMessage = 'New service added successfully.';
                    }

                    if (
                        $existingImage !== '' &&
                        $existingImage !== $finalImagePath
                    ) {
                        deleteServiceImage($existingImage);
                    }

                    serviceLog(
                        $pdo,
                        'Service Management',
                        $activityDescription
                    );

                    header(
                        'Location: services.php?success=' .
                        urlencode($successMessage)
                    );

                    exit;

                } catch (Throwable $e) {

                    if ($newImagePath !== null) {
                        deleteServiceImage($newImagePath);
                    }

                    error_log('Service save error: ' . $e->getMessage());

                    $errorMessage =
                        'Unable to save the service. Please check the details and try again.';
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ACTIVATE OR DEACTIVATE SERVICE
        |--------------------------------------------------------------------------
        */

        if ($action === 'toggle') {

            $serviceId = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT);

            if (!$serviceId || $serviceId < 1) {

                $errorMessage = 'Invalid service selected.';

            } else {

                try {

                    $stmt = $pdo->prepare("
                        UPDATE services
                        SET is_active = IF(is_active = 1, 0, 1)
                        WHERE id = ?
                    ");

                    $stmt->execute([$serviceId]);

                    if ($stmt->rowCount() > 0) {

                        serviceLog(
                            $pdo,
                            'Service Status Changed',
                            'Changed active status of service #' . $serviceId
                        );

                        header(
                            'Location: services.php?success=' .
                            urlencode('Service status updated successfully.')
                        );

                        exit;

                    } else {

                        $errorMessage =
                            'No service was updated. It may not exist.';
                    }

                } catch (PDOException $e) {

                    error_log('Service status update error: ' . $e->getMessage());

                    $errorMessage = 'Unable to change the service status.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| SUCCESS MESSAGE
|--------------------------------------------------------------------------
*/

if (isset($_GET['success'])) {
    $successMessage = trim($_GET['success']);
}

/*
|--------------------------------------------------------------------------
| LOAD SERVICE FOR EDITING
|--------------------------------------------------------------------------
*/

$editingService = null;

if ($editId) {

    try {

        $editStmt = $pdo->prepare("
            SELECT *
            FROM services
            WHERE id = ?
            LIMIT 1
        ");

        $editStmt->execute([$editId]);
        $editingService = $editStmt->fetch(PDO::FETCH_ASSOC);

        if ($editingService && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $formData = array_merge($formData, $editingService);
        }

        if (!$editingService) {
            $errorMessage = 'The selected service could not be found.';
            $editId = null;
        }

    } catch (PDOException $e) {

        error_log('Service edit loading error: ' . $e->getMessage());

        $errorMessage = 'Unable to load the selected service.';
    }
}

/*
|--------------------------------------------------------------------------
| SEARCH SERVICES
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

try {

    if ($search !== '') {

        $listStmt = $pdo->prepare("
            SELECT *
            FROM services
            WHERE service_name LIKE ?
               OR slug LIKE ?
            ORDER BY display_order ASC, id DESC
        ");

        $searchValue = '%' . $search . '%';
        $listStmt->execute([$searchValue, $searchValue]);

    } else {

        $listStmt = $pdo->query("
            SELECT *
            FROM services
            ORDER BY display_order ASC, id DESC
        ");
    }

    $services = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    $totalServices = count($services);

    $activeServices = count(array_filter(
        $services,
        fn($s) => (int)$s['is_active'] === 1
    ));

    $inactiveServices = $totalServices - $activeServices;

} catch (PDOException $e) {

    error_log('Service list error: ' . $e->getMessage());

    $services = [];
    $totalServices = 0;
    $activeServices = 0;
    $inactiveServices = 0;

    $errorMessage = 'Unable to retrieve services.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Services Management | Beryl Digital Technologies</title>

<style>

:root {
    --navy: #101c32;
    --navy-light: #1b2d49;
    --cyan: #20b9e6;
    --light: #f4f7fb;
    --white: #ffffff;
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
    font-size: 15px;
    line-height: 1.6;
}

/* SIDEBAR */

.sidebar {
    width: 245px;
    height: 100vh;
    background: var(--navy);
    color: white;
    position: fixed;
    top: 0;
    left: 0;
    padding: 28px 18px;
    overflow-y: auto;
}

.brand {
    font-size: 23px;
    font-weight: 800;
    letter-spacing: 1px;
    padding: 0 12px;
}

.brand span {
    display: block;
    font-size: 12px;
    color: var(--cyan);
    letter-spacing: 3px;
}

.sidebar-label {
    color: #8292a9;
    font-size: 12px;
    letter-spacing: 2px;
    margin: 35px 12px 12px;
    text-transform: uppercase;
}

.nav-link {
    display: block;
    color: #d5dfeb;
    padding: 13px 12px;
    margin-bottom: 5px;
    border-radius: 6px;
    font-size: 15px;
    text-decoration: none;
}

.nav-link:hover,
.nav-link.active {
    background: var(--navy-light);
    color: var(--cyan);
}

/* MAIN CONTENT */

.main {
    margin-left: 245px;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 28px;
}

.topbar h1 {
    font-size: 29px;
    font-weight: 800;
    line-height: 1.3;
}

.topbar p {
    color: var(--text);
    font-size: 15px;
    margin-top: 7px;
}

.admin-info {
    background: white;
    padding: 12px 17px;
    border: 1px solid var(--border);
    border-radius: 7px;
    font-size: 14px;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 23px;
    border-radius: 9px;
    border: 1px solid var(--border);
    border-left: 4px solid var(--cyan);
}

.stat-card p {
    color: var(--text);
    font-size: 15px;
    margin-bottom: 8px;
}

.stat-card h2 {
    font-size: 30px;
    font-weight: 800;
}

/* PANELS */

.panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 27px;
    margin-bottom: 28px;
}

.panel h2 {
    font-size: 22px;
    font-weight: 800;
    margin-bottom: 22px;
}

/* ALERTS */

.alert {
    padding: 15px 18px;
    border-radius: 6px;
    margin-bottom: 20px;
    font-size: 15px;
}

.success {
    background: #e7f8ee;
    color: #176b3b;
}

.error {
    background: #fff0f0;
    color: #a12626;
}

/* FORMS */

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 19px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 8px;
}

input,
textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 5px;
    font-family: inherit;
    font-size: 15px;
    line-height: 1.5;
    color: var(--navy);
}

input:focus,
textarea:focus {
    outline: none;
    border-color: var(--cyan);
    box-shadow: 0 0 0 3px rgba(32, 185, 230, 0.12);
}

textarea {
    min-height: 125px;
    resize: vertical;
}

.form-help {
    font-size: 13px;
    color: var(--text);
    margin-top: 6px;
}

.checkbox-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 12px 0 22px;
    font-size: 15px;
}

.checkbox-row input {
    width: auto;
    transform: scale(1.1);
}

.checkbox-row label {
    margin: 0;
}

/* BUTTONS */

button,
.button {
    display: inline-block;
    border: none;
    background: var(--cyan);
    color: var(--navy);
    padding: 12px 19px;
    border-radius: 5px;
    font-weight: 700;
    font-size: 15px;
    cursor: pointer;
    text-decoration: none;
    transition: 0.2s ease;
}

button:hover,
.button:hover {
    filter: brightness(0.95);
    transform: translateY(-1px);
}

.button-secondary {
    background: #e8eef5;
    color: var(--navy);
}

.button-warning {
    background: #fff1d7;
    color: #8a5b09;
}

.button-success {
    background: #e3f6e9;
    color: #176b3b;
}

/* SEARCH */

.filters {
    display: flex;
    gap: 12px;
    margin-bottom: 22px;
}

.filters input {
    max-width: 400px;
}

/* TABLE */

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
    padding: 16px 13px;
    text-align: left;
    border-bottom: 1px solid var(--border);
    font-size: 15px;
    vertical-align: middle;
}

th {
    color: var(--text);
    background: #f8fafc;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    font-weight: 800;
}

td strong {
    color: var(--navy);
    font-weight: 700;
}

tbody tr:hover {
    background: #f9fbfd;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 700;
}

.status.active {
    background: #e5f7ed;
    color: #176b3b;
}

.status.inactive {
    background: #edf0f4;
    color: #536176;
}

/* ACTIONS */

.action-links {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.action-links form {
    display: inline;
}

/* EMPTY STATE */

.empty {
    text-align: center;
    padding: 38px;
    color: var(--text);
    font-size: 15px;
}

/* IMAGE PREVIEW */

.image-preview {
    display: none;
    margin-top: 12px;
    max-width: 220px;
    max-height: 150px;
    border-radius: 7px;
    border: 1px solid var(--border);
    object-fit: contain;
    background: #f8fafc;
}

.current-image {
    margin-top: 12px;
}

.current-image img {
    display: block;
    max-width: 220px;
    max-height: 150px;
    object-fit: contain;
    border: 1px solid var(--border);
    border-radius: 7px;
    margin-bottom: 8px;
}

.remove-image {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 10px;
    font-size: 14px;
    color: #a12626;
}

.remove-image input {
    width: auto;
}

.service-thumbnail {
    width: 70px;
    height: 55px;
    object-fit: cover;
    border-radius: 5px;
    border: 1px solid var(--border);
}

/* EXISTING SERVICES - SMALLER TYPOGRAPHY */

#existing-services table th {
    font-size: 12px;
    padding: 13px 11px;
}

#existing-services table td {
    font-size: 13px;
    padding: 13px 11px;
}

#existing-services .form-help {
    font-size: 12px;
}

#existing-services .button,
#existing-services button {
    font-size: 13px;
    padding: 9px 14px;
}

#existing-services .status {
    font-size: 12px;
    padding: 5px 9px;
}

#existing-services .empty {
    font-size: 14px;
}

#existing-services h2 {
    font-size: 21px;
}

/* TABLET RESPONSIVENESS */

@media (max-width: 1000px) {

    .main {
        padding: 23px;
    }

    .stats {
        gap: 12px;
    }

    .panel {
        padding: 22px;
    }
}

@media (max-width: 800px) {

    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
        padding: 20px;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .sidebar-label {
        margin-top: 22px;
    }
}

/* MOBILE RESPONSIVENESS */

@media (max-width: 550px) {

    .stats {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .panel {
        padding: 17px;
    }

    .main {
        padding: 13px;
    }

    .filters {
        flex-direction: column;
    }

    .filters input {
        max-width: 100%;
    }

    .topbar h1 {
        font-size: 25px;
    }

    .panel h2 {
        font-size: 20px;
    }

    th,
    td {
        font-size: 14px;
        padding: 13px 10px;
    }

    #existing-services table th {
        font-size: 11px;
    }

    #existing-services table td {
        font-size: 13px;
    }

    .admin-info {
        width: 100%;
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

    <?php if (isAdministrator()): ?>
        <a href="enquiries.php" class="nav-link">Enquiries</a>
    <?php endif; ?>

    <div class="sidebar-label">Website Management</div>

    <a href="services.php" class="nav-link active">Services</a>
    <a href="projects.php" class="nav-link">Projects</a>
    <a href="articles.php" class="nav-link">Articles</a>
    <a href="training.php" class="nav-link">Training Programmes</a>

    <?php if (isSuperAdmin()): ?>

        <div class="sidebar-label">Super Administration</div>

        <a href="manage_admins.php" class="nav-link">
            Administrator Users
        </a>

        <a href="settings/index.php" class="nav-link">
            Website Settings
        </a>

    <?php endif; ?>

    <div class="sidebar-label">Account</div>

    <a href="logout.php" class="nav-link">Logout</a>

</aside>

<main class="main">

    <div class="topbar">

        <div>
            <h1>Services Management</h1>
            <p>Add and manage the services displayed on your public website.</p>
        </div>

        <div class="admin-info">
            Logged in as:
            <strong>
                <?= serviceEscape($_SESSION['admin_name'] ?? 'Administrator') ?>
            </strong>
            |
            <?= serviceEscape(currentAdminRole()) ?>
        </div>

    </div>

    <?php if ($successMessage): ?>
        <div class="alert success">
            <?= serviceEscape($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert error">
            <?= serviceEscape($errorMessage) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <p>Total Services</p>
            <h2><?= $totalServices ?></h2>
        </div>

        <div class="stat-card">
            <p>Active Services</p>
            <h2><?= $activeServices ?></h2>
        </div>

        <div class="stat-card">
            <p>Inactive Services</p>
            <h2><?= $inactiveServices ?></h2>
        </div>

    </section>

    <section class="panel" id="service-form">

        <h2><?= $editId ? 'Edit Service' : 'Add New Service' ?></h2>

        <form
            method="POST"
            action="services.php<?= $editId ? '?edit=' . (int)$editId : '' ?>"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= serviceEscape(adminCsrfToken()) ?>"
            >

            <input type="hidden" name="action" value="save">

            <input
                type="hidden"
                name="service_id"
                value="<?= $editId ? (int)$editId : '' ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label for="service_name">Service Name *</label>

                    <input
                        type="text"
                        id="service_name"
                        name="service_name"
                        maxlength="180"
                        value="<?= serviceEscape($formData['service_name']) ?>"
                        placeholder="e.g. Website Design and Development"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="slug">URL Slug</label>

                    <input
                        type="text"
                        id="slug"
                        name="slug"
                        maxlength="200"
                        value="<?= serviceEscape($formData['slug']) ?>"
                        placeholder="website-design-and-development"
                    >

                    <div class="form-help">
                        Leave blank to generate automatically.
                    </div>

                </div>

                <div class="form-group full">

                    <label for="short_description">Short Description</label>

                    <textarea
                        id="short_description"
                        name="short_description"
                        maxlength="500"
                        placeholder="A brief description displayed on service cards..."
                    ><?= serviceEscape($formData['short_description']) ?></textarea>

                </div>

                <div class="form-group full">

                    <label for="full_description">Full Description</label>

                    <textarea
                        id="full_description"
                        name="full_description"
                        placeholder="Provide more details about this service..."
                    ><?= serviceEscape($formData['full_description']) ?></textarea>

                </div>

                <div class="form-group">

                    <label for="icon">Icon Name</label>

                    <input
                        type="text"
                        id="icon"
                        name="icon"
                        maxlength="100"
                        value="<?= serviceEscape($formData['icon']) ?>"
                        placeholder="e.g. fa-solid fa-code"
                    >

                </div>

                <div class="form-group">

                    <label for="service_image">Upload Service Image</label>

                    <input
                        type="file"
                        id="service_image"
                        name="service_image"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <div class="form-help">
                        Accepted formats: JPG, JPEG, PNG and WEBP.
                        Maximum size: 2MB.
                    </div>

                    <img
                        id="imagePreview"
                        class="image-preview"
                        alt="Selected image preview"
                    >

                    <?php if (!empty($formData['image'])): ?>

                        <div class="current-image">

                            <strong>Current Image</strong>

                            <img
                                src="../<?= serviceEscape($formData['image']) ?>"
                                alt="Current service image"
                            >

                            <div class="form-help">
                                Upload a new image to replace this one.
                            </div>

                            <label class="remove-image">

                                <input
                                    type="checkbox"
                                    name="remove_image"
                                    value="1"
                                >

                                Remove current image

                            </label>

                        </div>

                    <?php endif; ?>

                </div>

                <div class="form-group">

                    <label for="display_order">Display Order</label>

                    <input
                        type="number"
                        id="display_order"
                        name="display_order"
                        value="<?= (int)$formData['display_order'] ?>"
                    >

                </div>

            </div>

            <div class="checkbox-row">

                <input
                    type="checkbox"
                    id="is_active"
                    name="is_active"
                    value="1"
                    <?= (int)$formData['is_active'] === 1 ? 'checked' : '' ?>
                >

                <label for="is_active">
                    Active — display this service on the public website
                </label>

            </div>

            <button type="submit">
                <?= $editId ? 'Update Service' : 'Save Service' ?>
            </button>

            <?php if ($editId): ?>

                <a href="services.php" class="button button-secondary">
                    Cancel Editing
                </a>

            <?php endif; ?>

        </form>

    </section>

    <section class="panel" id="existing-services">

        <h2>Existing Services</h2>

        <form method="GET" class="filters">

            <input
                type="text"
                name="search"
                placeholder="Search services..."
                value="<?= serviceEscape($search) ?>"
            >

            <button type="submit">Search</button>

            <a href="services.php" class="button button-secondary">
                Reset
            </a>

        </form>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Image</th>
                        <th>Service</th>
                        <th>Slug</th>
                        <th>Display Order</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($services)): ?>

                        <tr>
                            <td colspan="7" class="empty">
                                No services have been added yet.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($services as $service): ?>

                            <tr>

                                <td>
                                    #<?= (int)$service['id'] ?>
                                </td>

                                <td>

                                    <?php if (!empty($service['image'])): ?>

                                        <img
                                            src="../<?= serviceEscape($service['image']) ?>"
                                            class="service-thumbnail"
                                            alt="Service image"
                                        >

                                    <?php else: ?>

                                        <span class="form-help">No image</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <strong>
                                        <?= serviceEscape($service['service_name']) ?>
                                    </strong>

                                    <br>

                                    <span class="form-help">
                                        <?= serviceEscape($service['short_description']) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= serviceEscape($service['slug']) ?>
                                </td>

                                <td>
                                    <?= (int)$service['display_order'] ?>
                                </td>

                                <td>

                                    <?php if ((int)$service['is_active'] === 1): ?>

                                        <span class="status active">Active</span>

                                    <?php else: ?>

                                        <span class="status inactive">Inactive</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="action-links">

                                        <a
                                            href="services.php?edit=<?= (int)$service['id'] ?>#service-form"
                                            class="button"
                                        >
                                            Edit
                                        </a>

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= serviceEscape(adminCsrfToken()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="toggle"
                                            >

                                            <input
                                                type="hidden"
                                                name="service_id"
                                                value="<?= (int)$service['id'] ?>"
                                            >

                                            <?php if ((int)$service['is_active'] === 1): ?>

                                                <button
                                                    type="submit"
                                                    class="button-warning"
                                                >
                                                    Deactivate
                                                </button>

                                            <?php else: ?>

                                                <button
                                                    type="submit"
                                                    class="button-success"
                                                >
                                                    Activate
                                                </button>

                                            <?php endif; ?>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<script>

const imageInput = document.getElementById('service_image');
const imagePreview = document.getElementById('imagePreview');

if (imageInput && imagePreview) {

    imageInput.addEventListener('change', function () {

        const file = this.files && this.files[0];

        if (!file) {

            imagePreview.style.display = 'none';
            imagePreview.removeAttribute('src');

            return;
        }

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!allowedTypes.includes(file.type)) {

            alert('Please select a JPG, PNG or WEBP image.');

            this.value = '';
            imagePreview.style.display = 'none';

            return;
        }

        if (file.size > 2 * 1024 * 1024) {

            alert('The image must not exceed 2MB.');

            this.value = '';
            imagePreview.style.display = 'none';

            return;
        }

        imagePreview.src = URL.createObjectURL(file);
        imagePreview.style.display = 'block';

    });

}

</script>

</body>
</html>
