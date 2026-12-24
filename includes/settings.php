<?php
/**
 * Site settings (table `site_settings`): typed reads with built-in defaults, validated writes.
 *
 *   setting('tags.mode', 'free')        raw typed value (bool / int / string)
 *   settingInt('tags.max_per_article')  int
 *   settingBool('categories.required_for_publish', true)
 *   settingSet($key, $value, $actorId)  ['ok' => bool, 'error' => ?string]
 *
 * Works even if the table is missing or a row was deleted: the defaults below apply.
 */
require_once __DIR__ . '/functions.php';

/** key => [default, type]. This list is also what the Settings screen shows. */
function settingDefaults(): array
{
    return [
        'tags.min_per_article'            => [1, 'int'],
        'tags.max_per_article'            => [8, 'int'],
        'tags.mode'                       => ['free', 'string'],
        'tags.suggestions_enabled'        => [true, 'bool'],
        'categories.max_per_article'      => [1, 'int'],
        'categories.required_for_publish' => [true, 'bool'],
        'categories.suggestions_enabled'  => [true, 'bool'],
        'community.topics_enabled'        => [true, 'bool'],
        'community.articles_enabled'      => [true, 'bool'],
        'community.notify_replies'        => [true, 'bool'],
        'community.posts_per_5min'        => [8, 'int'],
        'review.self_review_allowed'      => [false, 'bool'],
        'review.edits_need_review'        => [true, 'bool'],
        'api.jwt_ttl_minutes'             => [15, 'int'],
        'api.embed_enabled'               => [false, 'bool'],
        'api.feed_enabled'                => [false, 'bool'],
        'home.show_hero'                  => [true, 'bool'],
        'home.show_latest'                => [true, 'bool'],
        'home.show_categories'            => [true, 'bool'],
        'home.show_standards'             => [true, 'bool'],
        'home.show_terminology'           => [true, 'bool'],
        'home.show_tools'                 => [true, 'bool'],
        'home.show_events'                => [true, 'bool'],
    ];
}

function &settingStore(): array
{
    static $s = ['loaded' => false, 'rows' => []];
    return $s;
}

function settingResetCache(): void
{
    $s =& settingStore();
    $s = ['loaded' => false, 'rows' => []];
}

function settingCast($raw, string $type)
{
    if ($type === 'bool') return in_array(strtolower(trim((string)$raw)), ['1', 'true', 'on', 'yes'], true);
    if ($type === 'int')  return (int)$raw;
    return (string)$raw;
}

function setting(string $key, $fallback = null)
{
    $s =& settingStore();
    if (!$s['loaded']) {
        $s['loaded'] = true;
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM site_settings') as $row) {
                $s['rows'][$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) { /* table missing: defaults only */ }
    }
    $defs = settingDefaults();
    if (array_key_exists($key, $s['rows'])) {
        $type = $defs[$key][1] ?? 'string';
        return settingCast($s['rows'][$key], $type);
    }
    if (isset($defs[$key])) return $defs[$key][0];
    return $fallback;
}

function settingInt(string $key, ?int $fallback = null): int
{
    $v = setting($key, $fallback);
    return $v === null ? 0 : (int)$v;
}

function settingBool(string $key, ?bool $fallback = null): bool
{
    $v = setting($key, $fallback);
    return $v === null ? false : (bool)$v;
}

function settingResult(bool $ok, ?string $error = null, array $extra = []): array
{
    return ['ok' => $ok, 'error' => $error] + $extra;
}

function settingSet(string $key, $value, ?int $actorId = null): array
{
    $defs = settingDefaults();
    if (!isset($defs[$key])) return settingResult(false, 'Unknown setting.');
    $type = $defs[$key][1];

    if ($type === 'bool') {
        $store = settingCast($value, 'bool') ? '1' : '0';
    } elseif ($type === 'int') {
        if (!preg_match('/^-?\d+$/', trim((string)$value))) return settingResult(false, 'Enter a whole number.');
        $n = (int)trim((string)$value);
        switch ($key) {
            case 'tags.min_per_article':
                if ($n < 0 || $n > 50) return settingResult(false, 'Use a number from 0 to 50.');
                if ($n > settingInt('tags.max_per_article')) return settingResult(false, 'The minimum cannot be higher than the maximum.');
                break;
            case 'tags.max_per_article':
                if ($n < 1 || $n > 50) return settingResult(false, 'Use a number from 1 to 50.');
                if ($n < settingInt('tags.min_per_article')) return settingResult(false, 'The maximum cannot be lower than the minimum.');
                break;
            case 'categories.max_per_article':
                if ($n < 1 || $n > 10) return settingResult(false, 'Use a number from 1 to 10.');
                break;
            case 'api.jwt_ttl_minutes':
                if ($n < 1 || $n > 1440) return settingResult(false, 'Use a number of minutes from 1 to 1440.');
                break;
        }
        $store = (string)$n;
    } else {
        $store = trim((string)$value);
        if ($key === 'tags.mode' && !in_array($store, ['free', 'controlled'], true)) {
            return settingResult(false, 'Choose free or controlled.');
        }
    }

    try {
        $st = db()->prepare(
            'INSERT INTO site_settings (setting_key, setting_value, value_type, label, updated_by)
             VALUES (?,?,?,?,?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        $st->execute([$key, $store, $type, $key, $actorId ?: null]);
    } catch (Throwable $e) {
        return settingResult(false, 'Could not save the setting.');
    }
    settingResetCache();
    return settingResult(true);
}
