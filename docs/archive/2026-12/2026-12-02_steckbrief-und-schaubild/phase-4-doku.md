# Phase 4 — Doku, ADR, Briefing, Demo-Artikel

## Kontext (vorher lesen)

- `README.md` dieses Plans (Kontrakt, „Von mir gesetzt“).
- `docs/decisions/032-gestaltungs-bausteine.md`, `docs/decisions/030-diagramme-als-server-svg.md`, `docs/decisions/README.md` (Index).
- `app/mcp/style-guide.md` Abschnitte „Klassen für Gestaltungsmittel“, „Bausteine“.
- `bin/demo/gletscherschmelze-alpen-messnetz.html` (Demo-Artikel mit allen Bausteinen).
- `docs/code-map.md` (Zeile zu `Site/`).
- Redaktionsrichtlinien über MCP: `get_document editorial_guidelines`, Abschnitt 7 „Bausteine“ (Tabelle).

## AK

1. `docs/decisions/038-steckbrief-und-schaubild.md` (Kontext, Entscheidung, Verworfen: Mermaid im Browser, eigener Baustein `profile`; Folgen) und Eintrag im ADR-Index.
2. ADR-032 „Größengrenzen“: `bausteine.css` ≤ 22 000 (gemessener Wert in Klammern).
3. Style-Guide: Klasse `diagram` in der Klassenliste; Punkt „Schaubild“ unter „Bausteine“ mit Zweck (Ablauf, Stammbaum, Hierarchie; Zahlen gehören in `chart`), Syntax, Grenzen aus dem Kontrakt, ein Beispiel je `flow` und `tree`.
4. Demo-Artikel enthält einen Steckbrief und ein Schaubild; `php bin/dispatch build` lokal fehlerfrei.
5. `code-map.md` nennt `DiagramData` und `DiagramRenderer`.
6. Briefing Abschnitt 7, Tabelle um zwei Zeilen ergänzt (per `update_document`, Notiz „Steckbrief und Schaubild“): „stellt eine Person, Figur, ein Spiel oder einen Ort vor → Steckbrief“; „erklärt einen Ablauf, eine Entwicklung oder eine Verwandtschaft → Schaubild“. Erst nach dem Deploy des Codes, sonst verlangt das Briefing einen Baustein, den der Server noch nicht kennt.

## Checkliste

- [x] ADR-038 und Index nach AK 1.
- [x] ADR-032 nach AK 2.
- [x] Style-Guide nach AK 3.
- [x] Demo-Artikel ergänzt; Build wegen fehlender MySQL-Verbindung offen.
- [x] `code-map.md` nennt beide Klassen bereits.
- [x] Commit und Push; Deploy laut Inhaber durchgeführt. Rauchtest hier nicht ausgeführt.
- [x] Briefing nach AK 6 (Revision 14).
- [x] `STATE.md` aktualisieren, Plan nach `docs/archive/2026-12/` verschieben.

## Report-Back

Lokaler Build am 2026-12-03 versucht: MySQL-Verbindung abgelehnt. Deploy durch den Inhaber bestätigt; Briefing danach aktualisiert. Rauchtest hier nicht ausgeführt.
