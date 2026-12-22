
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| TRAINING PROGRAMMES MANAGEMENT
|--------------------------------------------------------------------------
|
| Access:
| - Super Administrator
| - Administrator
| - Editor
|
*/

requireContentAccess();

$adminRole = currentAdminRole();
$adminName = $_SESSION['admin_name']
    ?? $_SESSION['admin_full_name']
    ?? 'Administrator';

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function createSlug(string $value): string
{
    return trim(
        (string)preg_replace(
            '/[^a-z0-9]+/',
            '-',
            strtolower(trim($value))
        ),
        '-'
    );
}

function uniqueTrainingSlug(
    PDO $pdo,
    string $slug,
    int $excludeId = 0
): string {
    $base = $slug !== '' ? $slug : 'training-programme';
    $candidate = $base;
    $counter = 1;

    while (true) {
        $sql = 'SELECT id FROM training_programmes WHERE slug = ?';
        $params = [$candidate];

        if ($excludeId > 0) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if (!$stmt->fetch()) {
            return $candidate;
        }

        $candidate = $base . '-' . $counter++;
    }
}

function logTrainingActivity(
    PDO $pdo,
    string $action,
    string $description
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO activity_logs
        (admin_id, action, description, ip_address, created_at)
        VALUES (?, ?, ?, ?, NOW())'
    );

    $stmt->execute([
        $_SESSION['admin_id'] ?? null,
        $action,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function trainingImagePathIsManaged(string $path): bool
{
    return str_starts_with($path, 'assets/uploads/training/');
}

function deleteTrainingImage(
    string $path,
    string $directory
): void {
    if (!trainingImagePathIsManaged($path)) {
        return;
    }

    $name = basename($path);

    if ($name === '' || $name === '.' || $name === '..') {
        return;
    }

    $full = $directory . DIRECTORY_SEPARATOR . $name;

    if (is_file($full)) {
        @unlink($full);
    }
}

/*
|--------------------------------------------------------------------------
| CSRF AND NOTIFICATIONS
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['training_csrf'])) {
    $_SESSION['training_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['training_csrf'];

$success = $_SESSION['training_success'] ?? '';
unset($_SESSION['training_success']);

$error = $_SESSION['training_error'] ?? '';
unset($_SESSION['training_error']);

$allowedModes = ['Physical', 'Online', 'Hybrid'];

$allowedStatuses = [
    'Upcoming',
    'Ongoing',
    'Completed',
    'Inactive'
];

$uploadDirectory = __DIR__ . '/../assets/uploads/training';
$uploadWebDirectory = 'assets/uploads/training';

/*
|--------------------------------------------------------------------------
| PROCESS FORM SUBMISSIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($csrfToken, (string)$_POST['csrf_token'])
    ) {
        $error = 'Security validation failed. Please refresh the page and try again.';

    } else {

        $action = $_POST['action'] ?? 'save';

        try {

            /*
            |--------------------------------------------------------------------------
            | DELETE TRAINING PROGRAMME
            |--------------------------------------------------------------------------
            */

            if ($action === 'delete') {

                $id = (int)($_POST['id'] ?? 0);

                if ($id <= 0) {
                    throw new RuntimeException('Invalid training programme.');
                }

                $stmt = $pdo->prepare(
                    'SELECT programme_name, image
                     FROM training_programmes
                     WHERE id = ?'
                );

                $stmt->execute([$id]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existing) {
                    throw new RuntimeException(
                        'Training programme not found.'
                    );
                }

                $delete = $pdo->prepare(
                    'DELETE FROM training_programmes WHERE id = ?'
                );

                $delete->execute([$id]);

                logTrainingActivity(
                    $pdo,
                    'Training Programme Deleted',
                    'Deleted training programme: '
                    . $existing['programme_name'] . '.'
                );

                deleteTrainingImage(
                    (string)($existing['image'] ?? ''),
                    $uploadDirectory
                );

                $_SESSION['training_success'] =
                    'Training programme deleted successfully.';

                header('Location: training.php');
                exit;
            }

            /*
            |--------------------------------------------------------------------------
            | SAVE OR UPDATE TRAINING PROGRAMME
            |--------------------------------------------------------------------------
            */

            if ($action !== 'save') {
                throw new RuntimeException('Invalid request.');
            }

            $id = (int)($_POST['id'] ?? 0);

            $name = trim($_POST['programme_name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $targetAudience = trim($_POST['target_audience'] ?? '');
            $duration = trim($_POST['duration'] ?? '');

            $deliveryMode = trim(
                $_POST['delivery_mode'] ?? 'Physical'
            );

            $feeInput = trim($_POST['programme_fee'] ?? '0');

            $startDate = trim($_POST['start_date'] ?? '');
            $endDate = trim($_POST['end_date'] ?? '');

            $status = trim($_POST['status'] ?? 'Upcoming');

            $removeImage = isset($_POST['remove_image']);

            /*
            |--------------------------------------------------------------------------
            | VALIDATION
            |--------------------------------------------------------------------------
            */

            if ($name === '') {
                throw new RuntimeException(
                    'Please enter the programme name.'
                );
            }

            if (mb_strlen($name) > 200) {
                throw new RuntimeException(
                    'Programme name must not exceed 200 characters.'
                );
            }

            if (!in_array($deliveryMode, $allowedModes, true)) {
                throw new RuntimeException(
                    'Please select a valid delivery mode.'
                );
            }

            if (!in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException(
                    'Please select a valid programme status.'
                );
            }

            if (!is_numeric($feeInput) || (float)$feeInput < 0) {
                throw new RuntimeException(
                    'Please enter a valid programme fee.'
                );
            }

            if (
                $startDate !== '' &&
                !DateTime::createFromFormat('!Y-m-d', $startDate)
            ) {
                throw new RuntimeException(
                    'Please enter a valid start date.'
                );
            }

            if (
                $endDate !== '' &&
                !DateTime::createFromFormat('!Y-m-d', $endDate)
            ) {
                throw new RuntimeException(
                    'Please enter a valid end date.'
                );
            }

            if (
                $startDate !== '' &&
                $endDate !== '' &&
                $endDate < $startDate
            ) {
                throw new RuntimeException(
                    'The end date cannot be earlier than the start date.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | LOAD EXISTING PROGRAMME
            |--------------------------------------------------------------------------
            */

            $find = $pdo->prepare(
                'SELECT id, image
                 FROM training_programmes
                 WHERE id = ?'
            );

            if ($id > 0) {

                $find->execute([$id]);
                $existing = $find->fetch(PDO::FETCH_ASSOC);

                if (!$existing) {
                    throw new RuntimeException(
                        'The programme you are editing could not be found.'
                    );
                }

            } else {
                $existing = null;
            }

            $oldImage = (string)($existing['image'] ?? '');

            $image = $removeImage ? '' : $oldImage;

            $newImageFullPath = null;

            /*
            |--------------------------------------------------------------------------
            | IMAGE UPLOAD
            |--------------------------------------------------------------------------
            */

            if (!empty($_FILES['programme_image']['name'])) {

                if (
                    !isset($_FILES['programme_image']) ||
                    $_FILES['programme_image']['error'] !== UPLOAD_ERR_OK
                ) {
                    throw new RuntimeException(
                        'The image upload failed. Please try again.'
                    );
                }

                if ($_FILES['programme_image']['size'] > 2 * 1024 * 1024) {
                    throw new RuntimeException(
                        'The image must not exceed 2MB.'
                    );
                }

                if (
                    !is_uploaded_file(
                        $_FILES['programme_image']['tmp_name']
                    )
                ) {
                    throw new RuntimeException(
                        'Invalid image upload.'
                    );
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                $mime = $finfo->file(
                    $_FILES['programme_image']['tmp_name']
                );

                $allowedMimes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (
                    !isset($allowedMimes[$mime]) ||
                    @getimagesize(
                        $_FILES['programme_image']['tmp_name']
                    ) === false
                ) {
                    throw new RuntimeException(
                        'Only valid JPG, PNG and WEBP images are allowed.'
                    );
                }

                if (
                    !is_dir($uploadDirectory) &&
                    !mkdir($uploadDirectory, 0755, true) &&
                    !is_dir($uploadDirectory)
                ) {
                    throw new RuntimeException(
                        'Unable to create the training image upload folder.'
                    );
                }

                if (!is_writable($uploadDirectory)) {
                    throw new RuntimeException(
                        'The training image upload folder is not writable.'
                    );
                }

                $filename = bin2hex(random_bytes(16))
                    . '.'
                    . $allowedMimes[$mime];

                $newImageFullPath = $uploadDirectory
                    . DIRECTORY_SEPARATOR
                    . $filename;

                if (
                    !move_uploaded_file(
                        $_FILES['programme_image']['tmp_name'],
                        $newImageFullPath
                    )
                ) {
                    throw new RuntimeException(
                        'Unable to save the uploaded image.'
                    );
                }

                $image = $uploadWebDirectory . '/' . $filename;
            }

            /*
            |--------------------------------------------------------------------------
            | SAVE TO DATABASE
            |--------------------------------------------------------------------------
            */

            try {

                $slug = uniqueTrainingSlug(
                    $pdo,
                    createSlug($name),
                    $id
                );

                $fee = (float)$feeInput;

                if ($id > 0) {

                    $stmt = $pdo->prepare(
                        'UPDATE training_programmes
                         SET programme_name = ?,
                             slug = ?,
                             description = ?,
                             target_audience = ?,
                             duration = ?,
                             delivery_mode = ?,
                             programme_fee = ?,
                             start_date = ?,
                             end_date = ?,
                             image = ?,
                             status = ?
                         WHERE id = ?'
                    );

                    $stmt->execute([
                        $name,
                        $slug,
                        $description ?: null,
                        $targetAudience ?: null,
                        $duration ?: null,
                        $deliveryMode,
                        $fee,
                        $startDate ?: null,
                        $endDate ?: null,
                        $image ?: null,
                        $status,
                        $id
                    ]);

                    logTrainingActivity(
                        $pdo,
                        'Training Programme Updated',
                        'Updated training programme: ' . $name . '.'
                    );

                    $_SESSION['training_success'] =
                        'Training programme updated successfully.';

                } else {

                    $stmt = $pdo->prepare(
                        'INSERT INTO training_programmes
                        (
                            programme_name,
                            slug,
                            description,
                            target_audience,
                            duration,
                            delivery_mode,
                            programme_fee,
                            start_date,
                            end_date,
                            image,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );

                    $stmt->execute([
                        $name,
                        $slug,
                        $description ?: null,
                        $targetAudience ?: null,
                        $duration ?: null,
                        $deliveryMode,
                        $fee,
                        $startDate ?: null,
                        $endDate ?: null,
                        $image ?: null,
                        $status
                    ]);

                    logTrainingActivity(
                        $pdo,
                        'Training Programme Added',
                        'Added training programme: ' . $name . '.'
                    );

                    $_SESSION['training_success'] =
                        'Training programme added successfully.';
                }

            } catch (Throwable $saveError) {

                if (
                    $newImageFullPath &&
                    is_file($newImageFullPath)
                ) {
                    @unlink($newImageFullPath);
                }

                throw $saveError;
            }

            /*
            |--------------------------------------------------------------------------
            | REMOVE OLD IMAGE IF REPLACED
            |--------------------------------------------------------------------------
            */

            if (
                ($newImageFullPath || $removeImage) &&
                $oldImage !== '' &&
                $oldImage !== $image
            ) {
                deleteTrainingImage(
                    $oldImage,
                    $uploadDirectory
                );
            }

            header('Location: training.php');
            exit;

        } catch (Throwable $ex) {

            error_log(
                'Training management error: ' . $ex->getMessage()
            );

            $error = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Unable to complete the request. Please check the information and try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| LOAD PROGRAMME FOR EDITING
|--------------------------------------------------------------------------
*/

$editProgramme = null;

if (isset($_GET['edit'])) {

    $editId = filter_input(
        INPUT_GET,
        'edit',
        FILTER_VALIDATE_INT
    );

    if ($editId) {

        $stmt = $pdo->prepare(
            'SELECT * FROM training_programmes WHERE id = ?'
        );

        $stmt->execute([$editId]);

        $editProgramme = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$editProgramme) {
            $error = 'The selected training programme could not be found.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| SEARCH AND LOAD PROGRAMMES
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

$sql = 'SELECT * FROM training_programmes';
$params = [];

if ($search !== '') {

    $sql .= '
        WHERE programme_name LIKE ?
        OR target_audience LIKE ?
        OR delivery_mode LIKE ?
    ';

    $term = '%' . $search . '%';

    $params = [
        $term,
        $term,
        $term
    ];
}

$sql .= ' ORDER BY created_at DESC, id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| PROGRAMME STATISTICS
|--------------------------------------------------------------------------
*/

$statistics = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'Upcoming') AS upcoming,
        SUM(status = 'Ongoing') AS ongoing,
        SUM(status = 'Completed') AS completed,
        SUM(status = 'Inactive') AS inactive
     FROM training_programmes"
)->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| FORM DEFAULTS
|--------------------------------------------------------------------------
*/

$form = $editProgramme ?: [
    'id' => '',
    'programme_name' => '',
    'description' => '',
    'target_audience' => '',
    'duration' => '',
    'delivery_mode' => 'Physical',
    'programme_fee' => '0',
    'start_date' => '',
    'end_date' => '',
    'image' => '',
    'status' => 'Upcoming'
];

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Training Programmes | Beryl Digital Technologies</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<style>

body {
    background: #f3f6fb;
    font-family: Arial, sans-serif;
    color: #17243a;
}

.topbar {
    background: #071b35;
    color: #fff;
    padding: 20px 25px;
}

.topbar h3 {
    margin: 0;
    font-weight: 700;
}

.page-container {
    max-width: 1400px;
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

.stat-card {
    height: 100%;
}

.stat-card h3 {
    color: #087fbd;
    font-weight: 700;
}

.btn-primary {
    background: #087fbd;
    border-color: #087fbd;
}

.btn-primary:hover {
    background: #056494;
}

.form-label {
    font-weight: 600;
}

.table thead th {
    background: #071b35;
    color: #fff;
    white-space: nowrap;
}

.table td {
    vertical-align: middle;
}

.programme-description {
    max-width: 280px;
    white-space: normal;
}

.badge-status {
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.image-preview {
    max-width: 240px;
    max-height: 150px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #dbe3ed;
}

.programme-thumb {
    width: 65px;
    height: 48px;
    object-fit: cover;
    border-radius: 6px;
    background: #edf3f8;
}

.role-label {
    display: inline-block;
    background: rgba(255,255,255,.13);
    color: #fff;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    margin-top: 5px;
}

footer {
    text-align: center;
    padding: 25px;
    color: #68778b;
}

@media (max-width: 768px) {

    .page-container {
        padding: 0 12px;
        margin: 20px auto;
    }

    .panel {
        padding: 16px;
    }

    .topbar {
        padding: 16px;
    }

}

</style>

</head>

<body>

<div class="topbar">

    <div class="container-fluid d-flex justify-content-between align-items-center flex-wrap gap-3">

        <div>

            <h3>Beryl Digital Technologies</h3>

            <small>Training Programmes Management</small>

            <div>
                <span class="role-label">
                    Signed in: <?= e($adminName) ?>
                    | <?= e($adminRole) ?>
                </span>
            </div>

        </div>

        <div>

            <a href="dashboard.php" class="btn btn-outline-light btn-sm">
                Dashboard
            </a>

            <a href="logout.php" class="btn btn-danger btn-sm">
                Logout
            </a>

        </div>

    </div>

</div>

<div class="page-container">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h2 class="fw-bold mb-1">
                Training Programmes
            </h2>

            <p class="text-muted mb-0">
                Create and manage the training programmes offered by Beryl Digital Technologies.
            </p>

        </div>

        <a
            href="../index.php#training"
            target="_blank"
            class="btn btn-outline-primary"
        >
            View Public Website
        </a>

    </div>

    <?php if ($success): ?>

        <div class="alert alert-success">
            <?= e($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- PROGRAMME STATISTICS -->

    <div class="row g-3 mb-4">

        <?php
        foreach (
            [
                ['Total Programmes', 'total'],
                ['Upcoming', 'upcoming'],
                ['Ongoing', 'ongoing'],
                ['Completed', 'completed'],
                ['Inactive', 'inactive']
            ] as [$label, $key]
        ):
        ?>

            <div class="col-md">

                <div class="stat-card">

                    <small class="text-muted">
                        <?= e($label) ?>
                    </small>

                    <h3>
                        <?= (int)($statistics[$key] ?? 0) ?>
                    </h3>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <!-- ADD OR EDIT PROGRAMME -->

    <div class="panel" id="programme-form">

        <h4 class="fw-bold mb-4">

            <?= $editProgramme
                ? 'Edit Training Programme'
                : 'Add New Training Programme'
            ?>

        </h4>

        <form
            method="POST"
            enctype="multipart/form-data"
            action="training.php<?= $editProgramme
                ? '?edit=' . (int)$editProgramme['id']
                : ''
            ?>"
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
                        Programme Name *
                    </label>

                    <input
                        type="text"
                        name="programme_name"
                        class="form-control"
                        value="<?= e($form['programme_name']) ?>"
                        required
                        maxlength="200"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Target Audience
                    </label>

                    <input
                        type="text"
                        name="target_audience"
                        class="form-control"
                        value="<?= e($form['target_audience']) ?>"
                        placeholder="e.g. Students, professionals, businesses"
                    >

                </div>

                <div class="col-12">

                    <label class="form-label">
                        Programme Description
                    </label>

                    <textarea
                        name="description"
                        class="form-control"
                        rows="4"
                        placeholder="Describe the programme, its objectives and expected outcomes."
                    ><?= e($form['description']) ?></textarea>

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Duration
                    </label>

                    <input
                        type="text"
                        name="duration"
                        class="form-control"
                        value="<?= e($form['duration']) ?>"
                        placeholder="e.g. 5 days, 3 months"
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Delivery Mode *
                    </label>

                    <select
                        name="delivery_mode"
                        class="form-select"
                        required
                    >

                        <?php foreach ($allowedModes as $mode): ?>

                            <option
                                value="<?= e($mode) ?>"
                                <?= $form['delivery_mode'] === $mode
                                    ? 'selected'
                                    : ''
                                ?>
                            >
                                <?= e($mode) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Programme Fee (KSh)
                    </label>

                    <input
                        type="number"
                        name="programme_fee"
                        class="form-control"
                        min="0"
                        step="0.01"
                        value="<?= e($form['programme_fee']) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Start Date
                    </label>

                    <input
                        type="date"
                        name="start_date"
                        class="form-control"
                        value="<?= e($form['start_date']) ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        End Date
                    </label>

                    <input
                        type="date"
                        name="end_date"
                        class="form-control"
                        value="<?= e($form['end_date']) ?>"
                    >

                </div>

                <div class="col-md-8">

                    <label class="form-label">
                        Programme Image
                    </label>

                    <input
                        type="file"
                        name="programme_image"
                        id="programme_image"
                        class="form-control"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <small class="text-muted">
                        Accepted formats: JPG, PNG and WEBP.
                        Maximum size: 2MB.
                    </small>

                    <?php if (!empty($form['image'])): ?>

                        <div class="mt-3">

                            <div class="small fw-semibold mb-2">
                                Current image
                            </div>

                            <img
                                src="../<?= e($form['image']) ?>"
                                class="image-preview d-block"
                                alt="Current programme image"
                            >

                            <div class="form-check mt-2">

                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="remove_image"
                                    id="remove_image"
                                >

                                <label
                                    class="form-check-label"
                                    for="remove_image"
                                >
                                    Remove current image
                                </label>

                            </div>

                        </div>

                    <?php endif; ?>

                    <div
                        class="mt-3"
                        id="preview-container"
                        style="display:none"
                    >

                        <div class="small fw-semibold mb-2">
                            New image preview
                        </div>

                        <img
                            id="image-preview"
                            class="image-preview"
                            src=""
                            alt="Selected image preview"
                        >

                    </div>

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Programme Status *
                    </label>

                    <select
                        name="status"
                        class="form-select"
                        required
                    >

                        <?php foreach ($allowedStatuses as $status): ?>

                            <option
                                value="<?= e($status) ?>"
                                <?= $form['status'] === $status
                                    ? 'selected'
                                    : ''
                                ?>
                            >
                                <?= e($status) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-12 mt-4">

                    <button
                        type="submit"
                        class="btn btn-primary px-4"
                    >
                        <?= $editProgramme
                            ? 'Update Programme'
                            : 'Save Programme'
                        ?>
                    </button>

                    <?php if ($editProgramme): ?>

                        <a
                            href="training.php"
                            class="btn btn-secondary ms-2"
                        >
                            Cancel Editing
                        </a>

                    <?php else: ?>

                        <button
                            type="reset"
                            class="btn btn-outline-secondary ms-2"
                        >
                            Clear Form
                        </button>

                    <?php endif; ?>

                </div>

            </div>

        </form>

    </div>

    <!-- ALL TRAINING PROGRAMMES -->

    <div class="panel">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <h4 class="fw-bold mb-0">
                All Training Programmes
            </h4>

            <form method="GET" class="d-flex gap-2">

                <input
                    type="text"
                    name="search"
                    class="form-control"
                    placeholder="Search programmes..."
                    value="<?= e($search) ?>"
                >

                <button class="btn btn-primary">
                    Search
                </button>

                <a
                    href="training.php"
                    class="btn btn-outline-secondary"
                >
                    Reset
                </a>

            </form>

        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>

                    <tr>
                        <th>#</th>
                        <th>Image</th>
                        <th>Programme</th>
                        <th>Duration</th>
                        <th>Delivery</th>
                        <th>Fee (KSh)</th>
                        <th>Dates</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (!$programmes): ?>

                        <tr>

                            <td
                                colspan="9"
                                class="text-center text-muted py-4"
                            >
                                No training programmes found.
                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($programmes as $index => $programme): ?>

                            <tr>

                                <td>
                                    <?= $index + 1 ?>
                                </td>

                                <td>

                                    <?php if (!empty($programme['image'])): ?>

                                        <img
                                            src="../<?= e($programme['image']) ?>"
                                            class="programme-thumb"
                                            alt="Programme image"
                                        >

                                    <?php else: ?>

                                        <span class="text-muted small">
                                            No image
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <strong>
                                        <?= e($programme['programme_name']) ?>
                                    </strong>

                                    <div class="small text-muted programme-description">

                                        <?= e(
                                            $programme['target_audience']
                                            ?: 'No target audience specified'
                                        ) ?>

                                    </div>

                                </td>

                                <td>
                                    <?= e($programme['duration'] ?: 'Not specified') ?>
                                </td>

                                <td>
                                    <?= e($programme['delivery_mode']) ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (float)$programme['programme_fee'],
                                        2
                                    ) ?>
                                </td>

                                <td class="small">

                                    <?= e($programme['start_date'] ?: 'TBC') ?>

                                    <br>

                                    to <?= e($programme['end_date'] ?: 'TBC') ?>

                                </td>

                                <td>

                                    <?php

                                    $statusClass = [
                                        'Upcoming' => 'bg-primary',
                                        'Ongoing' => 'bg-success',
                                        'Completed' => 'bg-secondary',
                                        'Inactive' => 'bg-danger'
                                    ][$programme['status']] ?? 'bg-dark';

                                    ?>

                                    <span class="badge <?= e($statusClass) ?> badge-status">
                                        <?= e($programme['status']) ?>
                                    </span>

                                </td>

                                <td>

                                    <div class="d-flex gap-1">

                                        <a
                                            href="training.php?edit=<?= (int)$programme['id'] ?>#programme-form"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            Edit
                                        </a>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Are you sure you want to delete this programme? This action cannot be undone.');"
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
                                                value="<?= (int)$programme['id'] ?>"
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

</div>

<footer>
    &copy; <?= date('Y') ?> Beryl Digital Technologies. All Rights Reserved.
</footer>

<script>

const imageInput = document.getElementById('programme_image');

if (imageInput) {

    imageInput.addEventListener('change', function () {

        const file = this.files && this.files[0];

        const container = document.getElementById('preview-container');
        const preview = document.getElementById('image-preview');

        if (!file) {

            container.style.display = 'none';
            preview.removeAttribute('src');

            return;
        }

        const allowed = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!allowed.includes(file.type)) {

            alert('Please select a JPG, PNG or WEBP image.');

            this.value = '';
            container.style.display = 'none';

            return;
        }

        if (file.size > 2 * 1024 * 1024) {

            alert('The image must not exceed 2MB.');

            this.value = '';
            container.style.display = 'none';

            return;
        }

        preview.src = URL.createObjectURL(file);
        container.style.display = 'block';

    });

}

</script>

</body>
</html>
