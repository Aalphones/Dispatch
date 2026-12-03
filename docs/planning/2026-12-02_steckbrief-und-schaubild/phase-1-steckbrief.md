# Phase 1 — Steckbrief: Faktenkasten mit Bild und Eckdaten

## Kontext (vorher lesen)

- `README.md` dieses Plans, Abschnitt „Kontrakt → Steckbrief“.
- `app/src/Util/Sanitizer.php`: Klassenliste ab Zeile 41, `keptAttributeValue()` ab Zeile 400 (Muster `'div data-media'` für `gallery`).
- `app/src/Util/FormCheck.php`: `checkComponents()` ab Zeile 317, Muster `checkBeforeAfter()` (bekannte UIDs), `componentInvalid()`.
- `app/src/Site/ContentRenderer.php`: `render()` Zeile 72 (Reihenfolge der `render*`-Aufrufe), `renderHotspots()`/`buildHotspots()` Zeile 446–485 als Vorbild (Medium holen, fehlt → `Log::error` + entfernen, `buildPicture()`, `buildCaption()`, `$this->hasComponents = true`).
- `app/theme/style.css` Zeile 206–208 (heutiger Stil `.factbox`), `app/theme/bausteine.css` (Stil der Bausteine), `app/theme/artikel.js` Zeile 273 (Selektorliste, die in der Vorschau `bausteine.css` nachlädt).
- `docs/decisions/032-gestaltungs-bausteine.md` (drei Stellen je Baustein).

## AK

1. Sanitizer behält `data-media` an `aside` und `div` mit Klasse `factbox` (Muster `self::MEDIA_PATTERN`, eine UID); an anderen `aside`/`div` ohne `gallery`/`factbox` fällt es weiter weg.
2. Formprüfung: `factbox` mit `data-media`, dessen UID unbekannt oder kein Bild ist → `component_invalid` „Der Steckbrief braucht ein bekanntes Bild in data-media.“; `dl` mit mehr als 8 `dt` → `component_invalid` „Ein Steckbrief zeigt höchstens 8 Eckdaten, es sind N.“
3. Renderer: `aside.factbox[data-media]` und `div.factbox[data-media]` mit Bild → Ausgabe nach Kontrakt (`factbox steckbrief`, `figure.steckbrief-bild` mit Bild und Nachweiszeile, `div.steckbrief-text`, `dl.steckbrief-daten`), `hasComponents = true`. Fehlt das Medium → `Log::error`, `data-media` entfernen, Kasten bleibt als normaler Faktenkasten stehen (nicht löschen: der Text ist Inhalt).
4. Der Aufruf `renderFactboxes()` steht in `render()` **vor** `renderFigures()`.
5. `bausteine.css`: `.steckbrief` als Raster, ab `min-width: 40rem` zwei Spalten (Bild 2fr links, Text 3fr), darunter einspaltig; `.steckbrief-daten` als zweispaltiges Raster (`dt` gedämpft `var(--ink-3)`, `dd` normal), Trennlinie `var(--rule)` zwischen Zeilen; Bild `aspect-ratio: 1`, `object-fit: cover`, Radius wie `.factbox` (4px). Kein Schatten, kein Verlauf. Druck: `break-inside: avoid` (in `style.css` steht `.factbox` schon in der Druckregel Zeile 576).
6. `artikel.js` Zeile 273: `.steckbrief` in die erste Selektorliste (lädt `bausteinestil`) aufnehmen.
7. Style-Guide `app/mcp/style-guide.md`, Abschnitt „Bausteine“: neuer Punkt „Steckbrief“ mit Zweck (Person, Figur, Spiel, Ort auf einen Blick), Syntax aus dem Kontrakt, Grenze 8 Eckdaten, Hinweis „das Bild zählt als Bild im Text“.

## Checkliste

- [x] `Sanitizer.php`: in `keptAttributeValue()` die Zeile `'div data-media'` erweitern zu `'div data-media', 'aside data-media'`; Wert: `gallery` → `GALLERY_MEDIA_PATTERN`, `factbox` → `MEDIA_PATTERN`, sonst `null`.
- [x] `FormCheck.php`: in `checkComponents()` Schleife über `.factbox[data-media]` → neue Methode `checkFactbox(\Dom\Element $box, array $mediaByUid)` nach AK 2; Konstante `MAX_FACTS = 8`.
- [x] `ContentRenderer.php`: neue Methoden `renderFactboxes()` und `buildFactbox(Element $box, array $medium): void` (baut um, ersetzt Kinder), Aufruf in `render()` vor `renderFigures()`; Größen `self::SIZES_BY_LAYOUT['left']`.
- [x] `bausteine.css` nach AK 5, Versionskopf/Kommentar wie die anderen Abschnitte der Datei.
- [x] `artikel.js` nach AK 6.
- [x] `style-guide.md` nach AK 7; in der Klassenliste (Zeile 18) bei `factbox` „(mit `data-media` als Steckbrief, siehe „Bausteine“)“ ergänzen.
- [x] `php -l` auf `Sanitizer.php`, `FormCheck.php`, `ContentRenderer.php`.

## Report-Back

PHP-Syntaxprüfung bestanden. Der lokale Build konnte keine Verbindung zu MySQL herstellen; das finale Build-AK bleibt offen. Die Darstellung wurde nicht im Browser geprüft.
