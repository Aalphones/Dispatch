<?php

declare(strict_types=1);

namespace Dispatch\Site;

use Dispatch\Util\Sanitizer;
use Dom\Element;

/** Liest und prüft die Knoten und Ebenen eines Schaubilds. */
final class DiagramData
{
    /** @return array{kind: string, nodes: list<array{key: string, label: string, from: list<string>, highlight: bool}>, levels: array<string, int>, errors: list<string>} */
    public static function fromFigure(Element $figure): array
    {
        $kind = (string) $figure->getAttribute('data-kind');
        $nodes = [];
        $errors = [];
        $levels = [];
        if (!in_array($kind, Sanitizer::DIAGRAM_KINDS, true)) {
            $errors[] = 'data-kind muss flow oder tree sein.';
        }
        $list = null;
        foreach ($figure->children as $child) {
            if (in_array($child->localName, ['ol', 'ul'], true)) {
                $list = $child;
                break;
            }
        }
        if ($list !== null) {
            foreach ($list->querySelectorAll('li') as $item) {
                $key = (string) $item->getAttribute('data-node');
                $label = trim($item->textContent);
                $fromValue = (string) $item->getAttribute('data-from');
                $from = $fromValue === '' ? [] : explode(',', $fromValue);
                if (preg_match(Sanitizer::NODE_PATTERN, $key) !== 1) {
                    $errors[] = sprintf('Knoten „%s“ hat keinen gültigen Schlüssel.', $key);
                }
                if ($fromValue !== '' && preg_match(Sanitizer::NODE_LIST_PATTERN, $fromValue) !== 1) {
                    $errors[] = sprintf('Knoten „%s“ hat ungültige Vorgänger.', $key);
                }
                if (mb_strlen($label) > 60) {
                    $errors[] = sprintf('Knoten „%s“ hat mehr als 60 Zeichen.', $key);
                }
                $nodes[] = ['key' => $key, 'label' => $label, 'from' => $from, 'highlight' => $item->classList->contains('highlight')];
            }
        }
        if (count($nodes) < 2 || count($nodes) > 24) {
            $errors[] = sprintf('Es gibt %d Knoten; erlaubt sind 2 bis 24.', count($nodes));
        }
        $graph = [];
        $roots = 0;
        foreach ($nodes as $node) {
            $key = $node['key'];
            if (array_key_exists($key, $graph)) {
                $errors[] = sprintf('Knoten „%s“ ist doppelt.', $key);
            }
            $graph[$key] = $node['from'];
            if ($node['from'] === []) {
                $roots++;
            }
            if ($kind === 'tree' && count($node['from']) > 1) {
                $errors[] = sprintf('Knoten „%s“ hat mehr als einen Vorgänger.', $key);
            }
        }
        if ($kind === 'tree' && $roots !== 1) {
            $errors[] = sprintf('Ein Baum braucht genau eine Wurzel; gefunden: %d.', $roots);
        }
        foreach ($graph as $key => $predecessors) {
            foreach ($predecessors as $predecessor) {
                if (!array_key_exists($predecessor, $graph)) {
                    $errors[] = sprintf('Knoten „%s“ verweist auf unbekannten Knoten „%s“.', $key, $predecessor);
                }
            }
        }
        $visiting = [];
        $visit = static function (string $key) use (&$visit, &$visiting, &$levels, &$errors, $graph): ?int {
            if (isset($levels[$key])) {
                return $levels[$key];
            }
            if (isset($visiting[$key])) {
                $errors[] = sprintf('Knoten „%s“ liegt in einem Kreis.', $key);
                return null;
            }
            $visiting[$key] = true;
            $level = 0;
            foreach ($graph[$key] as $predecessor) {
                if (!array_key_exists($predecessor, $graph)) {
                    unset($visiting[$key]);
                    return null;
                }
                $previous = $visit($predecessor);
                if ($previous === null) {
                    unset($visiting[$key]);
                    return null;
                }
                $level = max($level, $previous + 1);
            }
            unset($visiting[$key]);
            return $levels[$key] = $level;
        };
        foreach (array_keys($graph) as $key) {
            $visit((string) $key);
        }
        if ($levels !== []) {
            $levelCount = max($levels) + 1;
            if ($levelCount > 8) {
                $errors[] = sprintf('Es gibt %d Ebenen; erlaubt sind höchstens 8.', $levelCount);
            }
            foreach (array_count_values($levels) as $level => $count) {
                if ($count > 6) {
                    $errors[] = sprintf('Ebene %d hat %d Knoten; erlaubt sind höchstens 6.', $level, $count);
                }
            }
        }
        return ['kind' => $kind, 'nodes' => $nodes, 'levels' => $levels, 'errors' => $errors];
    }
}
