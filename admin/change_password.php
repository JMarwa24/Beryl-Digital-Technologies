
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| FORCED ADMINISTRATOR PASSWORD CHANGE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyAdminCsrf()) {

        $error = 'Your security token is invalid. Please refresh the page.';

    } else {

        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($newPassword === '' || $confirmPassword === '') {

            $error = 'Please complete both password fields.';

        } elseif (strlen($newPassword) < 12) {

            $error = 'Your new password must contain at least 12 characters.';

        } elseif ($newPassword !== $confirmPassword) {

            $error = 'The two passwords do not match.';

        } else {

            try {

                $passwordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    UPDATE admin_users
                    SET
                        password_hash = :password_hash,
                        must_change_password = 0
                    WHERE id = :id
                    AND is_active = 1
                ");

                $stmt->execute([
                    ':password_hash' => $passwordHash,
                    ':id' => (int)$_SESSION['admin_id']
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception(
                        'Your password could not be updated. Please contact the Super Administrator.'
                    );
                }

                $log = $pdo->prepare("
                    INSERT INTO activity_logs
                        (admin_id, action, description, ip_address)
                    VALUES
                        (:admin_id, :action, :description, :ip)
                ");

                $log->execute([
                    ':admin_id' => (int)$_SESSION['admin_id'],
                    ':action' => 'Administrator Password Changed',
                    ':description' => 'Administrator successfully changed their password.',
                    ':ip' => $_SERVER['REMOTE_ADDR'] ?? null
                ]);

                $pdo->commit();

                $_SESSION['admin_must_change_password'] = 0;

                unset($_SESSION['admin_csrf_token']);

                header('Location: dashboard.php');
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Beryl Password Change Error: ' . $e->getMessage()
                );

                $error = 'The password could not be changed. Please try again.';
            }
        }
    }
}

$csrfToken = adminCsrfToken();

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Change Password | Beryl Digital Technologies</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: linear-gradient(135deg, #101c32, #183b5c);
    font-family: Arial, sans-serif;
}

.container {
    width: 100%;
    max-width: 460px;
    background: #fff;
    padding: 35px;
    border-radius: 14px;
    box-shadow: 0 15px 45px rgba(0,0,0,.25);
}

h1 {
    margin: 0 0 10px;
    color: #14243b;
    font-size: 25px;
}

.description {
    color: #64748b;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 25px;
}

label {
    display: block;
    margin: 18px 0 7px;
    font-weight: bold;
    font-size: 14px;
    color: #334155;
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
    border-color: #087fba;
}

button {
    width: 100%;
    margin-top: 25px;
    padding: 14px;
    border: none;
    border-radius: 7px;
    background: #087fba;
    color: #fff;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #075f91;
}

.message {
    padding: 12px;
    margin-bottom: 18px;
    border-radius: 7px;
    font-size: 13px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.security-note {
    margin-top: 20px;
    padding: 12px;
    background: #f1f5f9;
    border-radius: 7px;
    color: #475569;
    font-size: 12px;
    line-height: 1.6;
}
</style>

</head>

<body>

<div class="container">

    <h1>Change Your Password</h1>

    <p class="description">
        Welcome, <?= htmlspecialchars(
            $_SESSION['admin_name'] ?? 'Administrator',
            ENT_QUOTES,
            'UTF-8'
        ) ?>.

        Your account requires a new password before you can access the
        administration dashboard.
    </p>

    <?php if ($error !== ''): ?>

        <div class="message error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="change_password.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
        >

        <label for="new_password">New Password</label>

        <input
            type="password"
            id="new_password"
            name="new_password"
            minlength="12"
            autocomplete="new-password"
            required
            placeholder="Enter your new password"
        >

        <label for="confirm_password">Confirm New Password</label>

        <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            minlength="12"
            autocomplete="new-password"
            required
            placeholder="Re-enter your new password"
        >

        <button type="submit">
            SAVE NEW PASSWORD
        </button>

    </form>

    <div class="security-note">
        Your password must contain at least 12 characters.
        Do not share your password with anyone.
    </div>

</div>

</body>
</html>
