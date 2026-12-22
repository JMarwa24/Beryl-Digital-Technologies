
<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (!empty($_SESSION['admin_id'])) {

    try {
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs
            (admin_id, action, description, ip_address)
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $_SESSION['admin_id'],
            'Administrator Logout',
            'Administrator logged out.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

    } catch (PDOException $e) {
        error_log('Beryl Logout Log Error: ' . $e->getMessage());
    }
}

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
            'samesite' => 'Lax'
        ]
    );
}

session_destroy();

header('Location: login.php');
exit;
