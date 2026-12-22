<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| SUPER ADMINISTRATOR - ADMIN ACCOUNT MANAGEMENT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireSuperAdmin();

if (!isset($pdo) || !($pdo instanceof PDO)) {
    exit('Database connection is unavailable.');
}

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function berylAdminEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function berylAdminRedirect(): void
{
    header('Location: manage_admins.php');
    exit;
}

function berylAdminLog(PDO $pdo, string $action, string $description): void
{
    $stmt = $pdo->prepare("
        INSERT INTO activity_logs
            (admin_id, action, description, ip_address)
        VALUES
            (:admin_id, :action, :description, :ip_address)
    ");

    $stmt->execute([
        ':admin_id'   => (int)$_SESSION['admin_id'],
        ':action'     => $action,
        ':description'=> $description,
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function berylGenerateTemporaryPassword(): string
{
    return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGES
|--------------------------------------------------------------------------
*/

$successMessage = $_SESSION['admin_management_success'] ?? '';
$errorMessage = $_SESSION['admin_management_error'] ?? '';
$temporaryPassword = $_SESSION['admin_management_temporary_password'] ?? '';

unset(
    $_SESSION['admin_management_success'],
    $_SESSION['admin_management_error'],
    $_SESSION['admin_management_temporary_password']
);

/*
|--------------------------------------------------------------------------
| PROCESS FORM SUBMISSIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyAdminCsrf()) {
        $_SESSION['admin_management_error'] =
            'Your security token has expired. Please try again.';

        berylAdminRedirect();
    }

    $action = $_POST['action'] ?? '';

    try {

        /*
        |--------------------------------------------------------------------------
        | CREATE ADMINISTRATOR ACCOUNT
        |--------------------------------------------------------------------------
        */

        if ($action === 'create') {

            $fullName = trim($_POST['full_name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $role = trim($_POST['role'] ?? '');

            if ($fullName === '' || $username === '' || $email === '') {
                throw new Exception('Please complete all required fields.');
            }

            if (strlen($fullName) > 150) {
                throw new Exception('The full name is too long.');
            }

            if (!preg_match('/^[A-Za-z0-9_.-]{3,80}$/', $username)) {
                throw new Exception(
                    'Username must be 3–80 characters and may contain letters, numbers, dots, underscores and hyphens.'
                );
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                throw new Exception('Please enter a valid email address.');
            }

            if (!in_array($role, ['Administrator', 'Editor'], true)) {
                throw new Exception('Invalid account role selected.');
            }

            $check = $pdo->prepare("
                SELECT id
                FROM admin_users
                WHERE username = :username OR email = :email
                LIMIT 1
            ");

            $check->execute([
                ':username' => $username,
                ':email' => $email
            ]);

            if ($check->fetch()) {
                throw new Exception(
                    'That username or email address is already registered.'
                );
            }

            $temporaryPassword = berylGenerateTemporaryPassword();
            $passwordHash = password_hash(
                $temporaryPassword,
                PASSWORD_DEFAULT
            );

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO admin_users
                    (
                        full_name,
                        username,
                        email,
                        password_hash,
                        role,
                        is_active,
                        must_change_password
                    )
                VALUES
                    (
                        :full_name,
                        :username,
                        :email,
                        :password_hash,
                        :role,
                        1,
                        1
                    )
            ");

            $stmt->execute([
                ':full_name' => $fullName,
                ':username' => $username,
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':role' => $role
            ]);

            $newAdminId = (int)$pdo->lastInsertId();

            berylAdminLog(
                $pdo,
                'Administrator Account Created',
                "Created {$role} account for {$fullName} (Username: {$username}, ID: {$newAdminId})."
            );

            $pdo->commit();

            $_SESSION['admin_management_success'] =
                'The account was created successfully. Copy the temporary password below and share it securely with the new user.';

            $_SESSION['admin_management_temporary_password'] =
                $temporaryPassword;

            berylAdminRedirect();
        }

        /*
        |--------------------------------------------------------------------------
        | ACTIVATE OR DEACTIVATE ACCOUNT
        |--------------------------------------------------------------------------
        */

        if ($action === 'toggle_status') {

            $targetId = (int)($_POST['admin_id'] ?? 0);

            if ($targetId <= 0) {
                throw new Exception('Invalid administrator account.');
            }

            if ($targetId === (int)$_SESSION['admin_id']) {
                throw new Exception(
                    'You cannot deactivate your own account.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT id, full_name, username, role, is_active
                FROM admin_users
                WHERE id = :id
                LIMIT 1
            ");

            $stmt->execute([':id' => $targetId]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new Exception('Administrator account not found.');
            }

            if ($target['role'] === 'Super Administrator') {
                throw new Exception(
                    'Super Administrator accounts are protected.'
                );
            }

            $newStatus = ((int)$target['is_active'] === 1) ? 0 : 1;

            $stmt = $pdo->prepare("
                UPDATE admin_users
                SET is_active = :status
                WHERE id = :id
                AND role <> 'Super Administrator'
            ");

            $stmt->execute([
                ':status' => $newStatus,
                ':id' => $targetId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('The account status could not be changed.');
            }

            $statusText = $newStatus === 1 ? 'activated' : 'deactivated';

            berylAdminLog(
                $pdo,
                'Administrator Account Status Changed',
                "Account for {$target['full_name']} ({$target['username']}) was {$statusText}."
            );

            $_SESSION['admin_management_success'] =
                "The account has been {$statusText}.";

            berylAdminRedirect();
        }

        /*
        |--------------------------------------------------------------------------
        | CHANGE ACCOUNT ROLE
        |--------------------------------------------------------------------------
        */

        if ($action === 'change_role') {

            $targetId = (int)($_POST['admin_id'] ?? 0);
            $newRole = trim($_POST['role'] ?? '');

            if ($targetId <= 0) {
                throw new Exception('Invalid administrator account.');
            }

            if ($targetId === (int)$_SESSION['admin_id']) {
                throw new Exception(
                    'You cannot change your own account role.'
                );
            }

            if (!in_array($newRole, ['Administrator', 'Editor'], true)) {
                throw new Exception('Invalid role selected.');
            }

            $stmt = $pdo->prepare("
                SELECT id, full_name, username, role
                FROM admin_users
                WHERE id = :id
                LIMIT 1
            ");

            $stmt->execute([':id' => $targetId]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new Exception('Administrator account not found.');
            }

            if ($target['role'] === 'Super Administrator') {
                throw new Exception(
                    'Super Administrator accounts are protected.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE admin_users
                SET role = :role
                WHERE id = :id
                AND role <> 'Super Administrator'
            ");

            $stmt->execute([
                ':role' => $newRole,
                ':id' => $targetId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('The account role could not be changed.');
            }

            berylAdminLog(
                $pdo,
                'Administrator Role Changed',
                "Changed {$target['username']} ({$target['full_name']}) from {$target['role']} to {$newRole}."
            );

            $_SESSION['admin_management_success'] =
                'The account role has been updated.';

            berylAdminRedirect();
        }

        /*
        |--------------------------------------------------------------------------
        | RESET ACCOUNT PASSWORD
        |--------------------------------------------------------------------------
        */

        if ($action === 'reset_password') {

            $targetId = (int)($_POST['admin_id'] ?? 0);

            if ($targetId <= 0) {
                throw new Exception('Invalid administrator account.');
            }

            if ($targetId === (int)$_SESSION['admin_id']) {
                throw new Exception(
                    'Use your own password-change facility to change your password.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT id, full_name, username, role
                FROM admin_users
                WHERE id = :id
                LIMIT 1
            ");

            $stmt->execute([':id' => $targetId]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new Exception('Administrator account not found.');
            }

            if ($target['role'] === 'Super Administrator') {
                throw new Exception(
                    'Super Administrator accounts are protected.'
                );
            }

            $temporaryPassword = berylGenerateTemporaryPassword();

            $passwordHash = password_hash(
                $temporaryPassword,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                UPDATE admin_users
                SET password_hash = :password_hash,
                    must_change_password = 1
                WHERE id = :id
                AND role <> 'Super Administrator'
            ");

            $stmt->execute([
                ':password_hash' => $passwordHash,
                ':id' => $targetId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('The password could not be reset.');
            }

            berylAdminLog(
                $pdo,
                'Administrator Password Reset',
                "Reset the password for {$target['full_name']} ({$target['username']})."
            );

            $_SESSION['admin_management_success'] =
                'The password has been reset. Copy the temporary password below and share it securely with the account holder.';

            $_SESSION['admin_management_temporary_password'] =
                $temporaryPassword;

            berylAdminRedirect();
        }

        throw new Exception('Invalid management action.');

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Beryl Admin Management Error: ' . $e->getMessage());

        $_SESSION['admin_management_error'] =
            $e instanceof PDOException
                ? 'The operation could not be completed. Please check that the username and email are unique.'
                : $e->getMessage();

        berylAdminRedirect();
    }
}

/*
|--------------------------------------------------------------------------
| FETCH ADMINISTRATOR ACCOUNTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id,
        full_name,
        username,
        email,
        role,
        is_active,
        must_change_password,
        last_login,
        created_at
    FROM admin_users
    ORDER BY
        CASE role
            WHEN 'Super Administrator' THEN 1
            WHEN 'Administrator' THEN 2
            ELSE 3
        END,
        full_name ASC
");

$administrators = $stmt->fetchAll();

$totalAccounts = count($administrators);
$activeAccounts = 0;
$inactiveAccounts = 0;

foreach ($administrators as $administrator) {
    if ((int)$administrator['is_active'] === 1) {
        $activeAccounts++;
    } else {
        $inactiveAccounts++;
    }
}

$csrfToken = adminCsrfToken();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Administrators | Beryl Digital Technologies</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f3f5f9;
            color: #263247;
            font-family: Arial, Helvetica, sans-serif;
        }

        .topbar {
            background: #17243b;
            color: #fff;
            padding: 20px 5%;
        }

        .topbar h1 {
            margin: 0;
            font-size: 23px;
        }

        .topbar p {
            margin: 7px 0 0;
            color: #cbd5e1;
            font-size: 13px;
        }

        .container {
            width: 94%;
            max-width: 1250px;
            margin: 28px auto;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #2457a6;
            text-decoration: none;
            font-weight: bold;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card,
        .panel {
            background: #fff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 14px rgba(20, 35, 60, .06);
        }

        .stat-card span {
            display: block;
            color: #64748b;
            font-size: 13px;
        }

        .stat-card strong {
            display: block;
            margin-top: 8px;
            font-size: 27px;
            color: #17243b;
        }

        .panel {
            margin-bottom: 24px;
        }

        .panel h2 {
            margin: 0 0 18px;
            font-size: 19px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }

        .field label {
            display: block;
            margin-bottom: 7px;
            font-size: 13px;
            font-weight: bold;
        }

        .field input,
        .field select {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #fff;
            font-size: 14px;
        }

        button {
            border: 0;
            border-radius: 6px;
            padding: 10px 13px;
            cursor: pointer;
            font-weight: bold;
            font-size: 12px;
        }

        button:hover {
            opacity: .88;
        }

        .btn-primary {
            background: #2457a6;
            color: #fff;
        }

        .btn-success {
            background: #16834a;
            color: #fff;
        }

        .btn-warning {
            background: #b7791f;
            color: #fff;
        }

        .btn-danger {
            background: #b42318;
            color: #fff;
        }

        .btn-secondary {
            background: #475569;
            color: #fff;
        }

        .submit-row {
            margin-top: 18px;
        }

        .message {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .success {
            background: #e8f7ee;
            color: #166534;
            border: 1px solid #bbebcc;
        }

        .error {
            background: #fff0ef;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .temporary-password {
            display: block;
            margin-top: 10px;
            padding: 12px;
            background: #fff;
            border: 1px dashed #16834a;
            border-radius: 6px;
            color: #17243b;
            font-family: monospace;
            font-size: 16px;
            word-break: break-all;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 13px 11px;
            border-bottom: 1px solid #e5eaf1;
            text-align: left;
            vertical-align: middle;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
            font-size: 12px;
        }

        .role-badge,
        .status-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .role-super {
            background: #eee8ff;
            color: #6335a5;
        }

        .role-admin {
            background: #e6efff;
            color: #2457a6;
        }

        .role-editor {
            background: #e5f7f2;
            color: #08765b;
        }

        .status-active {
            background: #e8f7ee;
            color: #166534;
        }

        .status-inactive {
            background: #feeceb;
            color: #991b1b;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
            align-items: center;
        }

        .actions form {
            margin: 0;
        }

        .role-form {
            display: flex;
            gap: 6px;
        }

        .role-form select {
            max-width: 135px;
            padding: 7px;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
        }

        .protected {
            color: #6335a5;
            font-size: 12px;
            font-weight: bold;
        }

        .notice {
            margin-top: 14px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.6;
        }

        @media (max-width: 700px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .container {
                width: 92%;
                margin-top: 20px;
            }

            .panel {
                padding: 17px;
            }

            .topbar {
                padding: 18px 4%;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <h1>Beryl Digital Technologies</h1>
    <p>Super Administrator Control Panel</p>
</header>

<main class="container">

    <a href="dashboard.php" class="back-link">
        &larr; Back to Dashboard
    </a>

    <?php if ($successMessage !== ''): ?>
        <div class="message success">
            <?= berylAdminEscape($successMessage) ?>

            <?php if ($temporaryPassword !== ''): ?>
                <strong class="temporary-password">
                    <?= berylAdminEscape($temporaryPassword) ?>
                </strong>
                <p>
                    Copy this password now. It will not be displayed again.
                    Share it with the account holder through a secure channel.
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="message error">
            <?= berylAdminEscape($errorMessage) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <span>Total Accounts</span>
            <strong><?= $totalAccounts ?></strong>
        </div>

        <div class="stat-card">
            <span>Active Accounts</span>
            <strong><?= $activeAccounts ?></strong>
        </div>

        <div class="stat-card">
            <span>Inactive Accounts</span>
            <strong><?= $inactiveAccounts ?></strong>
        </div>

    </section>

    <section class="panel">

        <h2>Create an Administrator Account</h2>

        <form method="POST" action="manage_admins.php">

            <input type="hidden" name="csrf_token"
                   value="<?= berylAdminEscape($csrfToken) ?>">

            <input type="hidden" name="action" value="create">

            <div class="form-grid">

                <div class="field">
                    <label for="full_name">Full Name</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="field">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        minlength="3"
                        maxlength="80"
                        pattern="[A-Za-z0-9_.-]+"
                        required
                    >
                </div>

                <div class="field">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="field">
                    <label for="role">Account Role</label>
                    <select id="role" name="role" required>
                        <option value="Administrator">Administrator</option>
                        <option value="Editor">Editor</option>
                    </select>
                </div>

            </div>

            <div class="submit-row">
                <button type="submit" class="btn-primary">
                    Create Account
                </button>
            </div>

            <p class="notice">
                A secure temporary password will be generated automatically.
                The new account will be marked as requiring a password change.
            </p>

        </form>

    </section>

    <section class="panel">

        <h2>Administrator Accounts</h2>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Created</th>
                        <th>Management</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($administrators as $administrator): ?>

                    <?php
                        $isProtected =
                            $administrator['role'] === 'Super Administrator';

                        $isCurrentUser =
                            (int)$administrator['id'] === (int)$_SESSION['admin_id'];
                    ?>

                    <tr>

                        <td>
                            <strong>
                                <?= berylAdminEscape($administrator['full_name']) ?>
                            </strong>

                            <?php if ($isCurrentUser): ?>
                                <br>
                                <small>You</small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= berylAdminEscape($administrator['username']) ?>
                        </td>

                        <td>
                            <?= berylAdminEscape($administrator['email']) ?>
                        </td>

                        <td>

                            <?php if ($administrator['role'] === 'Super Administrator'): ?>
                                <span class="role-badge role-super">
                                    Super Administrator
                                </span>
                            <?php elseif ($administrator['role'] === 'Administrator'): ?>
                                <span class="role-badge role-admin">
                                    Administrator
                                </span>
                            <?php else: ?>
                                <span class="role-badge role-editor">
                                    Editor
                                </span>
                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ((int)$administrator['is_active'] === 1): ?>
                                <span class="status-badge status-active">
                                    Active
                                </span>
                            <?php else: ?>
                                <span class="status-badge status-inactive">
                                    Inactive
                                </span>
                            <?php endif; ?>

                        </td>

                        <td>
                            <?= $administrator['last_login']
                                ? berylAdminEscape($administrator['last_login'])
                                : 'Never' ?>
                        </td>

                        <td>
                            <?= berylAdminEscape($administrator['created_at']) ?>
                        </td>

                        <td>

                            <?php if ($isProtected): ?>

                                <span class="protected">
                                    Protected Account
                                </span>

                            <?php elseif ($isCurrentUser): ?>

                                <span class="protected">
                                    Your Account
                                </span>

                            <?php else: ?>

                                <div class="actions">

                                    <form method="POST" action="manage_admins.php">

                                        <input type="hidden" name="csrf_token"
                                               value="<?= berylAdminEscape($csrfToken) ?>">

                                        <input type="hidden" name="action"
                                               value="toggle_status">

                                        <input type="hidden" name="admin_id"
                                               value="<?= (int)$administrator['id'] ?>">

                                        <?php if ((int)$administrator['is_active'] === 1): ?>

                                            <button type="submit"
                                                    class="btn-danger"
                                                    onclick="return confirm('Deactivate this account?');">
                                                Deactivate
                                            </button>

                                        <?php else: ?>

                                            <button type="submit"
                                                    class="btn-success"
                                                    onclick="return confirm('Activate this account?');">
                                                Activate
                                            </button>

                                        <?php endif; ?>

                                    </form>

                                    <form method="POST"
                                          action="manage_admins.php"
                                          class="role-form">

                                        <input type="hidden" name="csrf_token"
                                               value="<?= berylAdminEscape($csrfToken) ?>">

                                        <input type="hidden" name="action"
                                               value="change_role">

                                        <input type="hidden" name="admin_id"
                                               value="<?= (int)$administrator['id'] ?>">

                                        <select name="role" required>

                                            <option value="Administrator"
                                                <?= $administrator['role'] === 'Administrator' ? 'selected' : '' ?>>
                                                Administrator
                                            </option>

                                            <option value="Editor"
                                                <?= $administrator['role'] === 'Editor' ? 'selected' : '' ?>>
                                                Editor
                                            </option>

                                        </select>

                                        <button type="submit" class="btn-secondary">
                                            Update Role
                                        </button>

                                    </form>

                                    <form method="POST" action="manage_admins.php">

                                        <input type="hidden" name="csrf_token"
                                               value="<?= berylAdminEscape($csrfToken) ?>">

                                        <input type="hidden" name="action"
                                               value="reset_password">

                                        <input type="hidden" name="admin_id"
                                               value="<?= (int)$administrator['id'] ?>">

                                        <button type="submit"
                                                class="btn-warning"
                                                onclick="return confirm('Reset this account password?');">
                                            Reset Password
                                        </button>

                                    </form>

                                </div>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($administrators)): ?>
                    <tr>
                        <td colspan="8">No administrator accounts found.</td>
                    </tr>
                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="notice">
            Super Administrator accounts are protected from changes through
            this page. Password hashes are never displayed.
        </p>

    </section>

</main>

</body>
</html>