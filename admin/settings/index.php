
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| WEBSITE SETTINGS MANAGEMENT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

requireSuperAdmin();

function settingsEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| SETTINGS DEFINITIONS
|--------------------------------------------------------------------------
*/

$settingsDefinitions = [

    'site_name' => [
        'group' => 'general',
        'label' => 'Company Name',
        'default' => 'Beryl Digital Technologies'
    ],

    'site_tagline' => [
        'group' => 'general',
        'label' => 'Company Tagline',
        'default' => ''
    ],

    'company_description' => [
        'group' => 'general',
        'label' => 'Company Description',
        'default' => ''
    ],

    'contact_email' => [
        'group' => 'contact',
        'label' => 'Official Email',
        'default' => ''
    ],

    'contact_phone' => [
        'group' => 'contact',
        'label' => 'Telephone',
        'default' => ''
    ],

    'contact_address' => [
        'group' => 'contact',
        'label' => 'Physical Address',
        'default' => ''
    ],

    'facebook_url' => [
        'group' => 'social',
        'label' => 'Facebook URL',
        'default' => ''
    ],

    'linkedin_url' => [
        'group' => 'social',
        'label' => 'LinkedIn URL',
        'default' => ''
    ],

    'instagram_url' => [
        'group' => 'social',
        'label' => 'Instagram URL',
        'default' => ''
    ],

    'x_url' => [
        'group' => 'social',
        'label' => 'X / Twitter URL',
        'default' => ''
    ],

    'homepage_title' => [
        'group' => 'seo',
        'label' => 'Homepage SEO Title',
        'default' => 'Beryl Digital Technologies'
    ],

    'meta_description' => [
        'group' => 'seo',
        'label' => 'Meta Description',
        'default' => ''
    ],

    'meta_keywords' => [
        'group' => 'seo',
        'label' => 'Meta Keywords',
        'default' => ''
    ],

    'footer_text' => [
        'group' => 'footer',
        'label' => 'Footer Copyright Text',
        'default' => 'Beryl Digital Technologies. All Rights Reserved.'
    ],

    'maintenance_mode' => [
        'group' => 'general',
        'label' => 'Maintenance Mode',
        'default' => '0'
    ]
];

/*
|--------------------------------------------------------------------------
| DEFAULT SETTINGS
|--------------------------------------------------------------------------
*/

$settings = [];

foreach ($settingsDefinitions as $key => $definition) {
    $settings[$key] = $definition['default'];
}

/*
|--------------------------------------------------------------------------
| LOAD SAVED SETTINGS
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM site_settings
    ");

    foreach ($stmt->fetchAll() as $row) {

        if (array_key_exists(
            $row['setting_key'],
            $settingsDefinitions
        )) {
            $settings[$row['setting_key']] =
                $row['setting_value'];
        }
    }

} catch (PDOException $e) {

    error_log('Website Settings Load Error: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to load website settings.');
}

/*
|--------------------------------------------------------------------------
| SAVE SETTINGS
|--------------------------------------------------------------------------
*/

$successMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyAdminCsrf()) {

        $errorMessage = 'Your security token is invalid. Please refresh the page and try again.';

    } else {

        $submitted = [];

        foreach ($settingsDefinitions as $key => $definition) {

            $value = $_POST[$key] ?? '';

            if ($key === 'maintenance_mode') {
                $value = isset($_POST[$key]) ? '1' : '0';
            }

            $submitted[$key] = trim((string)$value);
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATE EMAIL
        |--------------------------------------------------------------------------
        */

        if (
            $submitted['contact_email'] !== '' &&
            !filter_var(
                $submitted['contact_email'],
                FILTER_VALIDATE_EMAIL
            )
        ) {

            $errorMessage = 'Please enter a valid company email address.';
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATE SOCIAL MEDIA URLS
        |--------------------------------------------------------------------------
        */

        if ($errorMessage === '') {

            $socialFields = [
                'facebook_url',
                'linkedin_url',
                'instagram_url',
                'x_url'
            ];

            foreach ($socialFields as $field) {

                if (
                    $submitted[$field] !== '' &&
                    (
                        !filter_var(
                            $submitted[$field],
                            FILTER_VALIDATE_URL
                        ) ||
                        !in_array(
                            strtolower(
                                (string)parse_url(
                                    $submitted[$field],
                                    PHP_URL_SCHEME
                                )
                            ),
                            ['http', 'https'],
                            true
                        )
                    )
                ) {

                    $errorMessage =
                        'Please enter a valid HTTP or HTTPS URL for ' .
                        $settingsDefinitions[$field]['label'] . '.';

                    break;
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | SAVE TO DATABASE
        |--------------------------------------------------------------------------
        */

        if ($errorMessage === '') {

            try {

                $pdo->beginTransaction();

                $saveStatement = $pdo->prepare("
                    INSERT INTO site_settings
                    (
                        setting_key,
                        setting_value,
                        setting_group
                    )
                    VALUES
                    (
                        :setting_key,
                        :setting_value,
                        :setting_group
                    )
                    ON DUPLICATE KEY UPDATE
                        setting_value = VALUES(setting_value),
                        setting_group = VALUES(setting_group)
                ");

                foreach ($settingsDefinitions as $key => $definition) {

                    $saveStatement->execute([
                        ':setting_key' => $key,
                        ':setting_value' => $submitted[$key],
                        ':setting_group' => $definition['group']
                    ]);
                }

                $pdo->commit();

                header('Location: index.php?saved=1');
                exit;

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Website Settings Save Error: ' .
                    $e->getMessage()
                );

                $errorMessage =
                    'Unable to save website settings. Please try again.';
            }
        }

        if ($errorMessage !== '') {
            $settings = array_merge($settings, $submitted);
        }
    }
}

if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $successMessage = 'Website settings have been saved successfully.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Website Settings | Beryl Digital Technologies</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f5f9;
    color: #1e293b;
}

.container {
    max-width: 1150px;
    margin: auto;
    padding: 30px;
}

.topbar {
    background: #101c32;
    color: white;
    padding: 23px 28px;
    border-radius: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.topbar h2 {
    margin: 0 0 7px;
}

.topbar p {
    margin: 0;
    font-size: 13px;
    color: #cbd5e1;
}

.back-link {
    background: #087fba;
    color: white;
    text-decoration: none;
    padding: 11px 16px;
    border-radius: 6px;
    font-size: 13px;
    white-space: nowrap;
}

.notice {
    padding: 14px 18px;
    border-radius: 7px;
    margin-bottom: 20px;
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

.settings-section {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 22px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.settings-section h3 {
    margin: 0 0 8px;
    color: #101c32;
}

.section-description {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 23px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-weight: bold;
    font-size: 13px;
    margin-bottom: 8px;
}

input,
textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
    font-family: inherit;
}

textarea {
    resize: vertical;
    min-height: 100px;
}

input:focus,
textarea:focus {
    outline: none;
    border-color: #087fba;
    box-shadow: 0 0 0 2px rgba(8,127,186,.1);
}

.checkbox-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px;
    background: #fff7ed;
    border-radius: 7px;
}

.checkbox-row input {
    width: auto;
}

.checkbox-row label {
    margin: 0;
}

.warning {
    color: #9a3412;
    font-size: 12px;
    margin-top: 12px;
}

.actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-bottom: 35px;
}

.save-button {
    border: none;
    background: #087fba;
    color: white;
    padding: 14px 25px;
    border-radius: 6px;
    font-weight: bold;
    font-size: 14px;
    cursor: pointer;
}

.save-button:hover {
    background: #056493;
}

.footer-note {
    text-align: center;
    color: #94a3b8;
    font-size: 12px;
    padding: 20px;
}

@media(max-width: 700px) {

    .container {
        padding: 15px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .settings-section {
        padding: 18px;
    }
}

</style>

</head>

<body>

<div class="container">

    <div class="topbar">

        <div>
            <h2>Website Settings</h2>
            <p>Manage Beryl Digital Technologies website configuration.</p>
        </div>

        <a href="../dashboard.php" class="back-link">
            Back to Dashboard
        </a>

    </div>

    <?php if ($successMessage): ?>

        <div class="notice success">
            <?= settingsEscape($successMessage) ?>
        </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

        <div class="notice error">
            <?= settingsEscape($errorMessage) ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="index.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= settingsEscape(adminCsrfToken()) ?>"
        >

        <!-- GENERAL SETTINGS -->

        <div class="settings-section">

            <h3>General Company Information</h3>

            <div class="section-description">
                Configure the basic identity and description of your company.
            </div>

            <div class="form-grid">

                <div class="form-group">
                    <label>Company Name</label>

                    <input
                        type="text"
                        name="site_name"
                        maxlength="200"
                        value="<?= settingsEscape($settings['site_name']) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Company Tagline</label>

                    <input
                        type="text"
                        name="site_tagline"
                        maxlength="255"
                        value="<?= settingsEscape($settings['site_tagline']) ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Company Description</label>

                    <textarea
                        name="company_description"
                    ><?= settingsEscape($settings['company_description']) ?></textarea>
                </div>

            </div>

        </div>

        <!-- CONTACT SETTINGS -->

        <div class="settings-section">

            <h3>Contact Information</h3>

            <div class="section-description">
                Manage the official contact information displayed on your website.
            </div>

            <div class="form-grid">

                <div class="form-group">
                    <label>Official Email Address</label>

                    <input
                        type="email"
                        name="contact_email"
                        value="<?= settingsEscape($settings['contact_email']) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Telephone Number</label>

                    <input
                        type="text"
                        name="contact_phone"
                        value="<?= settingsEscape($settings['contact_phone']) ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Physical Address</label>

                    <textarea
                        name="contact_address"
                    ><?= settingsEscape($settings['contact_address']) ?></textarea>
                </div>

            </div>

        </div>

        <!-- SOCIAL MEDIA -->

        <div class="settings-section">

            <h3>Social Media Links</h3>

            <div class="section-description">
                Add your official social media profile addresses.
            </div>

            <div class="form-grid">

                <?php
                $socialFields = [
                    'facebook_url',
                    'linkedin_url',
                    'instagram_url',
                    'x_url'
                ];
                ?>

                <?php foreach ($socialFields as $field): ?>

                    <div class="form-group">

                        <label>
                            <?= settingsEscape(
                                $settingsDefinitions[$field]['label']
                            ) ?>
                        </label>

                        <input
                            type="url"
                            name="<?= settingsEscape($field) ?>"
                            value="<?= settingsEscape($settings[$field]) ?>"
                            placeholder="https://"
                        >

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

        <!-- SEO SETTINGS -->

        <div class="settings-section">

            <h3>Search Engine Optimisation (SEO)</h3>

            <div class="section-description">
                Configure the information search engines use to understand your website.
            </div>

            <div class="form-grid">

                <div class="form-group full">
                    <label>Homepage SEO Title</label>

                    <input
                        type="text"
                        name="homepage_title"
                        maxlength="255"
                        value="<?= settingsEscape($settings['homepage_title']) ?>"
                    >
                </div>

                <div class="form-group full">
                    <label>Meta Description</label>

                    <textarea
                        name="meta_description"
                        maxlength="500"
                    ><?= settingsEscape($settings['meta_description']) ?></textarea>
                </div>

                <div class="form-group full">
                    <label>Meta Keywords</label>

                    <textarea
                        name="meta_keywords"
                    ><?= settingsEscape($settings['meta_keywords']) ?></textarea>
                </div>

            </div>

        </div>

        <!-- FOOTER SETTINGS -->

        <div class="settings-section">

            <h3>Footer Settings</h3>

            <div class="section-description">
                Configure the copyright information displayed at the bottom of the website.
            </div>

            <div class="form-group">

                <label>Footer Copyright Text</label>

                <input
                    type="text"
                    name="footer_text"
                    maxlength="500"
                    value="<?= settingsEscape($settings['footer_text']) ?>"
                >

            </div>

        </div>

        <!-- MAINTENANCE SETTINGS -->

        <div class="settings-section">

            <h3>Website Maintenance</h3>

            <div class="section-description">
                Store your preferred website maintenance status.
            </div>

            <div class="checkbox-row">

                <input
                    type="checkbox"
                    name="maintenance_mode"
                    id="maintenance_mode"
                    value="1"
                    <?= $settings['maintenance_mode'] === '1' ? 'checked' : '' ?>
                >

                <label for="maintenance_mode">
                    Enable Maintenance Mode
                </label>

            </div>

            <div class="warning">
                Important: This setting is stored but does not yet disable public website access.
                We will connect the maintenance functionality separately after testing.
            </div>

        </div>

        <div class="actions">

            <button type="submit" class="save-button">
                Save Website Settings
            </button>

        </div>

    </form>

    <div class="footer-note">
        Beryl Digital Technologies &copy; <?= date('Y') ?>
        | Website Administration
    </div>

</div>

</body>
</html>
