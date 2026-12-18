<?php
// Front controller for the static pages: /.htaccess sends page (.html) and payload (.txt)
// requests here so the admin's edits are applied before they reach the visitor.
// Anything that goes wrong falls back to the page exactly as it was built.

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/engine.php';

function serve_resolve(): ?array
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
    if ($path === '' || $path === '/') {
        $rel = 'index.html';
    } else {
        $rel = ltrim($path, '/');
        if (!preg_match('/\.(html|txt)$/', $rel)) {
            $rel .= '.html';
        }
    }
    if (strpos($rel, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $rel) || preg_match('#^(admin|cms|uploads)/#', $rel)) {
        return null;
    }
    $file = DOC_ROOT . '/' . $rel;
    // Next 16 prefetches segments as "__next.products.$d$slug.__PAGE__.txt" but the static
    // export writes them as "__next.products/$d$slug/__PAGE__.txt".
    $base = basename($rel);
    if (!is_file($file) && preg_match('/^__next\.(.+)\.txt$/', $base, $m)) {
        $file = dirname($file) . '/__next.' . str_replace('.', '/', $m[1]) . '.txt';
    }
    $real = realpath($file);
    if ($real === false || !is_file($real) || strpos(str_replace('\\', '/', $real), str_replace('\\', '/', (string) realpath(DOC_ROOT)) . '/') !== 0) {
        return null;
    }
    return [$real, substr($rel, -4) === '.txt' ? 'txt' : 'html'];
}

$target = serve_resolve();
$status = 200;
if ($target === null) {
    $status = 404;
    if (preg_match('/\.txt$/', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit;
    }
    $target = [DOC_ROOT . '/404.html', 'html'];
}
[$file, $type] = $target;

try {
    $body = cms_render($file, $type);
} catch (Throwable $e) {
    error_log('wmp-cms: ' . $e->getMessage());
    $body = (string) file_get_contents($file);
}

http_response_code($status);
header($type === 'txt' ? 'Content-Type: text/plain; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=0, must-revalidate');
$etag = '"' . substr(sha1($body), 0, 20) . '"';
header('ETag: ' . $etag);
if ($status === 200 && trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    echo $body;
}
