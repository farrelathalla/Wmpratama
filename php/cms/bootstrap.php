<?php
// Shared setup for the CMS layer (cms/serve.php) and the admin panel (admin/index.php).
// Plain PHP 7.4+, no extensions beyond json; GD is needed for photo uploads only.
//
// Layout on the server:
//   public_html/cms/        this code + manifest.json (written by the build)
//   public_html/admin/      the admin panel
//   public_html/uploads/cms photos uploaded in the admin (never touched by a deploy)
//   ../wmp-cms/             data, outside the web root: users.json, content.json (texts, photos and
//                           the collections), history/, cache/

declare(strict_types=1);

define('WMP_CMS', true);
define('CMS_DIR', __DIR__);
define('DOC_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', DOC_ROOT . '/uploads/cms');
define('UPLOAD_URL', '/uploads/cms');
define('DATA_DIR', cms_data_dir());

function cms_data_dir(): string
{
    $env = getenv('WMP_CMS_DATA');
    if (is_string($env) && $env !== '') {
        return rtrim($env, '/\\');
    }
    $name = basename(DOC_ROOT);
    // public_html -> ~/wmp-cms ; any other docroot (a test subdomain) -> ~/<docroot>-cms
    return dirname(DOC_ROOT) . '/' . ($name === 'public_html' ? 'wmp-cms' : $name . '-cms');
}

function ensure_dir(string $dir, int $mode = 0750): void
{
    if (!is_dir($dir) && !@mkdir($dir, $mode, true) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create $dir");
    }
}

function read_json(string $file, $default)
{
    if (!is_file($file)) {
        return $default;
    }
    $raw = file_get_contents($file);
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : $default;
}

/** Atomic write: temp file + rename, so a reader never sees half a file. */
function write_json(string $file, $data): void
{
    ensure_dir(dirname($file));
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);
        throw new RuntimeException("Cannot write $file");
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $file)) {
        // Windows cannot rename over an existing file.
        @unlink($file);
        if (!rename($tmp, $file)) {
            throw new RuntimeException("Cannot replace $file");
        }
    }
}

function manifest(): array
{
    static $m = null;
    if ($m === null) {
        $m = read_json(CMS_DIR . '/manifest.json', ['sections' => [], 'images' => []]);
    }
    return $m;
}

function content_file(): string
{
    return DATA_DIR . '/content.json';
}

/**
 * The client's edits:
 *   text[fieldId]   = {from, to}   from = the original text when the edit was made
 *   images[path]    = {to}         path = original /images/... file, to = /uploads/cms/... file
 *   extra[key]      = [{src, title}]  photos added to a page gallery (gallery)
 *   collections     = {products, services, training, blog} the whole set once the admin changed
 *                     one of them (see collections.php); null = as built
 */
function load_content(): array
{
    $c = read_json(content_file(), []);
    return [
        'text' => is_array($c['text'] ?? null) ? $c['text'] : [],
        'images' => is_array($c['images'] ?? null) ? $c['images'] : [],
        'extra' => is_array($c['extra'] ?? null) ? $c['extra'] : [],
        'collections' => is_array($c['collections'] ?? null) ? $c['collections'] : null,
        'updated' => $c['updated'] ?? null,
        'updatedBy' => $c['updatedBy'] ?? null,
    ];
}

/** Saves the edits, keeps the previous version in history/ and clears the page cache. */
function save_content(array $content, string $by, string $summary): void
{
    $file = content_file();
    $lock = fopen(DATA_DIR . '/content.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        // Sortable by name: UTC second + microseconds (several saves can share a second).
        $snapshot = DATA_DIR . '/history/' . gmdate('Ymd-His') . sprintf('-%06d-', (int) (fmod(microtime(true), 1) * 1e6)) . bin2hex(random_bytes(2)) . '.json';
        if (is_file($file)) {
            ensure_dir(DATA_DIR . '/history');
            copy($file, $snapshot);
            prune_history();
        } else {
            // First edit ever: keep "no edits" as a version, so the original site is one click away.
            write_json($snapshot, ['text' => [], 'images' => [], 'extra' => [], 'updated' => null, 'updatedBy' => '', 'summary' => 'Original website, before any edit']);
        }
        $content['updated'] = gmdate('c');
        $content['updatedBy'] = $by;
        $content['summary'] = $summary;
        write_json($file, $content);
        clear_cache();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    audit($by, $summary);
}

function prune_history(int $keep = 60): void
{
    $files = glob(DATA_DIR . '/history/*.json') ?: [];
    sort($files);
    // The oldest file is the original website: keep it, drop the next-oldest ones.
    foreach (array_slice($files, 1, max(0, count($files) - $keep)) as $old) {
        @unlink($old);
    }
}

function clear_cache(): void
{
    foreach (glob(DATA_DIR . '/cache/*') ?: [] as $f) {
        @unlink($f);
    }
}

function audit(string $who, string $what): void
{
    ensure_dir(DATA_DIR);
    $line = gmdate('c') . "\t" . str_replace(["\t", "\n"], ' ', $who) . "\t" . str_replace(["\t", "\n"], ' ', $what) . "\n";
    @file_put_contents(DATA_DIR . '/audit.log', $line, FILE_APPEND | LOCK_EX);
}

function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
