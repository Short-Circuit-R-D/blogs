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

function articleMarkdownInline(string $text): string
{
    $text = e($text);
    $text = preg_replace_callback('/!?(\[[^\]]*\])\((https?:\/\/[^\s)]+)\)/u', function (array $m): string {
        $isImage = str_starts_with($m[0], '!');
        $label = trim($m[1], '[]');
        $url = $m[2];
        return $isImage
            ? '<img src="' . e($url) . '" alt="' . e($label) . '" loading="lazy">'
            : '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($label) . '</a>';
    }, $text) ?? $text;
    $text = preg_replace('/\*\*(.+?)\*\*/us', '<strong>$1</strong>', $text) ?? $text;
    $text = preg_replace('/(?<!\*)\*(.+?)\*(?!\*)/us', '<em>$1</em>', $text) ?? $text;
    return nl2br($text);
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
        if (preg_match('/^(#{1,3})\s+(.+)$/u', $line, $m)) { $out[] = '<h' . strlen($m[1]) . '>' . articleMarkdownInline($m[2]) . '</h' . strlen($m[1]) . '>'; $i++; continue; }
        if (preg_match('/^(-{3,}|\*{3,}|_{3,})\s*$/', $line)) { $out[] = '<hr>'; $i++; continue; }
        if (preg_match('/^```([^\s]*)\s*$/', $line, $m)) { $code = []; for ($i++; $i < $n && !preg_match('/^```\s*$/', $lines[$i]); $i++) $code[] = $lines[$i]; if ($i < $n) $i++; $out[] = '<pre><code class="language-' . e($m[1]) . '">' . e(implode("\n", $code)) . '</code></pre>'; continue; }
        if (preg_match('/^>\s?(.*)$/u', $line)) { $quote = []; while ($i < $n && preg_match('/^>\s?(.*)$/u', $lines[$i], $m)) { $quote[] = $m[1]; $i++; } $out[] = '<blockquote>' . articleMarkdownInline(implode("\n", $quote)) . '</blockquote>'; continue; }
        if (preg_match('/^!\[([^\]]*)\]\((https?:\/\/[^\s)]+)(?:\s+"([^"]*)")?\)(?:\{[^}]*\})?\s*$/u', $line, $m)) { $out[] = '<figure><img src="' . e($m[2]) . '" alt="' . e($m[1]) . '" loading="lazy">' . (!empty($m[3]) ? '<figcaption>' . e($m[3]) . '</figcaption>' : '') . '</figure>'; $i++; continue; }
        if (str_contains($line, '|') && $i + 1 < $n && preg_match('/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', $lines[$i + 1])) {
            $cells = static fn(string $row): array => array_map('trim', explode('|', trim($row, " \t|")));
            $headers = $cells($line); $i += 2; $rows = [];
            while ($i < $n && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) $rows[] = $cells($lines[$i++]);
            $head = '<tr>' . implode('', array_map(fn($cell) => '<th>' . articleMarkdownInline(str_replace('\\|', '|', $cell)) . '</th>', $headers)) . '</tr>';
            $body = '';
            foreach ($rows as $row) $body .= '<tr>' . implode('', array_map(fn($cell) => '<td>' . articleMarkdownInline(str_replace('\\|', '|', $cell)) . '</td>', $row)) . '</tr>';
            $out[] = '<div class="article-markdown-table"><table><thead>' . $head . '</thead><tbody>' . $body . '</tbody></table></div>'; continue;
        }
        if (preg_match('/^\s*([-*+]|\d+\.)\s+(.+)$/u', $line, $m)) { $ordered = str_ends_with($m[1], '.'); $items = []; $pattern = $ordered ? '/^\s*\d+\.\s+(.+)$/u' : '/^\s*[-*+]\s+(.+)$/u'; while ($i < $n && preg_match($pattern, $lines[$i], $item)) { $items[] = '<li>' . articleMarkdownInline($item[1]) . '</li>'; $i++; } $out[] = ($ordered ? '<ol>' : '<ul>') . implode('', $items) . ($ordered ? '</ol>' : '</ul>'); continue; }
        $paragraph = []; while ($i < $n && trim($lines[$i]) !== '' && !preg_match('/^(#{1,3})\s+|^```|^>\s?|^(-{3,}|\*{3,}|_{3,})\s*$/u', $lines[$i])) { $paragraph[] = $lines[$i++]; } $out[] = '<p>' . articleMarkdownInline(implode("\n", $paragraph)) . '</p>';
    }
    echo '<div class="article-markdown' . ($rtl ? ' article-markdown-rtl' : '') . '"' . ($rtl ? ' dir="rtl"' : '') . '>' . implode("\n", $out) . '</div>';
}
