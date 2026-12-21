<?php
// window.__WMP_DATA__: the live collections for the React components (src/lib/live.ts).
// Every page asks for /cms/data.php?v=<version> (engine.php), so the current version can be
// cached forever; any other version gets the current data, not cached.

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/engine.php';
require __DIR__ . '/collections.php';

$json = public_data_json();
$current = (string) ($_GET['v'] ?? '') === data_version();
header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header($current ? 'Cache-Control: public, max-age=31536000, immutable' : 'Cache-Control: no-cache');
echo 'window.__WMP_DATA__=', $json, ";\n";
