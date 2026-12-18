# Arbeitsprotokoll – api-connector

Neueste Einträge oben.

---

## 18.12.2026 – Fehlerantworten nicht mehr als Bild oder PDF cachen

**Ziel:** Im Shop erschienen kaputte Flaschenbilder. Ursache: `Images::getExternalImage()` schrieb jede Antwort der
Vinou-API in den Cache, auch ein 404 („not found“, 9 Bytes). Der Shop lieferte diese Datei danach mit Status 200 als
Bild aus, bis der Cache geleert wurde. `Pdf::getExternalPDFBinary()` hatte dasselbe Muster.

**Durchgeführte Schritte:**
- `Classes/FileHandler/Images.php`: geschrieben wird nur bei Status 2xx und wenn die Daten ein Bild sind
  (`Images::isImageData()`, `getimagesizefromstring`). Eine vorhandene Cache-Datei bleibt bei einem Fehler stehen.
- `Classes/FileHandler/Pdf.php`: geschrieben wird nur bei Status 2xx und wenn die Daten mit `%PDF` beginnen.

**Testergebnisse (PHP 8.2 im Container des Demoshops, gegen api.vinou.de):** nicht unterstützte Bildgröße → 404,
keine Datei; gültige Größe → 200, Datei geschrieben; Fehler über vorhandener Datei → Datei bleibt; fehlendes PDF →
404, keine Datei. `php -l` ohne Fehler.

**Geänderte Dateien:** `Classes/FileHandler/Images.php`, `Classes/FileHandler/Pdf.php`, `tests/cache.php` (neu),
`README.md`.

**Version:** Commit auf `master`, lokaler Tag `3.6.1` (Christian, 18.12.2026: Bugfix gehört auf den master mit eigenem
Versions-Tag). Gearbeitet in einem Worktree, weil im Haupt-Checkout auf `feature/api-client-refactoring`
uncommittete Änderungen liegen; dieselbe Änderung liegt dort noch uncommittet im Arbeitsstand.

**Offene Punkte / Risiken:**
- Pushen von `master` und Tag macht Christian. Danach `composer update vinou/api-connector` je Shop (Freigabe nötig).
- Fehlt ein Bild oder PDF dauerhaft, fragt der Shop die Vinou-API jetzt bei jedem Aufruf erneut (vorher lag die
  Fehlerdatei im Cache). Ein kurzes Merken von Fehlschlägen wäre der nächste Schritt, falls das in Logs auffällt.
- Bereits vorhandene Fehlerdateien in `Cache/Images` und `Cache/Pdf` der Shops bleiben, bis der Cache geleert wird.
