<?php
// Support the XAMPP subfolder and Railway root deployment.
$vrBasePath = str_starts_with(
    (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
    '/vr-pathlabs-prototype/'
) ? '/vr-pathlabs-prototype' : '';
?>

<head>

    <!-- CHARACTER ENCODING -->
    <meta charset="UTF-8">

    <!-- RESPONSIVE VIEWPORT -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- SEO DESCRIPTION -->
    <meta
        name="description"
        content="VR Pathlabs in Indore provides test enquiries, sample collection information and laboratory report assistance."
    >

    <!-- BROWSER THEME COLOR -->
    <meta name="theme-color" content="#eaf4ff">

    <!-- PAGE TITLE -->
    <title>
        <?= htmlspecialchars($pageTitle ?? 'VR Pathlabs', ENT_QUOTES, 'UTF-8') ?>
    </title>

    <!-- FAVICON -->
    <link rel="icon" href="<?= $vrBasePath ?>/img/footer.png">

    <!-- MAIN STYLESHEET -->
    <link rel="stylesheet" href="<?= $vrBasePath ?>/css/style.css">

</head>
