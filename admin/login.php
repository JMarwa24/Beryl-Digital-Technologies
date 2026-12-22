
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| ADMINISTRATOR LOGIN
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (!empty($_SESSION['admin_id'])) {

    if (!empty($_SESSION['admin_must_change_password'])) {
        header('Location: change_password.php');
    } else {
        header('Location: dashboard.php');
    }

    exit;
}

$error = '';

if (empty($_SESSION['login_csrf_token'])) {
    $_SESSION['login_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['login_csrf_token'],
            $_POST['csrf_token']
        )
    ) {
        $error = 'Invalid security token. Please refresh the page.';

    } else {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {

            $error = 'Please enter your username and password.';

        } else {

            try {

                $stmt = $pdo->prepare("
                    SELECT
                        id,
                        full_name,
                        username,
                        email,
                        password_hash,
                        role,
                        is_active,
                        must_change_password
                    FROM admin_users
                    WHERE username = :username
                    LIMIT 1
                ");

                $stmt->execute([
                    ':username' => $username
                ]);

                $admin = $stmt->fetch();

                if (
                    $admin &&
                    (int)$admin['is_active'] === 1 &&
                    password_verify($password, $admin['password_hash'])
                ) {

                    session_regenerate_id(true);

                    $_SESSION['admin_id'] = (int)$admin['id'];
                    $_SESSION['admin_name'] = $admin['full_name'];
                    $_SESSION['admin_username'] = $admin['username'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['admin_role'] = $admin['role'];

                    $_SESSION['admin_must_change_password'] =
                        (int)$admin['must_change_password'];

                    unset(
                        $_SESSION['login_csrf_token'],
                        $_SESSION['admin_csrf_token']
                    );

                    $update = $pdo->prepare("
                        UPDATE admin_users
                        SET last_login = NOW()
                        WHERE id = :id
                    ");

                    $update->execute([
                        ':id' => $admin['id']
                    ]);

                    $log = $pdo->prepare("
                        INSERT INTO activity_logs
                            (admin_id, action, description, ip_address)
                        VALUES
                            (:admin_id, :action, :description, :ip)
                    ");

                    $log->execute([
                        ':admin_id' => $admin['id'],
                        ':action' => 'Administrator Login',
                        ':description' => 'Successful administrator login.',
                        ':ip' => $_SERVER['REMOTE_ADDR'] ?? null
                    ]);

                    if (
                        (int)$admin['must_change_password'] === 1
                    ) {
                        header('Location: change_password.php');
                    } else {
                        header('Location: dashboard.php');
                    }

                    exit;

                } else {

                    $error = 'Invalid username or password, or your account is inactive.';
                }

            } catch (PDOException $e) {

                error_log('Beryl Login Error: ' . $e->getMessage());

                $error = 'A system error occurred. Please try again later.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Administrator Login | Beryl Digital Technologies</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
    font-family: Arial, sans-serif;
    background: linear-gradient(135deg, #101c32, #183b5c);
}

.login-container {
    width: 100%;
    max-width: 430px;
    background: white;
    padding: 38px;
    border-radius: 14px;
    box-shadow: 0 15px 45px rgba(0,0,0,.25);
}

.brand {
    text-align: center;
    margin-bottom: 30px;
}

.brand h1 {
    margin: 0;
    color: #14243b;
    font-size: 32px;
    letter-spacing: 3px;
}

.brand span {
    color: #0786c4;
    font-weight: bold;
    letter-spacing: 2px;
    font-size: 13px;
}

.brand p {
    color: #64748b;
    font-size: 13px;
}

h2 {
    color: #14243b;
    font-size: 22px;
}

.description {
    color: #64748b;
    font-size: 14px;
    margin-bottom: 25px;
}

label {
    display: block;
    margin: 17px 0 7px;
    color: #334155;
    font-weight: bold;
    font-size: 14px;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font-size: 15px;
}

input:focus {
    outline: none;
    border-color: #0786c4;
}

button {
    width: 100%;
    margin-top: 25px;
    padding: 14px;
    border: none;
    border-radius: 7px;
    background: #087fba;
    color: white;
    font-weight: bold;
    font-size: 15px;
    cursor: pointer;
}

button:hover {
    background: #075f91;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 12px;
    border-radius: 7px;
    font-size: 13px;
    margin-bottom: 18px;
}

.footer {
    text-align: center;
    margin-top: 27px;
    font-size: 12px;
    color: #94a3b8;
}

.back-link {
    display: block;
    text-align: center;
    margin-top: 20px;
    color: #087fba;
    font-size: 13px;
    text-decoration: none;
}
</style>
</head>

<body>

<div class="login-container">

    <div class="brand">
        <h1>BERYL</h1>
        <span>DIGITAL TECHNOLOGIES</span>
        <p>Technology. Innovation. Digital Transformation.</p>
    </div>

    <h2>Administrator Login</h2>

    <p class="description">
        Sign in to access your administration dashboard.
    </p>

    <?php if ($error !== ''): ?>
        <div class="error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['login_csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <label for="username">Username</label>

        <input
            type="text"
            id="username"
            name="username"
            required
            autocomplete="username"
            placeholder="Enter username"
        >

        <label for="password">Password</label>

        <input
            type="password"
            id="password"
            name="password"
            required
            autocomplete="current-password"
            placeholder="Enter password"
        >

        <button type="submit">
            SIGN IN
        </button>

    </form>

    <a class="back-link" href="../index.php">
        Return to Main Website
    </a>

    <div class="footer">
        &copy; <?= date('Y') ?> Beryl Digital Technologies
    </div>

</div>

</body>
</html>
