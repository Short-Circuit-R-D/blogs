<?php
/** Sharing articles with other sites: clients (one domain + one secret each) used by /embed and /feed. */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/article_markdown.php';

/** "https://Example.com/x" -> "example.com". Accepts "*.example.com" and "localhost:8080". Null if invalid. */
function embedCleanDomain(string $in): ?string
{
    $d = strtolower(trim($in));
    $d = preg_replace('#^https?://#', '', $d);
    $d = explode('/', $d)[0];
    return preg_match('/^(localhost|(\*\.)?([a-z0-9-]+\.)+[a-z]{2,})(:\d{1,5})?$/D', $d) ? $d : null;
}

function embedClientByKey(string $key): ?array
{
    $st = db()->prepare('SELECT * FROM embed_clients WHERE client_key = ? AND is_active = 1');
    $st->execute([$key]);
    return $st->fetch() ?: null;
}

function embedClientBySecret(string $secret): ?array
{
    if ($secret === '') return null;
    $st = db()->prepare('SELECT * FROM embed_clients WHERE secret_hash = ? AND is_active = 1');
    $st->execute([hash('sha256', $secret)]);
    return $st->fetch() ?: null;
}

/** Only this domain may put the page in an iframe (the browser enforces it). */
function embedFrameAncestors(string $domain): string
{
    if (str_starts_with($domain, 'localhost')) return 'http://' . $domain . (str_contains($domain, ':') ? '' : ':*');
    return 'https://' . $domain;
}
