<?php
/**
 * DocxImporter — turns a .docx (Word / Google Docs / Notion "export as
 * Word" file) into the editor's block array, preserving headings, bold /
 * italic / underline / links, lists, and tables. A .docx is just a zip
 * archive with an OOXML document at word/document.xml, so this reads that
 * XML directly instead of pulling in a heavy dependency.
 */

namespace SC;

class DocxImporter
{
    private $idCounter = 0;

    private function newId(): string
    {
        $this->idCounter++;
        return 'im' . $this->idCounter . substr(md5((string)mt_rand()), 0, 5);
    }

    public function import(string $filePath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Could not open the .docx file (is it a valid Word document?)');
        }
        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false) {
            $zip->close();
            throw new \RuntimeException('This .docx does not contain a readable document body.');
        }
        // Relationships map rId -> target, needed to resolve hyperlink URLs.
        $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
        $zip->close();

        $rels = [];
        if ($relsXml) {
            $relsDoc = new \DOMDocument();
            $relsDoc->loadXML($relsXml);
            foreach ($relsDoc->getElementsByTagName('Relationship') as $r) {
                $rels[$r->getAttribute('Id')] = $r->getAttribute('Target');
            }
        }

        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) return ['blocks' => []];

        $blocks = [];
        foreach ($body->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) continue;
            $local = $node->localName;

            if ($local === 'p') {
                $block = $this->paragraphToBlock($node, $rels);
                if ($block) $blocks[] = $block;
            } elseif ($local === 'tbl') {
                $blocks[] = $this->tableToBlock($node);
            }
        }

        return ['blocks' => $this->mergeLists($blocks)];
    }

    /** Consecutive single-item "list-style" paragraphs get merged into one list block. */
    private function mergeLists(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            $prev = end($out);
            if ($b['type'] === '__listitem__' && $prev && $prev['type'] === 'list' && $prev['ordered'] === $b['ordered']) {
                $out[count($out) - 1]['items'][] = $b['text'];
            } elseif ($b['type'] === '__listitem__') {
                $out[] = ['id' => $this->newId(), 'type' => 'list', 'ordered' => $b['ordered'], 'items' => [$b['text']]];
            } else {
                $out[] = $b;
            }
        }
        return $out;
    }

    private function paragraphToBlock(\DOMElement $p, array $rels): ?array
    {
        $pPr = $this->firstChild($p, 'pPr');
        $styleId = '';
        if ($pPr) {
            $pStyle = $this->firstChild($pPr, 'pStyle');
            if ($pStyle) $styleId = strtolower($pStyle->getAttribute('w:val'));
        }
        $isListItem = $pPr && $this->firstChild($pPr, 'numPr');

        $text = $this->runsToMarkdown($p, $rels);
        if (trim($text) === '') return null;

        if ($isListItem) {
            // Word doesn't expose ordered-vs-bullet cheaply without reading
            // numbering.xml's abstractNum format; default to unordered,
            // which is the common case, and let the user flip it in the UI.
            return ['type' => '__listitem__', 'ordered' => false, 'text' => $text];
        }

        if (strpos($styleId, 'heading1') !== false || $styleId === 'title') {
            return ['id' => $this->newId(), 'type' => 'h1', 'text' => $text];
        }
        if (strpos($styleId, 'heading2') !== false) {
            return ['id' => $this->newId(), 'type' => 'h2', 'text' => $text];
        }
        if (strpos($styleId, 'heading3') !== false || strpos($styleId, 'heading') !== false) {
            return ['id' => $this->newId(), 'type' => 'h3', 'text' => $text];
        }
        if (strpos($styleId, 'quote') !== false) {
            return ['id' => $this->newId(), 'type' => 'quote', 'text' => $text];
        }

        return ['id' => $this->newId(), 'type' => 'paragraph', 'text' => $text];
    }

    private function tableToBlock(\DOMElement $tbl): array
    {
        $headers = [];
        $rows = [];
        $rowIdx = 0;
        foreach ($tbl->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->getElementsByTagName('tc') as $tc) {
                $cells[] = trim($this->runsToMarkdown($tc, []));
            }
            if ($rowIdx === 0) {
                $headers = $cells;
            } else {
                $rows[] = $cells;
            }
            $rowIdx++;
        }
        if (!$rows) $rows[] = array_fill(0, max(1, count($headers)), '');
        return ['id' => $this->newId(), 'type' => 'table', 'headers' => $headers ?: ['Column 1'], 'rows' => $rows];
    }

    /** Walk <w:r> runs (and nested hyperlinks) inside a paragraph/cell, emitting
     *  the app's lightweight inline markdown: **bold**, *italic*, __underline__, [text](url) */
    private function runsToMarkdown(\DOMElement $container, array $rels): string
    {
        $out = '';
        foreach ($container->childNodes as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $local = $child->localName;
            if ($local === 'r') {
                $out .= $this->runToMarkdown($child);
            } elseif ($local === 'hyperlink') {
                $rId = $child->getAttribute('r:id');
                $url = $rels[$rId] ?? '';
                $inner = '';
                foreach ($child->getElementsByTagName('r') as $r) {
                    $inner .= $this->runToMarkdown($r);
                }
                $out .= $url ? "[{$inner}]({$url})" : $inner;
            } elseif ($local === 'p') {
                // nested paragraph inside a table cell
                $out .= $this->runsToMarkdown($child, $rels) . "\n";
            }
        }
        return $out;
    }

    private function runToMarkdown(\DOMElement $run): string
    {
        $rPr = $this->firstChild($run, 'rPr');
        $bold = $rPr && $this->firstChild($rPr, 'b');
        $italic = $rPr && $this->firstChild($rPr, 'i');
        $underline = $rPr && $this->firstChild($rPr, 'u');

        $text = '';
        foreach ($run->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) continue;
            if ($node->localName === 't') $text .= $node->textContent;
            if ($node->localName === 'br' || $node->localName === 'tab') $text .= ($node->localName === 'tab' ? "\t" : "\n");
        }
        if ($text === '') return '';

        if ($bold) $text = '**' . $text . '**';
        if ($italic) $text = '*' . $text . '*';
        if ($underline) $text = '__' . $text . '__';
        return $text;
    }

    private function firstChild(\DOMElement $el, string $localName): ?\DOMElement
    {
        foreach ($el->childNodes as $c) {
            if ($c->nodeType === XML_ELEMENT_NODE && $c->localName === $localName) return $c;
        }
        return null;
    }
}
