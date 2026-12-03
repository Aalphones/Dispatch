<?php

declare(strict_types=1);

namespace Dispatch\Util;

use Dispatch\Site\ChartData;
use Dispatch\Site\ChartRenderer;
use Dispatch\Site\SocialEmbed;

/** Reine Formprüfung eines Artikel-Snapshots — keine Datenbank, keine Uhr. */
final class FormCheck
{
    private const TITLE_WARN_LENGTH = 90;
    private const EXCERPT_MIN_LENGTH = 70;
    private const EXCERPT_MAX_LENGTH = 180;
    private const BRIEFING_FACTOR = 0.4;
    private const CSS_WARNING_SHARE = 0.8;
    private const SUBHEADING_WORD_THRESHOLD = 700;
    private const LONGFORM_MIN_WORDS = 1500;
    private const MAX_CATEGORIES = 3;
    private const DUPLICATE_PERCENT = 80.0;
    private const MAX_HOTSPOTS = 12;
    private const MAX_STRIPS = 8;
    private const MAX_FACTS = 8;
    private const DEFAULT_RATING_MAX = 10;
    private const WORDS_PER_MINUTE = 200;
    private const KINDS_WITHOUT_URL = ['book', 'interview', 'other'];
    private const REFERENCE_PATTERN = '/data-(media|cite)="([^"]*)"/';
    private const SECTION_START_PATTERN = '/(?=<h2\b)/i';
    private const SUMMARY_BOX_PATTERN = '/<(?:aside|div)\b[^>]*\bclass="[^"]*\btldr\b/i';

    /** @var list<array{code: string, field: string, message: string}> */
    private array $errors = [];
    /** @var list<array{code: string, field: string, message: string}> */
    private array $warnings = [];

    /**
     * Die UIDs aller Medien, die der Artikel nennt: Inhalt (auch Galerie-Listen) plus Titelbild.
     *
     * @param array<string, mixed> $snapshot
     * @return list<string>
     */
    public static function mediaUids(array $snapshot): array
    {
        $uids = self::referencedValues((string) $snapshot['content_html'], 'media');
        if (is_string($snapshot['cover_media_uid'] ?? null)) {
            $uids[] = $snapshot['cover_media_uid'];
        }

        return array_values(array_unique($uids));
    }

    /**
     * @param array<string, mixed> $snapshot Arbeitsstand wie `PostService::snapshot()`
     * @param array<string, array<string, mixed>> $mediaByUid Medien der verwendeten UIDs
     * @param list<string> $otherLiveTitles Titel aller anderen Live-Artikel
     * @param array<string, mixed> $rules Formvorgaben aus der Konfiguration
     */
    public function check(array $snapshot, array $mediaByUid, array $otherLiveTitles, array $rules): FormCheckResult
    {
        $this->errors = [];
        $this->warnings = [];

        $html = (string) $snapshot['content_html'];
        $words = Text::wordCount($html);
        $sources = array_values((array) $snapshot['sources']);
        $citations = self::referencedValues($html, 'cite');
        $minimums = $this->minimums($snapshot, $rules);

        $this->checkTitle((string) $snapshot['title']);
        $this->checkExcerpt((string) ($snapshot['excerpt'] ?? ''));
        $this->checkLength($snapshot, $html, $words, $minimums['min_words']);
        $this->checkSummaryBoxes($html);
        $this->checkSourceCount($sources, $minimums['min_sources']);
        $this->checkSourceDetails($sources);
        $this->checkCitations($sources, $citations);
        $this->checkMedia($snapshot, $html, $mediaByUid, $rules);
        $inlineImages = $this->countImages(self::inlineMediaUids($snapshot), $mediaByUid);
        $minimums['min_inline_images'] = self::minInlineImages($words, (array) ($rules['min_inline_images'] ?? []));
        $this->checkInlineImages($inlineImages, $minimums['min_inline_images'], $words);
        $this->checkCoverWidth($snapshot, $mediaByUid, (int) ($rules['min_cover_width'] ?? 0));
        $this->checkComponents($html, $mediaByUid);
        $this->checkCss($html);
        $this->checkCategories((array) $snapshot['categories']);
        $this->checkDuplicate((string) $snapshot['title'], $otherLiveTitles);

        $hosts = $this->sourceHosts($sources);
        $metrics = [
            'words' => $words,
            'reading_minutes' => max(1, (int) ceil($words / self::WORDS_PER_MINUTE)),
            'sources' => count($sources),
            'cited_sources' => count(array_filter($sources, static fn (array $source): bool => in_array($source['ref'], $citations, true))),
            'citations' => count($citations),
            'source_domains' => count(array_unique($hosts)),
            'images' => $this->countImages(self::mediaUids($snapshot), $mediaByUid),
            'inline_images' => $inlineImages,
            'minimums' => $minimums,
        ];

        return new FormCheckResult($this->errors, $this->warnings, $metrics);
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed> $rules
     * @return array{min_words: int, min_sources: int}
     */
    private function minimums(array $snapshot, array $rules): array
    {
        $isDeep = $snapshot['depth'] === 'deep';
        $minWords = (int) $rules[$isDeep ? 'min_words_deep' : 'min_words'];
        if ($snapshot['layout'] === 'briefing') {
            $minWords = (int) ceil($minWords * self::BRIEFING_FACTOR);
        }

        return ['min_words' => $minWords, 'min_sources' => (int) $rules[$isDeep ? 'min_sources_deep' : 'min_sources']];
    }

    private function checkTitle(string $title): void
    {
        $title = trim($title);
        if ($title === '') {
            $this->error('title_missing', 'title', 'Der Titel fehlt. Gib dem Artikel einen Titel.');
        } elseif (mb_strlen($title) > self::TITLE_WARN_LENGTH) {
            $this->warning('title_long', 'title', sprintf('Der Titel hat %d Zeichen. Kürze ihn auf höchstens %d, sonst bricht er in der Vorschau um.', mb_strlen($title), self::TITLE_WARN_LENGTH));
        }
    }

    private function checkExcerpt(string $excerpt): void
    {
        $length = mb_strlen(trim($excerpt));
        if ($length === 0) {
            $this->error('excerpt_missing', 'excerpt', 'Der Teaser fehlt. Schreib 70 bis 180 Zeichen, die zum Lesen einladen.');
        } elseif ($length < self::EXCERPT_MIN_LENGTH || $length > self::EXCERPT_MAX_LENGTH) {
            $this->warning('excerpt_length', 'excerpt', sprintf('Der Teaser hat %d Zeichen. Er soll zwischen %d und %d liegen.', $length, self::EXCERPT_MIN_LENGTH, self::EXCERPT_MAX_LENGTH));
        }
    }

    /** @param array<string, mixed> $snapshot */
    private function checkLength(array $snapshot, string $html, int $words, int $minWords): void
    {
        if ($words < $minWords) {
            $this->error('too_short', 'content_html', sprintf('Der Artikel hat %d Wörter, verlangt sind mindestens %d. Ergänze Inhalt oder wähle das Layout „briefing“.', $words, $minWords));
        }
        if ($words > self::SUBHEADING_WORD_THRESHOLD && preg_match('/<h2\b/i', $html) !== 1) {
            $this->warning('no_subheadings', 'content_html', 'Der Text ist lang und hat keine Zwischenüberschrift. Gliedere ihn mit <h2>.');
        }
        if ($snapshot['layout'] === 'longform' && $words < self::LONGFORM_MIN_WORDS) {
            $this->warning('longform_short', 'layout', sprintf('Das Layout „longform“ ist für mindestens %d Wörter gedacht, der Text hat %d. Nimm „standard“ oder „feature“.', self::LONGFORM_MIN_WORDS, $words));
        }
    }

    /**
     * Genau ein Kasten „Kurz gesagt“, vor der ersten Zwischenüberschrift. Kästen am Ende der Abschnitte wiederholen
     * nur, was der Leser gerade gelesen hat. Nur Warnungen, damit kurze Meldungen einreichbar bleiben.
     */
    private function checkSummaryBoxes(string $html): void
    {
        if (trim($html) === '') {
            return;
        }

        $sections = preg_split(self::SECTION_START_PATTERN, $html) ?: [];
        if (preg_match(self::SUMMARY_BOX_PATTERN, $sections[0] ?? '') !== 1) {
            $this->warning('tldr_missing', 'content_html', 'Der Kasten „Kurz gesagt“ fehlt. Setze direkt nach dem Einstieg, vor der ersten <h2>, ein <aside class="tldr">.');
        }

        $boxes = preg_match_all(self::SUMMARY_BOX_PATTERN, $html);
        if ($boxes > 1) {
            $this->warning('tldr_repeated', 'content_html', sprintf('Der Artikel hat %d Kästen „Kurz gesagt“. Behalte nur den einen nach dem Einstieg; Zusammenfassungen am Ende der Abschnitte wiederholen nur das Gelesene.', $boxes));
        }
    }

    /** @param list<array<string, mixed>> $sources */
    private function checkSourceCount(array $sources, int $minSources): void
    {
        if (count($sources) < $minSources) {
            $this->error('too_few_sources', 'sources', sprintf('Es gibt %d Quellen, verlangt sind mindestens %d. Ergänze weitere unabhängige Quellen.', count($sources), $minSources));
        }

        $hosts = $this->sourceHosts($sources);
        if (count($hosts) >= 2 && count(array_unique($hosts)) === 1) {
            $this->error('single_domain', 'sources', sprintf('Alle Quellen mit Adresse liegen auf %s. Belege den Artikel auch mit einer unabhängigen Quelle.', $hosts[0]));
        }
    }

    /** @param list<array<string, mixed>> $sources */
    private function checkSourceDetails(array $sources): void
    {
        foreach ($sources as $source) {
            $field = 'sources.' . $source['ref'];
            $needsUrl = !in_array($source['kind'], self::KINDS_WITHOUT_URL, true);
            if ($needsUrl && trim((string) ($source['url'] ?? '')) === '') {
                $this->error('source_url_missing', $field, sprintf('Die Quelle „%s“ braucht eine Adresse (url), weil sie vom Typ „%s“ ist.', $source['ref'], $source['kind']));
            }
            if (trim((string) ($source['publisher'] ?? '')) === '') {
                $this->warning('source_publisher_missing', $field, sprintf('Die Quelle „%s“ nennt keinen Herausgeber (publisher). Trag ihn nach.', $source['ref']));
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $sources
     * @param list<string> $citations
     */
    private function checkCitations(array $sources, array $citations): void
    {
        if ($citations === []) {
            $this->error('no_citations', 'content_html', 'Der Text zitiert keine Quelle. Setze an belegte Aussagen ein data-cite mit dem ref der Quelle.');
        }

        $refs = array_map(static fn (array $source): string => (string) $source['ref'], $sources);
        foreach (array_unique($citations) as $citation) {
            if (!in_array($citation, $refs, true)) {
                $this->error('unknown_citation', 'content_html', sprintf('data-cite verweist auf „%s“, aber es gibt keine Quelle mit diesem ref. Lege die Quelle an oder korrigiere den Verweis.', $citation));
            }
        }
        foreach ($refs as $ref) {
            if (!in_array($ref, $citations, true)) {
                $this->warning('uncited_source', 'sources.' . $ref, sprintf('Die Quelle „%s“ wird im Text nirgends zitiert. Zitiere sie oder entferne sie.', $ref));
            }
        }
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, array<string, mixed>> $mediaByUid
     * @param array<string, mixed> $rules
     */
    private function checkMedia(array $snapshot, string $html, array $mediaByUid, array $rules): void
    {
        if (($snapshot['cover_media_uid'] ?? null) === null && $rules['require_cover']) {
            $this->error('cover_missing', 'cover_media_uid', 'Der Artikel hat kein Titelbild. Setze cover_media_uid auf ein importiertes Bild.');
        }

        foreach (self::mediaUids($snapshot) as $uid) {
            if (!isset($mediaByUid[$uid])) {
                $this->error('unknown_media', 'media.' . $uid, sprintf('Das Medium „%s“ gibt es nicht. Importiere es zuerst oder korrigiere die UID.', $uid));
                continue;
            }
            $this->checkMedium($uid, $mediaByUid[$uid], (bool) $rules['require_image_license']);
        }
    }

    /** @param array<string, mixed> $medium */
    private function checkMedium(string $uid, array $medium, bool $requireLicense): void
    {
        $required = [];
        if (in_array($medium['kind'], ['image', 'video'], true)) {
            $required[] = 'alt';
        }
        if ($requireLicense) {
            array_push($required, 'credit', 'license');
        }
        if ($medium['origin'] !== 'owner') {
            $required[] = 'source_url';
        }

        foreach ($required as $column) {
            if (trim((string) ($medium[$column] ?? '')) === '') {
                $this->error('media_incomplete', 'media.' . $uid . '.' . $column, sprintf('Beim Medium „%s“ fehlt die Angabe „%s“. Ergänze sie in den Medien-Metadaten.', $uid, $column));
            }
        }
    }

    /**
     * UIDs der Medien im Text, ohne das Titelbild.
     *
     * @param array<string, mixed> $snapshot
     * @return list<string>
     */
    private static function inlineMediaUids(array $snapshot): array
    {
        $cover = $snapshot['cover_media_uid'] ?? null;
        $uids = array_unique(self::referencedValues((string) $snapshot['content_html'], 'media'));

        return array_values(array_filter($uids, static fn (string $uid): bool => $uid !== $cover));
    }

    /** @param list<array{up_to_words: int|null, images: int}> $tiers */
    private static function minInlineImages(int $words, array $tiers): int
    {
        foreach ($tiers as $tier) {
            if ($tier['up_to_words'] === null || $words <= $tier['up_to_words']) {
                return (int) $tier['images'];
            }
        }

        return 0;
    }

    private function checkInlineImages(int $count, int $minimum, int $words): void
    {
        if ($count < $minimum) {
            $this->error('too_few_images', 'content_html', sprintf('Im Text stehen %d Bilder (Titelbild nicht mitgezählt), bei %d Wörtern sind mindestens %d verlangt. Binde weitere Bilder ein, die genau das zeigen, worüber der Abschnitt spricht.', $count, $words, $minimum));
        }
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, array<string, mixed>> $mediaByUid
     */
    private function checkCoverWidth(array $snapshot, array $mediaByUid, int $minWidth): void
    {
        $uid = $snapshot['cover_media_uid'] ?? null;
        $width = is_string($uid) ? ($mediaByUid[$uid]['width'] ?? null) : null;
        if ($minWidth > 0 && $width !== null && (int) $width < $minWidth) {
            $this->error('cover_too_small', 'cover_media_uid', sprintf('Das Titelbild ist %d Pixel breit, verlangt sind mindestens %d. Suche eine größere Fassung desselben Motivs.', (int) $width, $minWidth));
        }
    }

    /**
     * Prüft die Gestaltungs-Bausteine auf Inhalt, den der Sanitizer nicht beurteilen kann (Anzahl, Bezug zwischen Attributen).
     *
     * @param array<string, array<string, mixed>> $mediaByUid
     */
    private function checkComponents(string $html, array $mediaByUid): void
    {
        if (trim($html) === '') {
            return;
        }

        $document = \Dom\HTMLDocument::createFromString('<!doctype html><body>' . $html, LIBXML_NOERROR, 'UTF-8');

        foreach ($document->querySelectorAll('aside.factbox[data-media], div.factbox[data-media]') as $box) {
            $this->checkFactbox($box, $mediaByUid);
        }
        foreach ($document->querySelectorAll('figure.before-after') as $figure) {
            $this->checkBeforeAfter($figure, $mediaByUid);
        }
        foreach ($document->querySelectorAll('figure.hotspots') as $figure) {
            $this->checkHotspots($figure);
        }
        foreach ($document->querySelectorAll('ul.rating') as $list) {
            $this->checkRating($list);
        }
        foreach ($document->querySelectorAll('div.gallery[data-variant]') as $gallery) {
            $this->checkGalleryVariant($gallery);
        }
        foreach ($document->querySelectorAll('figure.chart') as $figure) {
            $this->checkChart($figure);
        }
        foreach ($document->querySelectorAll('figure.diagram') as $figure) {
            foreach (\Dispatch\Site\DiagramData::fromFigure($figure)['errors'] as $error) {
                $this->componentInvalid('Schaubild: ' . $error);
            }
        }
        foreach ($document->querySelectorAll('figure[data-embed][data-url]') as $figure) {
            $provider = (string) $figure->getAttribute('data-embed');
            if (isset(SocialEmbed::PROVIDERS[$provider]) && SocialEmbed::parse($provider, (string) $figure->getAttribute('data-url')) === null) {
                $this->componentInvalid(sprintf('Einbettung %s: Die Adresse passt nicht zur Plattform (https, Beitragsadresse); sie erscheint nur als Link.', SocialEmbed::PROVIDERS[$provider]['label']));
            }
        }
    }

    /**
     * Das gespeicherte HTML trägt das CSS des Artikels in einem `<style>`-Block (Sanitizer). Hier wird es noch einmal
     * geprüft, falls die Regeln seit dem Speichern strenger wurden, und auf seine Größe angesehen.
     */
    private function checkCss(string $html): void
    {
        if (preg_match_all('#<style>(.*?)</style>#s', $html, $matches) < 1) {
            return;
        }

        $result = (new CssSanitizer())->sanitize(implode("\n", $matches[1]));
        foreach ($result->removed as $message) {
            $this->warning('css_removed', 'content_html', 'Eigenes CSS wird so nicht ausgeliefert: ' . $message . '. Speichere den Artikel erneut und prüfe die sanitizer_notes.');
        }
        if (strlen($result->css) > CssSanitizer::MAX_BYTES * self::CSS_WARNING_SHARE) {
            $this->warning('css_large', 'content_html', sprintf('Das eigene CSS ist %d von höchstens %d Bytes groß. Weitere Regeln würden entfernt.', strlen($result->css), CssSanitizer::MAX_BYTES));
        }
    }

    private function checkChart(\Dom\Element $figure): void
    {
        $chart = ChartData::fromFigure($figure);
        $label = $chart['type'] === '' ? 'ohne Typ' : '„' . $chart['type'] . '“';

        foreach ($chart['errors'] as $error) {
            $this->componentInvalid(sprintf('Diagramm %s: %s', $label, $error));
        }
        if ($figure->hasAttribute('data-interactive') && !in_array($chart['type'], ChartRenderer::INTERACTIVE_TYPES, true)) {
            $this->componentInvalid(sprintf('Diagramm %s hat keine Interaktion; entferne data-interactive.', $label));
        }
    }

    /** @param array<string, array<string, mixed>> $mediaByUid */
    private function checkFactbox(\Dom\Element $box, array $mediaByUid): void
    {
        $uid = (string) $box->getAttribute('data-media');
        if (($mediaByUid[$uid]['kind'] ?? null) !== 'image') {
            $this->componentInvalid('Der Steckbrief braucht ein bekanntes Bild in data-media.');
        }
        foreach ($box->querySelectorAll('dl') as $list) {
            $count = $list->querySelectorAll('dt')->length;
            if ($count > self::MAX_FACTS) {
                $this->componentInvalid(sprintf('Ein Steckbrief zeigt höchstens 8 Eckdaten, es sind %d.', $count));
            }
        }
    }

    /** @param array<string, array<string, mixed>> $mediaByUid */
    private function checkBeforeAfter(\Dom\Element $figure, array $mediaByUid): void
    {
        $uids = self::splitList((string) $figure->getAttribute('data-media'));
        $known = array_filter($uids, static fn (string $uid): bool => isset($mediaByUid[$uid]));
        if (count($uids) !== 2 || count($known) !== 2) {
            $this->componentInvalid('Vorher/Nachher braucht genau zwei bekannte Bilder in data-media.');
        }
    }

    private function checkHotspots(\Dom\Element $figure): void
    {
        $items = $figure->querySelectorAll('li');
        $placed = 0;
        foreach ($items as $item) {
            if ($item->hasAttribute('data-x') && $item->hasAttribute('data-y')) {
                $placed++;
            }
        }

        if ($placed === 0) {
            $this->componentInvalid('Erklärpunkte brauchen mindestens ein <li> mit data-x und data-y (0 bis 100).');
        }
        if ($items->length > self::MAX_HOTSPOTS) {
            $this->componentInvalid(sprintf('Erklärpunkte erlauben höchstens %d Punkte, es sind %d.', self::MAX_HOTSPOTS, $items->length));
        }
    }

    private function checkRating(\Dom\Element $list): void
    {
        $max = (float) ($list->getAttribute('data-max') ?? self::DEFAULT_RATING_MAX);
        $scored = 0;
        $tooHigh = false;
        foreach ($list->querySelectorAll('li[data-score]') as $item) {
            $scored++;
            if ((float) $item->getAttribute('data-score') > $max) {
                $tooHigh = true;
            }
        }

        if ($scored === 0) {
            $this->componentInvalid('Eine Wertung braucht mindestens ein <li> mit data-score.');
        }
        if ($tooHigh) {
            $this->componentInvalid(sprintf('Eine Wertung hat ein data-score über dem Höchstwert (data-max, Standard %d).', self::DEFAULT_RATING_MAX));
        }
    }

    private function checkGalleryVariant(\Dom\Element $gallery): void
    {
        $variant = (string) $gallery->getAttribute('data-variant');
        $count = count(self::splitList((string) $gallery->getAttribute('data-media')));

        if (in_array($variant, ['carousel', 'strips'], true) && $count < 2) {
            $this->componentInvalid(sprintf('Die Galerie-Form „%s“ braucht mindestens zwei Bilder in data-media.', $variant));
        }
        if ($variant === 'strips' && $count > self::MAX_STRIPS) {
            $this->componentInvalid(sprintf('Die Galerie-Form „strips“ erlaubt höchstens %d Bilder, es sind %d.', self::MAX_STRIPS, $count));
        }
    }

    /** @return list<string> */
    private static function splitList(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $part): bool => $part !== ''));
    }

    private function componentInvalid(string $message): void
    {
        $this->warning('component_invalid', 'content_html', $message);
    }

    /** @param list<array<string, mixed>> $categories */
    private function checkCategories(array $categories): void
    {
        $count = count($categories);
        if ($count === 0 || $count > self::MAX_CATEGORIES) {
            $this->error('category_count', 'categories', sprintf('Der Artikel hat %d Kategorien, erlaubt sind 1 bis %d.', $count, self::MAX_CATEGORIES));
        }
        if ($count === 0) {
            return;
        }

        $primaryCount = count(array_filter($categories, static fn (array $category): bool => $category['primary'] === true));
        if ($primaryCount !== 1) {
            $this->error('category_primary', 'categories', 'Genau eine Kategorie muss die Hauptkategorie sein (primary: true).');
        }
    }

    /** @param list<string> $otherLiveTitles */
    private function checkDuplicate(string $title, array $otherLiveTitles): void
    {
        $own = mb_strtolower(trim($title));
        if ($own === '') {
            return;
        }

        foreach ($otherLiveTitles as $otherTitle) {
            similar_text($own, mb_strtolower(trim($otherTitle)), $percent);
            if ($percent > self::DUPLICATE_PERCENT) {
                $this->warning('possible_duplicate', 'title', sprintf('Der Titel ähnelt dem veröffentlichten Artikel „%s“ (%d %%). Prüfe, ob das Thema schon behandelt ist.', $otherTitle, (int) round($percent)));
            }
        }
    }

    /**
     * Hosts aller Quellen mit Adresse: klein, ohne führendes „www.“.
     *
     * @param list<array<string, mixed>> $sources
     * @return list<string>
     */
    private function sourceHosts(array $sources): array
    {
        $hosts = [];
        foreach ($sources as $source) {
            $host = parse_url(trim((string) ($source['url'] ?? '')), PHP_URL_HOST);
            if (!is_string($host) || $host === '') {
                continue;
            }
            $hosts[] = preg_replace('/^www\./', '', mb_strtolower($host));
        }

        return $hosts;
    }

    /**
     * @param list<string> $uids
     * @param array<string, array<string, mixed>> $mediaByUid
     */
    private function countImages(array $uids, array $mediaByUid): int
    {
        $count = 0;
        foreach ($uids as $uid) {
            if (($mediaByUid[$uid]['kind'] ?? null) === 'image') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Werte aller `data-media` bzw. `data-cite`, Listen an „,“ geteilt. Das HTML stammt aus dem Sanitizer, die Attributform ist fest.
     *
     * @return list<string>
     */
    private static function referencedValues(string $html, string $attribute): array
    {
        preg_match_all(self::REFERENCE_PATTERN, $html, $matches, PREG_SET_ORDER);

        $values = [];
        foreach ($matches as $match) {
            if ($match[1] !== $attribute) {
                continue;
            }
            foreach (explode(',', html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $part) {
                $value = trim($part);
                if ($value !== '') {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }

    private function error(string $code, string $field, string $message): void
    {
        $this->errors[] = ['code' => $code, 'field' => $field, 'message' => $message];
    }

    private function warning(string $code, string $field, string $message): void
    {
        $this->warnings[] = ['code' => $code, 'field' => $field, 'message' => $message];
    }
}
