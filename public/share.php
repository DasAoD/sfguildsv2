<?php
/**
 * Geteilte Jahresstatistik, nur lesend und ohne Login
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/template.php';
require_once __DIR__ . '/../includes/yearly_stats.php';

// Der Token steht in der URL und darf weder weitergereicht noch zwischengespeichert werden
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$link = findShareLink($token);

if (!$link) {
    http_response_code(404);
    readfile(__DIR__ . '/errors/404.html');
    exit;
}

$expired = shareExpired($link['expires_on']);
if ($expired) {
    http_response_code(410);
}
$stats = $expired ? null : yearlyStats((int)$link['guild_id'], (int)$link['year']);
$title = $expired ? 'Link abgelaufen' : "{$link['guild_name']} – Jahresstatistik {$link['year']}";
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <?php renderHead($title, ['/assets/css/reports.css']); ?>
    <!-- nginx setzt serverweit eine lockerere Referrer-Policy, die den PHP-Header überstimmt -->
    <meta name="referrer" content="no-referrer">
</head>
<body>
    <main class="main-content">
        <div class="container">
            <?php if ($expired): ?>
            <div class="page-header">
                <h1>Link abgelaufen</h1>
                <p class="page-subtitle">Diese Auswertung ist nicht mehr abrufbar.</p>
            </div>
            <?php else: ?>
            <div class="page-header">
                <h1 class="guild-title"><?php echo e($title); ?></h1>
                <p class="page-subtitle"><?php echo e(yearlyPeriod($stats)); ?></p>
            </div>
            <?php renderYearlyStats($stats); ?>
            <?php endif; ?>
        </div>
    </main>
    <?php renderFooter(); ?>
    <?php renderScripts(['/assets/js/yearly.js']); ?>
</body>
</html>
