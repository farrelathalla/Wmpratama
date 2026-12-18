<?php
// Command line helper (never reachable from the web: cms/.htaccess + the SAPI check).
//   php cms/cli.php user:add <email> <name> <password>
//   php cms/cli.php user:password <email> <password>
//   php cms/cli.php user:list
//   php cms/cli.php check            (data dir, GD/WebP, manifest)
// The data directory defaults to ../wmp-cms next to public_html; set WMP_CMS_DATA to override.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/admin-lib.php';

$args = array_slice($argv, 1);
try {
    switch ($args[0] ?? '') {
        case 'user:add':
            add_user($args[1] ?? '', $args[2] ?? '', $args[3] ?? '');
            echo "Added {$args[1]}\n";
            break;
        case 'user:password':
            if (!find_user($args[1] ?? '')) {
                throw new UserError('No such user.');
            }
            set_password($args[1], $args[2] ?? '');
            echo "Password changed for {$args[1]}\n";
            break;
        case 'user:list':
            foreach (users() as $u) {
                echo $u['email'], "\t", $u['name'], "\n";
            }
            break;
        case 'check':
            echo 'data dir:  ', DATA_DIR, is_dir(DATA_DIR) ? '' : ' (missing, created on first save)', "\n";
            echo 'uploads:   ', UPLOAD_DIR, "\n";
            echo 'GD:        ', function_exists('imagecreatefromstring') ? 'yes' : 'NO', ', WebP: ', function_exists('imagewebp') ? 'yes' : 'no (JPEG)', "\n";
            echo 'manifest:  ', count(manifest()['sections']), " sections, ", count(manifest()['images']), " images\n";
            echo 'users:     ', count(users()), "\n";
            break;
        default:
            fwrite(STDERR, "usage: php cms/cli.php user:add|user:password|user:list|check ...\n");
            exit(2);
    }
} catch (UserError $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
