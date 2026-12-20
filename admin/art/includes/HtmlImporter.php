<?php
/**
 * HtmlImporter — turns an .html export (Notion's "Export as HTML", a saved
 * web page, Google Docs "Publish to web", etc.) into the editor's blocks.
 */

namespace SC;

class HtmlImporter
{
    private $idCounter = 0;

    private function newId(): string
    {
        $this->idCounter++;
        return 'im' . $this->idCounter . substr(md5((string)mt_rand()), 0, 5);
    }

    public function import(string $html): array
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();

        $body = $doc->getElementsByTagName('body')->item(0) ?: $doc;
        $blocks = [];
        $this->walk($body, $blocks);
        return ['blocks' => $blocks];
    }

    private function walk(\DOMNode $node, array &$blocks): void
    {
        foreach ($node->childNodes as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($child->nodeName);

            switch (true) {
                case preg_match('/^h[1-6]$/', $tag) === 1:
                    $level = min(3, (int)substr($tag, 1));
                    $text = $this->inline($child);
                    if (trim($text) !== '') $blocks[] = ['id' => $this->newId(), 'type' => 'h' . $level, 'text' => $text];
                    break;

                case $tag === 'p':
                    $text = $this->inline($child);
                    if (trim($text) !== '') $blocks[] = ['id' => $this->newId(), 'type' => 'paragraph', 'text' => $text];
                    break;

                case $tag === 'blockquote':
                    $text = $this->inline($child);
                    if (trim($text) !== '') $blocks[] = ['id' => $this->newId(), 'type' => 'quote', 'text' => $text];
                    break;

                case $tag === 'pre':
                    $codeEl = $child->getElementsByTagName('code')->item(0);
                    $code = $codeEl ? $codeEl->textContent : $child->textContent;
                    $blocks[] = ['id' => $this->newId(), 'type' => 'code', 'lang' => '', 'code' => $code];
                    break;

                case $tag === 'ul' || $tag === 'ol':
                    $items = [];
                    foreach ($child->childNodes as $li) {
                        if ($li->nodeType === XML_ELEMENT_NODE && strtolower($li->nodeName) === 'li') {
                            $t = $this->inline($li);
                            if (trim($t) !== '') $items[] = $t;
                        }
                    }
                    if ($items) $blocks[] = ['id' => $this->newId(), 'type' => 'list', 'ordered' => $tag === 'ol', 'items' => $items];
                    break;

                case $tag === 'table':
                    $blocks[] = $this->tableBlock($child);
                    break;

                case $tag === 'hr':
                    $blocks[] = ['id' => $this->newId(), 'type' => 'divider'];
                    break;

                case $tag === 'img':
                    $src = $child->getAttribute('src');
                    if ($src) {
                        $blocks[] = ['id' => $this->newId(), 'type' => 'image', 'src' => $src, 'alt' => $child->getAttribute('alt'), 'caption' => '', 'width' => 100, 'align' => 'center'];
                    }
                    break;

                case in_array($tag, ['div', 'section', 'article', 'main', 'body', 'figure'], true):
                    // Transparent containers — recurse into them.
                    $this->walk($child, $blocks);
                    break;

                default:
                    // Unknown block-level wrapper: still try to recurse so
                    // nothing nested inside it gets silently dropped.
                    if ($child->hasChildNodes()) $this->walk($child, $blocks);
            }
        }
    }

    private function tableBlock(\DOMElement $table): array
    {
        $headers = [];
        $rows = [];
        $rowIdx = 0;
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell->nodeType !== XML_ELEMENT_NODE) continue;
                $tag = strtolower($cell->nodeName);
                if ($tag === 'th' || $tag === 'td') $cells[] = $this->inline($cell);
            }
            if (!$cells) continue;
            if ($rowIdx === 0) $headers = $cells; else $rows[] = $cells;
            $rowIdx++;
        }
        if (!$rows) $rows[] = array_fill(0, max(1, count($headers)), '');
        return ['id' => $this->newId(), 'type' => 'table', 'headers' => $headers ?: ['Column 1'], 'rows' => $rows];
    }

    /** Inline HTML (within one block-level element) -> the app's lightweight markdown. */
    private function inline(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $out .= $child->textContent;
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($child->nodeName);
            $inner = $this->inline($child);
            switch ($tag) {
                case 'strong': case 'b': $out .= '**' . $inner . '**'; break;
                case 'em': case 'i': $out .= '*' . $inner . '*'; break;
                case 'u': $out .= '__' . $inner . '__'; break;
                case 'a':
                    $href = $child->getAttribute('href');
                    $out .= $href ? '[' . $inner . '](' . $href . ')' : $inner;
                    break;
                case 'br': $out .= "\n"; break;
                case 'li': $out .= '• ' . $inner . "\n"; break;
                default: $out .= $inner;
            }
        }
        return $out;
    }
}
