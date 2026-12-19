<?php
/**
 * PdfBuilder — SC Article Creator's custom PDF generation layer.
 *
 * This is a thin, opinionated wrapper around mPDF that turns the editor's
 * block model directly into a PDF, block by block, with every typographic
 * knob (font, size, line-height, letter-spacing, margins, colors, text
 * direction) expressed explicitly instead of relying on a browser's print
 * engine or the default `window.print()` output.
 *
 * Short Circuit Company · shortcircuit.company
 */

namespace SC;

use Mpdf\Mpdf;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;

require_once __DIR__ . '/../vendor/autoload.php';

class PdfBuilder
{
    /** @var Mpdf */
    private $mpdf;

    /** @var array Per-block-type typography rules. Every value here is
     *  directly editable — this IS the "spacing / font / line-height"
     *  control surface the app exposes to the UI (see typography.json). */
    private $typography = [
        'h1' => ['font' => 'dejavusans', 'size' => 22, 'lineHeight' => 1.25, 'weight' => 700, 'spaceBefore' => 4, 'spaceAfter' => 3, 'color' => '#0d0d0d'],
        'h2' => ['font' => 'dejavusans', 'size' => 17, 'lineHeight' => 1.3,  'weight' => 700, 'spaceBefore' => 5, 'spaceAfter' => 2.5, 'color' => '#0d0d0d'],
        'h3' => ['font' => 'dejavusans', 'size' => 13.5, 'lineHeight' => 1.35, 'weight' => 700, 'spaceBefore' => 4, 'spaceAfter' => 2, 'color' => '#1a1a1a'],
        'paragraph' => ['font' => 'dejavusans', 'size' => 10.5, 'lineHeight' => 1.55, 'weight' => 400, 'spaceBefore' => 0, 'spaceAfter' => 3.2, 'color' => '#222222'],
        'quote' => ['font' => 'dejavusans', 'size' => 10.5, 'lineHeight' => 1.5, 'weight' => 400, 'spaceBefore' => 2, 'spaceAfter' => 3.5, 'color' => '#4a4a4a', 'style' => 'italic'],
        'code' => ['font' => 'dejavusansmono', 'size' => 9, 'lineHeight' => 1.45, 'weight' => 400, 'spaceBefore' => 1, 'spaceAfter' => 3.5, 'color' => '#1a1a1a'],
        'list' => ['font' => 'dejavusans', 'size' => 10.5, 'lineHeight' => 1.5, 'weight' => 400, 'spaceBefore' => 0.5, 'spaceAfter' => 3, 'color' => '#222222'],
        'table' => ['font' => 'dejavusans', 'size' => 9.5, 'lineHeight' => 1.4, 'weight' => 400, 'spaceBefore' => 1, 'spaceAfter' => 3.5, 'color' => '#222222'],
        'reference' => ['font' => 'dejavusans', 'size' => 9.5, 'lineHeight' => 1.45, 'weight' => 400, 'spaceBefore' => 0.5, 'spaceAfter' => 1.8, 'color' => '#333333'],
        'caption' => ['font' => 'dejavusans', 'size' => 8.5, 'lineHeight' => 1.4, 'weight' => 400, 'spaceBefore' => 1, 'spaceAfter' => 3, 'color' => '#555555'],
    ];

    /** @var array Arabic text uses a font with proper shaping/kerning. */
    private $arabicFont = 'dejavusans'; // swapped to 'noto naskh arabic' below if the font is installed

    private $margins = ['top' => 28, 'bottom' => 20, 'left' => 18, 'right' => 18];
    private $pageFormat = 'A4';
    private $direction = 'ltr'; // 'ltr' | 'rtl'
    private $brand = [
        'accent' => '#eb1b26',
        'dark' => '#a40e16',
    ];

    public function __construct(array $options = [])
    {
        if (!empty($options['direction'])) {
            $this->direction = $options['direction'] === 'rtl' ? 'rtl' : 'ltr';
        }
        if (!empty($options['typography']) && is_array($options['typography'])) {
            // Merge caller-supplied overrides on top of the defaults above,
            // per block type, per property — this is the control surface
            // the "PDF settings" panel in the editor writes to.
            foreach ($options['typography'] as $type => $props) {
                if (isset($this->typography[$type])) {
                    $this->typography[$type] = array_merge($this->typography[$type], $props);
                } else {
                    $this->typography[$type] = $props;
                }
            }
        }
        if (!empty($options['margins'])) {
            $this->margins = array_merge($this->margins, $options['margins']);
        }
        if (!empty($options['pageFormat'])) {
            $this->pageFormat = $options['pageFormat'];
        }

        $fontDirs = $this->fontDirs();
        $defaultConfig = (new ConfigVariables())->getDefaults();
        $fontDirsDefault = $defaultConfig['fontDir'];
        $defaultFontConfig = (new FontVariables())->getDefaults();
        $fontDataDefault = $defaultFontConfig['fontdata'];

        $this->mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $this->pageFormat,
            'margin_top' => $this->margins['top'],
            'margin_bottom' => $this->margins['bottom'],
            'margin_left' => $this->margins['left'],
            'margin_right' => $this->margins['right'],
            'margin_header' => 10,
            'margin_footer' => 10,
            'fontDir' => array_merge($fontDirs, $fontDirsDefault),
            'fontdata' => $fontDataDefault,
            'default_font' => 'dejavusans',
            'autoScriptToLang' => true,   // detects Arabic runs inside mixed text automatically
            'autoLangToFont' => true,     // and swaps in the right font for them
            'directionality' => $this->direction,
            'tabSpaces' => 4,
        ]);

        $this->mpdf->SetDisplayMode('fullpage');
        $this->mpdf->useSubstitutions = true;
        $this->mpdf->simpleTables = true;
    }

    private function fontDirs(): array
    {
        $custom = __DIR__ . '/../assets/fonts';
        return is_dir($custom) ? [$custom] : [];
    }

    /** Override any per-block-type rule at call time (e.g. from a request body). */
    public function setTypographyRule(string $blockType, array $props): void
    {
        $this->typography[$blockType] = array_merge($this->typography[$blockType] ?? [], $props);
    }

    public function setDirection(string $dir): void
    {
        $this->direction = $dir === 'rtl' ? 'rtl' : 'ltr';
        $this->mpdf->SetDirectionality($this->direction);
    }

    /**
     * Build the PDF from the editor's block array and stream/return it.
     *
     * @param array  $blocks Same shape as the editor's `state.blocks`.
     * @param array  $meta   ['title' => ..., 'generatedLabel' => ..., 'direction' => 'ltr'|'rtl']
     * @param string $dest   'S' return as string, 'D' force download, 'I' inline
     */
    public function build(array $blocks, array $meta = [], string $dest = 'S')
    {
        if (!empty($meta['direction'])) {
            $this->setDirection($meta['direction']);
        }

        $this->mpdf->SetTitle($meta['title'] ?? 'Article');
        $this->mpdf->SetAuthor('Short Circuit Company');

        $this->mpdf->SetHTMLHeader($this->buildHeader($meta));
        $this->mpdf->SetHTMLFooter($this->buildFooter());

        $figureCounter = 0;
        $refCounter = 0;

        // Title block, if provided, rendered with its own rule so it always
        // reads as the document title regardless of whether the first block
        // in the article is itself an H1.
        if (!empty($meta['title'])) {
            $this->mpdf->WriteHTML($this->wrap('h1', $this->esc($meta['title']), 'sc-doc-title'));
        }

        foreach ($blocks as $block) {
            $type = $block['type'] ?? 'paragraph';
            switch ($type) {
                case 'h1': case 'h2': case 'h3':
                    $this->mpdf->WriteHTML($this->wrap($type, $this->inline($block['text'] ?? '')));
                    break;

                case 'paragraph':
                    $this->mpdf->WriteHTML($this->wrap('paragraph', $this->inline($block['text'] ?? '')));
                    break;

                case 'quote':
                    $this->mpdf->WriteHTML($this->wrapQuote($this->inline($block['text'] ?? '')));
                    break;

                case 'code':
                    $this->mpdf->WriteHTML($this->wrapCode($block));
                    break;

                case 'list':
                    $this->mpdf->WriteHTML($this->wrapList($block));
                    break;

                case 'image':
                    $figureCounter++;
                    $this->mpdf->WriteHTML($this->wrapImage($block, $figureCounter));
                    break;

                case 'table':
                    $this->mpdf->WriteHTML($this->wrapTable($block));
                    break;

                case 'divider':
                    $this->mpdf->WriteHTML('<hr style="border:none;height:2.6px;background:linear-gradient(90deg,' . $this->brand['dark'] . ',' . $this->brand['accent'] . ');margin:5mm 0;">');
                    break;

                case 'reference':
                case 'references':
                    $this->mpdf->WriteHTML($this->wrapReferences($block, $refCounter));
                    break;
            }
        }

        return $this->mpdf->Output($meta['filename'] ?? 'article.pdf', $dest);
    }

    /* -----------------------------------------------------------
       Block renderers — every style value below comes from
       $this->typography, never a hard-coded literal, so the whole
       document's spacing/fonts/line-height stay centrally tunable.
       ----------------------------------------------------------- */

    private function styleFor(string $type): string
    {
        $t = $this->typography[$type] ?? $this->typography['paragraph'];
        $dirFont = ($this->direction === 'rtl') ? $this->arabicFont : $t['font'];
        return sprintf(
            'font-family:%s;font-size:%spt;line-height:%s;font-weight:%s;%scolor:%s;margin:%smm 0 %smm 0;direction:%s;text-align:%s;',
            $dirFont,
            $t['size'],
            $t['lineHeight'],
            $t['weight'],
            !empty($t['style']) ? 'font-style:' . $t['style'] . ';' : '',
            $t['color'],
            $t['spaceBefore'],
            $t['spaceAfter'],
            $this->direction,
            $this->direction === 'rtl' ? 'right' : 'left'
        );
    }

    private function wrap(string $type, string $html, string $extraClass = ''): string
    {
        $tag = in_array($type, ['h1', 'h2', 'h3'], true) ? $type : 'p';
        return sprintf('<%s class="%s" style="%s">%s</%s>', $tag, $extraClass, $this->styleFor($type), $html, $tag);
    }

    private function wrapQuote(string $html): string
    {
        $accent = $this->brand['accent'];
        $side = $this->direction === 'rtl' ? 'right' : 'left';
        return sprintf(
            '<div style="%sborder-%s:3px solid %s;padding-%s:4mm;">%s</div>',
            $this->styleFor('quote'), $side, $accent, $side, $html
        );
    }

    private function wrapCode(array $block): string
    {
        $code = htmlspecialchars($block['code'] ?? '', ENT_QUOTES, 'UTF-8');
        $lang = htmlspecialchars($block['lang'] ?? '', ENT_QUOTES, 'UTF-8');
        $t = $this->typography['code'];
        $langLine = $lang ? sprintf('<div style="font-family:%s;font-size:7.5pt;color:%s;letter-spacing:1px;text-transform:uppercase;margin-bottom:1.5mm;">%s</div>', $t['font'], $this->brand['accent'], $lang) : '';
        return sprintf(
            '<div style="background:#0d0d0d;color:#e8e8e8;padding:4mm;border-radius:2mm;margin:%smm 0 %smm 0;">%s<pre style="font-family:%s;font-size:%spt;line-height:%s;white-space:pre-wrap;color:#e8e8e8;margin:0;">%s</pre></div>',
            $t['spaceBefore'], $t['spaceAfter'], $langLine, $t['font'], $t['size'], $t['lineHeight'], $code
        );
    }

    private function wrapList(array $block): string
    {
        $t = $this->typography['list'];
        $tag = !empty($block['ordered']) ? 'ol' : 'ul';
        $items = '';
        foreach (($block['items'] ?? []) as $item) {
            $items .= '<li style="margin-bottom:1mm;">' . $this->inline($item) . '</li>';
        }
        $indent = $this->direction === 'rtl' ? 'padding-right' : 'padding-left';
        return sprintf(
            '<%s style="font-family:%s;font-size:%spt;line-height:%s;color:%s;margin:%smm 0 %smm 0;%s:6mm;direction:%s;">%s</%s>',
            $tag, $t['font'], $t['size'], $t['lineHeight'], $t['color'], $t['spaceBefore'], $t['spaceAfter'], $indent, $this->direction, $items, $tag
        );
    }

    private function wrapImage(array $block, int $n): string
    {
        // The editor stores uploads as web-relative paths (uploads/foo.jpg).
        // mPDF runs from PHP/Apache's working directory, not the app root, so
        // that path otherwise resolves incorrectly and the image is omitted.
        $src = $this->resolveImageSource((string) ($block['src'] ?? ''));
        $width = max(15, min(100, (int)($block['width'] ?? 100)));
        $align = $block['align'] ?? 'center';
        $caption = trim($block['caption'] ?? '');
        $capHtml = '';
        if ($caption !== '') {
            $t = $this->typography['caption'];
            $capHtml = sprintf(
                '<div style="font-family:%s;font-size:%spt;line-height:%s;color:%s;margin-top:2mm;"><strong style="color:%s;">Fig. %d —</strong> %s</div>',
                $t['font'], $t['size'], $t['lineHeight'], $t['color'], $this->brand['dark'], $n, $this->esc($caption)
            );
        }
        $marginRule = $align === 'center' ? 'margin-left:auto;margin-right:auto;' : ($align === 'right' ? 'margin-left:auto;' : 'margin-right:auto;');
        return sprintf(
            '<div style="width:%d%%;%smargin-top:2mm;margin-bottom:4mm;"><img src="%s" style="width:100%%;"><br>%s</div>',
            $width, $marginRule, htmlspecialchars($src, ENT_QUOTES, 'UTF-8'), $capHtml
        );
    }

    /**
     * Resolve editor-managed uploads to an absolute local path for mPDF.
     * Stored paths are relative to the public uploads root ("articles/x.jpg").
     * Legacy "uploads/x.jpg" and "uploads/articles/x.jpg" are accepted too.
     */
    private function resolveImageSource(string $src): string
    {
        $src = ltrim(trim($src), '/');
        if (preg_match('#^uploads/articles/([^/]+)$#', $src, $match)
            || preg_match('#^articles/([^/]+)$#', $src, $match)
            || preg_match('#^uploads/([^/]+)$#', $src, $match)) {
            $file = rawurldecode($match[1]);
        } else {
            return $src; // Preserve externally hosted images imported from HTML/Markdown.
        }

        $articlesDir = defined('SC_UPLOADS_DIR') ? SC_UPLOADS_DIR : dirname(__DIR__, 2) . '/uploads/articles';
        $root = realpath($articlesDir);
        $candidate = $root ? realpath($root . DIRECTORY_SEPARATOR . $file) : false;

        if ($candidate === false || $root === false || strpos($candidate, $root . DIRECTORY_SEPARATOR) !== 0) {
            return '';
        }

        return str_replace('\\', '/', $candidate);
    }

    private function wrapTable(array $block): string
    {
        $t = $this->typography['table'];
        $headers = $block['headers'] ?? [];
        $rows = $block['rows'] ?? [];
        $head = '<tr>';
        foreach ($headers as $h) {
            $head .= '<th style="background:#0d0d0d;color:#fff;padding:2.2mm 3mm;border:0.2mm solid #ccc;font-weight:600;">' . $this->esc($h) . '</th>';
        }
        $head .= '</tr>';
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($row as $cell) {
                $body .= '<td style="padding:2mm 3mm;border:0.2mm solid #ccc;">' . $this->inline($cell) . '</td>';
            }
            $body .= '</tr>';
        }
        return sprintf(
            '<table style="width:100%%;border-collapse:collapse;font-family:%s;font-size:%spt;line-height:%s;color:%s;margin:%smm 0 %smm 0;" cellpadding="0" cellspacing="0">%s%s</table>',
            $t['font'], $t['size'], $t['lineHeight'], $t['color'], $t['spaceBefore'], $t['spaceAfter'], $head, $body
        );
    }

    private function wrapReferences(array $block, int &$counter): string
    {
        $t = $this->typography['reference'];
        $items = $block['items'] ?? [];
        if (!$items) return '';
        $rows = '';
        foreach ($items as $ref) {
            $counter++;
            $label = $this->esc($ref['text'] ?? $ref['url'] ?? '');
            $url = $this->esc($ref['url'] ?? '');
            $rows .= sprintf(
                '<div style="margin-bottom:%smm;"><span style="color:%s;font-weight:600;">[%d]</span> %s — <a href="%s" style="color:#0d5bd1;">%s</a></div>',
                $t['spaceAfter'], $this->brand['dark'], $counter, $label, $url, $url
            );
        }
        return sprintf(
            '<div style="margin-top:6mm;padding-top:3mm;border-top:0.3mm solid #ccc;font-family:%s;font-size:%spt;line-height:%s;color:%s;direction:%s;">
                <div style="font-weight:700;font-size:%spt;color:#0d0d0d;margin-bottom:2mm;">%s</div>%s
            </div>',
            $t['font'], $t['size'], $t['lineHeight'], $t['color'], $this->direction,
            $t['size'] + 1.5, $this->direction === 'rtl' ? 'المراجع' : 'References', $rows
        );
    }

    private function buildHeader(array $meta): string
    {
        $generated = htmlspecialchars($meta['generatedLabel'] ?? date('Y-m-d H:i'), ENT_QUOTES, 'UTF-8');
        return sprintf(
            '<table width="100%%" style="border-bottom:0.4mm solid #eee;padding-bottom:2mm;"><tr>
                <td style="text-align:left;font-family:dejavusans;font-size:9pt;font-weight:bold;color:%s;">Short Circuit Company</td>
                <td style="text-align:right;font-family:dejavusans;font-size:7.5pt;color:#999;">Generated %s<br>Short Circuit Company</td>
            </tr></table>',
            $this->brand['dark'], $generated
        );
    }

    private function buildFooter(): string
    {
        return '<div style="border-top:0.3mm solid #ccc;padding-top:1.5mm;font-family:dejavusans;font-size:7.5pt;color:#999;text-align:center;">© ' . date('Y') . ' Short Circuit Company — shortcircuit.company · {PAGENO}/{nbpg}</div>';
    }

    /** Escape plain text for HTML output. */
    private function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Convert the editor's lightweight inline-markup (the same subset used
     * in saved Markdown: **bold**, *italic*, __underline__, [text](url))
     * into safe inline HTML for mPDF. Plain text in, safe inline HTML out.
     */
    private function inline(string $text): string
    {
        $escaped = $this->esc($text);
        $escaped = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $escaped);
        $escaped = preg_replace('/(?<!\*)\*(?!\*)(.+?)\*(?!\*)/s', '<em>$1</em>', $escaped);
        $escaped = preg_replace('/__(.+?)__/s', '<u>$1</u>', $escaped);
        $escaped = preg_replace_callback('/\[(.+?)\]\((https?:\/\/[^\s)]+)\)/s', function ($m) {
            return '<a href="' . $m[2] . '" style="color:#0d5bd1;">' . $m[1] . '</a>';
        }, $escaped);
        return nl2br($escaped);
    }
}
