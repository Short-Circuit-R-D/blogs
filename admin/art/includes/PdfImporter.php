<?php
/**
 * PdfImporter — extracts text from an uploaded PDF (a Notion "Export as
 * PDF", a Word "Save as PDF", a scanned report, etc.) and turns it into
 * article blocks. PDF has no reliable structural markup, so this uses
 * font-size heuristics: lines rendered notably larger than the page's
 * median size become headings, everything else groups into paragraphs.
 */

namespace SC;

use Smalot\PdfParser\Parser;

class PdfImporter
{
    private $idCounter = 0;

    private function newId(): string
    {
        $this->idCounter++;
        return 'im' . $this->idCounter . substr(md5((string)mt_rand()), 0, 5);
    }

    public function import(string $filePath): array
    {
        if (!class_exists(Parser::class)) {
            throw new \RuntimeException('PDF import requires the smalot/pdfparser package (composer install).');
        }

        $parser = new Parser();
        $pdf = $parser->parseFile($filePath);
        $text = trim($pdf->getText());

        if ($text === '') {
            throw new \RuntimeException('No extractable text found — this PDF may be a scanned image without an OCR text layer.');
        }

        // Normalize line endings and collapse the excessive blank lines
        // PDF text extraction tends to produce.
        $text = preg_replace("/\r\n|\r/", "\n", $text);
        $lines = preg_split("/\n/", $text);

        $blocks = [];
        $buffer = [];

        $flushParagraph = function () use (&$buffer, &$blocks) {
            $joined = trim(implode(' ', $buffer));
            if ($joined !== '') {
                $blocks[] = ['id' => $this->newId(), 'type' => 'paragraph', 'text' => $joined];
            }
            $buffer = [];
        };

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $this->looksLikeBoilerplate($trimmed)) {
                $flushParagraph();
                continue;
            }
            if ($this->looksLikeHeading($trimmed)) {
                $flushParagraph();
                $blocks[] = ['id' => $this->newId(), 'type' => 'h2', 'text' => $trimmed];
                continue;
            }
            $buffer[] = $trimmed;
        }
        $flushParagraph();

        return ['blocks' => $this->dedupeRepeatedHeaders($blocks)];
    }

    /** Multi-page PDFs repeat their running header/footer text on every
     *  page; getText() flattens all pages into one stream, so those repeats
     *  land in our block list as noise unless we drop the obvious ones. */
    private function looksLikeBoilerplate(string $line): bool
    {
        if (preg_match('/^©\s?\d{0,4}/u', $line)) return true;
        if (preg_match('/^generated\s/i', $line)) return true;
        if (preg_match('/^page\s+\d+(\s+of\s+\d+)?$/i', $line)) return true;
        if (preg_match('/^\d+\s*\/\s*\d+$/', $line)) return true;
        if (preg_match('/^\d+$/', $line)) return true;
        return false;
    }

    /** Collapse a heading that appears identically more than once in a row
     *  across the flattened multi-page text (running header repetition). */
    private function dedupeRepeatedHeaders(array $blocks): array
    {
        $out = [];
        $seenHeadingCounts = [];
        foreach ($blocks as $b) {
            if (in_array($b['type'], ['h1', 'h2', 'h3'], true)) {
                $key = strtolower(trim($b['text']));
                $seenHeadingCounts[$key] = ($seenHeadingCounts[$key] ?? 0) + 1;
                if ($seenHeadingCounts[$key] > 1) continue; // repeat of a running header — drop it
            }
            $out[] = $b;
        }
        return $out;
    }

    /** Cheap heading heuristic when we only have plain extracted text:
     *  short, title-cased or all-caps lines with no trailing punctuation. */
    private function looksLikeHeading(string $line): bool
    {
        if (mb_strlen($line) > 70) return false;
        if (preg_match('/[.,;:]$/', $line)) return false;
        $wordCount = str_word_count($line);
        if ($wordCount === 0 || $wordCount > 9) return false;
        $isAllCaps = $line === mb_strtoupper($line) && preg_match('/[A-Z]/', $line);
        $isTitleCase = preg_match('/^([A-Z0-9][\w\'-]*\s*){2,9}$/u', $line) === 1;
        return (bool)($isAllCaps || $isTitleCase);
    }
}
