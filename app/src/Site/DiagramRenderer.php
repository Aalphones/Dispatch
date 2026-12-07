<?php

declare(strict_types=1);

namespace Dispatch\Site;

use Dom\Element;
use Dom\HTMLDocument;

final class DiagramRenderer
{
    private const BOX_WIDTH = 168;
    private const COLUMN_GAP = 24;
    private const ROW_GAP = 48;
    // Einspaltige Abläufe: breitere Kästen und kürzere Pfeile halten die Kette flach und passen noch aufs Handy.
    private const CHAIN_BOX_WIDTH = 288;
    private const CHAIN_ROW_GAP = 24;
    private const LINE_HEIGHT = 18;
    private const PADDING = 8;

    private readonly ChartShapes $shapes;
    private int $boxWidth = self::BOX_WIDTH;
    private int $rowGap = self::ROW_GAP;
    private int $lineLength = 20;

    public function __construct(private readonly HTMLDocument $document, private readonly int $number = 1)
    {
        $this->shapes = new ChartShapes($document);
    }

    /** @param array{kind: string, nodes: list<array{key: string, label: string, from: list<string>, highlight: bool}>, levels: array<string, int>, errors: list<string>} $data Validierte Schaubilddaten */
    public function render(array $data, ?Element $caption): Element
    {
        $rows = [];
        $labels = [];
        foreach ($data['nodes'] as $node) {
            $rows[$data['levels'][$node['key']]][] = $node;
            $labels[$node['key']] = $node['label'];
        }
        ksort($rows);
        $columns = max(array_map('count', $rows));
        [$this->boxWidth, $this->rowGap, $this->lineLength] = $columns === 1
            ? [self::CHAIN_BOX_WIDTH, self::CHAIN_ROW_GAP, 32]
            : [self::BOX_WIDTH, self::ROW_GAP, 20];
        $width = $this->rowWidth($columns) + 2 * self::PADDING;
        [$boxes, $height] = $this->layout($rows, $width);

        $name = trim($caption?->textContent ?? '');
        $svg = $this->shapes->svg('svg', [
            'role' => 'img',
            'aria-label' => $name !== '' ? $name : sprintf('Schaubild mit %d Schritten', count($boxes)),
            'viewBox' => "0 0 $width $height",
            'width' => (string) $width,
            'height' => (string) $height,
        ]);
        $markerId = 'schaubild-' . $this->number . '-pfeil';
        $svg->appendChild($this->markerDefinition($markerId));
        foreach ($data['nodes'] as $node) {
            $target = $boxes[$node['key']];
            foreach ($node['from'] as $key) {
                $svg->appendChild($this->arrow($boxes[$key], $target, $width, $markerId));
            }
        }
        foreach ($boxes as $box) {
            $svg->appendChild($this->drawBox($box));
        }

        $figure = $this->document->createElement('figure');
        $figure->setAttribute('class', 'schaubild');
        $figure->setAttribute('data-art', $data['kind'] === 'tree' ? 'baum' : 'ablauf');
        if ($width > 400) {
            $figure->setAttribute('data-breit', '');
        }
        $surface = $this->document->createElement('div');
        $surface->setAttribute('class', 'schaubild-flaeche');
        $surface->appendChild($svg);
        $figure->appendChild($surface);
        $figure->appendChild($this->buildList($data['nodes'], $labels));
        if ($caption !== null) {
            $figure->appendChild($caption);
        }

        return $figure;
    }

    private function rowWidth(int $count): int
    {
        return $count * $this->boxWidth + ($count - 1) * self::COLUMN_GAP;
    }

    /**
     * @param array<int, list<array{key: string, label: string, from: list<string>, highlight: bool}>> $rows
     * @return array{array<string, array{x: int, y: int, bottom: int, rowBottom: int, level: int, label: string, lines: list<string>, highlight: bool}>, int}
     */
    private function layout(array $rows, int $width): array
    {
        $boxes = [];
        $y = self::PADDING;
        foreach ($rows as $level => $nodes) {
            $centers = [];
            $lines = [];
            foreach ($nodes as $node) {
                $key = $node['key'];
                $sum = 0;
                foreach ($node['from'] as $previous) {
                    $sum += $boxes[$previous]['x'];
                }
                $centers[$key] = $sum / max(1, count($node['from']));
                $lines[$key] = $this->wrap($node['label']);
            }
            // usort behält bei gleichem Schwerpunkt die Quellreihenfolge.
            usort($nodes, static fn (array $a, array $b): int => $centers[$a['key']] <=> $centers[$b['key']]);
            $x = intdiv($width - $this->rowWidth(count($nodes)) + $this->boxWidth, 2);
            $rowBottom = $y + 28 + self::LINE_HEIGHT * max(array_map('count', $lines));
            foreach ($nodes as $node) {
                $boxes[$node['key']] = [
                    'x' => $x,
                    'y' => $y,
                    'bottom' => $y + 28 + self::LINE_HEIGHT * count($lines[$node['key']]),
                    'rowBottom' => $rowBottom,
                    'level' => $level,
                    'label' => $node['label'],
                    'lines' => $lines[$node['key']],
                    'highlight' => $node['highlight'],
                ];
                $x += $this->boxWidth + self::COLUMN_GAP;
            }
            $y = $rowBottom + $this->rowGap;
        }

        return [$boxes, $y - $this->rowGap + self::PADDING];
    }

    /** @return list<string> */
    private function wrap(string $label): array
    {
        $words = preg_split('/\s+/u', $label, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $next = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && count($lines) < 2 && mb_strlen($next) > $this->lineLength) {
                $lines[] = $line;
                $next = $word;
            }
            $line = $next;
        }
        $lines[] = $line;

        return $lines;
    }

    private function markerDefinition(string $id): Element
    {
        $defs = $this->shapes->svg('defs');
        $marker = $this->shapes->svg('marker', [
            'id' => $id,
            'viewBox' => '0 0 8 8',
            'refX' => '8',
            'refY' => '4',
            'markerWidth' => '8',
            'markerHeight' => '8',
            'markerUnits' => 'userSpaceOnUse',
            'orient' => 'auto',
        ]);
        $marker->appendChild($this->shapes->svg('path', ['class' => 'schaubild-spitze', 'd' => 'M0 0 L8 4 L0 8 Z']));
        $defs->appendChild($marker);

        return $defs;
    }

    /**
     * @param array{x: int, bottom: int, rowBottom: int, level: int} $from
     * @param array{x: int, y: int, level: int} $to
     */
    private function arrow(array $from, array $to, int $width, string $markerId): Element
    {
        $x = $from['x'];
        $bottom = $from['rowBottom'];
        $endX = $to['x'];
        $endY = $to['y'];
        $halfGap = intdiv($this->rowGap, 2);
        $path = "M$x {$from['bottom']} V$bottom";

        // Ebenensprünge laufen am Außenrand. In den Reihenlücken bleiben die Kurven frei von Kästen.
        if ($to['level'] > $from['level'] + 1) {
            $side = $x + $endX <= $width ? intdiv(self::PADDING, 2) : $width - intdiv(self::PADDING, 2);
            $exit = $bottom + $halfGap;
            $entry = $endY - $halfGap;
            $control = intdiv($halfGap, 2);
            $exitControl = $bottom + $control;
            $entryControl = $entry + $control;
            $path .= " C$x $exitControl $side $exitControl $side $exit V$entry";
            $x = $side;
            $middle = $entryControl;
        } else {
            $middle = $bottom + $halfGap;
        }
        $path .= " C$x $middle $endX $middle $endX $endY";

        return $this->shapes->svg('path', ['class' => 'schaubild-pfeil', 'd' => $path, 'marker-end' => 'url(#' . $markerId . ')']);
    }

    /** @param array{x: int, y: int, bottom: int, label: string, lines: list<string>, highlight: bool} $box */
    private function drawBox(array $box): Element
    {
        $x = $box['x'];
        $group = $this->shapes->group($box['highlight'] ? 'schaubild-knoten highlight' : 'schaubild-knoten');
        $group->appendChild($this->shapes->svg('title', [], $box['label']));
        $group->appendChild($this->shapes->box($x - $this->boxWidth / 2, $box['y'], $this->boxWidth, $box['bottom'] - $box['y'], '', '', 6));
        $text = $this->shapes->label($x, $box['y'] + 10, '', '', 'middle');
        foreach ($box['lines'] as $line) {
            $attributes = ['x' => (string) $x, 'dy' => (string) self::LINE_HEIGHT];
            // Für lange Wörter und breite Zeichen bleibt der Text innerhalb des Kastens.
            $estimatedWidth = 8 * mb_strwidth($line) + 5 * preg_match_all('/[MWmw@%]/u', $line);
            if ($estimatedWidth > $this->boxWidth - 24) {
                $attributes['textLength'] = (string) ($this->boxWidth - 24);
                $attributes['lengthAdjust'] = 'spacingAndGlyphs';
            }
            $text->appendChild($this->shapes->svg('tspan', $attributes, $line));
        }
        $group->appendChild($text);

        return $group;
    }

    /**
     * @param list<array{key: string, label: string, from: list<string>, highlight: bool}> $nodes
     * @param array<string, string> $labels
     */
    private function buildList(array $nodes, array $labels): Element
    {
        $details = $this->document->createElement('details');
        $details->setAttribute('class', 'schaubild-liste');
        $summary = $this->document->createElement('summary');
        $summary->textContent = 'Als Liste';
        $details->appendChild($summary);
        $list = $this->document->createElement('ol');
        foreach ($nodes as $node) {
            $item = $this->document->createElement('li');
            $predecessors = array_map(static fn (string $key): string => $labels[$key], $node['from']);
            $item->textContent = $node['label'] . ($predecessors === [] ? '' : ' (nach: ' . implode(', ', $predecessors) . ')');
            $list->appendChild($item);
        }
        $details->appendChild($list);

        return $details;
    }
}
