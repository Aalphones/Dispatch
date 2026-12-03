# Phase 3 — Schaubild: Anordnung und SVG-Zeichnung

## Kontext (vorher lesen)

- `README.md` dieses Plans, Abschnitt „Kontrakt → Schaubild“ (Ausgabe-Markup).
- `app/src/Site/DiagramData.php` aus Phase 2 (`nodes`, `levels`).
- `app/src/Site/ChartShapes.php` (SVG-Elemente im richtigen Namensraum, `label()`, `group()`, `withTooltip()`), `app/src/Site/ChartRenderer.php` Zeile 160–200 (Aufbau einer Figur mit Fläche und Textalternative in `details`).
- `app/src/Site/ContentRenderer.php`: `render()` Zeile 72, `renderCharts()` Zeile 145 als Vorbild (Fehler → `Log::error` + entfernen).
- `app/theme/diagramme.css` (Farbvariablen der Diagramme, Druck), `app/theme/bausteine.css`, `app/theme/artikel.js` Zeile 273.

## AK

1. Neue Klasse `app/src/Site/DiagramRenderer.php` (`final`, Konstruktor mit `HTMLDocument`, nutzt `ChartShapes`), Methode `render(array $data, ?Element $caption): Element` liefert die Figur nach Kontrakt.
2. Anordnung (keine Bibliothek):
   - Ebenen von oben nach unten; Kastenbreite 168, Kastenhöhe 28 + 18 je Textzeile, Abstand waagerecht 24, senkrecht 48 (SVG-Einheiten).
   - Reihenfolge innerhalb einer Ebene: erst nach dem Mittel der x-Positionen der Vorgänger (Schwerpunkt), bei Gleichstand nach Reihenfolge im Quelltext. Ebene 0 in Quelltext-Reihenfolge. Jede Ebene waagerecht zentriert auf die breiteste Ebene.
   - Beschriftung von Hand umbrochen an Wortgrenzen bei 20 Zeichen, höchstens 3 Zeilen, als `tspan` mit `x` und `dy`; ein Wort über 20 Zeichen bleibt ganz.
   - Pfeile: kubische Kurve von der Unterkante-Mitte des Vorgängers zur Oberkante-Mitte des Nachfolgers, Pfeilspitze als `marker` (eine `defs` je Schaubild, `id` = `schaubild-N-pfeil`, N zählt je Artikel).
   - `viewBox` aus der berechneten Gesamtgröße plus 8 Rand; `width`/`height` nicht setzen (skaliert per CSS).
3. Barrierefreiheit: `svg role="img"`, `aria-label` = Bildunterschrift oder „Schaubild mit N Schritten“; jeder Kasten trägt `title` mit der vollen Beschriftung; die Liste in `details.schaubild-liste` nennt je Knoten „Beschriftung (nach: Vorgänger, …)“.
4. `ContentRenderer`: neue Methode `renderDiagrams()` direkt nach `renderCharts()`; Fehlerliste nicht leer → `Log::error('Schaubild hat Formfehler und entfällt', …)` und Figur entfernen; sonst ersetzen und `hasComponents = true`.
5. `bausteine.css`: Kästen `fill: var(--paper-2)`, Rand `var(--rule-strong)` 1.5, Radius 6; `highlight`-Kasten Rand und Text `var(--accent-ink)`; Pfeile `var(--ink-3)`; Schrift `var(--sans)` 13px; `.schaubild-flaeche` scrollt waagerecht bei Überbreite (`overflow-x: auto`), SVG `max-width: 100%` nur, solange die Breite ≤ 720 Einheiten ist, sonst Mindestbreite 560px. Druck: schwarzer Rand, weiße Füllung. Kein Schatten, kein Verlauf, keine Animation.
6. `artikel.js` Zeile 273: `.schaubild` in die erste Selektorliste.
7. `wc -c app/theme/bausteine.css` ≤ 22 000.

## Checkliste

- [x] `DiagramRenderer.php` nach AK 1–3.
- [x] `ContentRenderer.php` nach AK 4, mit je Artikel zurückgesetztem `diagramCount`. Beide Klassen stehen im selben Namensraum.
- [x] `bausteine.css`, `artikel.js` nach AK 5–6.
- [x] Fünf Figuren aus Phase 2, Verzweigung mit Zusammenführung und 60-Zeichen-Knoten sowie breite Ebene über `ContentRenderer` geprüft. SVG im Scratchpad gespeichert. Browserprüfung in Hell und Dunkel sowie Messung der Pfeile gegen die Kästen erfolgreich.
- [x] `php -l` auf beiden geänderten PHP-Dateien und Syntaxprüfung des JS-Moduls erfolgreich.

## Report-Back

Status: complete. Pfeile über mehrere Ebenen laufen durch den Außenrand und biegen in den Reihenlücken ab. Bei dichten Abläufen können Pfeile einander überlagern. Die Textalternative trennt die Vorgänger je Knoten. `bausteine.css` hat 18 307 Byte. Der lokale Website-Build scheitert weiterhin an der abgelehnten MySQL-Verbindung.
