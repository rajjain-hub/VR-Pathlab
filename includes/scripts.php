<?php
// Serve shared JavaScript from the project subfolder on XAMPP
// or from the site root when deployed to Railway.
$vrScriptsBasePath = str_starts_with(
    (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
    '/vr-pathlabs-prototype/'
) ? '/vr-pathlabs-prototype' : '';
?>
<script src="<?= htmlspecialchars($vrScriptsBasePath, ENT_QUOTES, 'UTF-8') ?>/js/script.js" defer></script>
