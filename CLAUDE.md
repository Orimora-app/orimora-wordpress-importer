# WordPress Adapter-Plugin (`orimora-sync`)

> Eigenständiges **PHP/WordPress**-Plugin in **eigenem Repo**
> (`Orimora-app/orimora-wordpress-importer`, Branch-Flow `dev` → `main`). Orimora ist
> **kein** Monorepo — jedes Teilprojekt (App+Docs, Homepage, WordPress-/Kirby-Importer,
> n8n-Node, Obsidian-Plugin) ist ein separates Repo unter der Org `Orimora-app`.
> **Quelle/Vertrag:** die öffentliche
> Orimora-Lese-API `GET /api/v1/collections` und `GET /api/v1/documents?collectionId=…&format=markdown`.
> Bei Vertrags-Fragen dort nachsehen, nicht raten.
>
> **Modell (seit 0.2): Pull / Browse-Import.** Das Plugin war früher ein
> Webhook-Empfänger (Push); das war die falsche Richtung. Jetzt **zieht** es: ein
> Folder-Share-Token authentifiziert nur-lesende GETs gegen Orimora; der Admin browst
> die freigegebene Collection und importiert Docs als **Entwurf**.

## Stack & Konventionen

- PHP ≥ 8.2, WP ≥ 6.4, Block-Editor. Namespace `Orimora\Sync\` (PSR-4 → `src/`).
- **PHP-Untergrenze sauber durchsetzen:** Header `Requires PHP`, `composer.json`
  (`require.php` + `config.platform.php`) und der Versions-Guard in `orimora-sync.php`
  müssen übereinstimmen. Composers `platform-check` ist **aus** (`config.platform-check:
  false`), weil es bei zu altem PHP fatal abbricht (White Screen); stattdessen prüft der
  Guard selbst und zeigt eine Admin-Notice. Min-PHP heben = alle drei Stellen anpassen.
- `declare(strict_types=1)` in jeder Datei; `defined('ABSPATH') || exit;` als Guard.
- Tabs zum Einrücken (wie das Hauptrepo). Sprechende Namen, kleine Klassen, eine
  Verantwortung pro Klasse.
- Composer für Runtime-Deps (`league/commonmark`); `vendor/` ist gitignored.
- **Distribution (wichtig):** Endnutzer dürfen **nie** `composer install` ausführen — so
  installiert man WP-Plugins nicht. Das auslieferbare Zip (mit `vendor/`) baut der
  Release-Workflow (`.github/workflows/release.yml`) bei einem `v*`-Tag und hängt es ans
  GitHub-Release. `composer install` ist nur für Entwicklung/Tests. Der Haupt-File-Guard
  zeigt nur eine Notice, wenn `vendor/` fehlt — das darf im Release nie passieren.
- **i18n ist Grundstandard** (EN Baseline + DE ausgeliefert). Alle nutzersichtbaren
  Strings über `__()/esc_html__()/esc_attr__()` mit Text-Domain `orimora-sync`.
  Header `Text Domain` + `Domain Path: /languages`; `load_plugin_textdomain` läuft auf
  `init` (Plugin.php). Katalog in `languages/`: `orimora-sync.pot` (Vorlage) +
  `orimora-sync-de_DE.po`/`.mo`. **Workflow bei neuen/geänderten Strings:** POT neu
  erzeugen (`xgettext --from-code=UTF-8 --language=PHP --keyword=__ --keyword=esc_html__
  --keyword=esc_attr__ --keyword=esc_html_e --keyword=_e --package-name="Orimora Sync"
  --msgid-bugs-address="https://orimora.com" --copyright-holder="Orimora"
  -o languages/orimora-sync.pot orimora-sync.php $(find src -name '*.php' | sort)`,
  danach im POT-Header `charset=CHARSET` → `charset=UTF-8`; ohne `--from-code` bricht
  xgettext an den Nicht-ASCII-Strings ab), dann `msgmerge` in die de_DE.po,
  fehlende übersetzen, `msgfmt -c` kompilieren, mit `msgcmp <po> <pot>` exakte Deckung
  prüfen. `.po`/`.mo`/`.pot` liegen im Release-Zip (languages/ nicht excludiert).

## Sicherheit (die Vertrauensgrenze)

- **Kein eingehender Endpunkt mehr.** Die Vertrauensgrenze ist _ausgehend_: das
  Plugin ruft Orimora mit dem Folder-Share-Token (`Authorization: Bearer kb_…`)
  über die **WP-HTTP-API** (`wp_remote_get`) auf. Der Token ist nur-lesend +
  nur-veröffentlicht (serverseitig erzwungen), kann also nichts schreiben/leaken.
- **Token-Hygiene:** bevorzugt aus der `ORIMORA_SYNC_TOKEN`-Konstante; sonst Option
  `orimora_sync_token` (autoload=no). Nie loggen, nie im Response/Markup ausgeben.
- **Admin-Aktionen sind nonce- + capability-geschützt:** Verbindung speichern →
  `manage_options`; Mapping (Settings API, `options.php`) → `manage_options`;
  Browse/Import → `edit_posts` öffnet nur die Seite. Jede admin-post-Aktion mit
  `check_admin_referer` + `current_user_can`.
- **Import = nur was der importierende User in WordPress selbst dürfte.**
  `wp_insert_post`/`wp_update_post` prüfen keine Capabilities; das Mapping (vom Admin
  gesetzt) ist deshalb keine Erlaubnis. Jeder Schreibzugriff läuft über
  `Sync\ImportPolicy` (an einen benannten User gebunden): Anlegen braucht
  `edit_posts` + `create_posts` des Ziel-Post-Types, `publish`/`private` braucht
  dessen `publish_posts` (sonst `pending`, wie der WP-Editor), Re-Import braucht
  `edit_post` auf genau diesem Post, Term-Zuweisung `assign_terms`, Bild-Sideload
  `upload_files`. Ohne User (Cron, WP-CLI) wird nichts importiert — ein künftiger
  nicht-interaktiver Pfad muss mit `ImportPolicy::forUser()` sagen, für wen er läuft.
  Neue Schreibpfade im Importer nie an der Policy vorbei.
- Jede Ausgabe escapen (`esc_html/esc_url/esc_attr`), jede Eingabe sanitizen.

## Feld-Ownership (design §4) — beim Import nicht verletzen

- **Orimora besitzt** Titel + Rumpf. **Das CMS besitzt** Slug, Publish-Status, SEO,
  Bild-Anpassungen. Daher: **Anlegen** = Titel+Rumpf+Initial-Slug+`draft`;
  **Re-Import** = **nur** Titel+Rumpf (Status/Slug/Post-Type/Taxonomie unangetastet).
- Re-Import ist explizit + **immer gewarnt** (JS-Confirm). „Neuere Version verfügbar"
  wird on-demand berechnet (`_orimora_updated_at` vs. `updated_at` aus dem Pull).

## WP-Eigenheiten

- Block-Output muss valides Block-Markup sein (`<!-- wp:… -->`); Unbekanntes →
  `core/html`-Fallback statt Datenverlust.
- Bild-Sideload kann teuer sein → v2 in einen Action-Scheduler-Job auslagern.

## Eingebaut

Browse-Import unter **Orimora → Import**: Ordner browsen, Docs auswählen, als
Entwurf importieren; „bereits importiert"/„neuere Version verfügbar"-Status pro Doc.
Bilder in die **Mediathek** (kein Hotlink; Dedup via `_orimora_src`-Meta). **Mermaid
lokal gebündelt** (`assets/vendor/`, kein CDN; `securityLevel: 'strict'`). Verbindung
(URL + Token) im Admin oder per `ORIMORA_SYNC_BASE_URL`/`ORIMORA_SYNC_TOKEN`-Konstante.

## v1-Grenzen (bewusst)

Eine Freigabe pro Site (mehrere Token-Quellen später) · Import ist synchron im Admin-Request (v2: Action-Scheduler für viele
Docs/Bilder) · Bild-Re-Import erzeugt in WP eine **neue** Datei (alte verwaist —
WP-Eigenheit, §5).

## Tests

WP-freie Unit-Tests (`tests/`, PHPUnit): `MarkdownToBlocks` (Block-Konvertierung),
`OrimoraClient` (Response-Parsing) und die Capability-Regeln des Imports
(`ImportCapabilitiesTest`: `DocumentUpserter` + `ImportPolicy` gegen In-Memory-Stubs der
WP-Funktionen in `tests/Support/wp-stubs.php`). Neue sicherheits-/parsing-kritische Logik
bekommt ebenfalls Tests. Die Stubs ersetzen keine WP-Laufzeit: wie WordPress selbst
`edit_post` auflöst oder Inhalte filtert, prüft nur ein Integrationstest in einer
WP-Test-Suite (nicht hier).
