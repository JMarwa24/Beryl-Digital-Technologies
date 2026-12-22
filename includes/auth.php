
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| AUTHENTICATION AND ACCESS CONTROL
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {

    $isHttps = !empty($_SERVER['HTTPS']) &&
               $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

/*
|--------------------------------------------------------------------------
| ADMINISTRATOR ROLE DEFINITIONS
|--------------------------------------------------------------------------
*/

function adminRoles(): array
{
    return [
        'Super Administrator',
        'Administrator',
        'Editor'
    ];
}

function currentAdminRole(): string
{
    return (string)($_SESSION['admin_role'] ?? '');
}

function isSuperAdmin(): bool
{
    return currentAdminRole() === 'Super Administrator';
}

function isAdministrator(): bool
{
    return in_array(
        currentAdminRole(),
        ['Super Administrator', 'Administrator'],
        true
    );
}

function isEditor(): bool
{
    return currentAdminRole() === 'Editor';
}

/*
|--------------------------------------------------------------------------
| REQUIRE AUTHENTICATED USER
|--------------------------------------------------------------------------
*/

function requireLogin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }

    /*
    | Force password change before accessing other admin pages.
    */

    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

    $allowedPages = [
        'change_password.php',
        'logout.php'
    ];

    if (
        !empty($_SESSION['admin_must_change_password']) &&
        !in_array($currentPage, $allowedPages, true)
    ) {
        header('Location: change_password.php');
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| REQUIRE SUPER ADMINISTRATOR
|--------------------------------------------------------------------------
*/

function requireSuperAdmin(): void
{
    requireLogin();

    if (!isSuperAdmin()) {
        http_response_code(403);
        exit('Access denied. Super Administrator privileges required.');
    }
}

/*
|--------------------------------------------------------------------------
| REQUIRE ADMINISTRATOR
|--------------------------------------------------------------------------
*/

function requireAdmin(): void
{
    requireLogin();

    if (!isAdministrator()) {
        http_response_code(403);
        exit('Access denied. Administrator privileges required.');
    }
}

/*
|--------------------------------------------------------------------------
| REQUIRE CONTENT MANAGEMENT ACCESS
|--------------------------------------------------------------------------
*/

function requireContentAccess(): void
{
    requireLogin();

    if (!in_array(
        currentAdminRole(),
        ['Super Administrator', 'Administrator', 'Editor'],
        true
    )) {
        http_response_code(403);
        exit('Access denied.');
    }
}

/*
|--------------------------------------------------------------------------
| CHECK ADMINISTRATOR SESSION
|--------------------------------------------------------------------------
*/

function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin_id']);
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN GENERATION
|--------------------------------------------------------------------------
*/

function adminCsrfToken(): string
{
    if (empty($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['admin_csrf_token'];
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN VERIFICATION
|--------------------------------------------------------------------------
*/

function verifyAdminCsrf(): bool
{
    return isset(
        $_POST['csrf_token'],
        $_SESSION['admin_csrf_token']
    ) && hash_equals(
        $_SESSION['admin_csrf_token'],
        $_POST['csrf_token']
    );
}

/*
|--------------------------------------------------------------------------
| LOGOUT
|--------------------------------------------------------------------------
*/

function adminLogout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax'
            ]
        );
    }

    session_destroy();
}
