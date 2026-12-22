<?php
/** Safe Markdown-file access and rendering for block-editor articles. */

function articleMarkdownAbsolutePath(?string $relativePath): ?string
{
    $relativePath = str_replace('\\', '/', trim((string)$relativePath));
    if ($relativePath === '' || str_contains($relativePath, '..') || !preg_match('#^art/articles/[A-Za-z0-9._ -]+\.md$#u', $relativePath)) {
        return null;
    }
    $root = realpath(__DIR__ . '/..');
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $directory = realpath(dirname($path));
    return ($root && $directory && $directory === realpath($root . DIRECTORY_SEPARATOR . 'art' . DIRECTORY_SEPARATOR . 'articles')) ? $path : null;
}

function articleMarkdownContent(array $article): string
{
    $path = articleMarkdownAbsolutePath($article['markdown_path'] ?? null);
    return ($path && is_file($path)) ? (string)file_get_contents($path) : '';
}

/**
 * Turn an image path from a Markdown file into a safe public URL, or null.
 *
 * Accepted:
 *  - http(s) URLs (used as-is)
 *  - editor uploads stored relative to the public uploads root:
 *      "articles/name.jpg"            (current format)
 *      "uploads/articles/name.jpg"    (also accepted)
 *      "uploads/name.jpg"             (legacy editor format -> articles/)
 * Anything else (javascript:, data:, protocol-relative, "..", odd characters,
 * non-image extensions) returns null and is NOT rendered as an image.
 */
function articleMarkdownImageSrc(string $url): ?string
{
    $url = trim(htmlspecialchars_decode($url, ENT_QUOTES));
    if ($url === '') {
        return null;
    }
    if (preg_match('#^https?://[^\s]+$#i', $url)) {
        return $url;
    }
    // Any other scheme (javascript:, data:, file:, ...) or protocol-relative URL.
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || str_starts_with($url, '//')) {
        return null;
    }
    $path = ltrim(str_replace('\\', '/', rawurldecode($url)), '/');
    if (preg_match('#^uploads/articles/([^/]+)$#', $path, $m)
        || preg_match('#^articles/([^/]+)$#', $path, $m)
        || preg_match('#^uploads/([^/]+)$#', $path, $m)) {
        $file = $m[1];
    } else {
        return null;
    }
    if (str_contains($file, '..') || !preg_match('/^[\p{L}\p{N}._ ()~+-]+$/u', $file)
        || !preg_match('/\.(jpe?g|png|gif|webp|svg|avif)$/i', $file)) {
        return null;
    }
    return mediaSrc('articles/' . $file);
}

function articleMarkdownInline(string $text): string
{
    $text = e($text);
    // Take $math$ out first so * _ \ inside it are never read as Markdown.
    $math = [];
    $text = preg_replace_callback('/(?<![\\\\$])\$(?![\s$])([^$\n]+?)(?<![\s\\\\])\$(?!\d)/u', function (array $m) use (&$math): string {
        $math[] = '<span class="sc-math" dir="ltr">' . $m[1] . '</span>';
        return "\x01" . (count($math) - 1) . "\x01";
    }, $text) ?? $text;
    // Images first: ![alt](url). Relative upload paths are mapped to the public
    // uploads folder; anything unsafe is left as plain (already escaped) text.
    $text = preg_replace_callback('/!\[([^\]]*)\]\(([^\s)]+)\)/u', function (array $m): string {
        $src = articleMarkdownImageSrc($m[2]);
        return $src === null
            ? $m[0]
            : '<img src="' . e($src) . '" alt="' . $m[1] . '" loading="lazy">';
    }, $text) ?? $text;
    // Then links: [text](https://...). Only http(s) is ever linked.
    $text = preg_replace_callback('/(?<!!)\[([^\]]*)\]\((https?:\/\/[^\s)]+)\)/u', function (array $m): string {
        return '<a href="' . e(htmlspecialchars_decode($m[2], ENT_QUOTES)) . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
    }, $text) ?? $text;
    $text = preg_replace('/\*\*(.+?)\*\*/us', '<strong>$1</strong>', $text) ?? $text;
    $text = preg_replace('/(?<!\*)\*(.+?)\*(?!\*)/us', '<em>$1</em>', $text) ?? $text;
    $text = preg_replace_callback('/\x01(\d+)\x01/', fn(array $m) => $math[(int)$m[1]] ?? '', $text) ?? $text;
    return nl2br($text);
}

/**
 * Step 4: the page hero already prints the article title as the page's only
 * <h1>, so the leading "# Title" of the Markdown file is dropped before
 * rendering. Only a heading that opens the document is removed; the optional
 * "<!-- dir: rtl -->" line is preserved.
 */
function articleMarkdownStripTitle(string $markdown): string
{
    $markdown = str_replace("\r\n", "\n", $markdown);
    $dir = '';
    if (preg_match('/^<!--\s*dir:\s*(?:rtl|ltr)\s*-->[ \t]*\n*/i', $markdown, $m)) {
        $dir = trim($m[0]) . "\n\n";
        $markdown = substr($markdown, strlen($m[0]));
    }
    $markdown = preg_replace('/\A(?:[ \t]*\n)*#[ \t]+[^\n]*(?:\n|\z)/u', '', $markdown, 1) ?? $markdown;
    return $dir . ltrim($markdown, "\n");
}

/**
 * Step 7: read the editor's "{width=NN align=left|center|right}" suffix.
 * Returns [css class, inline style]; both are built only from validated
 * values (an integer 10-100 and a fixed word list).
 */
function articleMarkdownImageAttrs(?string $raw): array
{
    $class = 'img-align-center';
    $style = '';
    $raw = (string)$raw;
    if (preg_match('/(?:^|\s)align=(left|center|right)(?=\s|$)/i', $raw, $m)) {
        $class = 'img-align-' . strtolower($m[1]);
    }
    if (preg_match('/(?:^|\s)width=(\d{1,3})(?=\s|$)/', $raw, $m)) {
        $w = max(10, min(100, (int)$m[1]));
        if ($w < 100) {
            $style = 'width:' . $w . '%';
        }
    }
    return [$class, $style];
}

function renderArticleMarkdown(string $markdown): void
{
    $markdown = str_replace("\r\n", "\n", $markdown);
    $rtl = (bool)preg_match('/^<!--\s*dir:\s*rtl\s*-->/i', $markdown);
    $markdown = preg_replace('/^<!--\s*dir:\s*(?:rtl|ltr)\s*-->\s*/i', '', $markdown) ?? $markdown;
    $lines = explode("\n", $markdown);
    $out = [];
    for ($i = 0, $n = count($lines); $i < $n;) {
        $line = $lines[$i];
        if (trim($line) === '') { $i++; continue; }
        if (preg_match('/^:::style((?: (?:size|font|color|align)=[a-z]+)+)\s*$/', $line, $sm)) {
            $inner = [];
            for ($i++; $i < $n && !preg_match('/^:::\s*$/', $lines[$i]); $i++) $inner[] = $lines[$i];
            if ($i < $n) $i++;
            preg_match_all('/(size|font|color|align)=([a-z]+)/', $sm[1], $at, PREG_SET_ORDER);
            $class = 'sc-st';
            foreach ($at as $a) $class .= ' sc-' . $a[1] . '-' . $a[2];
            ob_start(); renderArticleMarkdown(implode("\n", $inner));
            $out[] = '<div class="' . $class . '">' . ob_get_clean() . '</div>';
            continue;
        }
        if (preg_match('/^\s*\$\$(.*)$/', $line, $dm)) {
            $tex = [$dm[1]]; $i++;
            while (!str_ends_with(rtrim(end($tex)), '$$') && $i < $n) $tex[] = $lines[$i++];
            $out[] = '<div class="sc-math sc-math-block" dir="ltr">' . e(trim(preg_replace('/\$\$\s*$/', '', implode("\n", $tex)))) . '</div>';
            continue;
        }
        if (preg_match('/^#{1,3}\s*$/', $line)) { $i++; continue; } // empty heading block: render nothing (also avoids an endless loop)
        if (preg_match('/^(#{1,3})\s+(.+)$/u', $line, $m)) { $lvl = max(2, strlen($m[1])); $out[] = '<h' . $lvl . '>' . articleMarkdownInline($m[2]) . '</h' . $lvl . '>'; $i++; continue; }
        if (preg_match('/^(-{3,}|\*{3,}|_{3,})\s*$/', $line)) { $out[] = '<hr>'; $i++; continue; }
        if (preg_match('/^```([^\s]*)\s*$/', $line, $m)) { $code = []; for ($i++; $i < $n && !preg_match('/^```\s*$/', $lines[$i]); $i++) $code[] = $lines[$i]; if ($i < $n) $i++; $out[] = '<pre><code class="language-' . e($m[1]) . '">' . e(implode("\n", $code)) . '</code></pre>'; continue; }
        if (preg_match('/^>\s?(.*)$/u', $line)) { $quote = []; while ($i < $n && preg_match('/^>\s?(.*)$/u', $lines[$i], $m)) { $quote[] = $m[1]; $i++; } $out[] = '<blockquote>' . articleMarkdownInline(implode("\n", $quote)) . '</blockquote>'; continue; }
        if (preg_match('/^!\[([^\]]*)\]\(([^\s)]+)(?:\s+"([^"]*)")?\)(?:\{([^}]*)\})?\s*$/u', $line, $m) && ($imgSrc = articleMarkdownImageSrc($m[2])) !== null) { [$figClass, $figStyle] = articleMarkdownImageAttrs($m[4] ?? ''); $out[] = '<figure class="' . $figClass . '"' . ($figStyle !== '' ? ' style="' . $figStyle . '"' : '') . '><img src="' . e($imgSrc) . '" alt="' . e($m[1]) . '" loading="lazy">' . (!empty($m[3]) ? '<figcaption>' . e($m[3]) . '</figcaption>' : '') . '</figure>'; $i++; continue; }
        if (str_contains($line, '|') && $i + 1 < $n && preg_match('/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', $lines[$i + 1])) {
            $cells = static fn(string $row): array => array_map('trim', explode('|', trim($row, " \t|")));
            $headers = $cells($line); $i += 2; $rows = [];
            while ($i < $n && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) $rows[] = $cells($lines[$i++]);
            $head = '<tr>' . implode('', array_map(fn($cell) => '<th>' . articleMarkdownInline(str_replace('\\|', '|', $cell)) . '</th>', $headers)) . '</tr>';
            $body = '';
            foreach ($rows as $row) $body .= '<tr>' . implode('', array_map(fn($cell) => '<td>' . articleMarkdownInline(str_replace('\\|', '|', $cell)) . '</td>', $row)) . '</tr>';
            $out[] = '<div class="article-markdown-table"><table><thead>' . $head . '</thead><tbody>' . $body . '</tbody></table></div>'; continue;
        }
        if (preg_match('/^\[References\]\s*$/i', $line)) {
            $refs = [];
            for ($i++; $i < $n && preg_match('/^\s*[-*+]\s+(.+)$/u', $lines[$i], $it); $i++) {
                $t = trim($it[1]);
                if (preg_match('/^\[([^\]]*)\]\(\s*(https?:\/\/[^\s)]+)\s*\)$/u', $t, $lm)) {
                    $refs[] = '<li><a href="' . e($lm[2]) . '" target="_blank" rel="noopener noreferrer">' . e($lm[1] !== '' ? $lm[1] : $lm[2]) . '</a></li>';
                } elseif (preg_match('/^\[([^\]]*)\]\(\s*\)$/u', $t, $lm)) {
                    $refs[] = '<li>' . e($lm[1]) . '</li>';
                } else {
                    $refs[] = '<li>' . articleMarkdownInline($t) . '</li>';
                }
            }
            if ($refs) {
                $out[] = '<section class="article-references"><h2>' . ($rtl ? 'المراجع' : 'References') . '</h2><ol>' . implode('', $refs) . '</ol></section>';
            }
            continue;
        }
        if (preg_match('/^\s*([-*+]|\d+\.)\s+(.+)$/u', $line, $m)) { $ordered = str_ends_with($m[1], '.'); $items = []; $pattern = $ordered ? '/^\s*\d+\.\s+(.+)$/u' : '/^\s*[-*+]\s+(.+)$/u'; while ($i < $n && preg_match($pattern, $lines[$i], $item)) { $items[] = '<li>' . articleMarkdownInline($item[1]) . '</li>'; $i++; } $out[] = ($ordered ? '<ol>' : '<ul>') . implode('', $items) . ($ordered ? '</ol>' : '</ul>'); continue; }
        $paragraph = []; while ($i < $n && trim($lines[$i]) !== '' && !preg_match('/^:::|^\s*\$\$|^(#{1,3})\s+|^```|^>\s?|^(-{3,}|\*{3,}|_{3,})\s*$|^\[References\]\s*$|^\s*([-*+]|1\.)\s+\S/iu', $lines[$i])) { $paragraph[] = $lines[$i++]; } if (!$paragraph) { $paragraph[] = $lines[$i++]; } // always make progress, whatever the line looks like
        $out[] = '<p>' . articleMarkdownInline(implode("\n", $paragraph)) . '</p>';
    }
    echo '<div class="article-markdown' . ($rtl ? ' article-markdown-rtl' : '') . '"' . ($rtl ? ' dir="rtl"' : '') . '>' . implode("\n", $out) . '</div>';
}
