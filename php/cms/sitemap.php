<?php
// /sitemap.xml: the fixed pages plus every visible product, service, training and blog post.

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/engine.php';
require __DIR__ . '/collections.php';

$host = (is_https_request() ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'wmpratama.co.id'));
$urls = ['/', '/about', '/products', '/services', '/training', '/gallery', '/blog', '/contact'];
foreach (public_data() as $kind => $items) {
    if (is_kind($kind)) {
        foreach ($items as $i) {
            $urls[] = "/$kind/" . $i['slug'];
        }
    }
}

function is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($urls as $u) {
    echo '  <url><loc>', e($host . $u), '</loc></url>', "\n";
}
echo "</urlset>\n";
