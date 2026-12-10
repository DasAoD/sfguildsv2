<?php
/**
 * Reports Page
 * Battle participation statistics per player
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/template.php';
require_once __DIR__ . '/../includes/yearly_stats.php';

// Require login for this page
checkAuth();

$isLoggedIn = isLoggedIn();
require_once __DIR__ . '/../config/database.php';

// Same order as the guild tabs (api/guilds.php), so the first tab is preselected
$firstGuild = queryOne('SELECT id FROM guilds ORDER BY name LIMIT 1');
$guildId = isset($_GET['id']) ? (int)$_GET['id'] : (int)($firstGuild['id'] ?? 1);

$years = yearlyStatsYears($guildId);
$year = isset($_GET['year']) ? (int)$_GET['year'] : null;
if ($year !== null && !in_array($year, $years, true)) {
    $year = null;
}
$guild = $year ? queryOne('SELECT name FROM guilds WHERE id = ?', [$guildId]) : null;
$stats = $year ? yearlyStats($guildId, $year) : null;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <?php renderHead('Reports', ['/assets/css/reports.css']); ?>
</head>
<body>
    <?php renderNavbar(); ?>

    <main class="main-content">
        <div class="container">
            <?php if ($year): ?>
            <div class="guild-tabs">
                <?php foreach (query('SELECT id, name FROM guilds ORDER BY name') as $g): ?>
                <a href="/reports.php?id=<?php echo (int)$g['id']; ?>&amp;year=<?php echo $year; ?>" class="guild-tab <?php echo (int)$g['id'] === $guildId ? 'active' : ''; ?>"><?php echo e($g['name']); ?></a>
                <?php endforeach; ?>
            </div>

            <div class="page-header">
                <h1 class="guild-title"><?php echo e($guild['name']); ?> – Jahresstatistik <?php echo $year; ?></h1>
                <p class="page-subtitle"><?php echo e(yearlyPeriod($stats)); ?></p>
                <p class="year-nav">
                    <a href="/reports.php?id=<?php echo $guildId; ?>">Aktueller Report</a>
                    <?php foreach ($years as $y): ?>
                    <a href="/reports.php?id=<?php echo $guildId; ?>&amp;year=<?php echo $y; ?>" class="<?php echo $y === $year ? 'active' : ''; ?>"><?php echo $y; ?></a>
                    <?php endforeach; ?>
                </p>
            </div>

            <?php if (isAdmin()): ?>
            <div class="share-box" id="shareLinks" data-guild="<?php echo $guildId; ?>" data-year="<?php echo $year; ?>">
                <h2>Teilen-Link</h2>
                <p class="year-note">Wer den Link kennt, sieht diese Auswertung ohne Anmeldung, bis zum Ablaufdatum oder bis du ihn sperrst.</p>
                <?php foreach (shareLinks($guildId, $year) as $link): ?>
                <div class="share-row" data-token="<?php echo e($link['token']); ?>">
                    <input type="text" class="share-url" data-token="<?php echo e($link['token']); ?>" readonly aria-label="Teilen-Link">
                    <?php if (shareExpired($link['expires_on'])): ?><span class="share-expired">abgelaufen</span><?php endif; ?>
                    <label>gültig bis <input type="date" value="<?php echo e($link['expires_on']); ?>"></label>
                    <button type="button" class="btn btn-secondary" data-action="copy">Kopieren</button>
                    <button type="button" class="btn btn-secondary" data-action="update">Datum speichern</button>
                    <button type="button" class="btn btn-danger" data-action="revoke">Sperren</button>
                </div>
                <?php endforeach; ?>
                <div class="share-row">
                    <label>gültig bis <input type="date" value="<?php echo max(($year + 1) . '-03-31', date('Y-m-d')); ?>" min="<?php echo date('Y-m-d'); ?>"></label>
                    <button type="button" class="btn btn-primary" data-action="create">Neuen Link erstellen</button>
                </div>
            </div>
            <?php endif; ?>

            <?php renderYearlyStats($stats); ?>
            <?php else: ?>
            <div class="guild-tabs" id="guildTabs">
                <!-- Tabs loaded via JS -->
            </div>

            <div class="page-header">
                <div style="display:flex;align-items:center;gap:1.5rem">
                    <div id="guildCrest" style="width:100px;height:100px;display:flex;align-items:center;justify-content:center;font-size:5rem"></div>
                    <div>
                        <h1 class="guild-title" id="guildName">Report</h1>
                        <div class="guild-server" id="guildServer"></div>
                        <?php if ($years): ?>
                        <p class="year-nav">
                            Jahresstatistik:
                            <?php foreach ($years as $y): ?>
                            <a href="/reports.php?id=<?php echo $guildId; ?>&amp;year=<?php echo $y; ?>"><?php echo $y; ?></a>
                            <?php endforeach; ?>
                        </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="report-layout">
                <div class="report-main">
                    <div class="stats-grid" id="statsGrid"></div>

                    <div class="table-container">
                        <h2>Spieler (kompakt)</h2>
                        <table id="statsTable">
                            <thead>
                                <tr>
                                    <th>Spieler</th>
                                    <th class="center">Angriffe</th>
                                    <th class="center">Verteidigungen</th>
                                    <th class="center">Raids</th>
                                    <th class="center">Gesamt</th>
                                    <th>Quote</th>
                                </tr>
                            </thead>
                            <tbody id="tableBody">
                                <tr><td colspan="6" class="loading">Lade Statistiken...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="report-sidebar">
                    <div class="sidebar-section">
                        <h2>Auffälligkeiten</h2>
                        
                        <div class="sidebar-card">
                            <h3>Top Nicht teilgenommen</h3>
                            <div id="topMissing"></div>
                        </div>

                        <div class="sidebar-card">
                            <h3>Verteilung</h3>
                            <div id="distribution"></div>
                        </div>

                        <div class="sidebar-card">
                            <h3>Inaktiv (ab 7 Tagen)</h3>
                            <div id="inactive"></div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <?php renderFooter(); ?>

    <script>
        const isLoggedIn = <?php echo $isLoggedIn ? 'true' : 'false'; ?>;
        const guildId = <?php echo $guildId; ?>;
    </script>
    
    <?php renderScripts([$year ? '/assets/js/yearly.js' : '/assets/js/reports.js']); ?>
</body>
</html>
