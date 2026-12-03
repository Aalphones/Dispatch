# 038 — Steckbrief und Schaubild

**Status:** Akzeptiert (2026-12-02) · ergänzt ADR-030 und ADR-032

## Kontext

Artikel brauchen eine kompakte Vorstellung von Personen, Figuren, Spielen und Orten sowie Darstellungen von Abläufen und Hierarchien. Agenten dürfen kein SVG oder JavaScript liefern.

## Entscheidung

- Ein Steckbrief erweitert `factbox` um ein optionales Bild (`data-media`) und eine Liste von Eckdaten. Der Renderer ergänzt Bild und Nachweis; das Bild zählt für die Mindestzahl der Bilder im Text.
- Ein Schaubild nutzt `figure.diagram` mit einer Knotenliste und `data-kind="flow"` oder `data-kind="tree"`. Der Server prüft die Daten und zeichnet SVG sowie eine Liste als Textalternative. Zahlenreihen bleiben Aufgabe von `chart`.
- Die Anordnung verläuft von oben nach unten. Pfeilbeschriftungen sind in der ersten Version nicht vorgesehen.
- Die CSS-Grenze für `bausteine.css` steigt auf 22 000 Byte (gemessen 18 307).

## Verworfen

- **Mermaid im Browser:** benötigt eine Browser-Bibliothek und Skript; serverseitiges SVG passt zum bestehenden Sicherheitsmodell.
- **Eigener Baustein `profile`:** der Faktenkasten erfüllt bereits denselben Zweck und lässt sich um Bild und Eckdaten ergänzen.

## Folgen

- Sanitizer, Formprüfung, Datenleser, Renderer und Style-Guide müssen die vereinbarte Syntax gemeinsam unterstützen.
- Schaubilder funktionieren ohne JavaScript; bei ungültigen Daten meldet die Formprüfung den Fehler und der Renderer entfernt die Figur.
