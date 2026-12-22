
<?php
require_once __DIR__ . '/config/database.php';

/*
|--------------------------------------------------------------------------
| BERYL DIGITAL TECHNOLOGIES
| MODERN CORPORATE HOMEPAGE
|--------------------------------------------------------------------------
*/

function berylEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function berylImagePath($path): string
{
    $path = trim((string)($path ?? ''));

    if ($path === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $path)) {
        return filter_var($path, FILTER_VALIDATE_URL) ? $path : '';
    }

    if (str_contains($path, '..') || str_starts_with($path, '//')) {
        return '';
    }

    return $path;
}

function berylArticleSummary($summary, int $limit = 155): string
{
    $summary = trim(strip_tags((string)($summary ?? '')));

    if ($summary === '') {
        return 'Discover the latest updates, insights and developments from Beryl Digital Technologies.';
    }

    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($summary, 0, $limit, '...', 'UTF-8');
    }

    if (strlen($summary) > $limit) {
        return substr($summary, 0, $limit) . '...';
    }

    return $summary;
}

/*
|--------------------------------------------------------------------------
| DEFAULT COMPANY SETTINGS
|--------------------------------------------------------------------------
*/

$settings = [
    // Legacy keys retained for compatibility with the existing homepage.
    'company_name' => 'Beryl Digital Technologies',
    'tagline' => 'Technology. Innovation. Digital Transformation.',
    'company_email' => 'info@beryl.co.ke',
    'company_phone' => '',
    'company_address' => 'Nairobi, Kenya',
    'website_url' => '',
    'logo' => '',
    'facebook_url' => '',
    'instagram_url' => '',
    'linkedin_url' => '',
    'twitter_url' => '',
    'footer_text' => 'Technology that moves your business forward.',

    // Keys used by the new Website Settings page.
    'site_name' => '',
    'site_tagline' => '',
    'company_description' => '',
    'contact_email' => '',
    'contact_phone' => '',
    'contact_address' => '',
    'x_url' => '',
    'homepage_title' => '',
    'meta_description' => '',
    'meta_keywords' => '',
    'maintenance_mode' => '0'
];

/*
|--------------------------------------------------------------------------
| LOAD WEBSITE SETTINGS
|--------------------------------------------------------------------------
*/

try {
    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM site_settings
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {
        $key = (string)($setting['setting_key'] ?? '');
        $value = (string)($setting['setting_value'] ?? '');

        if (array_key_exists($key, $settings)) {
            $settings[$key] = $value;
        }
    }
} catch (PDOException $e) {
    error_log('Beryl homepage settings error: ' . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| MAP NEW SETTINGS KEYS TO THE EXISTING HOMEPAGE VARIABLES
|--------------------------------------------------------------------------
*/

$settingAliases = [
    'site_name' => 'company_name',
    'site_tagline' => 'tagline',
    'contact_email' => 'company_email',
    'contact_phone' => 'company_phone',
    'contact_address' => 'company_address',
    'x_url' => 'twitter_url'
];

foreach ($settingAliases as $newKey => $legacyKey) {
    if (trim((string)$settings[$newKey]) !== '') {
        $settings[$legacyKey] = $settings[$newKey];
    }
}

/*
|--------------------------------------------------------------------------
| COMPANY DETAILS
|--------------------------------------------------------------------------
*/

$companyName = trim((string)$settings['company_name']);
$tagline = trim((string)$settings['tagline']);
$companyEmail = trim((string)$settings['company_email']);
$companyPhone = trim((string)$settings['company_phone']);
$companyAddress = trim((string)$settings['company_address']);
$footerText = trim((string)$settings['footer_text']);
$companyDescription = trim((string)$settings['company_description']);
$homepageTitle = trim((string)$settings['homepage_title']);
$metaDescription = trim((string)$settings['meta_description']);
$metaKeywords = trim((string)$settings['meta_keywords']);

if ($homepageTitle === '') {
    $homepageTitle = $companyName . ' | Technology & Digital Transformation';
}

if ($metaDescription === '') {
    $metaDescription = $companyName . ' provides technology solutions, software development, web development, IT consultancy, cybersecurity and digital skills training in Kenya.';
}

if ($metaKeywords === '') {
    $metaKeywords = 'Beryl Digital Technologies, software development, website development, cybersecurity, IT consultancy, digital transformation, technology training, Kenya';
}

$companyLogo = berylImagePath($settings['logo']);

// Use the locally saved Beryl logo whenever no logo has been set in Website Settings.
if ($companyLogo === '') {
    $companyLogo = 'assets/images/Beryl_Digital_Technologies_Logo.png';
}

$phoneLink = preg_replace('/[^0-9+]/', '', $companyPhone);

/*
|--------------------------------------------------------------------------
| LOAD ACTIVE SERVICES
|--------------------------------------------------------------------------
*/

$services = [];

try {
    $stmt = $pdo->query("
        SELECT *
        FROM services
        WHERE is_active = 1
        ORDER BY display_order ASC, id DESC
        LIMIT 6
    ");

    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Beryl homepage services error: ' . $e->getMessage());
}

$hasDatabaseServices = !empty($services);

/*
|--------------------------------------------------------------------------
| LOAD FEATURED PROJECTS
|--------------------------------------------------------------------------
*/

$projects = [];

try {
    $stmt = $pdo->query("
        SELECT *
        FROM projects
        WHERE is_published = 1
        ORDER BY is_featured DESC, completion_date DESC
        LIMIT 3
    ");

    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Beryl homepage projects error: ' . $e->getMessage());
}

$hasDatabaseProjects = !empty($projects);

/*
|--------------------------------------------------------------------------
| LOAD TRAINING PROGRAMMES
|--------------------------------------------------------------------------
*/

$trainingProgrammes = [];

try {
    $stmt = $pdo->query("
        SELECT *
        FROM training_programmes
        WHERE status IN ('Upcoming', 'Ongoing')
        ORDER BY start_date ASC, id DESC
        LIMIT 3
    ");

    $trainingProgrammes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Beryl homepage training error: ' . $e->getMessage());
}

$hasDatabaseTrainingProgrammes = !empty($trainingProgrammes);

/*
|--------------------------------------------------------------------------
| LOAD PUBLISHED ARTICLES
|--------------------------------------------------------------------------
*/

$articles = [];

try {
    $stmt = $pdo->prepare("
        SELECT
            id,
            title,
            slug,
            summary,
            featured_image,
            published_at
        FROM articles
        WHERE status = :status
          AND published_at IS NOT NULL
          AND published_at <= NOW()
        ORDER BY published_at DESC, id DESC
        LIMIT 3
    ");

    $stmt->execute([
        ':status' => 'Published'
    ]);

    $articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Beryl homepage articles error: ' . $e->getMessage());
}

$hasPublishedArticles = !empty($articles);

/*
|--------------------------------------------------------------------------
| FALLBACK SERVICES
|--------------------------------------------------------------------------
*/

if (!$services) {
    $services = [
        [
            'service_name' => 'Website Development',
            'short_description' => 'Modern, responsive and professional websites designed to strengthen your digital presence.',
            'description' => 'Modern, responsive and professional websites designed to strengthen your digital presence.',
            'icon' => 'code'
        ],
        [
            'service_name' => 'Software Solutions',
            'short_description' => 'Custom digital systems and business applications designed around your operational needs.',
            'description' => 'Custom digital systems and business applications designed around your operational needs.',
            'icon' => 'layers'
        ],
        [
            'service_name' => 'Cybersecurity',
            'short_description' => 'Practical security solutions that help protect systems, networks and digital information.',
            'description' => 'Practical security solutions that help protect systems, networks and digital information.',
            'icon' => 'shield'
        ],
        [
            'service_name' => 'Networking & IT Support',
            'short_description' => 'Reliable network infrastructure, technical support and IT consultancy.',
            'description' => 'Reliable network infrastructure, technical support and IT consultancy.',
            'icon' => 'network'
        ],
        [
            'service_name' => 'Digital Transformation',
            'short_description' => 'Helping organisations improve processes through appropriate digital technologies.',
            'description' => 'Helping organisations improve processes through appropriate digital technologies.',
            'icon' => 'workflow'
        ],
        [
            'service_name' => 'Digital Skills Training',
            'short_description' => 'Practical technology training that builds confidence and workplace-ready skills.',
            'description' => 'Practical technology training that builds confidence and workplace-ready skills.',
            'icon' => 'graduation-cap'
        ]
    ];
}

/*
|--------------------------------------------------------------------------
| FALLBACK PROJECTS
|--------------------------------------------------------------------------
*/

if (!$projects) {
    $projects = [
        [
            'project_title' => 'Business Management Systems',
            'category' => 'Software Development',
            'short_description' => 'Digital systems that support business operations and improve organisational efficiency.',
            'image' => ''
        ],
        [
            'project_title' => 'Corporate Web Platforms',
            'category' => 'Web Development',
            'short_description' => 'Professional websites and digital platforms for modern organisations.',
            'image' => ''
        ],
        [
            'project_title' => 'Network & Security Solutions',
            'category' => 'IT Infrastructure',
            'short_description' => 'Secure, reliable and well-managed technology environments.',
            'image' => ''
        ]
    ];
}

/*
|--------------------------------------------------------------------------
| FALLBACK TRAINING PROGRAMMES
|--------------------------------------------------------------------------
*/

if (!$trainingProgrammes) {
    $trainingProgrammes = [
        [
            'programme_name' => 'Digital Literacy',
            'duration' => 'Flexible learning',
            'delivery_mode' => 'Online / Physical',
            'description' => 'Build essential computer skills for learning, work and everyday digital life.'
        ],
        [
            'programme_name' => 'Web Development',
            'duration' => 'Programme based',
            'delivery_mode' => 'Practical training',
            'description' => 'Learn the foundations of building modern websites and web applications.'
        ],
        [
            'programme_name' => 'Cybersecurity Awareness',
            'duration' => 'Programme based',
            'delivery_mode' => 'Online / Physical',
            'description' => 'Understand common digital threats and develop safer technology practices.'
        ]
    ];
}

/*
|--------------------------------------------------------------------------
| SERVICE ICON MAPPING
|--------------------------------------------------------------------------
*/

function berylServiceIcon($icon, int $index): string
{
    $icon = strtolower(trim((string)$icon));

    $icons = [
        'code' => '</>',
        'layers' => '▱',
        'shield' => '◇',
        'network' => '⌘',
        'workflow' => '↗',
        'graduation-cap' => '▤',
        'website' => '</>',
        'software' => '▣',
        'cybersecurity' => '◇',
        'computer' => '▤',
        'default' => '✦'
    ];

    return $icons[$icon] ?? ['✦', '▣', '◇', '⌘', '↗', '▤'][$index % 6];
}

/*
|--------------------------------------------------------------------------
| SOCIAL MEDIA LINKS
|--------------------------------------------------------------------------
*/

$socialLinks = [
    'Facebook' => $settings['facebook_url'],
    'Instagram' => $settings['instagram_url'],
    'LinkedIn' => $settings['linkedin_url'],
    'X' => $settings['twitter_url']
];

$hasSocialLinks = false;

foreach ($socialLinks as $socialUrl) {
    if (!empty($socialUrl) && filter_var($socialUrl, FILTER_VALIDATE_URL)) {
        $hasSocialLinks = true;
        break;
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= berylEscape($homepageTitle) ?></title>

    <meta name="description" content="<?= berylEscape($metaDescription) ?>">

    <meta name="keywords" content="<?= berylEscape($metaKeywords) ?>">

    <meta name="author" content="<?= berylEscape($companyName) ?>">

    <meta name="theme-color" content="#0b1930">

    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= berylEscape($homepageTitle) ?>">
    <meta property="og:description" content="<?= berylEscape($metaDescription) ?>">

    <?php if (!empty($settings['website_url'])): ?>
        <link rel="canonical" href="<?= berylEscape(rtrim($settings['website_url'], '/') . '/') ?>">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        :root {
            --navy: #0b1930;
            --navy-2: #102744;
            --navy-3: #173b5b;
            --cyan: #20bce5;
            --cyan-dark: #079bc4;
            --white: #ffffff;
            --light: #f5f8fc;
            --text: #27364b;
            --muted: #718096;
            --border: #e5ebf2;
            --shadow: 0 18px 50px rgba(11, 25, 48, .09);
            --radius: 16px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 95px;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            color: var(--text);
            background: var(--white);
            font-size: 16px;
            line-height: 1.75;
            overflow-x: hidden;
        }

        img {
            max-width: 100%;
            display: block;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button {
            font-family: inherit;
        }

        .container {
            width: min(1180px, 91%);
            margin: auto;
        }

        .section {
            padding: 100px 0;
        }

        .section-heading {
            max-width: 720px;
            margin: 0 auto 52px;
            text-align: center;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: var(--cyan-dark);
            background: rgba(32, 188, 229, .10);
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 19px;
        }

        .eyebrow::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--cyan);
        }

        .section-heading h2 {
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: clamp(30px, 4vw, 43px);
            line-height: 1.2;
            margin-bottom: 17px;
            font-weight: 800;
            letter-spacing: -1px;
        }

        .section-heading p {
            color: var(--muted);
            font-size: 16px;
            line-height: 1.9;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            padding: 14px 24px;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 800;
            transition: .25s ease;
            border: 1px solid transparent;
            cursor: pointer;
        }

        .btn-primary {
            color: var(--navy);
            background: var(--cyan);
            box-shadow: 0 8px 25px rgba(32, 188, 229, .18);
        }

        .btn-primary:hover {
            background: #5bd4f3;
            transform: translateY(-3px);
            box-shadow: 0 12px 28px rgba(32, 188, 229, .25);
        }

        .btn-outline {
            color: var(--white);
            border-color: rgba(255,255,255,.35);
        }

        .btn-outline:hover {
            background: white;
            color: var(--navy);
            transform: translateY(-3px);
        }

        .text-link {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: var(--cyan-dark);
            font-size: 14px;
            font-weight: 800;
            transition: .2s;
        }

        .text-link:hover {
            gap: 14px;
            color: var(--navy);
        }

        /* HEADER */

        .header {
            background: rgba(11, 25, 48, .97);
            color: var(--white);
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 5px 25px rgba(0,0,0,.10);
            backdrop-filter: blur(14px);
        }

        .navbar {
            min-height: 84px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 25px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }

        .brand-logo {
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border-radius: 10px;
            background: rgba(255,255,255,.08);
        }

        .brand-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .brand-mark {
            width: 47px;
            height: 47px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            color: var(--navy);
            background: var(--cyan);
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            font-weight: 800;
        }

        .brand-text strong {
            display: block;
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            line-height: 1.2;
            letter-spacing: .5px;
        }

        .brand-text small {
            display: block;
            color: #9eb1ca;
            font-size: 10px;
            letter-spacing: 2px;
            margin-top: 5px;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 25px;
            list-style: none;
        }

        .nav-links a {
            color: #dce6f3;
            font-size: 14px;
            font-weight: 700;
            transition: .2s;
        }

        .nav-links a:hover {
            color: var(--cyan);
        }

       .nav-links .nav-contact {
    color: #dce6f3;
    background: transparent;
    padding: 0;
    border-radius: 0;
}

.nav-links .nav-contact:hover {
    color: var(--cyan);
    background: transparent;
}

        .nav-admin {
            color: #9db4cc !important;
            font-size: 12px !important;
        }

        .menu-toggle {
            display: none;
            color: white;
            background: transparent;
            border: none;
            font-size: 27px;
            cursor: pointer;
        }

        /* DYNAMIC HERO IMAGE SLIDER */

        .hero {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            min-height: 650px;
            display: flex;
            align-items: center;
            padding: 105px 0 125px;
            color: #fff;
            background: #081529;
        }

        .hero-slides {
            position: absolute;
            inset: 0;
            z-index: -2;
        }

        .hero-slide {
            position: absolute;
            inset: 0;
            opacity: 0;
            visibility: hidden;
            transition: opacity 1.1s ease, visibility 1.1s ease;
        }

        .hero-slide.is-active {
            opacity: 1;
            visibility: visible;
        }

        .hero-slide img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            transform: scale(1.04);
            transition: transform 7s ease;
        }

        .hero-slide.is-active img {
            transform: scale(1);
        }

        .hero::before {
            content: "";
            position: absolute;
            inset: 0;
            z-index: -1;
            background:
                linear-gradient(90deg, rgba(5, 16, 33, .94) 0%, rgba(8, 25, 48, .82) 48%, rgba(8, 25, 48, .42) 100%),
                linear-gradient(0deg, rgba(5, 16, 33, .35), transparent 55%);
        }

        .hero::after {
            content: "";
            position: absolute;
            width: 440px;
            height: 440px;
            right: -190px;
            top: -230px;
            border: 1px solid rgba(32, 188, 229, .22);
            border-radius: 50%;
            box-shadow:
                0 0 0 45px rgba(32, 188, 229, .035),
                0 0 0 90px rgba(32, 188, 229, .025);
            pointer-events: none;
        }

        .hero-grid {
            display: grid;
            grid-template-columns: minmax(0, 780px);
            align-items: center;
            gap: 35px;
            position: relative;
            z-index: 2;
            width: min(1180px, 91%);
        }

        .hero-content {
            max-width: 780px;
        }

        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--cyan);
            font-size: 13px;
            letter-spacing: 2px;
            font-weight: 800;
            text-transform: uppercase;
            margin-bottom: 23px;
        }

        .hero-label::before {
            content: "";
            width: 28px;
            height: 2px;
            background: var(--cyan);
        }

        .hero h1 {
            font-family: 'Manrope', sans-serif;
            font-size: clamp(42px, 5.2vw, 66px);
            font-weight: 800;
            line-height: 1.12;
            margin-bottom: 25px;
            letter-spacing: -2px;
            max-width: 760px;
        }

        .hero h1 span {
            color: var(--cyan);
        }

        .hero-description {
            max-width: 650px;
            color: #e0e8f2;
            font-size: 17px;
            line-height: 1.9;
            margin-bottom: 33px;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
        }

        .hero-note {
            margin-top: 32px;
            color: #c0d0e2;
            font-size: 13px;
            letter-spacing: .5px;
        }

        .hero-slider-arrow {
            position: absolute;
            z-index: 4;
            top: 50%;
            transform: translateY(-50%);
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(255,255,255,.42);
            border-radius: 50%;
            color: #fff;
            background: rgba(8, 25, 48, .42);
            backdrop-filter: blur(8px);
            font-size: 25px;
            cursor: pointer;
            transition: .25s ease;
        }

        .hero-slider-arrow:hover {
            color: var(--navy);
            background: var(--cyan);
            border-color: var(--cyan);
        }

        .hero-slider-prev { left: 25px; }
        .hero-slider-next { right: 25px; }

        .hero-slider-dots {
            position: absolute;
            z-index: 4;
            left: 50%;
            bottom: 34px;
            transform: translateX(-50%);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .hero-slider-dot {
            width: 10px;
            height: 10px;
            padding: 0;
            border: 0;
            border-radius: 50px;
            background: rgba(255,255,255,.52);
            cursor: pointer;
            transition: width .25s ease, background .25s ease;
        }

        .hero-slider-dot.is-active {
            width: 30px;
            background: var(--cyan);
        }

        .hero-slider-arrow:focus-visible,
        .hero-slider-dot:focus-visible {
            outline: 3px solid #fff;
            outline-offset: 4px;
        }

        /* TRUST STRIP */

        .trust-strip {
            background: white;
            border-bottom: 1px solid var(--border);
            padding: 28px 0;
        }

        .trust-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 22px;
        }

        .trust-inner > p {
            color: var(--navy);
            font-weight: 800;
            font-size: 15px;
        }

        .trust-item {
            display: flex;
            align-items: center;
            gap: 9px;
            color: var(--muted);
            font-size: 14px;
            font-weight: 700;
        }

        .trust-item span {
            color: var(--cyan-dark);
            font-size: 19px;
        }

        /* ABOUT */

        .about-grid {
            display: grid;
            grid-template-columns: .9fr 1.1fr;
            gap: 75px;
            align-items: center;
        }

        .about-visual {
            min-height: 390px;
            border-radius: 18px;
            background:
                radial-gradient(circle at 25% 25%, rgba(32,188,229,.25), transparent 32%),
                linear-gradient(145deg, #173b5b, #09182d);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px;
            position: relative;
            overflow: hidden;
        }

        .about-visual::before {
            content: "";
            position: absolute;
            width: 290px;
            height: 290px;
            border: 1px solid rgba(32,188,229,.3);
            border-radius: 50%;
            box-shadow:
                0 0 0 35px rgba(32,188,229,.035),
                0 0 0 70px rgba(32,188,229,.025);
        }

        .about-visual-content {
            position: relative;
            text-align: center;
            color: white;
            z-index: 1;
        }

        .about-visual-content strong {
            display: block;
            color: var(--cyan);
            font-family: 'Manrope', sans-serif;
            font-size: 95px;
            line-height: 1.1;
        }

        .about-visual-content span {
            font-size: 13px;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .about-content h2 {
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: clamp(30px, 4vw, 42px);
            line-height: 1.2;
            margin-bottom: 22px;
            letter-spacing: -1px;
        }

        .about-content > p {
            color: var(--muted);
            font-size: 16px;
            line-height: 1.95;
            margin-bottom: 17px;
        }

        .about-points {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin: 29px 0;
        }

        .about-point {
            color: var(--navy);
            font-size: 14px;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .about-point span {
            width: 22px;
            height: 22px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--cyan-dark);
            background: rgba(32,188,229,.12);
            border-radius: 50%;
        }

        /* SERVICES */

        .services-section {
            background: var(--light);
        }

        .services-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 23px;
        }

        .service-card {
            background: white;
            padding: 31px 27px;
            border-radius: var(--radius);
            border: 1px solid var(--border);
            transition: .28s ease;
            position: relative;
            overflow: hidden;
        }

        .service-card::after {
            content: "";
            position: absolute;
            height: 3px;
            width: 0;
            bottom: 0;
            left: 0;
            background: var(--cyan);
            transition: .3s;
        }

        .service-card:hover {
            transform: translateY(-7px);
            box-shadow: var(--shadow);
            border-color: rgba(32,188,229,.35);
        }

        .service-card:hover::after {
            width: 100%;
        }

        .service-icon {
            width: 55px;
            height: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            background: rgba(32,188,229,.12);
            color: var(--cyan-dark);
            font-size: 23px;
            font-weight: 800;
            margin-bottom: 23px;
        }

        .service-card h3 {
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            margin-bottom: 12px;
        }

        .service-card p {
            color: var(--muted);
            font-size: 15px;
            line-height: 1.9;
        }

        .service-note {
            text-align: center;
            color: var(--muted);
            font-size: 14px;
            margin-top: 27px;
        }

        /* WHY CHOOSE US */

        .why-section {
            background:
                radial-gradient(circle at 90% 15%, rgba(32,188,229,.09), transparent 30%),
                var(--navy);
            color: white;
        }

        .why-section .section-heading h2 {
            color: white;
        }

        .why-section .section-heading p {
            color: #b4c3d5;
        }

        .why-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
        }

        .why-card {
            padding: 27px 22px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 12px;
            background: rgba(255,255,255,.035);
            transition: .25s;
        }

        .why-card:hover {
            background: rgba(255,255,255,.075);
            transform: translateY(-5px);
            border-color: rgba(32,188,229,.4);
        }

        .why-card .number {
            color: var(--cyan);
            font-size: 28px;
            font-weight: 800;
            font-family: 'Manrope', sans-serif;
            margin-bottom: 15px;
        }

        .why-card h3 {
            font-size: 17px;
            margin-bottom: 11px;
        }

        .why-card p {
            color: #b4c3d5;
            font-size: 15px;
            line-height: 1.9;
        }

        /* PROJECTS */

        .projects-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
        }

        .project-card {
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            background: white;
            transition: .28s;
        }

        .project-card:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow);
        }

        .project-image {
            height: 220px;
            background:
                radial-gradient(circle at center, rgba(32,188,229,.18), transparent 55%),
                linear-gradient(135deg, #10203c, #126187);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--cyan);
            font-size: 42px;
            font-weight: 800;
            overflow: hidden;
        }

        .project-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .5s;
        }

        .project-card:hover .project-image img {
            transform: scale(1.05);
        }

        .project-content {
            padding: 25px;
        }

        .project-category {
            display: inline-block;
            color: var(--cyan-dark);
            background: rgba(32,188,229,.09);
            padding: 5px 10px;
            border-radius: 30px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 800;
        }

        .project-content h3 {
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            margin: 13px 0 10px;
        }

        .project-content p {
            color: var(--muted);
            font-size: 15px;
            line-height: 1.85;
        }

        /* TRAINING */

        .training-section {
            background: var(--light);
        }

        .training-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 23px;
        }

        .training-card {
            padding: 30px;
            background: white;
            border-radius: var(--radius);
            border: 1px solid var(--border);
            transition: .25s;
        }

        .training-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow);
        }

        .training-icon {
            width: 53px;
            height: 53px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: rgba(32,188,229,.12);
            color: var(--cyan-dark);
            font-size: 23px;
            margin-bottom: 19px;
        }

        .training-card h3 {
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            margin-bottom: 12px;
        }

        .training-card p {
            color: var(--muted);
            font-size: 15px;
            line-height: 1.9;
            margin-bottom: 20px;
        }

        .training-meta {
            border-top: 1px solid var(--border);
            padding-top: 16px;
            color: var(--muted);
            font-size: 13px;
            line-height: 2;
        }

        .training-meta strong {
            color: var(--navy);
        }

        /* NEWS */

        .news-section {
            background: white;
        }

        .news-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
        }

        .news-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            transition: .28s;
        }

        .news-card:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow);
        }

        .news-image {
            height: 220px;
            background: linear-gradient(135deg, #10203c, #126187);
            overflow: hidden;
        }

        .news-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .5s;
        }

        .news-card:hover .news-image img {
            transform: scale(1.05);
        }

        .news-image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--cyan);
            font-family: 'Manrope', sans-serif;
            font-size: 39px;
            font-weight: 800;
            letter-spacing: 4px;
            background:
                radial-gradient(circle at center, rgba(32,188,229,.16), transparent 55%),
                linear-gradient(135deg, #10203c, #126187);
        }

        .news-content {
            padding: 25px;
        }

        .news-date {
            color: var(--cyan-dark);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .news-content h3 {
            color: var(--navy);
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            line-height: 1.5;
            margin: 12px 0;
        }

        .news-content p {
            color: var(--muted);
            font-size: 15px;
            line-height: 1.9;
        }

        .news-read-more {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--cyan-dark);
            font-size: 14px;
            font-weight: 800;
            margin-top: 19px;
        }

        .news-read-more:hover {
            color: var(--navy);
        }

        /* CONTACT */

        .contact-section {
            background: white;
            padding-top: 85px;
        }

        .contact-panel {
            background:
                radial-gradient(circle at 90% 10%, rgba(32,188,229,.17), transparent 35%),
                linear-gradient(115deg, #081529, #173858);
            border-radius: 19px;
            padding: 62px;
            color: white;
            display: grid;
            grid-template-columns: 1.1fr .9fr;
            gap: 55px;
            align-items: center;
            box-shadow: 0 22px 55px rgba(11,25,48,.13);
        }

        .contact-panel h2 {
            font-family: 'Manrope', sans-serif;
            font-size: clamp(29px, 4vw, 41px);
            line-height: 1.2;
            margin-bottom: 19px;
            letter-spacing: -1px;
        }

        .contact-panel p {
            color: #c1cddd;
            font-size: 15px;
            line-height: 1.9;
        }

        .contact-panel .btn {
            margin-top: 25px;
        }

        .contact-details {
            display: grid;
            gap: 23px;
        }

        .contact-detail {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            color: #e5edf7;
            font-size: 15px;
            overflow-wrap: anywhere;
        }

        .contact-detail .contact-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(32,188,229,.12);
            color: var(--cyan);
            border-radius: 10px;
            font-size: 18px;
        }

        .contact-detail strong {
            display: block;
            color: white;
            margin-bottom: 3px;
        }

        .contact-detail a:hover {
            color: var(--cyan);
        }

        /* FOOTER */

        .footer {
            background: #081529;
            color: white;
            padding: 65px 0 22px;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 1.4fr .8fr .8fr;
            gap: 55px;
            padding-bottom: 45px;
        }

        .footer-about p {
            color: #aab9cc;
            font-size: 14px;
            line-height: 1.9;
            max-width: 370px;
            margin-top: 19px;
        }

        .footer h4 {
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            margin-bottom: 20px;
        }

        .footer-links {
            list-style: none;
            display: grid;
            gap: 12px;
        }

        .footer-links a {
            color: #aab9cc;
            font-size: 14px;
            transition: .2s;
        }

        .footer-links a:hover {
            color: var(--cyan);
            padding-left: 4px;
        }

        .social-links {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 22px;
        }

        .social-links a {
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(255,255,255,.16);
            border-radius: 50%;
            color: #c1cddd;
            font-size: 10px;
            font-weight: 800;
            transition: .2s;
        }

        .social-links a:hover {
            color: var(--navy);
            background: var(--cyan);
            border-color: var(--cyan);
            transform: translateY(-3px);
        }

        .footer-bottom {
            border-top: 1px solid rgba(255,255,255,.1);
            padding-top: 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            color: #8fa1b9;
            font-size: 13px;
        }

        .footer-bottom a {
            color: var(--cyan);
        }

        /* RESPONSIVE */

        @media (max-width: 1050px) {

            .nav-links {
                gap: 16px;
            }

            .nav-links a {
                font-size: 13px;
            }

            .hero-grid {
                gap: 30px;
            }

            .why-grid {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media (max-width: 820px) {

            .menu-toggle {
                display: block;
            }

            .nav-links {
                display: none;
                position: absolute;
                top: 84px;
                left: 0;
                width: 100%;
                background: var(--navy);
                padding: 25px 5%;
                flex-direction: column;
                align-items: flex-start;
                gap: 20px;
                border-top: 1px solid rgba(255,255,255,.1);
                box-shadow: 0 15px 25px rgba(0,0,0,.15);
            }

            .nav-links.show {
                display: flex;
            }

            .nav-links a {
                font-size: 15px;
            }

            .nav-links .nav-contact {
                display: inline-block;
            }

            .hero {
                min-height: 590px;
                padding: 85px 0 105px;
            }

            .hero-slider-prev { left: 14px; }
            .hero-slider-next { right: 14px; }

            .hero-grid,
            .about-grid,
            .contact-panel {
                grid-template-columns: 1fr;
            }

            .hero-visual {
                min-height: 330px;
            }

            .about-visual {
                min-height: 330px;
            }

            .about-grid {
                gap: 45px;
            }

            .services-grid,
            .projects-grid,
            .training-grid,
            .news-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .contact-panel {
                padding: 42px 32px;
                gap: 35px;
            }

            .footer-grid {
                grid-template-columns: 1fr 1fr;
            }

            .footer-about {
                grid-column: 1 / -1;
            }

        }

        @media (max-width: 560px) {

            body {
                font-size: 16px;
            }

            .section {
                padding: 72px 0;
            }

            .navbar {
                min-height: 74px;
            }

            .nav-links {
                top: 74px;
            }

            .brand-text strong {
                font-size: 14px;
            }

            .brand-text small {
                font-size: 8px;
            }

            .hero {
                min-height: 610px;
                padding: 72px 0 105px;
            }

            .hero-slider-arrow {
                width: 39px;
                height: 39px;
                font-size: 21px;
            }

            .hero-slider-prev { left: 9px; }
            .hero-slider-next { right: 9px; }

            .hero-slider-dots {
                bottom: 24px;
            }

            .hero h1 {
                font-size: 41px;
                letter-spacing: -1.5px;
            }

            .hero-description {
                font-size: 16px;
            }

            .hero-actions {
                flex-direction: column;
            }

            .hero-actions .btn {
                width: 100%;
            }

            .hero-visual {
                min-height: 275px;
            }

            .tech-orbit {
                width: 240px;
                height: 240px;
            }

            .tech-core {
                width: 95px;
                height: 95px;
            }

            .tech-core span {
                font-size: 39px;
            }

            .floating-card {
                font-size: 11px;
                padding: 9px 11px;
            }

            .floating-card-one {
                top: 12px;
            }

            .floating-card-two {
                bottom: 12px;
            }

            .trust-inner {
                display: grid;
                grid-template-columns: 1fr 1fr;
            }

            .trust-inner > p {
                grid-column: 1 / -1;
            }

            .trust-item {
                font-size: 14px;
            }

            .section-heading p {
                font-size: 15px;
            }

            .services-grid,
            .projects-grid,
            .training-grid,
            .news-grid,
            .why-grid {
                grid-template-columns: 1fr;
            }

            .service-card p,
            .project-content p,
            .training-card p,
            .news-content p,
            .why-card p {
                font-size: 15px;
            }

            .about-content > p {
                font-size: 15px;
            }

            .about-points {
                grid-template-columns: 1fr;
            }

            .about-visual {
                min-height: 270px;
            }

            .about-visual-content strong {
                font-size: 75px;
            }

            .contact-panel {
                padding: 32px 23px;
            }

            .contact-panel p,
            .contact-detail {
                font-size: 14px;
            }

            .footer-grid {
                grid-template-columns: 1fr;
                gap: 33px;
            }

            .footer-about {
                grid-column: auto;
            }

            .footer-about p,
            .footer-links a {
                font-size: 14px;
            }

            .footer-bottom {
                flex-direction: column;
                align-items: flex-start;
                font-size: 13px;
            }

        }

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }

        }

    </style>

</head>

<body>

<!-- HEADER -->

<header class="header">

    <div class="container navbar">

        <a href="#home" class="brand" aria-label="Beryl Digital Technologies home">

            <?php if ($companyLogo): ?>

                <div class="brand-logo">
                    <img src="<?= berylEscape($companyLogo) ?>"
                         alt="<?= berylEscape($companyName) ?> logo">
                </div>

            <?php else: ?>

                <div class="brand-mark">B</div>

            <?php endif; ?>

            <div class="brand-text">
                <strong><?= berylEscape($companyName) ?></strong>
                <small><?= berylEscape($tagline) ?></small>
            </div>

        </a>

        <button class="menu-toggle"
                id="menuToggle"
                aria-label="Open navigation menu"
                aria-expanded="false"
                aria-controls="navLinks">
            ☰
        </button>

        <ul class="nav-links" id="navLinks">

            <li><a href="#home">Home</a></li>
            <li><a href="#about">About Us</a></li>
            <li><a href="#services">Services</a></li>
            <li><a href="#projects">Projects</a></li>
            <li><a href="#training">Training</a></li>

            <?php if ($hasPublishedArticles): ?>
                <li><a href="#news">Articles & News</a></li>
            <?php endif; ?>

            <li>
                <a href="contact.php" class="nav-contact">Contact Us</a>
            </li>

            <li>
                <a class="nav-admin" href="admin/login.php">Admin Login</a>
            </li>

        </ul>

    </div>

</header>

<!-- DYNAMIC HERO IMAGE SLIDER -->

<section class="hero" id="home" aria-label="Beryl Digital Technologies highlights">

    <div class="hero-slides" aria-hidden="true">
        <div class="hero-slide is-active">
            <img
                src="https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=2000&q=85"
                alt=""
                fetchpriority="high"
            >
        </div>
        <div class="hero-slide">
            <img
                src="https://images.unsplash.com/photo-1519389950473-47ba0277781c?auto=format&fit=crop&w=2000&q=85"
                alt=""
                loading="lazy"
            >
        </div>
        <div class="hero-slide">
            <img
                src="https://images.unsplash.com/photo-1550751827-4bd374c3f58b?auto=format&fit=crop&w=2000&q=85"
                alt=""
                loading="lazy"
            >
        </div>
        <div class="hero-slide">
            <img
                src="https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=2000&q=85"
                alt=""
                loading="lazy"
            >
        </div>
    </div>

    <div class="container hero-grid">

        <div class="hero-content">

            <div class="hero-label">
                <?= berylEscape($tagline) ?>
            </div>

            <h1>
                Empowering Business Through
                <span>Technology.</span>
            </h1>

            <p class="hero-description">
                <?= berylEscape($companyName) ?> helps businesses,
                institutions and individuals embrace the power of technology
                through innovative digital solutions, software development,
                ICT consultancy and practical digital skills training. We value our clients
                and we are ready to discuss how we can help your organization or business
                to grow through integrating technology.
            </p>

            <div class="hero-actions">

                <a href="#services" class="btn btn-primary">
                    Check out on Our Services <span>→</span>
                </a>

                <a href="contact.php" class="btn btn-outline">
                    Let's Talk About your Solution <span>↗</span>
                </a>

            </div>

            <div class="hero-note">
                INNOVATION &nbsp; • &nbsp; RELIABILITY &nbsp; • &nbsp; DIGITAL EXCELLENCE
            </div>

        </div>

    </div>

    <button class="hero-slider-arrow hero-slider-prev" type="button"
            aria-label="Show previous image" data-hero-prev>‹</button>

    <button class="hero-slider-arrow hero-slider-next" type="button"
            aria-label="Show next image" data-hero-next>›</button>

    <div class="hero-slider-dots" role="group" aria-label="Choose a hero image">
        <button class="hero-slider-dot is-active" type="button" aria-label="Show image 1"
                aria-pressed="true" data-hero-dot="0"></button>
        <button class="hero-slider-dot" type="button" aria-label="Show image 2"
                aria-pressed="false" data-hero-dot="1"></button>
        <button class="hero-slider-dot" type="button" aria-label="Show image 3"
                aria-pressed="false" data-hero-dot="2"></button>
        <button class="hero-slider-dot" type="button" aria-label="Show image 4"
                aria-pressed="false" data-hero-dot="3"></button>
    </div>

</section>


<!-- TRUST STRIP -->

<section class="trust-strip">

    <div class="container trust-inner">

        <p><h3>Technology for a connected world</h3></p>

        <div class="trust-item">
            <span>✦</span> Innovation
        </div>

        <div class="trust-item">
            <span>✦</span> Reliability
        </div>

        <div class="trust-item">
            <span>✦</span> Security
        </div>

        <div class="trust-item">
            <span>✦</span> Digital Skills
        </div>

    </div>

</section>

<!-- ABOUT -->

<section class="section" id="about">

    <div class="container about-grid">

        <div class="about-visual">

            <div class="about-visual-content">
                <strong>B</strong>
                <span>Think Digital. <br>
                    Build Tomorrow.</span>
            </div>

        </div>

        <div class="about-content">

            <span class="eyebrow">Who We Are</span>

            <h3>
                Driving Progress Through Digital Innovation
            </h3>

            <p>
                <?= $companyDescription !== ''
                    ? nl2br(berylEscape($companyDescription))
                    : berylEscape($companyName) . ' is a technology solutions and digital skills organisation focused on helping businesses, institutions and individuals make effective use of technology.' ?>
            </p>

            <p>
                Our approach is centred on practical solutions,
                responsible technology adoption, dependable support
                and continuous learning.
            </p>

            <div class="about-points">

                <div class="about-point">
                    <span>✓</span> Practical Technology Solutions
                </div>

                <div class="about-point">
                    <span>✓</span> Customer-Focused Approach
                </div>

                <div class="about-point">
                    <span>✓</span> Digital Skills Development
                </div>

                <div class="about-point">
                    <span>✓</span> Innovation and Security
                </div>

            </div>

            <a href="contact.php" class="text-link">
                Discover How We Can Help <span>→</span>
            </a>

        </div>

    </div>

</section>

<!-- SERVICES -->

<section class="section services-section" id="services">

    <div class="container">

        <div class="section-heading">

            <span class="eyebrow">Our Services and Technology Solutions...</span>

            <h3>Technology Solutions That Make a Difference</h3>

            <p>
                We bring together technology, creativity and practical
                expertise to help organisations operate more effectively
                in an increasingly digital world.
            </p>

        </div>

        <div class="services-grid">

            <?php foreach ($services as $index => $service): ?>

                <?php
                    $serviceDescription =
                        $service['short_description']
                        ?? $service['description']
                        ?? 'Technology solutions designed to support your digital needs.';

                    $serviceName = $service['service_name'] ?? 'Technology Service';

                    $serviceIcon = berylServiceIcon(
                        $service['icon'] ?? '',
                        (int)$index
                    );
                ?>

                <article class="service-card">

                    <div class="service-icon">
                        <?= berylEscape($serviceIcon) ?>
                    </div>

                    <h3><?= berylEscape($serviceName) ?></h3>

                    <p><?= berylEscape($serviceDescription) ?></p>

                </article>

            <?php endforeach; ?>

        </div>

        <?php if (!$hasDatabaseServices): ?>

            <p class="service-note">
                These are illustrative service areas. Official services
                will appear here when added and activated through the
                administration dashboard.
            </p>

        <?php endif; ?>

    </div>

</section>

<!-- WHY CHOOSE BERYL -->

<section class="section why-section">

    <div class="container">

        <div class="section-heading">

            <span class="eyebrow">Why Beryl Digital Tecchnologies?</span>

            <h3>A Smarter Approach to Technology</h3>

            <p>
                Technology should solve problems, create opportunities
                and make everyday work more effective.
            </p>

        </div>

        <div class="why-grid">

            <article class="why-card">

                <div class="number">01</div>

                <h3>Practical Solutions</h3>

                <p>
                    We focus on useful technology solutions that address
                    real operational and business needs.
                </p>

            </article>

            <article class="why-card">

                <div class="number">02</div>

                <h3>Innovation</h3>

                <p>
                    We embrace modern technologies and creative approaches
                    to solving digital challenges.
                </p>

            </article>

            <article class="why-card">

                <div class="number">03</div>

                <h3>Security Mindset</h3>

                <p>
                    We recognise the importance of protecting digital
                    information, systems and networks.
                </p>

            </article>

            <article class="why-card">

                <div class="number">04</div>

                <h3>Continuous Learning</h3>

                <p>
                    We value digital skills development and the responsible
                    use of emerging technologies.
                </p>

            </article>

        </div>

    </div>

</section>

<!-- PROJECTS / SOLUTIONS -->

<section class="section" id="projects">

    <div class="container">

        <div class="section-heading">

            <span class="eyebrow">Projects Testimonials - Completed and Inprogress</span>

            <h3>Technology With Purpose</h3>

            <p>
                Below is a list of our projects that we have carried out and the solutions that we
                have provided to our clients.
            </p>

        </div>

        <div class="projects-grid">

            <?php foreach ($projects as $project): ?>

                <?php
                    $projectTitle = $project['project_title'] ?? 'Technology Project';

                    $projectCategory = $project['category'] ?? 'Technology Solutions';

                    $projectDescription =
                        $project['short_description']
                        ?? $project['project_description']
                        ?? $project['description']
                        ?? 'Technology solutions designed around practical needs.';

                    $projectImage = berylImagePath(
                        $project['project_image'] ?? $project['image'] ?? ''
                    );
                ?>

                <article class="project-card">

                    <div class="project-image">

                        <?php if ($projectImage): ?>

                            <img
                                src="<?= berylEscape($projectImage) ?>"
                                alt="<?= berylEscape($projectTitle) ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <span>BDT</span>

                        <?php endif; ?>

                    </div>

                    <div class="project-content">

                        <span class="project-category">
                            <?= berylEscape($projectCategory) ?>
                        </span>

                        <h3><?= berylEscape($projectTitle) ?></h3>

                        <p><?= berylEscape($projectDescription) ?></p>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <?php if (!$hasDatabaseProjects): ?>

            <p class="service-note">
                These are illustrative solution areas. Published projects
                will appear here when added through the dashboard.
            </p>

        <?php endif; ?>

    </div>

</section>

<!-- TRAINING -->

<section class="section training-section" id="training">

    <div class="container">

        <div class="section-heading">

            <span class="eyebrow">Learning & Development</span>

            <h3>Building Digital Skills for the Future</h3>

            <p>
                Practical technology learning designed to help individuals
                and organisations develop relevant digital capabilities.
            </p>

        </div>

        <div class="training-grid">

            <?php foreach ($trainingProgrammes as $programme): ?>

                <?php
                    $programmeName = $programme['programme_name'] ?? 'Training Programme';

                    $programmeDescription = $programme['description']
                        ?? 'Practical training designed to develop useful technology skills.';

                    $programmeDuration = $programme['duration'] ?? 'To be announced';

                    $programmeMode = $programme['delivery_mode'] ?? 'To be announced';
                ?>

                <article class="training-card">

                    <div class="training-icon">▤</div>

                    <h3><?= berylEscape($programmeName) ?></h3>

                    <p><?= berylEscape($programmeDescription) ?></p>

                    <div class="training-meta">

                        <strong>Duration:</strong>
                        <?= berylEscape($programmeDuration ?: 'To be announced') ?>

                        <br>

                        <strong>Mode:</strong>
                        <?= berylEscape($programmeMode ?: 'To be announced') ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

        <?php if (!$hasDatabaseTrainingProgrammes): ?>

            <p class="service-note">
                These are illustrative programme examples. Official
                programmes will appear here when added through the dashboard.
            </p>

        <?php endif; ?>

    </div>

</section>

<!-- NEWS & INSIGHTS -->

<?php if ($hasPublishedArticles): ?>

<section class="section news-section" id="news">

    <div class="container">

        <div class="section-heading">

            <span class="eyebrow">News & Technology Insights</span>

            <h3>Ideas, Updates & Technology Insights</h3>

            <p>
                Discover company updates, technology insights,
                digital transformation ideas and learning resources.
            </p>

        </div>

        <div class="news-grid">

            <?php foreach ($articles as $article): ?>

                <?php
                    $articleImage = berylImagePath($article['featured_image'] ?? '');

                    $articleSlug = trim((string)($article['slug'] ?? ''));

                    $publishedTimestamp = !empty($article['published_at'])
                        ? strtotime($article['published_at'])
                        : false;
                ?>

                <article class="news-card">

                    <div class="news-image">

                        <?php if ($articleImage): ?>

                            <img
                                src="<?= berylEscape($articleImage) ?>"
                                alt="<?= berylEscape($article['title']) ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <div class="news-image-placeholder">
                                Beryl Digital Technologies
                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="news-content">

                        <div class="news-date">
                            <?= $publishedTimestamp ? date('d M Y', $publishedTimestamp) : '' ?>
                        </div>

                        <h3><?= berylEscape($article['title']) ?></h3>

                        <p>
                            <?= berylEscape(berylArticleSummary($article['summary'] ?? '')) ?>
                        </p>

                        <?php if ($articleSlug !== ''): ?>

                            <a
                                href="article.php?slug=<?= urlencode($articleSlug) ?>"
                                class="news-read-more"
                            >
                                Read the Full Article <span>→</span>
                            </a>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    </div>

</section>

<?php endif; ?>

<!-- CONTACT -->

<section class="section contact-section" id="contact">

    <div class="container">

        <div class="contact-panel">

            <div>

                <span class="eyebrow">Let's Connect</span>

                <h3>
                    Ready to Take the Next Step in Your Digital Journey?
                </h3>

                <p>
                    Whether you need a website, a software solution,
                    technology consultancy or digital skills training,
                    we would be glad to hear from you.
                </p>

                <a href="contact.php" class="btn btn-primary">
                    Reach out to Our Team <span>→</span>
                </a>

            </div>

            <div class="contact-details">

                <?php if ($companyEmail !== ''): ?>

                    <div class="contact-detail">

                        <div class="contact-icon">✉</div>

                        <div>
                            <strong>Email Address</strong>

                            <a href="mailto:<?= berylEscape($companyEmail) ?>">
                                <?= berylEscape($companyEmail) ?>
                            </a>
                        </div>

                    </div>

                <?php endif; ?>

                <?php if ($companyPhone !== ''): ?>

                    <div class="contact-detail">

                        <div class="contact-icon">☎</div>

                        <div>
                            <strong>Phone Number</strong>

                            <a href="tel:<?= berylEscape($phoneLink) ?>">
                                <?= berylEscape($companyPhone) ?>
                            </a>
                        </div>

                    </div>

                <?php endif; ?>

                <?php if ($companyAddress !== ''): ?>

                    <div class="contact-detail">

                        <div class="contact-icon">⌖</div>

                        <div>
                            <strong>Physical Address</strong>

                            <?= berylEscape($companyAddress) ?>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </div>

</section>

<!-- FOOTER -->

<footer class="footer">

    <div class="container">

        <div class="footer-grid">

            <div class="footer-about">

                <a href="#home" class="brand">

                    <?php if ($companyLogo): ?>

                        <div class="brand-logo">
                            <img src="<?= berylEscape($companyLogo) ?>"
                                 alt="<?= berylEscape($companyName) ?> logo">
                        </div>

                    <?php else: ?>

                        <div class="brand-mark">B</div>

                    <?php endif; ?>

                    <div class="brand-text">
                        <strong><?= berylEscape($companyName) ?></strong>
                        <small><?= berylEscape($tagline) ?></small>
                    </div>

                </a>

                <p>
                    <?= berylEscape($tagline) ?>
                    <?= $footerText !== '' ? ' ' . berylEscape($footerText) : '' ?>
                </p>

                <?php if ($hasSocialLinks): ?>

                    <div class="social-links">

                        <?php
                        $socialLabels = [
                            'Facebook' => 'f',
                            'Instagram' => 'ig',
                            'LinkedIn' => 'in',
                            'X' => 'X'
                        ];
                        ?>

                        <?php foreach ($socialLinks as $socialName => $socialUrl): ?>

                            <?php if (
                                !empty($socialUrl)
                                && filter_var($socialUrl, FILTER_VALIDATE_URL)
                            ): ?>

                                <a
                                    href="<?= berylEscape($socialUrl) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label="<?= berylEscape($socialName) ?>"
                                >
                                    <?= berylEscape($socialLabels[$socialName]) ?>
                                </a>

                            <?php endif; ?>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>

            <div>

                <h4>Quick Links</h4>

                <ul class="footer-links">

                    <li><a href="#home">Home</a></li>
                    <li><a href="#about">About Us</a></li>
                    <li><a href="#services">Our Services</a></li>
                    <li><a href="#projects">Projects</a></li>
                    <li><a href="#training">Training</a></li>

                    <?php if ($hasPublishedArticles): ?>
                        <li><a href="#news">Articles & News</a></li>
                    <?php endif; ?>

                </ul>

            </div>

            <div>

                <h4>Get In Touch</h4>

                <ul class="footer-links">

                    <?php if ($companyEmail !== ''): ?>

                        <li>
                            <a href="mailto:<?= berylEscape($companyEmail) ?>">
                                <?= berylEscape($companyEmail) ?>
                            </a>
                        </li>

                    <?php endif; ?>

                    <?php if ($companyPhone !== ''): ?>

                        <li>
                            <a href="tel:<?= berylEscape($phoneLink) ?>">
                                <?= berylEscape($companyPhone) ?>
                            </a>
                        </li>

                    <?php endif; ?>

                    <li><a href="contact.php">Contact Page</a></li>

                    <li><a href="admin/login.php">Administrator Login</a></li>

                </ul>

            </div>

        </div>

        <div class="footer-bottom">

            <p>
                &copy; <?= date('Y') ?>
                <?= berylEscape($companyName) ?>.
                All rights reserved.
            </p>

            <p>
                Designed with purpose by
                <a href="#home">Beryl Digital Technologies</a>
            </p>

        </div>

    </div>

</footer>

<!-- MOBILE NAVIGATION -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const navLinks = document.getElementById('navLinks');

    if (!menuToggle || !navLinks) {
        return;
    }

    function closeMenu() {

        navLinks.classList.remove('show');

        menuToggle.setAttribute('aria-expanded', 'false');

        menuToggle.setAttribute('aria-label', 'Open navigation menu');

        menuToggle.innerHTML = '☰';

    }

    menuToggle.addEventListener('click', function () {

        const isOpen = navLinks.classList.toggle('show');

        menuToggle.setAttribute('aria-expanded', String(isOpen));

        menuToggle.setAttribute(
            'aria-label',
            isOpen ? 'Close navigation menu' : 'Open navigation menu'
        );

        menuToggle.innerHTML = isOpen ? '&times;' : '☰';

    });

    navLinks.querySelectorAll('a').forEach(function (link) {

        link.addEventListener('click', closeMenu);

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 820) {
            closeMenu();
        }

    });

});

</script>

<!-- HERO IMAGE SLIDER -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const slider = document.querySelector('.hero');
    if (!slider) return;

    const slides = Array.from(slider.querySelectorAll('.hero-slide'));
    const dots = Array.from(slider.querySelectorAll('[data-hero-dot]'));
    const previousButton = slider.querySelector('[data-hero-prev]');
    const nextButton = slider.querySelector('[data-hero-next]');

    if (slides.length < 2) return;

    let currentIndex = 0;
    let autoPlayTimer = null;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function showSlide(index) {
        currentIndex = (index + slides.length) % slides.length;

        slides.forEach(function (slide, slideIndex) {
            const active = slideIndex === currentIndex;
            slide.classList.toggle('is-active', active);
            slide.setAttribute('aria-hidden', active ? 'false' : 'true');
        });

        dots.forEach(function (dot, dotIndex) {
            const active = dotIndex === currentIndex;
            dot.classList.toggle('is-active', active);
            dot.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    function stopAutoPlay() {
        if (autoPlayTimer !== null) {
            window.clearInterval(autoPlayTimer);
            autoPlayTimer = null;
        }
    }

    function startAutoPlay() {
        stopAutoPlay();
        if (!reducedMotion) {
            autoPlayTimer = window.setInterval(function () {
                showSlide(currentIndex + 1);
            }, 6000);
        }
    }

    if (previousButton) {
        previousButton.addEventListener('click', function () {
            showSlide(currentIndex - 1);
            startAutoPlay();
        });
    }

    if (nextButton) {
        nextButton.addEventListener('click', function () {
            showSlide(currentIndex + 1);
            startAutoPlay();
        });
    }

    dots.forEach(function (dot) {
        dot.addEventListener('click', function () {
            const requestedIndex = Number(dot.getAttribute('data-hero-dot'));
            if (Number.isInteger(requestedIndex)) {
                showSlide(requestedIndex);
                startAutoPlay();
            }
        });
    });

    slider.addEventListener('mouseenter', stopAutoPlay);
    slider.addEventListener('mouseleave', startAutoPlay);
    slider.addEventListener('focusin', stopAutoPlay);
    slider.addEventListener('focusout', function (event) {
        if (!slider.contains(event.relatedTarget)) {
            startAutoPlay();
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stopAutoPlay();
        } else {
            startAutoPlay();
        }
    });

    showSlide(0);
    startAutoPlay();
});
</script>

</body>
</html>
