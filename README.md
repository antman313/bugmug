![Version](https://img.shields.io/badge/version-0.1.0-blue)
![License](https://img.shields.io/badge/license-GPLv2-green)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777)
![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-555)

Shortcodes:
  [bugmug_submit]
  [bugmug_list status="open,in_progress" priority="high" type="bug" per_page="10"]

Taxonomien:
  Status: open, in_progress, needs_info, done, closed
  Priorität: high, medium, low
  Ergebnis: fixed, not_a_bug, wont_do
  Typ: bug, feature, improvement

REST:
  GET/POST /wp-json/bugmug/v1/issues

Einstellungen:
  – E‑Mail Empfänger (Admin)
  – Reporter bei Statusänderung benachrichtigen (Checkbox)
  – SLA: Tage bis rot (Offen-Markierung)
  – Bei Ergebnis automatisch schließen (Checkbox)
  – Release JSON URL + ZIP URL (Updater)
  – Daten beim Deinstallieren löschen (Checkbox; erfordert uninstall.php)

Admin-Header:
  – Datei inc/admin-header.php (optional, sonst Fallback) + css/admin.css + pics/bugmug-logo.svg
