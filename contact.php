
<?php
/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| PUBLIC CONTACT AND ENQUIRY FORM
|--------------------------------------------------------------------------
*/

session_start();

require_once __DIR__ . '/config/database.php';

// Generate CSRF protection token
if (empty($_SESSION['contact_csrf_token'])) {
    $_SESSION['contact_csrf_token'] = bin2hex(random_bytes(32));
}

function contactEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Default company details
$settings = [];

try {
    $settingsStmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM site_settings
    ");

    foreach ($settingsStmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {
        $settings[$setting['setting_key']] = $setting['setting_value'];
    }
} catch (PDOException $e) {
    error_log('Contact settings error: ' . $e->getMessage());
}

$companyName = $settings['company_name'] ?? 'Beryl Digital Technologies';
$companyEmail = $settings['company_email'] ?? '';
$companyPhone = $settings['company_phone'] ?? '';
$companyAddress = $settings['company_address'] ?? '';

$successMessage = '';
$errorMessage = '';

$formData = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'company_name' => '',
    'service_interested' => '',
    'subject' => '',
    'message' => ''
];

// Process submitted enquiry
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($formData as $field => $value) {
        $formData[$field] = trim($_POST[$field] ?? '');
    }

    $csrfToken = $_POST['csrf_token'] ?? '';

    // Honeypot field: should remain empty
    $honeypot = trim($_POST['website'] ?? '');

    if (
        empty($_SESSION['contact_csrf_token']) ||
        !hash_equals($_SESSION['contact_csrf_token'], $csrfToken)
    ) {
        $errorMessage = 'Your session has expired. Please refresh the page and try again.';

    } elseif ($honeypot !== '') {

        // Silently reject automated spam submissions.
        $successMessage = 'Thank you for contacting us.';

    } else {

        $fullName = $formData['full_name'];
        $email = $formData['email'];
        $phone = $formData['phone'];
        $company = $formData['company_name'];
        $service = $formData['service_interested'];
        $subject = $formData['subject'];
        $message = $formData['message'];

        if (
            $fullName === '' ||
            $email === '' ||
            $subject === '' ||
            $message === ''
        ) {
            $errorMessage = 'Please complete all required fields.';

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Please enter a valid email address.';

        } elseif (
            strlen($fullName) > 150 ||
            strlen($email) > 150 ||
            strlen($phone) > 30 ||
            strlen($company) > 150 ||
            strlen($service) > 150 ||
            strlen($subject) > 255
        ) {
            $errorMessage = 'Some of your entries are too long. Please review the form.';

        } elseif (strlen($message) > 10000) {
            $errorMessage = 'Your message is too long. Please shorten it.';

        } else {

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO enquiries (
                        full_name,
                        email,
                        phone,
                        company_name,
                        service_interested,
                        subject,
                        message,
                        status
                    ) VALUES (
                        :full_name,
                        :email,
                        :phone,
                        :company_name,
                        :service_interested,
                        :subject,
                        :message,
                        'New'
                    )
                ");

                $stmt->execute([
                    ':full_name' => $fullName,
                    ':email' => $email,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':company_name' => $company !== '' ? $company : null,
                    ':service_interested' => $service !== '' ? $service : null,
                    ':subject' => $subject,
                    ':message' => $message
                ]);

                $successMessage = 'Thank you! Your enquiry has been submitted successfully. Our team will get back to you.';

                // Clear submitted values
                foreach ($formData as $field => $value) {
                    $formData[$field] = '';
                }

                // Rotate CSRF token after successful submission
                $_SESSION['contact_csrf_token'] = bin2hex(random_bytes(32));

            } catch (PDOException $e) {
                error_log('Enquiry submission error: ' . $e->getMessage());

                $errorMessage = 'We could not submit your enquiry at this time. Please try again later.';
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

    <title>Contact Us | <?= contactEscape($companyName) ?></title>

    <meta name="description" content="Contact Beryl Digital Technologies for technology solutions, software development, IT consultancy and digital transformation services.">

    <style>
        :root {
            --navy: #101c32;
            --navy-light: #172b49;
            --cyan: #20b9e6;
            --white: #ffffff;
            --light: #f4f7fb;
            --text: #526176;
            --border: #e1e7ef;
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
            line-height: 1.7;
        }

        a {
            text-decoration: none;
        }

        .header {
            background: var(--navy);
            padding: 18px 7%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            color: white;
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .brand span {
            display: block;
            color: var(--cyan);
            font-size: 10px;
            letter-spacing: 3px;
        }

        .header a.back {
            color: white;
            border: 1px solid rgba(255,255,255,.35);
            padding: 9px 18px;
            border-radius: 5px;
        }

        .hero {
            background: linear-gradient(120deg, var(--navy), var(--navy-light));
            color: white;
            padding: 65px 7%;
            text-align: center;
        }

        .hero h1 {
            font-size: clamp(30px, 5vw, 45px);
            margin-bottom: 12px;
        }

        .hero p {
            color: #d0dceb;
            max-width: 650px;
            margin: auto;
        }

        .container {
            width: 86%;
            max-width: 1150px;
            margin: 55px auto;
        }

        .contact-grid {
            display: grid;
            grid-template-columns: 0.8fr 1.2fr;
            gap: 30px;
            align-items: start;
        }

        .contact-info,
        .form-card {
            background: white;
            padding: 32px;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(16, 28, 50, .06);
        }

        .contact-info {
            background: var(--navy);
            color: white;
        }

        .contact-info h2,
        .form-card h2 {
            margin-bottom: 15px;
        }

        .contact-info p {
            color: #d2deed;
            margin-bottom: 25px;
        }

        .info-item {
            margin-bottom: 22px;
            overflow-wrap: anywhere;
        }

        .info-item strong {
            display: block;
            color: var(--cyan);
            margin-bottom: 4px;
        }

        .info-item a {
            color: white;
        }

        .form-card > p {
            color: var(--text);
            margin-bottom: 25px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            font-weight: 600;
            margin-bottom: 7px;
            font-size: 14px;
        }

        label span {
            color: #d83d3d;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-family: inherit;
            font-size: 14px;
            outline: none;
            background: white;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: var(--cyan);
            box-shadow: 0 0 0 3px rgba(32, 185, 230, .12);
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        .submit-btn {
            border: none;
            background: var(--cyan);
            color: var(--navy);
            padding: 14px 28px;
            font-size: 15px;
            font-weight: 700;
            border-radius: 6px;
            cursor: pointer;
            transition: .2s;
        }

        .submit-btn:hover {
            background: #12a6d2;
            color: white;
        }

        .alert {
            padding: 14px 17px;
            border-radius: 6px;
            margin-bottom: 22px;
        }

        .success {
            background: #e5f7ed;
            color: #176b3b;
            border: 1px solid #b8e7ca;
        }

        .error {
            background: #fff0f0;
            color: #a12626;
            border: 1px solid #f1c3c3;
        }

        .footer {
            background: var(--navy);
            color: #cbd5e1;
            padding: 25px 7%;
            text-align: center;
            font-size: 13px;
        }

        /* Hidden spam trap */
        .website-field {
            position: absolute;
            left: -9999px;
            width: 1px;
            height: 1px;
            overflow: hidden;
        }

        @media (max-width: 800px) {
            .contact-grid {
                grid-template-columns: 1fr;
            }

            .container {
                width: 92%;
                margin: 30px auto;
            }
        }

        @media (max-width: 550px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .contact-info,
            .form-card {
                padding: 23px;
            }

            .hero {
                padding: 45px 6%;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <a href="index.php" class="brand">
        BERYL
        <span>DIGITAL TECHNOLOGIES</span>
    </a>

    <a href="index.php" class="back">← Back to Home</a>
</header>

<section class="hero">
    <h1>Let's Talk About Technology</h1>

    <p>
        You have a project, an idea or a technology challenge?
        Get in touch with our team. We would be glad to hear from you and plan on how we can grow together.
    </p>
</section>

<main class="container">

    <div class="contact-grid">

        <aside class="contact-info">

            <h2>Get in Touch with us</h2>

            <p>
                Reach out to us and let's explore how technology
                can help move your business forward.
            </p>

            <?php if ($companyEmail !== ''): ?>
                <div class="info-item">
                    <strong>Email Address</strong>
                    <a href="mailto:<?= contactEscape($companyEmail) ?>">
                        <?= contactEscape($companyEmail) ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($companyPhone !== ''): ?>
                <div class="info-item">
                    <strong>Phone Number</strong>
                    <a href="tel:<?= contactEscape($companyPhone) ?>">
                        <?= contactEscape($companyPhone) ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($companyAddress !== ''): ?>
                <div class="info-item">
                    <strong>Our Current Location</strong>
                    <?= contactEscape($companyAddress) ?>
                </div>
            <?php endif; ?>

            <div class="info-item">
                <strong>Our Commitment</strong>
                Technology. Innovation. Digital Transformation.
            </div>

        </aside>

        <section class="form-card">

            <h2>Send us your Enquiry</h2>

            <p>
                Complete the form below with your enquiry and our team will get back to you.
                Fields marked with * are required.
            </p>

            <?php if ($successMessage !== ''): ?>
                <div class="alert success" role="status">
                    <?= contactEscape($successMessage) ?>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert error" role="alert">
                    <?= contactEscape($errorMessage) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="contact.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= contactEscape($_SESSION['contact_csrf_token']) ?>"
                >

                <div class="website-field" aria-hidden="true">
                    <label for="website">Website</label>
                    <input
                        type="text"
                        id="website"
                        name="website"
                        tabindex="-1"
                        autocomplete="off"
                    >
                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label for="full_name">Full Name <span>*</span></label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            maxlength="150"
                            value="<?= contactEscape($formData['full_name']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address <span>*</span></label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="150"
                            value="<?= contactEscape($formData['email']) ?>"
                            required
                        >
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            maxlength="30"
                            value="<?= contactEscape($formData['phone']) ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="company_name">Company / Organisation</label>
                        <input
                            type="text"
                            id="company_name"
                            name="company_name"
                            maxlength="150"
                            value="<?= contactEscape($formData['company_name']) ?>"
                        >
                    </div>

                </div>

                <div class="form-group">
                    <label for="service_interested">Service of Interest</label>

                    <select id="service_interested" name="service_interested">
                        <option value="">Select a service</option>

                        <?php
                        $services = [
                            'Website Design and Development',
                            'Software Development',
                            'IT Consultancy',
                            'Networking and Infrastructure',
                            'Cybersecurity',
                            'Digital Skills Training',
                            'ICT Support and Maintenance',
                            'Other'
                        ];
                        ?>

                        <?php foreach ($services as $serviceOption): ?>
                            <option
                                value="<?= contactEscape($serviceOption) ?>"
                                <?= $formData['service_interested'] === $serviceOption ? 'selected' : '' ?>
                            >
                                <?= contactEscape($serviceOption) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="subject">Subject <span>*</span></label>
                    <input
                        type="text"
                        id="subject"
                        name="subject"
                        maxlength="255"
                        value="<?= contactEscape($formData['subject']) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="message">Your Message <span>*</span></label>
                    <textarea
                        id="message"
                        name="message"
                        maxlength="10000"
                        required
                    ><?= contactEscape($formData['message']) ?></textarea>
                </div>

                <button type="submit" class="submit-btn">
                    Submit Your Enquiry →
                </button>

            </form>

        </section>

    </div>

</main>

<footer class="footer">
    &copy; <?= date('Y') ?> <?= contactEscape($companyName) ?>.
    All Rights Reserved.
</footer>

</body>
</html>
