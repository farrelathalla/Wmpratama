<?php
// Front controller for the static pages: /.htaccess sends page (.html) and payload (.txt)
// requests here so the admin's edits are applied before they reach the visitor.
// Anything that goes wrong falls back to the page exactly as it was built.
//
// Detail pages of products, services, training and blog posts have no file of their own: one
// template per kind (cms/tpl/<kind>.html + its payloads in cms/rsc/<kind>/wmp-template*) is
// filled in with the item from the live collections (see collections.php).

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/engine.php';
require __DIR__ . '/collections.php';
require __DIR__ . '/render.php';

/** Next 16 prefetches segments as "__next.a.b.__PAGE__.txt"; the export writes "__next.a/b/__PAGE__.txt". */
function serve_segment(string $file): string
{
    if (!is_file($file) && preg_match('/^__next\.(.+)\.txt$/', basename($file), $m)) {
        return dirname($file) . '/__next.' . str_replace('.', '/', $m[1]) . '.txt';
    }
    return $file;
}

function serve_inside(string $file, string $root): ?string
{
    $real = realpath($file);
    $base = realpath($root);
    if ($real === false || $base === false || !is_file($real) || strpos(str_replace('\\', '/', $real), str_replace('\\', '/', $base) . '/') !== 0) {
        return null;
    }
    return $real;
}

/**
 * What to answer: ['file', 'type' (html|txt), 'ctx' (template item or null)], or
 * ['redirect' => url], or null for "not found".
 */
function serve_resolve(): ?array
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
    $rel = ltrim($path, '/');
    if (strpos($rel, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $rel) || preg_match('#^(admin|cms|uploads)/#', $rel)) {
        return null;
    }

    // A product, service, training or blog post: the template of its kind.
    if (preg_match('#^(products|services|training|blog)/([a-z0-9-]+)(\.txt|/(.+\.txt))?$#', $rel, $m)) {
        [$kind, $slug, $suffix, $sub] = [$m[1], $m[2], $m[3] ?? '', $m[4] ?? ''];
        $item = find_item($kind, $slug);
        if (!$item) {
            $to = $suffix === '' ? renamed_item($kind, $slug) : null;
            return $to ? ['redirect' => "/$kind/$to"] : null;
        }
        $ctx = ['kind' => $kind, 'item' => $item];
        if ($suffix === '') {
            $file = serve_inside(CMS_DIR . "/tpl/$kind.html", CMS_DIR . '/tpl');
            return $file ? ['file' => $file, 'type' => 'html', 'ctx' => $ctx] : null;
        }
        $root = CMS_DIR . '/rsc';
        $want = $sub === '' ? "$root/$kind/" . TEMPLATE_SLUG . '.txt' : serve_segment("$root/$kind/" . TEMPLATE_SLUG . "/$sub");
        $file = serve_inside($want, $root);
        return $file ? ['file' => $file, 'type' => 'txt', 'ctx' => $ctx] : null;
    }

    if ($rel === '') {
        $rel = 'index.html';
    } elseif (!preg_match('/\.(html|txt)$/', $rel)) {
        $rel .= '.html';
    }
    $type = substr($rel, -4) === '.txt' ? 'txt' : 'html';
    // Payloads live in cms/rsc/ (scripts/build-static.mjs moves them there: the host's nginx
    // front serves an existing .txt itself and would skip this layer).
    $root = $type === 'txt' && is_dir(CMS_DIR . '/rsc') ? CMS_DIR . '/rsc' : DOC_ROOT;
    $file = serve_inside(serve_segment($root . '/' . $rel), $root);
    return $file ? ['file' => $file, 'type' => $type, 'ctx' => null] : null;
}

try {
    $target = serve_resolve();
} catch (Throwable $e) {
    error_log('wmp-cms: ' . $e->getMessage());
    $target = null;
}
if (isset($target['redirect'])) {
    header('Location: ' . $target['redirect'], true, 301);
    exit;
}
$status = 200;
if ($target === null) {
    $status = 404;
    if (preg_match('/\.txt$/', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit;
    }
    $target = ['file' => DOC_ROOT . '/404.html', 'type' => 'html', 'ctx' => null];
}

try {
    $body = cms_render($target['file'], $target['type'], $target['ctx']);
} catch (Throwable $e) {
    error_log('wmp-cms: ' . $e->getMessage());
    $body = (string) file_get_contents($target['file']);
}

http_response_code($status);
header($target['type'] === 'txt' ? 'Content-Type: text/plain; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');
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
