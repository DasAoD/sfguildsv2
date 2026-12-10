<?php
/**
 * Teilen-Links der Jahresstatistik
 * Nur Admins: erstellen, Ablaufdatum ändern, sperren
 */
require_once __DIR__ . '/../includes/bootstrap_api.php';
require_once __DIR__ . '/../includes/yearly_stats.php';

requireAdminAPI();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Methode nicht erlaubt', 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    jsonError('Ungültige JSON-Daten', 400);
}
$action = $input['action'] ?? '';
$token = is_string($input['token'] ?? null) ? $input['token'] : '';
$expires = is_string($input['expires_on'] ?? null) ? $input['expires_on'] : '';

try {
    ensureShareTable();

    if ($action === 'create') {
        $guildId = (int)($input['guild_id'] ?? 0);
        $year = (int)($input['year'] ?? 0);
        if (!in_array($year, yearlyStatsYears($guildId), true)) {
            jsonError('Für diese Gilde und dieses Jahr gibt es keine Kämpfe', 400);
        }
        if (!validExpiry($expires)) {
            jsonError('Das Ablaufdatum muss heute oder in der Zukunft liegen', 400);
        }
        execute('INSERT INTO stats_share_links (token, guild_id, year, expires_on) VALUES (?, ?, ?, ?)',
            [bin2hex(random_bytes(24)), $guildId, $year, $expires]);
        logActivity('Teilen-Link erstellt', ['Guild-ID' => $guildId, 'Jahr' => $year, 'Ablauf' => $expires]);
    } elseif ($action === 'update' || $action === 'revoke') {
        $link = findShareLink($token);
        if (!$link) {
            jsonError('Link nicht gefunden', 404);
        }
        $context = ['Guild-ID' => $link['guild_id'], 'Jahr' => $link['year']];
        if ($action === 'update') {
            if (!validExpiry($expires)) {
                jsonError('Das Ablaufdatum muss heute oder in der Zukunft liegen', 400);
            }
            execute('UPDATE stats_share_links SET expires_on = ? WHERE token = ?', [$expires, $token]);
            logActivity('Teilen-Link Ablaufdatum geändert', $context + ['Ablauf' => $expires]);
        } else {
            execute('DELETE FROM stats_share_links WHERE token = ?', [$token]);
            logActivity('Teilen-Link gesperrt', $context);
        }
    } else {
        jsonError('Unbekannte Aktion', 400);
    }

    jsonResponse(['success' => true]);
} catch (Throwable $e) {
    logError('yearly_share failed', ['error' => $e->getMessage()]);
    jsonError('Serverfehler', 500);
}
