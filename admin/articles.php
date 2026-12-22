
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| ADMIN ARTICLES AND NEWS MANAGEMENT
|--------------------------------------------------------------------------
| Features:
| - Create, edit and delete articles
| - Draft, Published and Archived statuses
| - Featured image uploads
| - Inline image uploads in the Quill editor
| - Paste and drag-and-drop image uploads
| - Secure image validation
| - CSRF protection
| - Search and status filtering
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

/*
 * Articles are part of content management.
 * All three roles can access this page:
 * Super Administrator, Administrator and Editor.
 */
requireContentAccess();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* --------------------------------------------------------------------------
   DATABASE CONNECTION
-------------------------------------------------------------------------- */

if (!isset($pdo) || !($pdo instanceof PDO)) {
    die('Database connection error. Please check config/database.php.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

/* --------------------------------------------------------------------------
   CONFIGURATION
-------------------------------------------------------------------------- */

$uploadDirectory = __DIR__ . '/../assets/uploads/articles/';
$maximumFileSize = 2 * 1024 * 1024;

$allowedMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

if (!is_dir($uploadDirectory)) {
    if (!mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        die('Unable to create the article image upload directory.');
    }
}

/*
 * Derive the website root from the current admin page.
 */
$adminScriptPath = str_replace(
    '\\',
    '/',
    $_SERVER['SCRIPT_NAME'] ?? '/admin/articles.php'
);

$websiteBasePath = rtrim(dirname(dirname($adminScriptPath)), '/');

if ($websiteBasePath === '.' || $websiteBasePath === '/') {
    $websiteBasePath = '';
}

/* --------------------------------------------------------------------------
   HELPER FUNCTIONS
-------------------------------------------------------------------------- */

function articleEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function articleCreateSlug(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value);
    $value = trim($value, '-');

    return $value !== '' ? $value : 'article-' . time();
}

function articleUniqueSlug(
    PDO $pdo,
    string $title,
    int $excludeId = 0
): string {
    $baseSlug = articleCreateSlug($title);
    $slug = $baseSlug;
    $counter = 1;

    while (true) {
        $sql = "SELECT id FROM articles WHERE slug = :slug";

        if ($excludeId > 0) {
            $sql .= " AND id != :exclude_id";
        }

        $sql .= " LIMIT 1";

        $stmt = $pdo->prepare($sql);

        $params = [
            ':slug' => $slug
        ];

        if ($excludeId > 0) {
            $params[':exclude_id'] = $excludeId;
        }

        $stmt->execute($params);

        if (!$stmt->fetch()) {
            return $slug;
        }

        $counter++;
        $slug = $baseSlug . '-' . $counter;
    }
}

function articleJsonResponse(
    array $data,
    int $statusCode = 200
): void {
    http_response_code($statusCode);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($data);
    exit;
}

function articleValidateImage(
    array $file,
    array $allowedMimeTypes,
    int $maximumFileSize
): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('Invalid image upload.');
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please try again.');
    }

    if (
        !isset($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        throw new RuntimeException('Invalid uploaded file.');
    }

    if (
        (int)$file['size'] <= 0 ||
        (int)$file['size'] > $maximumFileSize
    ) {
        throw new RuntimeException('The image must not exceed 2 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedMimeTypes[$mimeType])) {
        throw new RuntimeException(
            'Only JPG, PNG and WEBP images are allowed.'
        );
    }

    $imageInformation = getimagesize($file['tmp_name']);

    if ($imageInformation === false) {
        throw new RuntimeException(
            'The uploaded file is not a valid image.'
        );
    }

    return [
        'extension' => $allowedMimeTypes[$mimeType],
        'mime' => $mimeType
    ];
}

function articleDeleteImageFile(
    ?string $relativePath,
    string $uploadDirectory
): void {
    if (!$relativePath) {
        return;
    }

    $filename = basename(
        str_replace('\\', '/', $relativePath)
    );

    if ($filename === '') {
        return;
    }

    $fullPath = rtrim(
        $uploadDirectory,
        DIRECTORY_SEPARATOR
    ) . DIRECTORY_SEPARATOR . $filename;

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

/* --------------------------------------------------------------------------
   CSRF PROTECTION
-------------------------------------------------------------------------- */

if (empty($_SESSION['articles_csrf'])) {
    $_SESSION['articles_csrf'] = bin2hex(random_bytes(32));
}

function articleVerifyCsrf(): void
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['articles_csrf'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        http_response_code(419);

        exit(
            'Your session has expired. Please refresh the page and try again.'
        );
    }
}

/* --------------------------------------------------------------------------
   INLINE IMAGE UPLOAD ENDPOINT
-------------------------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    articleVerifyCsrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'upload_inline_image') {

        try {

            if (!isset($_FILES['inline_image'])) {
                throw new RuntimeException('Please select an image.');
            }

            $validatedImage = articleValidateImage(
                $_FILES['inline_image'],
                $allowedMimeTypes,
                $maximumFileSize
            );

            $filename = 'inline-'
                . bin2hex(random_bytes(16))
                . '.'
                . $validatedImage['extension'];

            $destination = $uploadDirectory . $filename;

            if (
                !move_uploaded_file(
                    $_FILES['inline_image']['tmp_name'],
                    $destination
                )
            ) {
                throw new RuntimeException(
                    'Could not save the uploaded image.'
                );
            }

            $imageUrl = $websiteBasePath
                . '/assets/uploads/articles/'
                . $filename;

            articleJsonResponse([
                'success' => true,
                'message' => 'Image uploaded successfully.',
                'url' => $imageUrl
            ]);

        } catch (Throwable $exception) {

            articleJsonResponse([
                'success' => false,
                'message' => $exception->getMessage()
            ], 400);
        }
    }

    /* ----------------------------------------------------------------------
       DELETE ARTICLE
    ---------------------------------------------------------------------- */

    if ($action === 'delete') {

        $articleId = filter_input(
            INPUT_POST,
            'article_id',
            FILTER_VALIDATE_INT
        );

        if (!$articleId) {
            $_SESSION['article_message'] = 'Invalid article selected.';
            $_SESSION['article_message_type'] = 'danger';

            header('Location: articles.php');
            exit;
        }

        try {

            $stmt = $pdo->prepare(
                "SELECT featured_image FROM articles WHERE id = ?"
            );

            $stmt->execute([$articleId]);
            $article = $stmt->fetch();

            if (!$article) {
                throw new RuntimeException('Article not found.');
            }

            $stmt = $pdo->prepare(
                "DELETE FROM articles WHERE id = ?"
            );

            $stmt->execute([$articleId]);

            if (!empty($article['featured_image'])) {
                articleDeleteImageFile(
                    $article['featured_image'],
                    $uploadDirectory
                );
            }

            $_SESSION['article_message'] =
                'Article deleted successfully.';

            $_SESSION['article_message_type'] = 'success';

        } catch (Throwable $exception) {

            $_SESSION['article_message'] =
                'Unable to delete article: ' . $exception->getMessage();

            $_SESSION['article_message_type'] = 'danger';
        }

        header('Location: articles.php');
        exit;
    }

    /* ----------------------------------------------------------------------
       SAVE ARTICLE
    ---------------------------------------------------------------------- */

    if ($action === 'save') {

        $articleId = (int)($_POST['article_id'] ?? 0);

        $title = trim($_POST['title'] ?? '');
        $summary = trim($_POST['summary'] ?? '');
        $content = trim($_POST['content'] ?? '');

        $status = $_POST['status'] ?? 'Draft';

        $publishedAtInput = trim(
            $_POST['published_at'] ?? ''
        );

        $validStatuses = [
            'Draft',
            'Published',
            'Archived'
        ];

        try {

            if ($title === '') {
                throw new RuntimeException(
                    'Please enter the article title.'
                );
            }

            if ($summary === '') {
                throw new RuntimeException(
                    'Please enter the article summary.'
                );
            }

            if ($content === '') {
                throw new RuntimeException(
                    'Please enter the article content.'
                );
            }

            if (!in_array($status, $validStatuses, true)) {
                throw new RuntimeException(
                    'Invalid article status.'
                );
            }

            $publishedAt = null;

            if ($publishedAtInput !== '') {

                $date = DateTime::createFromFormat(
                    'Y-m-d\TH:i',
                    $publishedAtInput
                );

                if (
                    !$date ||
                    $date->format('Y-m-d\TH:i') !== $publishedAtInput
                ) {
                    throw new RuntimeException(
                        'Invalid publication date.'
                    );
                }

                $publishedAt = $date->format('Y-m-d H:i:s');
            }

            if ($status === 'Published' && !$publishedAt) {
                $publishedAt = date('Y-m-d H:i:s');
            }

            /* Retrieve existing article when editing. */

            $existingArticle = null;

            if ($articleId > 0) {

                $stmt = $pdo->prepare(
                    "SELECT * FROM articles WHERE id = ?"
                );

                $stmt->execute([$articleId]);

                $existingArticle = $stmt->fetch();

                if (!$existingArticle) {
                    throw new RuntimeException(
                        'The article you are editing could not be found.'
                    );
                }
            }

            $featuredImage =
                $existingArticle['featured_image'] ?? null;

            /* Featured image upload. */

            if (
                isset($_FILES['featured_image']) &&
                $_FILES['featured_image']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                $validatedImage = articleValidateImage(
                    $_FILES['featured_image'],
                    $allowedMimeTypes,
                    $maximumFileSize
                );

                $filename = 'featured-'
                    . bin2hex(random_bytes(16))
                    . '.'
                    . $validatedImage['extension'];

                $destination = $uploadDirectory . $filename;

                if (
                    !move_uploaded_file(
                        $_FILES['featured_image']['tmp_name'],
                        $destination
                    )
                ) {
                    throw new RuntimeException(
                        'Unable to save the featured image.'
                    );
                }

                $featuredImage =
                    'assets/uploads/articles/' . $filename;
            }

            $slug = articleUniqueSlug(
                $pdo,
                $title,
                $articleId
            );

            /*
             * The logged-in administrator ID is used as the article author.
             */

            $authorId = (int)(
                $_SESSION['admin_id']
                ?? $_SESSION['user_id']
                ?? $_SESSION['id']
                ?? 0
            );

            if ($articleId > 0) {

                $sql = "
                    UPDATE articles
                    SET
                        title = :title,
                        slug = :slug,
                        summary = :summary,
                        content = :content,
                        featured_image = :featured_image,
                        status = :status,
                        published_at = :published_at
                    WHERE id = :id
                ";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ':title' => $title,
                    ':slug' => $slug,
                    ':summary' => $summary,
                    ':content' => $content,
                    ':featured_image' => $featuredImage,
                    ':status' => $status,
                    ':published_at' => $publishedAt,
                    ':id' => $articleId
                ]);

                /*
                 * Delete previous featured image only after
                 * the replacement has been saved successfully.
                 */

                if (
                    !empty($existingArticle['featured_image']) &&
                    $existingArticle['featured_image'] !== $featuredImage
                ) {
                    articleDeleteImageFile(
                        $existingArticle['featured_image'],
                        $uploadDirectory
                    );
                }

                $_SESSION['article_message'] =
                    'Article updated successfully.';

            } else {

                $sql = "
                    INSERT INTO articles (
                        title,
                        slug,
                        summary,
                        content,
                        featured_image,
                        author_id,
                        status,
                        published_at
                    ) VALUES (
                        :title,
                        :slug,
                        :summary,
                        :content,
                        :featured_image,
                        :author_id,
                        :status,
                        :published_at
                    )
                ";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ':title' => $title,
                    ':slug' => $slug,
                    ':summary' => $summary,
                    ':content' => $content,
                    ':featured_image' => $featuredImage,
                    ':author_id' => $authorId > 0 ? $authorId : null,
                    ':status' => $status,
                    ':published_at' => $publishedAt
                ]);

                $_SESSION['article_message'] =
                    'Article created successfully.';
            }

            $_SESSION['article_message_type'] = 'success';

        } catch (Throwable $exception) {

            $_SESSION['article_message'] =
                'Unable to save article: ' . $exception->getMessage();

            $_SESSION['article_message_type'] = 'danger';
        }

        header('Location: articles.php');
        exit;
    }
}

/* --------------------------------------------------------------------------
   EDIT ARTICLE
-------------------------------------------------------------------------- */

$editArticle = null;

if (isset($_GET['edit'])) {

    $editId = filter_input(
        INPUT_GET,
        'edit',
        FILTER_VALIDATE_INT
    );

    if ($editId) {

        $stmt = $pdo->prepare(
            "SELECT * FROM articles WHERE id = ?"
        );

        $stmt->execute([$editId]);

        $editArticle = $stmt->fetch();
    }
}

/* --------------------------------------------------------------------------
   SEARCH AND FILTER
-------------------------------------------------------------------------- */

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        title LIKE :search_title
        OR summary LIKE :search_summary
        OR content LIKE :search_content
    )";

    $params[':search_title'] = '%' . $search . '%';
    $params[':search_summary'] = '%' . $search . '%';
    $params[':search_content'] = '%' . $search . '%';
}

if (
    in_array(
        $statusFilter,
        ['Draft', 'Published', 'Archived'],
        true
    )
) {
    $where[] = "status = :status";
    $params[':status'] = $statusFilter;
}

$whereSql = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

/* --------------------------------------------------------------------------
   ARTICLE LIST
-------------------------------------------------------------------------- */

$sql = "
    SELECT
        articles.*,
        admin_users.full_name AS author_name
    FROM articles
    LEFT JOIN admin_users
        ON articles.author_id = admin_users.id
    $whereSql
    ORDER BY articles.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$articles = $stmt->fetchAll();

/* --------------------------------------------------------------------------
   STATISTICS
-------------------------------------------------------------------------- */

$totalArticles = (int)$pdo->query(
    "SELECT COUNT(*) FROM articles"
)->fetchColumn();

$publishedArticles = (int)$pdo->query(
    "SELECT COUNT(*) FROM articles WHERE status = 'Published'"
)->fetchColumn();

$draftArticles = (int)$pdo->query(
    "SELECT COUNT(*) FROM articles WHERE status = 'Draft'"
)->fetchColumn();

$archivedArticles = (int)$pdo->query(
    "SELECT COUNT(*) FROM articles WHERE status = 'Archived'"
)->fetchColumn();

/* --------------------------------------------------------------------------
   FORM VALUES
-------------------------------------------------------------------------- */

$formTitle = $editArticle['title'] ?? '';
$formSummary = $editArticle['summary'] ?? '';
$formContent = $editArticle['content'] ?? '';
$formStatus = $editArticle['status'] ?? 'Draft';
$formImage = $editArticle['featured_image'] ?? '';
$formId = $editArticle['id'] ?? '';

$formPublishedAt = '';

if (!empty($editArticle['published_at'])) {

    $formPublishedAt = date(
        'Y-m-d\TH:i',
        strtotime($editArticle['published_at'])
    );
}

$message = $_SESSION['article_message'] ?? '';

$messageType = $_SESSION['article_message_type'] ?? 'success';

unset(
    $_SESSION['article_message'],
    $_SESSION['article_message_type']
);

$csrfToken = $_SESSION['articles_csrf'];

$adminRole = currentAdminRole();

$adminName = $_SESSION['admin_name']
    ?? $_SESSION['admin_full_name']
    ?? $_SESSION['full_name']
    ?? 'Administrator';

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Articles & News Management | Beryl Digital Technologies</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.quilljs.com/1.3.7/quill.snow.css"
        rel="stylesheet"
    >

    <style>

        :root {
            --navy: #071b35;
            --navy-light: #102c4d;
            --cyan: #00bcd4;
            --cyan-dark: #0097ad;
            --light-bg: #f4f7fb;
            --text-dark: #263648;
        }

        body {
            background: var(--light-bg);
            color: var(--text-dark);
            font-family: Arial, Helvetica, sans-serif;
        }

        .top-header {
            background: var(--navy);
            color: white;
            padding: 20px 0;
            box-shadow: 0 3px 12px rgba(0,0,0,.12);
        }

        .top-header h3 {
            font-weight: 700;
            margin: 0;
        }

        .top-header p {
            color: #c8d8e8;
            margin: 5px 0 0;
        }

        .main-container {
            padding-top: 30px;
            padding-bottom: 60px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,.05);
            height: 100%;
            border-left: 4px solid var(--cyan);
        }

        .stat-card h6 {
            color: #758399;
            font-size: 13px;
            text-transform: uppercase;
            font-weight: 700;
        }

        .stat-card h3 {
            color: var(--navy);
            font-weight: 800;
            margin: 8px 0 0;
        }

        .content-card {
            background: white;
            border-radius: 13px;
            padding: 25px;
            box-shadow: 0 3px 18px rgba(0,0,0,.05);
            margin-bottom: 25px;
        }

        .section-title {
            color: var(--navy);
            font-weight: 750;
            margin-bottom: 20px;
        }

        .form-label {
            font-weight: 700;
            color: #34475b;
        }

        .form-control,
        .form-select {
            border-radius: 8px;
            padding: 11px 13px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--cyan);
            box-shadow: 0 0 0 .2rem rgba(0,188,212,.13);
        }

        .btn-primary {
            background: var(--navy);
            border-color: var(--navy);
        }

        .btn-primary:hover {
            background: var(--navy-light);
            border-color: var(--navy-light);
        }

        .btn-cyan {
            background: var(--cyan);
            border-color: var(--cyan);
            color: white;
        }

        .btn-cyan:hover {
            background: var(--cyan-dark);
            border-color: var(--cyan-dark);
            color: white;
        }

        .table thead th {
            background: #f0f5fa;
            color: var(--navy);
            font-size: 13px;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .article-thumbnail {
            width: 75px;
            height: 58px;
            object-fit: cover;
            border-radius: 7px;
        }

        .status-badge {
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .status-Published {
            background: #d8f5e5;
            color: #167744;
        }

        .status-Draft {
            background: #fff0ce;
            color: #926200;
        }

        .status-Archived {
            background: #e8eaf0;
            color: #596579;
        }

        .article-editor-field {
            display: block;
            width: 100%;
            clear: both;
            position: relative;
            margin-bottom: 30px;
            overflow: visible;
        }

        #editor {
            width: 100%;
            height: auto !important;
            min-height: 320px;
            position: relative;
            overflow: visible !important;
        }

        #editor .ql-toolbar {
            border-radius: 8px 8px 0 0;
            background: #f5f8fc;
        }

        #editor .ql-container {
            height: auto !important;
            min-height: 320px;
            overflow: visible !important;
            border-radius: 0 0 8px 8px;
            font-size: 15px;
        }

        #editor .ql-editor {
            min-height: 320px;
            height: auto !important;
            overflow: visible !important;
            line-height: 1.8;
            word-break: break-word;
        }

        #editor .ql-editor img {
            display: block;
            max-width: 100%;
            max-height: 500px;
            width: auto;
            height: auto;
            object-fit: contain;
            margin: 15px 0;
        }

        .article-image-field {
            display: block;
            position: relative;
            clear: both;
            width: 100%;
            margin-top: 30px;
            margin-bottom: 25px;
            padding-top: 15px;
            z-index: 1;
        }

        .featured-preview {
            max-width: 260px;
            max-height: 180px;
            display: block;
            object-fit: cover;
            border-radius: 9px;
            margin-top: 12px;
        }

        .editor-help {
            color: #778599;
            font-size: 13px;
            margin-top: 8px;
        }

        .upload-progress {
            display: none;
            margin-top: 10px;
            font-size: 13px;
            color: var(--cyan-dark);
        }

        .empty-state {
            padding: 35px;
            text-align: center;
            color: #8491a3;
        }

        .empty-state i {
            font-size: 38px;
            display: block;
            margin-bottom: 12px;
        }

        .role-label {
            color: #c8d8e8;
            font-size: 12px;
            margin-top: 5px;
        }

        @media(max-width: 768px) {

            .content-card {
                padding: 17px;
            }

            .table-responsive {
                font-size: 13px;
            }

            .top-header h3 {
                font-size: 21px;
            }

        }

    </style>

</head>

<body>

<header class="top-header">

    <div class="container-fluid px-4">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

            <div>

                <h3>
                    <i class="bi bi-newspaper me-2"></i>
                    Articles & News
                </h3>

                <p>
                    Beryl Digital Technologies | Content Management
                </p>

                <div class="role-label">
                    Signed in as:
                    <?php echo articleEscape($adminName); ?>
                    |
                    <?php echo articleEscape($adminRole); ?>
                </div>

            </div>

            <div class="d-flex gap-2 flex-wrap">

                <a
                    href="dashboard.php"
                    class="btn btn-outline-light btn-sm"
                >
                    <i class="bi bi-speedometer2 me-1"></i>
                    Dashboard
                </a>

                <a
                    href="../index.php"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn btn-cyan btn-sm"
                >
                    <i class="bi bi-globe me-1"></i>
                    View Website
                </a>

            </div>

        </div>

    </div>

</header>


<main class="container-fluid px-4 main-container">

    <?php if ($message): ?>

        <div class="alert alert-<?php echo articleEscape($messageType); ?> alert-dismissible fade show">

            <?php echo articleEscape($message); ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
            ></button>

        </div>

    <?php endif; ?>


    <!-- STATISTICS -->

    <div class="row g-3 mb-4">

        <div class="col-6 col-lg-3">

            <div class="stat-card">

                <h6>Total Articles</h6>

                <h3><?php echo $totalArticles; ?></h3>

            </div>

        </div>


        <div class="col-6 col-lg-3">

            <div class="stat-card">

                <h6>Published</h6>

                <h3><?php echo $publishedArticles; ?></h3>

            </div>

        </div>


        <div class="col-6 col-lg-3">

            <div class="stat-card">

                <h6>Drafts</h6>

                <h3><?php echo $draftArticles; ?></h3>

            </div>

        </div>


        <div class="col-6 col-lg-3">

            <div class="stat-card">

                <h6>Archived</h6>

                <h3><?php echo $archivedArticles; ?></h3>

            </div>

        </div>

    </div>


    <!-- ARTICLE FORM -->

    <div class="content-card">

        <h5 class="section-title">

            <i class="bi bi-pencil-square me-2"></i>

            <?php
            echo $editArticle
                ? 'Edit Article'
                : 'Create New Article';
            ?>

        </h5>


        <form
            method="POST"
            action="articles.php"
            enctype="multipart/form-data"
            id="articleForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo articleEscape($csrfToken); ?>"
            >

            <input
                type="hidden"
                name="action"
                value="save"
            >

            <input
                type="hidden"
                name="article_id"
                value="<?php echo articleEscape($formId); ?>"
            >

            <input
                type="hidden"
                name="content"
                id="contentInput"
                value="<?php echo articleEscape($formContent); ?>"
            >


            <div class="row g-3">

                <div class="col-md-8">

                    <label class="form-label">
                        Article Title *
                    </label>

                    <input
                        type="text"
                        name="title"
                        class="form-control"
                        required
                        maxlength="255"
                        placeholder="Enter article title"
                        value="<?php echo articleEscape($formTitle); ?>"
                    >

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Publication Status *
                    </label>

                    <select
                        name="status"
                        class="form-select"
                        required
                    >

                        <option
                            value="Draft"
                            <?php echo $formStatus === 'Draft' ? 'selected' : ''; ?>
                        >
                            Draft
                        </option>

                        <option
                            value="Published"
                            <?php echo $formStatus === 'Published' ? 'selected' : ''; ?>
                        >
                            Published
                        </option>

                        <option
                            value="Archived"
                            <?php echo $formStatus === 'Archived' ? 'selected' : ''; ?>
                        >
                            Archived
                        </option>

                    </select>

                </div>


                <div class="col-12">

                    <label class="form-label">
                        Article Summary *
                    </label>

                    <textarea
                        name="summary"
                        class="form-control"
                        rows="3"
                        required
                        placeholder="Write a short summary of the article"
                    ><?php echo articleEscape($formSummary); ?></textarea>

                    <div class="editor-help">
                        This summary can be displayed on the News & Insights
                        section of the website.
                    </div>

                </div>


                <div class="col-12 article-editor-field">

                    <label class="form-label">
                        Article Content *
                    </label>

                    <div id="editor"></div>

                    <div class="editor-help">
                        Use the editor to format your article. You can insert
                        images using the image button, paste images directly,
                        or drag and drop images into the editor.

                        Maximum image size: 2 MB.
                        Supported formats: JPG, PNG and WEBP.
                    </div>

                    <div
                        class="upload-progress"
                        id="inlineUploadProgress"
                    >
                        <i class="bi bi-arrow-repeat me-1"></i>
                        Uploading image...
                    </div>

                </div>


                <div class="col-md-6 article-image-field">

                    <label class="form-label">
                        Featured Image
                    </label>

                    <input
                        type="file"
                        name="featured_image"
                        id="featuredImage"
                        class="form-control"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <div class="editor-help">
                        Maximum file size: 2 MB.
                        Accepted formats: JPG, PNG and WEBP.
                    </div>

                    <div id="featuredPreviewContainer">

                        <?php if ($formImage): ?>

                            <img
                                src="../<?php echo articleEscape($formImage); ?>"
                                class="featured-preview"
                                id="featuredPreview"
                                alt="Current featured image"
                            >

                        <?php else: ?>

                            <img
                                src=""
                                class="featured-preview"
                                id="featuredPreview"
                                alt="Featured image preview"
                                style="display:none;"
                            >

                        <?php endif; ?>

                    </div>

                </div>


                <div class="col-md-6 article-image-field">

                    <label class="form-label">
                        Publication Date & Time
                    </label>

                    <input
                        type="datetime-local"
                        name="published_at"
                        class="form-control"
                        value="<?php echo articleEscape($formPublishedAt); ?>"
                    >

                    <div class="editor-help">
                        If left blank, the current date and time will be
                        used when publishing.
                    </div>

                </div>


                <div class="col-12 d-flex gap-2 flex-wrap mt-3">

                    <button
                        type="submit"
                        class="btn btn-primary px-4"
                    >

                        <i class="bi bi-save me-1"></i>

                        <?php
                        echo $editArticle
                            ? 'Update Article'
                            : 'Save Article';
                        ?>

                    </button>


                    <?php if ($editArticle): ?>

                        <a
                            href="articles.php"
                            class="btn btn-outline-secondary px-4"
                        >
                            Cancel Editing
                        </a>

                    <?php else: ?>

                        <button
                            type="reset"
                            class="btn btn-outline-secondary px-4"
                            id="resetArticleForm"
                        >
                            Clear Form
                        </button>

                    <?php endif; ?>

                </div>

            </div>

        </form>

    </div>


    <!-- ARTICLE LIST -->

    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <h5 class="section-title mb-0">

                <i class="bi bi-collection me-2"></i>

                Existing Articles

            </h5>

            <span class="badge bg-primary">
                <?php echo count($articles); ?> Records
            </span>

        </div>


        <form
            method="GET"
            action="articles.php"
            class="row g-2 mb-4"
        >

            <div class="col-md-6">

                <input
                    type="text"
                    name="search"
                    class="form-control"
                    placeholder="Search articles..."
                    value="<?php echo articleEscape($search); ?>"
                >

            </div>


            <div class="col-md-3">

                <select
                    name="status"
                    class="form-select"
                >

                    <option value="">
                        All Statuses
                    </option>

                    <option
                        value="Published"
                        <?php echo $statusFilter === 'Published' ? 'selected' : ''; ?>
                    >
                        Published
                    </option>

                    <option
                        value="Draft"
                        <?php echo $statusFilter === 'Draft' ? 'selected' : ''; ?>
                    >
                        Draft
                    </option>

                    <option
                        value="Archived"
                        <?php echo $statusFilter === 'Archived' ? 'selected' : ''; ?>
                    >
                        Archived
                    </option>

                </select>

            </div>


            <div class="col-md-3 d-flex gap-2">

                <button
                    type="submit"
                    class="btn btn-primary flex-grow-1"
                >
                    <i class="bi bi-search me-1"></i>
                    Search
                </button>

                <a
                    href="articles.php"
                    class="btn btn-outline-secondary"
                >
                    Reset
                </a>

            </div>

        </form>


        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>

                    <tr>
                        <th>Image</th>
                        <th>Article</th>
                        <th>Author</th>
                        <th>Status</th>
                        <th>Publication Date</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>

                </thead>


                <tbody>

                    <?php if (!$articles): ?>

                        <tr>

                            <td colspan="7">

                                <div class="empty-state">

                                    <i class="bi bi-newspaper"></i>

                                    No articles found.

                                </div>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($articles as $article): ?>

                            <tr>

                                <td>

                                    <?php if (!empty($article['featured_image'])): ?>

                                        <img
                                            src="../<?php echo articleEscape($article['featured_image']); ?>"
                                            class="article-thumbnail"
                                            alt="Article image"
                                        >

                                    <?php else: ?>

                                        <div class="article-thumbnail bg-light d-flex align-items-center justify-content-center">

                                            <i class="bi bi-image text-secondary"></i>

                                        </div>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <strong>
                                        <?php echo articleEscape($article['title']); ?>
                                    </strong>

                                    <div class="small text-muted mt-1">

                                        <?php
                                        $articleSummary = $article['summary'] ?? '';

                                        echo articleEscape(
                                            mb_substr($articleSummary, 0, 90)
                                        );

                                        echo mb_strlen($articleSummary) > 90
                                            ? '...'
                                            : '';
                                        ?>

                                    </div>

                                </td>


                                <td>
                                    <?php
                                    echo articleEscape(
                                        $article['author_name'] ?? 'Administrator'
                                    );
                                    ?>
                                </td>


                                <td>

                                    <span class="status-badge status-<?php echo articleEscape($article['status']); ?>">

                                        <?php echo articleEscape($article['status']); ?>

                                    </span>

                                </td>


                                <td>

                                    <?php

                                    echo !empty($article['published_at'])
                                        ? articleEscape(
                                            date(
                                                'd M Y H:i',
                                                strtotime($article['published_at'])
                                            )
                                        )
                                        : '<span class="text-muted">Not scheduled</span>';

                                    ?>

                                </td>


                                <td>

                                    <?php

                                    echo !empty($article['created_at'])
                                        ? articleEscape(
                                            date(
                                                'd M Y',
                                                strtotime($article['created_at'])
                                            )
                                        )
                                        : '-';

                                    ?>

                                </td>


                                <td class="text-end">

                                    <div class="d-flex justify-content-end gap-1">

                                        <a
                                            href="articles.php?edit=<?php echo (int)$article['id']; ?>"
                                            class="btn btn-sm btn-outline-primary"
                                            title="Edit Article"
                                        >

                                            <i class="bi bi-pencil-square"></i>

                                        </a>


                                        <?php if ($article['status'] === 'Published'): ?>

                                            <a
                                                href="../article.php?slug=<?php echo urlencode($article['slug']); ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn btn-sm btn-outline-success"
                                                title="View Article"
                                            >

                                                <i class="bi bi-eye"></i>

                                            </a>

                                        <?php endif; ?>


                                        <form
                                            method="POST"
                                            action="articles.php"
                                            onsubmit="return confirm('Are you sure you want to delete this article? This action cannot be undone.');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo articleEscape($csrfToken); ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="article_id"
                                                value="<?php echo (int)$article['id']; ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Delete Article"
                                            >

                                                <i class="bi bi-trash"></i>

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

</main>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>


<script>

/* --------------------------------------------------------------------------
   QUILL RICH TEXT EDITOR
-------------------------------------------------------------------------- */

const csrfToken = <?php echo json_encode($csrfToken); ?>;

const existingContent = <?php echo json_encode(
    $formContent,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
); ?>;

const editorElement = document.getElementById('editor');

const quill = new Quill(editorElement, {

    theme: 'snow',

    placeholder: 'Write your article here...',

    modules: {

        toolbar: {

            container: [

                [{ header: [1, 2, 3, 4, false] }],

                ['bold', 'italic', 'underline', 'strike'],

                [{ color: [] }, { background: [] }],

                [{ list: 'ordered' }, { list: 'bullet' }],

                [{ align: [] }],

                ['blockquote', 'code-block'],

                ['link', 'image'],

                ['clean']

            ],

            handlers: {

                image: selectAndUploadImage

            }

        }

    }

});


/* Load existing article content. */

if (existingContent) {
    quill.root.innerHTML = existingContent;
}


/* --------------------------------------------------------------------------
   INLINE IMAGE UPLOAD
-------------------------------------------------------------------------- */

const maximumInlineImageSize = 2 * 1024 * 1024;

const allowedInlineImageTypes = [
    'image/jpeg',
    'image/png',
    'image/webp'
];

const inlineUploadProgress = document.getElementById(
    'inlineUploadProgress'
);


function selectAndUploadImage() {

    const input = document.createElement('input');

    input.type = 'file';

    input.accept = 'image/jpeg,image/png,image/webp';

    input.addEventListener('change', function () {

        if (!input.files || !input.files.length) {
            return;
        }

        uploadInlineImage(input.files[0]);

    });

    input.click();

}


async function uploadInlineImage(file) {

    if (!allowedInlineImageTypes.includes(file.type)) {

        alert('Only JPG, PNG and WEBP images are allowed.');

        return;

    }

    if (file.size > maximumInlineImageSize) {

        alert('The image is too large. Maximum allowed size is 2 MB.');

        return;

    }

    const formData = new FormData();

    formData.append('action', 'upload_inline_image');

    formData.append('csrf_token', csrfToken);

    formData.append('inline_image', file);


    const range = quill.getSelection(true);

    const insertPosition = range
        ? range.index
        : quill.getLength();


    inlineUploadProgress.style.display = 'block';

    try {

        const response = await fetch('articles.php', {

            method: 'POST',

            body: formData,

            credentials: 'same-origin'

        });


        const result = await response.json();


        if (!response.ok || !result.success) {

            throw new Error(
                result.message || 'Image upload failed.'
            );

        }


        quill.insertEmbed(
            insertPosition,
            'image',
            result.url,
            'user'
        );


        quill.setSelection(insertPosition + 1);

    } catch (error) {

        alert(
            error.message || 'Unable to upload image.'
        );

    } finally {

        inlineUploadProgress.style.display = 'none';

    }

}


/* --------------------------------------------------------------------------
   PASTE IMAGE SUPPORT
-------------------------------------------------------------------------- */

quill.root.addEventListener('paste', function (event) {

    const clipboardItems = event.clipboardData
        ? event.clipboardData.items
        : [];

    let imageFiles = [];

    for (let i = 0; i < clipboardItems.length; i++) {

        const item = clipboardItems[i];

        if (item.type && item.type.startsWith('image/')) {

            const file = item.getAsFile();

            if (file) {
                imageFiles.push(file);
            }

        }

    }

    if (imageFiles.length > 0) {

        event.preventDefault();

        imageFiles.forEach(function (file) {

            uploadInlineImage(file);

        });

    }

});


/* --------------------------------------------------------------------------
   DRAG AND DROP IMAGE SUPPORT
-------------------------------------------------------------------------- */

quill.root.addEventListener('dragover', function (event) {

    if (
        event.dataTransfer &&
        Array.from(event.dataTransfer.files).some(file =>
            file.type.startsWith('image/')
        )
    ) {
        event.preventDefault();
    }

});


quill.root.addEventListener('drop', function (event) {

    if (
        !event.dataTransfer ||
        !event.dataTransfer.files.length
    ) {
        return;
    }

    const imageFiles = Array.from(
        event.dataTransfer.files
    ).filter(file =>
        file.type.startsWith('image/')
    );

    if (imageFiles.length > 0) {

        event.preventDefault();

        imageFiles.forEach(function (file) {

            uploadInlineImage(file);

        });

    }

});


/* --------------------------------------------------------------------------
   SAVE EDITOR CONTENT
-------------------------------------------------------------------------- */

document.getElementById('articleForm').addEventListener(
    'submit',
    function (event) {

        const content = quill.root.innerHTML.trim();

        const textContent = quill.getText().trim();

        const hasImages =
            quill.root.querySelector('img') !== null;

        if (!textContent && !hasImages) {

            event.preventDefault();

            alert(
                'Please enter article content or insert an image.'
            );

            return;

        }

        document.getElementById('contentInput').value = content;

    }
);


/* --------------------------------------------------------------------------
   FEATURED IMAGE PREVIEW
-------------------------------------------------------------------------- */

const featuredImageInput = document.getElementById(
    'featuredImage'
);

const featuredPreview = document.getElementById(
    'featuredPreview'
);


featuredImageInput.addEventListener('change', function () {

    const file = this.files[0];

    if (!file) {
        return;
    }

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (!allowedTypes.includes(file.type)) {

        alert(
            'Only JPG, PNG and WEBP images are allowed.'
        );

        this.value = '';

        return;

    }

    if (file.size > maximumInlineImageSize) {

        alert(
            'The featured image must not exceed 2 MB.'
        );

        this.value = '';

        return;

    }

    const reader = new FileReader();

    reader.onload = function (event) {

        featuredPreview.src = event.target.result;

        featuredPreview.style.display = 'block';

    };

    reader.readAsDataURL(file);

});


/* --------------------------------------------------------------------------
   RESET FORM
-------------------------------------------------------------------------- */

const resetButton = document.getElementById(
    'resetArticleForm'
);

if (resetButton) {

    resetButton.addEventListener('click', function () {

        setTimeout(function () {

            quill.setText('');

            featuredPreview.src = '';

            featuredPreview.style.display = 'none';

        }, 10);

    });

}

</script>

</body>
</html>
