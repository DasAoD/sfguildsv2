# Rust Examples (sf-api)

Diese Dateien sind Examples für [sf-api](https://github.com/the-marenga/sf-api)
und gehören in `/root/sf-api-050/examples/` auf dns1.

**Aktuell getestete sf-api Version: v0.5.0** (kompatibel mit S&F-Client-Build 32.000.261110.1, benötigt rustc ≥ 1.95)

## Deployment

```bash
cp rust_examples/fetch_guild_reports.rs /root/sf-api-050/examples/
cp rust_examples/list_chars.rs          /root/sf-api-050/examples/
cp rust_examples/member_sync.rs         /root/sf-api-050/examples/
cp rust_examples/character_sync.rs      /root/sf-api-050/examples/
cp rust_examples/guild_battle_time.rs   /root/sf-api-050/examples/
cd /root/sf-api-050
cargo build --release --example fetch_guild_reports
cargo build --release --example list_chars
cargo build --release --example member_sync
cargo build --release --example character_sync
cargo build --release --example guild_battle_time
cp target/release/examples/fetch_guild_reports /opt/sf-api/
cp target/release/examples/list_chars          /opt/sf-api/
cp target/release/examples/member_sync         /opt/sf-api/
cp target/release/examples/character_sync      /opt/sf-api/
cp target/release/examples/guild_battle_time   /opt/sf-api/
chown root:www-data /opt/sf-api/fetch_guild_reports /opt/sf-api/list_chars /opt/sf-api/member_sync /opt/sf-api/character_sync /opt/sf-api/guild_battle_time
chmod 750           /opt/sf-api/fetch_guild_reports /opt/sf-api/list_chars /opt/sf-api/member_sync /opt/sf-api/character_sync /opt/sf-api/guild_battle_time
```

## Nach S&F-Spielupdates

sf-api muss ggf. aktualisiert und neu gebaut werden:

```bash
cd /root/sf-api-050
git pull origin main
# Cargo.toml prüfen und ggf. anpassen:
#   tokio: features müssen ["sync","time","macros","rt-multi-thread"] enthalten
#   unidecode = "0.3" muss in [dependencies] stehen
#   Bei Merge-Konflikten: upstream-Version behalten, unsere Features ergänzen
cargo build --release --example fetch_guild_reports
cargo build --release --example list_chars
cargo build --release --example member_sync
cargo build --release --example character_sync
cargo build --release --example guild_battle_time
# danach wie oben nach /opt/sf-api/ kopieren
```
