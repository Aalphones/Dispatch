# Phase 2 — Schaubild: Syntax, Datenleser, Sanitizer, Formprüfung

## Kontext (vorher lesen)

- `README.md` dieses Plans, Abschnitt „Kontrakt → Schaubild“.
- `app/src/Site/ChartData.php`: Vorbild für einen Datenleser, der aus einer `figure` Daten und eine Fehlerliste liefert (`fromFigure()` → `['type', 'data', 'errors']`).
- `app/src/Util/Sanitizer.php`: Klassenliste Zeile 41–44, `keptAttributeValue()` ab Zeile 400.
- `app/src/Util/FormCheck.php`: `checkComponents()` ab Zeile 317, `checkChart()` Zeile 367 (Fehlerliste des Datenlesers als `component_invalid` ausgeben).
- `docs/decisions/030-diagramme-als-server-svg.md`.

## AK

1. Sanitizer kennt die Klasse `diagram`; behält an `figure.diagram` das Attribut `data-kind` (nur `flow`, `tree`), an `li` die Attribute `data-node` (`/^[a-z0-9-]{1,24}\z/`) und `data-from` (`/^[a-z0-9-]{1,24}(,[a-z0-9-]{1,24}){0,5}\z/`).
2. Neue Klasse `app/src/Site/DiagramData.php` (`final`, statisch `fromFigure(Element $figure): array{kind: string, nodes: list<array{key: string, label: string, from: list<string>, highlight: bool}>, levels: array<string, int>, errors: list<string>}`):
   - liest `data-kind` (fehlt/unbekannt → Fehler „Schaubild: data-kind muss flow oder tree sein.“),
   - liest alle `li` des ersten `ol`/`ul` direkt in der Figur; Beschriftung = getrimmter Text, gekürzt nie, länger als 60 Zeichen → Fehler,
   - prüft: 2 bis 24 Knoten; Schlüssel vorhanden und eindeutig; jeder Schlüssel in `data-from` existiert; kein Kreis (Tiefensuche); bei `tree` genau ein Knoten ohne `data-from` und je Knoten höchstens ein Vorgänger,
   - berechnet `levels`: Ebene = längster Weg von einer Wurzel (Knoten ohne Vorgänger = Ebene 0); höchstens 8 Ebenen und höchstens 6 Knoten je Ebene, sonst Fehler mit Zahl.
   - Fehlersätze auf Deutsch, je einer pro Problem, mit dem betroffenen Schlüssel.
3. `FormCheck::checkComponents()` ruft für jedes `figure.diagram` `DiagramData::fromFigure()` und meldet jeden Fehler als `component_invalid` „Schaubild: …“.
4. Kein Renderer in dieser Phase: ein `figure.diagram` bleibt bis Phase 3 als Liste stehen (die Sanitizer-Ausgabe ist gültiges HTML).

## Checkliste

- [x] `Sanitizer.php`: `'diagram'` in die Klassenliste; drei Zeilen in `keptAttributeValue()` nach AK 1 (Konstanten `DIAGRAM_KINDS`, `NODE_PATTERN`, `NODE_LIST_PATTERN`).
- [x] `DiagramData.php` nach AK 2, Docblock in der Art von `ChartData`.
- [x] `FormCheck.php` nach AK 3.
- [x] Probe-Skript im Scratchpad (nicht im Repo): fünf Figuren (gültiger Ablauf mit Zusammenführung, gültiger Baum, Kreis, zwei Wurzeln im Baum, 25 Knoten) durch `DiagramData::fromFigure()` schicken und Fehlerlisten ansehen.
- [x] `php -l` auf alle geänderten Dateien.

## Report-Back
