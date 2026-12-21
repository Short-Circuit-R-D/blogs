<?php
/** php db/add_embed.php (check)  |  php db/add_embed.php --apply   Safe to run twice. Creates only. */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../config.php';
if (!in_array('--apply', $argv, true)) exit("Will add table embed_clients and two settings (both off). Run again with --apply\n");
db()->exec('CREATE TABLE IF NOT EXISTS embed_clients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(190) NOT NULL,
    client_key CHAR(27) NOT NULL UNIQUE,
    secret_hash CHAR(64) NOT NULL UNIQUE,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$st = db()->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value, value_type, label, description, group_name) VALUES (?,?,?,?,?,?)');
$st->execute(['api.embed_enabled', '0', 'bool', 'Allow iframe embed', 'Listed domains can show articles. Links: Settings → Embed & Feed.', 'api']);
$st->execute(['api.feed_enabled', '0', 'bool', 'Allow JSON feed', 'Listed domains can fetch articles with their secret.', 'api']);
echo "Done.\n";
