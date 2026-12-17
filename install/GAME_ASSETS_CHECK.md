# Spiel-Assets prüfen (check_game_assets.php)

Das Skript merkt, wenn sich die Item-Bundles im Spiel ändern, und legt geänderte Bundles in `storage/game_assets/staging/<sfprod…>/` ab. Danach schneidet `cli/publish_game_assets.py` fehlende Icons aus und öffnet einen PR. Der Merge bleibt manuell.

## Cron einrichten (dns1)

Einmalig `/etc/cron.d/sfguilds-assets` anlegen (täglich, kurz nach 06:00):

```
17 6 * * * www-data php -d memory_limit=512M /var/www/sfguildsv2/cli/check_game_assets.php >> /var/log/sfguilds-assets.log 2>&1
```

`storage/game_assets` muss für `www-data` beschreibbar sein:

```bash
chown -R www-data:www-data /var/www/sfguildsv2/storage/game_assets
chmod 775 /var/www/sfguildsv2/storage/game_assets
```

Der erste Lauf speichert nur den Ausgangszustand (`storage/game_assets/state.json`) und lädt nichts. Mit `--download` lädt er stattdessen alle 25 Bundles.

## Benachrichtigung

Bei einer Änderung schickt das Skript eine Telegram-Nachricht (kurz) und eine Mail (mit Details). Die Zugangsdaten liest es aus `/usr/local/bin/notify.sh` (`TELEGRAM_TOKEN`, `TELEGRAM_CHATID`, `MAIL_TO`), wie `technitium-update-check`; im Repo stehen keine Secrets. Fehlt die Datei oder ist sie nicht lesbar, wird nichts verschickt.

Benachrichtigt wird bei geänderten Bundles, bei einem neuen Client-Build ohne Bundle-Änderung und bei einem Fehler (ein gleichbleibender Fehler nur einmal, nicht bei jedem Lauf).

Testnachricht (als `www-data`, damit auch Lese- und Mailrechte stimmen):

```bash
sudo -u www-data php /var/www/sfguildsv2/cli/check_game_assets.php --test-notify
```

## Was passiert bei einer Änderung

- Neuer Client-Build (`productVersion` oder `dataUrl` in `sfgame.net/js/build.json`): das Skript lädt die `data`-Datei (ca. 25 MB), liest den Asset-Pfad (`sfprodX.Y.Z`) aus und vergleicht danach pro Bundle den Hash.
- Geänderte Bundles landen in `storage/game_assets/staging/<Pfad>/`; der Eintrag steht im Aktivitätslog ("Spiel-Assets geändert"), Fehler im Fehlerlog.
- Danach: `publish_game_assets.py` legt nur fehlende Dateien unter `public/assets/images/items/` an, pusht `feature/item-icons-<Pfad>` und öffnet den PR.

## Zuschnitt und PR einrichten (dns1)

UnityPy in einem eigenen venv:

```bash
python3 -m venv /opt/unitypy-venv
/opt/unitypy-venv/bin/pip install UnityPy==1.25.4
```

Für Push und PR einen Forgejo-Token mit `write:repository` anlegen (am besten eigener Bot-Benutzer mit Zugriff nur auf dieses Repo) und als einzige Zeile speichern:

```bash
install -d -m 750 -g www-data /etc/sfguilds
install -m 640 -g www-data /dev/null /etc/sfguilds/assets-token
nano /etc/sfguilds/assets-token
```

Ohne Token werden fehlende Icons nur gemeldet. Testlauf:

```bash
runuser -u www-data -- /opt/unitypy-venv/bin/python -I /var/www/sfguildsv2/cli/publish_game_assets.py /var/www/sfguildsv2/storage/game_assets/staging/<Pfad> --dry-run
```

## Prüfen

```bash
php /var/www/sfguildsv2/cli/check_game_assets.php
cat /var/www/sfguildsv2/storage/game_assets/state.json
```

Ohne Änderung gibt das Skript "Keine Änderungen." aus. Bei Fehlern endet es mit Exit-Code 1 und schreibt ins Fehlerlog.
