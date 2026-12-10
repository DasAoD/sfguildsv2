<?php
/**
 * Jahresstatistik pro Gilde und Teilen-Links
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function yearlyStatsYears(int $guildId): array {
    $rows = query('SELECT DISTINCT substr(battle_date, 1, 4) AS year FROM sf_eval_battles
                   WHERE guild_id = ? ORDER BY year DESC', [$guildId]);
    return array_map(fn($r) => (int)$r['year'], $rows);
}

function yearlyStats(int $guildId, int $year): array {
    $range = [$guildId, "$year-01-01", "$year-12-31"];

    $battles = query('SELECT b.battle_type, b.battle_date, SUM(p.participated) AS joined, COUNT(*) AS listed
                      FROM sf_eval_battles b
                      JOIN sf_eval_participants p ON p.battle_id = b.id
                      WHERE b.guild_id = ? AND b.battle_date BETWEEN ? AND ?
                      GROUP BY b.id
                      ORDER BY b.battle_date', $range);

    $spellings = query('SELECT p.player_name, p.player_name_norm, p.player_server_tag, b.battle_type,
                               COUNT(*) AS possible, SUM(p.participated) AS joined
                        FROM sf_eval_participants p
                        JOIN sf_eval_battles b ON b.id = p.battle_id
                        WHERE b.guild_id = ? AND b.battle_date BETWEEN ? AND ?
                        GROUP BY p.player_name_norm, p.player_name, p.player_server_tag, b.battle_type', $range);

    // Aktuelle Mitglieder zuletzt, damit sie bei gleichem Namen den ehemaligen Eintrag verdrängen
    $members = query("SELECT id, name, level, rank, joined_at,
                             (IFNULL(fired_at, '') = '' AND IFNULL(left_at, '') = '' AND IFNULL(rank, '') != 'Eingeladen') AS current
                      FROM members WHERE guild_id = ? ORDER BY current", [$guildId]);

    $byName = [];
    $rows = [];
    foreach ($members as $m) {
        $byName[mb_strtolower($m['name'])] = $m['id'];
        if ($m['current']) {
            $rows[$m['id']] = [
                'name' => $m['name'],
                'level' => (int)$m['level'],
                'rank' => (string)$m['rank'],
                'joined_at' => yearlyIsoDate($m['joined_at']),
                'attack' => [0, 0], 'defense' => [0, 0], 'raid' => [0, 0],
                'joined' => 0, 'possible' => 0,
            ];
        }
    }

    // Berichte schreiben denselben Spieler mal mit, mal ohne Server-Kürzel
    $owners = [];
    foreach ($spellings as &$s) {
        $name = mb_strtolower($s['player_name']);
        $tag = mb_strtolower((string)$s['player_server_tag']);
        $s['member'] = $byName[$name] ?? ($tag !== '' ? ($byName["$name ($tag)"] ?? null) : null);
        if ($s['member'] !== null) {
            $owners[$s['player_name_norm']][$s['member']] = true;
        }
    }
    unset($s);

    foreach ($spellings as $s) {
        $id = $s['member'];
        if ($id === null && count($owners[$s['player_name_norm']] ?? []) === 1) {
            $id = array_key_first($owners[$s['player_name_norm']]);
        }
        if (!isset($rows[$id ?? ''])) {
            continue;
        }
        $rows[$id]['joined'] += $s['joined'];
        $rows[$id]['possible'] += $s['possible'];
        if (isset($rows[$id][$s['battle_type']])) {
            $rows[$id][$s['battle_type']][0] += $s['joined'];
            $rows[$id][$s['battle_type']][1] += $s['possible'];
        }
    }

    foreach ($rows as &$row) {
        $row['quote'] = $row['possible'] ? 100 * $row['joined'] / $row['possible'] : null;
    }
    unset($row);

    usort($rows, fn($a, $b) => [$b['quote'] ?? -1, $b['possible'], mb_strtolower($a['name'])]
        <=> [$a['quote'] ?? -1, $a['possible'], mb_strtolower($b['name'])]);

    $types = ['attack' => 0, 'defense' => 0, 'raid' => 0];
    $months = [];
    $joined = $listed = 0;
    foreach ($battles as $b) {
        if (isset($types[$b['battle_type']])) {
            $types[$b['battle_type']]++;
        }
        $month = (int)substr($b['battle_date'], 5, 2);
        $months[$month] ??= ['battles' => 0, 'joined' => 0, 'listed' => 0];
        $months[$month]['battles']++;
        $months[$month]['joined'] += $b['joined'];
        $months[$month]['listed'] += $b['listed'];
        $joined += $b['joined'];
        $listed += $b['listed'];
    }

    return [
        'total' => count($battles),
        'types' => $types,
        'participation' => $listed ? 100 * $joined / $listed : null,
        'first' => $battles ? $battles[0]['battle_date'] : null,
        'last' => $battles ? $battles[count($battles) - 1]['battle_date'] : null,
        'months' => $months,
        'members' => $rows,
    ];
}

// members.joined_at liegt als TT.MM.JJJJ oder ISO vor
function yearlyIsoDate(?string $date): string {
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})/', (string)$date, $m)) {
        return "$m[3]-$m[2]-$m[1]";
    }
    return preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$date) ? substr($date, 0, 10) : '';
}

function yearlyPercent(?float $value): string {
    return $value === null ? '–' : number_format($value, 1, ',', '') . ' %';
}

function renderYearlyStats(array $stats): void {
    if (!$stats['total']) {
        echo '<p>Für dieses Jahr sind keine Kämpfe erfasst.</p>';
        return;
    }
    $cards = [
        'Kämpfe' => $stats['total'],
        'Angriffe' => $stats['types']['attack'],
        'Verteidigungen' => $stats['types']['defense'],
        'Raids' => $stats['types']['raid'],
        'Ø Teilnahme' => yearlyPercent($stats['participation']),
        'Mitglieder' => count($stats['members']),
    ];
    $monthNames = [1 => 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
    $ranks = ['Anführer' => 1, 'Offizier' => 2, 'Mitglied' => 3];
    ?>
    <div class="stats-grid stats-grid-year">
        <?php foreach ($cards as $label => $value): ?>
        <div class="stat-card">
            <div class="stat-label"><?php echo e($label); ?></div>
            <div class="stat-value"><?php echo e((string)$value); ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <h2>Teilnahme pro Monat</h2>
    <div class="month-chart">
        <?php foreach ($stats['months'] as $month => $m): $pct = 100 * $m['joined'] / $m['listed']; ?>
        <div class="month" title="<?php echo $m['battles']; ?> Kämpfe">
            <strong><?php echo round($pct); ?> %</strong>
            <div class="month-bar" style="height:<?php echo round($pct * 1.2); ?>px"></div>
            <span><?php echo $monthNames[$month]; ?></span>
            <small><?php echo $m['battles']; ?></small>
        </div>
        <?php endforeach; ?>
    </div>

    <h2>Mitglieder</h2>
    <p class="year-note">Gewertet wird nur, was in die Zeit der Mitgliedschaft fällt.</p>
    <div class="year-scroll">
        <table class="year-table">
            <thead>
                <tr>
                    <th>#</th>
                    <?php foreach (['Mitglied' => 'asc', 'Rang' => 'asc', 'Level' => 'desc', 'Dabei seit' => 'asc',
                                    'Angriffe' => 'desc', 'Verteid.' => 'desc', 'Raids' => 'desc',
                                    'Gesamt' => 'desc', 'Quote' => 'desc'] as $head => $first): ?>
                    <th class="sortable" data-first="<?php echo $first; ?>"><?php echo $head; ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stats['members'] as $i => $m):
                    $since = $m['joined_at'];
                    $class = $m['quote'] >= 90 ? 'progress-excellent' : ($m['quote'] >= 60 ? 'progress-good' : 'progress-poor'); ?>
                <tr>
                    <td><?php echo $i + 1; ?></td>
                    <td data-v="<?php echo e(mb_strtolower($m['name'])); ?>"><?php echo e($m['name']); ?></td>
                    <td data-v="<?php echo $ranks[$m['rank']] ?? 4; ?>"><?php echo e($m['rank']); ?></td>
                    <td data-v="<?php echo $m['level']; ?>"><?php echo $m['level']; ?></td>
                    <td data-v="<?php echo $since; ?>"><?php echo $since ? date('d.m.Y', strtotime($since)) : '–'; ?></td>
                    <?php foreach (['attack', 'defense', 'raid'] as $type): [$yes, $all] = $m[$type]; ?>
                    <td data-v="<?php echo $all ? $yes / $all : -1; ?>"><?php echo "$yes/$all"; ?></td>
                    <?php endforeach; ?>
                    <td data-v="<?php echo $m['joined']; ?>"><?php echo "{$m['joined']}/{$m['possible']}"; ?></td>
                    <td data-v="<?php echo $m['quote'] ?? -1; ?>">
                        <?php if ($m['quote'] === null): ?>–<?php else: ?>
                        <div class="progress-container">
                            <div class="progress-bar <?php echo $class; ?>"><div class="progress-fill" style="width:<?php echo round($m['quote']); ?>%"></div></div>
                            <span class="progress-text"><?php echo yearlyPercent($m['quote']); ?></span>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function yearlyPeriod(array $stats): string {
    if (!$stats['total']) {
        return '';
    }
    return 'Erfasste Kämpfe vom ' . formatDate($stats['first']) . ' bis ' . formatDate($stats['last']);
}

function ensureShareTable(): void {
    getDB()->exec('CREATE TABLE IF NOT EXISTS stats_share_links (
        token TEXT PRIMARY KEY,
        guild_id INTEGER NOT NULL REFERENCES guilds(id) ON DELETE CASCADE,
        year INTEGER NOT NULL,
        expires_on TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
    )');
}

function shareLinks(int $guildId, int $year): array {
    ensureShareTable();
    return query('SELECT token, expires_on FROM stats_share_links
                  WHERE guild_id = ? AND year = ? ORDER BY created_at', [$guildId, $year]);
}

function findShareLink(string $token): ?array {
    if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
        return null;
    }
    ensureShareTable();
    $link = queryOne('SELECT l.guild_id, l.year, l.expires_on, g.name AS guild_name
                      FROM stats_share_links l JOIN guilds g ON g.id = l.guild_id
                      WHERE l.token = ?', [$token]);
    return $link ?: null;
}

// Gültig bis einschließlich des Ablauftags
function shareExpired(string $expiresOn): bool {
    return $expiresOn < date('Y-m-d');
}

function validExpiry(string $date): bool {
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date && !shareExpired($date);
}
