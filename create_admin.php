
<?php
session_start();

require_once __DIR__ . '/config/database.php';

/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| INITIAL ADMINISTRATOR INSTALLATION
|--------------------------------------------------------------------------
*/

$fixedUsername = 'Bdadmin';

$message = '';
$messageType = '';

$adminCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM admin_users WHERE role = 'Administrator'"
)->fetchColumn();

if ($adminCount > 0) {
    die("
        <h2>Administrator Already Exists</h2>
        <p>The initial administrator account has already been created.</p>
        <p>Please proceed to the administrator login page when available.</p>
    ");
}

if (empty($_SESSION['admin_install_token'])) {
    $_SESSION['admin_install_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['admin_install_token'],
            $_POST['csrf_token']
        )
    ) {
        die('Invalid security token. Please refresh the page.');
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || $email === '') {
        $message = 'Please complete all required fields.';
        $messageType = 'error';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';

    } elseif (strlen($password) < 12) {
        $message = 'Your password must contain at least 12 characters.';
        $messageType = 'error';

    } elseif ($password !== $confirmPassword) {
        $message = 'The passwords do not match.';
        $messageType = 'error';

    } else {

        try {
            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                INSERT INTO admin_users (
                    full_name,
                    username,
                    email,
                    password_hash,
                    role,
                    is_active,
                    must_change_password
                ) VALUES (
                    :full_name,
                    :username,
                    :email,
                    :password_hash,
                    'Administrator',
                    1,
                    0
                )
            ");

            $stmt->execute([
                ':full_name' => $fullName,
                ':username' => $fixedUsername,
                ':email' => $email,
                ':password_hash' => $passwordHash
            ]);

            unset($_SESSION['admin_install_token']);

            $message = 'Administrator account created successfully!';
            $messageType = 'success';

        } catch (PDOException $e) {

            error_log('Beryl Admin Installation Error: ' . $e->getMessage());

            $message = 'Unable to create the account. Please check whether the username or email is already registered.';
            $messageType = 'error';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Create Administrator | Beryl Digital Technologies</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #101c32;
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
}

.container {
    width: 100%;
    max-width: 470px;
    background: #ffffff;
    padding: 35px;
    border-radius: 14px;
    box-shadow: 0 15px 45px rgba(0,0,0,0.25);
}

.brand {
    text-align: center;
    margin-bottom: 28px;
}

.brand h1 {
    margin: 0;
    color: #14243b;
    letter-spacing: 2px;
}

.brand span {
    color: #0786c4;
    font-size: 13px;
    font-weight: bold;
    letter-spacing: 2px;
}

.brand p {
    color: #64748b;
    font-size: 13px;
}

h2 {
    color: #14243b;
    font-size: 21px;
}

label {
    display: block;
    margin-top: 17px;
    margin-bottom: 7px;
    font-weight: bold;
    color: #334155;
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
    padding: 14px;
    margin-top: 25px;
    border: none;
    border-radius: 7px;
    background: #087fba;
    color: white;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #075f91;
}

.message {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
    font-size: 14px;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.hint {
    color: #64748b;
    font-size: 12px;
    margin-top: 6px;
}

.footer {
    text-align: center;
    margin-top: 25px;
    font-size: 12px;
    color: #94a3b8;
}
</style>
</head>

<body>

<div class="container">

    <div class="brand">
        <h1>BERYL</h1>
        <span>DIGITAL TECHNOLOGIES</span>
        <p>Technology. Innovation. Digital Transformation.</p>
    </div>

    <?php if ($message !== ''): ?>

        <div class="message <?= htmlspecialchars($messageType) ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($messageType === 'success'): ?>

        <h2>Installation Successful</h2>

        <p>Your first administrator account has been created.</p>

        <p><strong>Username:</strong> Bdadmin</p>

        <p>You can now proceed to the next development stage.</p>

    <?php else: ?>

        <h2>Create First Administrator</h2>

        <p>Set up the main administrator account for your website.</p>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['admin_install_token']) ?>"
            >

            <label>Administrator Name</label>

            <input
                type="text"
                name="full_name"
                maxlength="150"
                required
                placeholder="Enter your full name"
                value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
            >

            <label>Username</label>

            <input
                type="text"
                value="Bdadmin"
                readonly
            >

            <label>Email Address</label>

            <input
                type="email"
                name="email"
                maxlength="150"
                required
                placeholder="Enter your email address"
                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
            >

            <label>Create Password</label>

            <input
                type="password"
                name="password"
                minlength="12"
                required
                autocomplete="new-password"
                placeholder="Minimum 12 characters"
            >

            <p class="hint">
                Use a strong password containing uppercase,
                lowercase, numbers and special characters.
            </p>

            <label>Confirm Password</label>

            <input
                type="password"
                name="confirm_password"
                minlength="12"
                required
                autocomplete="new-password"
                placeholder="Enter password again"
            >

            <button type="submit">
                CREATE ADMINISTRATOR ACCOUNT
            </button>

        </form>

    <?php endif; ?>

    <div class="footer">
        &copy; <?= date('Y') ?> Beryl Digital Technologies
    </div>

</div>

</body>
</html>
