# Steckbrief und Schaubild — zwei neue Bausteine für anschaulichere Artikel

Artikel sollen bildlicher werden. Eine Zählung der 67 Live-Artikel vom 2026-12-02 ergab: 21 ohne jeden Baustein, 22 ohne Bild im Text. Zwei Formen fehlen dem Blog bisher ganz: eine Karte mit Bild und Eckdaten (Person, Spiel, Figur, Pokémon, Ort) und ein gezeichneter Ablauf oder Stammbaum. Beide stammen aus dem eigenen UI-Baukasten im Vault (Objekt-Karte mit Messwerten; Lücke „Schaubild-Block“).

Entscheidungen des Inhabers (2026-12-02): Der **Steckbrief erweitert den vorhandenen Faktenkasten** (`factbox`) um ein optionales Bild und eine Eckdaten-Liste. Das **Schaubild zeichnet der Server als SVG**, wie bei den Diagrammen (ADR-030), ohne Browser-Bibliothek.

## Phasen

| # | Phase | Datei | Komplexität | Status |
|---|---|---|---|---|
| 1 | Steckbrief: Faktenkasten mit Bild und Eckdaten | `phase-1-steckbrief.md` | standard | complete |
| 2 | Schaubild: Syntax, Datenleser, Sanitizer, Formprüfung | `phase-2-schaubild-daten.md` | standard | complete |
| 3 | Schaubild: Anordnung und SVG-Zeichnung | `phase-3-schaubild-zeichnung.md` | heikel | complete |
| 4 | Doku, ADR, Briefing, Demo-Artikel | `phase-4-doku.md` | mechanisch | complete |

## Kontrakt (gespeichertes HTML → ausgeliefertes HTML)

**Steckbrief** (Agent schreibt):

```html
<aside class="factbox" data-media="UID">
  <h3>Glurak</h3>
  <p>Ein Satz Einordnung (optional).</p>
  <dl><dt>Typ</dt><dd>Feuer / Flug</dd><dt>Erstauftritt</dt><dd>1996, Rot und Grün</dd></dl>
</aside>
```

`data-media` ist optional; ohne bleibt der Faktenkasten wie heute. `div.factbox` ist gleichwertig zu `aside.factbox`. Ausgabe mit Bild: `<aside class="factbox steckbrief">` mit erstem Kind `<figure class="steckbrief-bild">` (Bild + Nachweiszeile aus `buildCaption`), danach `<div class="steckbrief-text">` mit dem bisherigen Inhalt; die `dl` bekommt die Klasse `steckbrief-daten`.

**Schaubild** (Agent schreibt):

```html
<figure class="diagram" data-kind="flow">
  <ol>
    <li data-node="ei">Ei</li>
    <li data-node="raupe" data-from="ei">Raupe</li>
    <li data-node="puppe" data-from="raupe" class="highlight">Puppe</li>
    <li data-node="falter" data-from="puppe">Falter</li>
  </ol>
  <figcaption>Entwicklung eines Schmetterlings</figcaption>
</figure>
```

- `data-kind`: `flow` (Ablauf, gerichtet, ohne Kreis, mehrere Vorgänger erlaubt) oder `tree` (Stammbaum/Hierarchie, genau eine Wurzel, je Knoten höchstens ein Vorgänger).
- `data-node`: Schlüssel `^[a-z0-9-]{1,24}$`, eindeutig. `data-from`: kommagetrennte Schlüssel (bei `tree` höchstens einer). Text des `li` = Beschriftung, höchstens 60 Zeichen. `class="highlight"` hebt hervor.
- Grenzen: 2 bis 24 Knoten, höchstens 6 Knoten je Ebene, höchstens 8 Ebenen.

Ausgabe: `<figure class="schaubild" data-art="ablauf|baum">` mit `<div class="schaubild-flaeche"><svg role="img" aria-label="…" viewBox="…">…</svg></div>`, danach `<details class="schaubild-liste"><summary>Als Liste</summary><ol>…</ol></details>` (Textalternative: je Knoten „Beschriftung (nach: Vorgänger, …)“) und die `figcaption`. Schief befülltes Schaubild: Renderer entfernt die Figur und schreibt `Log::error` (wie bei Diagrammen), die Formprüfung meldet vorher `component_invalid`.

## Von mir gesetzt

- Agenten-Klasse `diagram` (englisch wie alle Bausteine, ADR-032), Ausgabe `schaubild`. Grund: einheitliches Muster; Abgrenzung zu `chart` steht im Style-Guide.
- Keine Pfeilbeschriftungen in Version 1. Grund: hält die Anordnung einfach; Beschriftung gehört in den Knoten.
- Anordnung immer von oben nach unten. Grund: passt auf das Handy, wo Breite knapp ist.
- Das Steckbrief-Bild zählt als Bild im Text für die Mindestzahl (`too_few_images`). Grund: es ist ein echtes Motivbild mit Nachweis; die Zählung läuft ohnehin über jedes `data-media`.
- CSS beider Bausteine in `bausteine.css`; die Obergrenze aus ADR-032 (16 000 Byte) ist bereits überschritten (gemessen 16 478) und wird in Phase 4 auf 22 000 angehoben.
- Neues ADR-038 „Steckbrief und Schaubild“.

## Finale AK

1. Ein Artikel mit `aside.factbox[data-media]` zeigt Bild mit Nachweiszeile neben (ab 40rem Breite) bzw. über (schmal) Überschrift, Text und Eckdaten; ohne `data-media` sieht ein Faktenkasten aus wie vorher.
2. Ein `figure.diagram` mit `flow` und eines mit `tree` erscheinen als gezeichnetes SVG mit Kästen und Pfeilen, lesbar in hell, dunkel und im Druck, ohne JavaScript; darunter die Liste als Textalternative.
3. Schiefe Bausteine (unbekanntes Bild, Kreis im Ablauf, zwei Wurzeln im Baum, zu viele Knoten) meldet `validate_post` als `component_invalid` mit verständlichem Satz.
4. Style-Guide, Briefing-Tabelle (Abschnitt 7) und ADR-038 beschreiben beide Bausteine; der Demo-Artikel enthält je ein Beispiel.
5. `php -l` auf alle geänderten PHP-Dateien fehlerfrei; `php bin/dispatch build` lokal ohne Fehler.

## Konfidenz-Ausweis

- 🟡 Anordnung bei `flow` mit Knoten, die mehrere Vorgänger haben: Pfeile können Kästen kreuzen. Check: Demo-Schaubild mit Verzweigung und Zusammenführung bauen und als SVG ansehen (Phase 3).
- 🟡 Zeilenumbruch der Beschriftung in SVG geschieht von Hand (kein automatischer Umbruch). Check: Knoten mit 60 Zeichen im Demo-Artikel, Kasten darf nicht überlaufen.
- 🟡 `bausteine.css` liegt schon über der ADR-Grenze; wer die Grenze prüft, ist unklar (kein Prüfskript gefunden). Check: `wc -c app/theme/bausteine.css` nach Phase 3 ≤ 22 000.

Fehlerklassen geprüft: Im Vault gibt es keine Entity mit Abschnitt „Fehlerklassen“ für PHP, CSS oder SVG.

## Summary

Steckbrief und Schaubild sind umgesetzt, dokumentiert und laut Inhaber deployt; das Redaktionsbriefing ist ergänzt.

## Files touched

Renderer, Datenleser, Sanitizer, Formprüfung, Styles, Demo-Artikel, Style-Guide, ADRs und Code-Map.

## Commits

01b579c, a41c3ae, 5427659, 693fb8e; Archivierung folgt separat.

## Deviations from plan

Lokaler Build konnte mangels MySQL-Verbindung nicht geprüft werden; ein Rauchtest wurde hier nicht ausgeführt.

## Follow-ups

Lokalen Build bei verfügbarer Datenbank nachholen.
