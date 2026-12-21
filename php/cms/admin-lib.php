<?php
// Admin panel logic: accounts, sessions, CSRF, login throttling, photo uploads and edits.
// Lives in cms/ (closed to the web by cms/.htaccess); admin/index.php is the only entry point.

declare(strict_types=1);

defined('WMP_CMS') || exit;

const MAX_TEXT = 5000;
const MAX_SIDE = 2400;          // longest side of a stored photo, in px
const MAX_PIXELS = 50000000;    // refuse decompression bombs
const LOGIN_LIMIT = 8;          // failed logins per IP ...
const LOGIN_WINDOW = 900;       // ... per 15 minutes
const IDLE_LIMIT = 14400;       // sign out after 4 idle hours

final class UserError extends RuntimeException
{
}

function text_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : (int) preg_match_all('/./us', $s);
}

function text_cut(string $s, int $n): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $n, 'UTF-8') : (string) preg_replace('/^(.{0,' . $n . '}).*$/us', '$1', $s);
}

// ---------------------------------------------------------------- accounts

function users(): array
{
    $u = read_json(DATA_DIR . '/users.json', ['users' => []]);
    return is_array($u['users'] ?? null) ? $u['users'] : [];
}

function save_users(array $users): void
{
    write_json(DATA_DIR . '/users.json', ['users' => array_values($users)]);
}

function find_user(string $email): ?array
{
    foreach (users() as $u) {
        if (strcasecmp($u['email'], $email) === 0) {
            return $u;
        }
    }
    return null;
}

function add_user(string $email, string $name, string $password): void
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new UserError('Enter a valid email address.');
    }
    if (find_user($email)) {
        throw new UserError('That email already has an account.');
    }
    check_password($password);
    $users = users();
    $users[] = ['email' => $email, 'name' => trim($name) ?: $email, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'created' => gmdate('c')];
    save_users($users);
}

function set_password(string $email, string $password): void
{
    check_password($password);
    $users = users();
    foreach ($users as &$u) {
        if (strcasecmp($u['email'], $email) === 0) {
            $u['hash'] = password_hash($password, PASSWORD_DEFAULT);
            $u['changed'] = gmdate('c');
        }
    }
    unset($u);
    save_users($users);
}

function delete_user(string $email): void
{
    save_users(array_filter(users(), function ($u) use ($email) {
        return strcasecmp($u['email'], $email) !== 0;
    }));
}

function check_password(string $p): void
{
    if (strlen($p) < 10) {
        throw new UserError('Use a password of at least 10 characters.');
    }
}

// ---------------------------------------------------------------- session

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function start_session(): void
{
    ensure_dir(DATA_DIR . '/sessions', 0700);
    session_save_path(DATA_DIR . '/sessions');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) IDLE_LIMIT);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '50');
    session_name('wmp_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    if (isset($_SESSION['user'])) {
        if (time() - (int) ($_SESSION['seen'] ?? 0) > IDLE_LIMIT || !find_user($_SESSION['user'])) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['seen'] = time();
        }
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function current_user(): ?array
{
    return isset($_SESSION['user']) ? find_user($_SESSION['user']) : null;
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function check_csrf(): void
{
    if (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        throw new UserError('Your session expired. Please try again.');
    }
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function login_attempts(): array
{
    $file = DATA_DIR . '/ratelimit/' . sha1(client_ip()) . '.json';
    $times = array_filter(read_json($file, []), function ($t) {
        return is_int($t) && $t > time() - LOGIN_WINDOW;
    });
    return [$file, array_values($times)];
}

function login(string $email, string $password): void
{
    [$file, $times] = login_attempts();
    if (count($times) >= LOGIN_LIMIT) {
        throw new UserError('Too many failed attempts. Wait 15 minutes and try again.');
    }
    $user = find_user(trim($email));
    // Verify against a dummy hash when the user is unknown, so timing does not reveal accounts.
    $hash = $user['hash'] ?? '$2y$10$.4tO8174MUrehFlL.rORNe.IGZ5F0QXLjIikHb/nt0Twv.K/YpkTe';
    if (!password_verify($password, $hash) || !$user) {
        $times[] = time();
        write_json($file, $times);
        audit(trim($email), 'Failed login from ' . client_ip());
        throw new UserError('Wrong email or password.');
    }
    if (password_needs_rehash($user['hash'], PASSWORD_DEFAULT)) {
        set_password($user['email'], $password);
    }
    @unlink($file);
    session_regenerate_id(true);
    $_SESSION['user'] = $user['email'];
    $_SESSION['seen'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    audit($user['email'], 'Signed in from ' . client_ip());
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

// ---------------------------------------------------------------- manifest helpers

function sections(): array
{
    $out = [];
    foreach (manifest()['sections'] as $s) {
        $out[$s['id']] = $s;
    }
    return $out;
}

function section(string $id): array
{
    $s = sections()[$id] ?? null;
    if (!$s) {
        throw new UserError('That page does not exist.');
    }
    return $s;
}

function all_fields(): array
{
    $out = [];
    foreach (manifest()['sections'] as $s) {
        foreach ($s['fields'] as $f) {
            $out[$f['id']] = $f + ['section' => $s['title']];
        }
    }
    return $out;
}

function known_image(string $path): bool
{
    foreach (manifest()['images'] as $i) {
        if ($i['path'] === $path) {
            return true;
        }
    }
    return false;
}

function extra_keys(): array
{
    $keys = [];
    foreach (manifest()['sections'] as $s) {
        if (!empty($s['extra'])) {
            $keys[$s['extra']] = $s['title'];
        }
    }
    return $keys;
}

/** The text a field shows now: the client's edit if it still applies, else the original. */
function field_value(array $field, array $content): string
{
    $edit = $content['text'][$field['id']] ?? null;
    if (is_array($edit) && ($edit['from'] ?? null) === $field['value'] && trim((string) ($edit['to'] ?? '')) !== '') {
        return (string) $edit['to'];
    }
    return $field['value'];
}

function image_now(string $path, array $content): string
{
    $to = $content['images'][$path]['to'] ?? null;
    return is_string($to) && is_file(DOC_ROOT . $to) ? $to : $path;
}

// ---------------------------------------------------------------- edits

/** Saves the text fields of one section. Returns how many changed. */
function save_texts(string $sectionId, array $posted, string $by): int
{
    $section = section($sectionId);
    $fields = all_fields();
    $content = load_content();
    $changed = 0;
    foreach ($section['fields'] as $f) {
        if (!array_key_exists($f['id'], $posted)) {
            continue;
        }
        $value = trim(str_replace(["\r\n", "\r"], "\n", (string) $posted[$f['id']]));
        if (text_len($value) > MAX_TEXT) {
            throw new UserError('"' . $f['label'] . '" is too long (max ' . MAX_TEXT . ' characters).');
        }
        if ($value === field_value($f, $content)) {
            continue;
        }
        $changed++;
        // A text used in several places is one replacement on the site: keep every copy in step.
        foreach ($fields as $other) {
            if ($other['value'] !== $f['value']) {
                continue;
            }
            if ($value === '' || $value === $f['value']) {
                unset($content['text'][$other['id']]);
            } else {
                $content['text'][$other['id']] = ['from' => $f['value'], 'to' => $value];
            }
        }
    }
    if ($changed) {
        save_content($content, $by, "Edited $changed text" . ($changed > 1 ? 's' : '') . ' in ' . $section['title']);
    }
    return $changed;
}

function replace_image(string $path, array $file, string $by): void
{
    if (!known_image($path)) {
        throw new UserError('Unknown photo.');
    }
    $url = store_upload($file, pathinfo($path, PATHINFO_FILENAME));
    $content = load_content();
    $content['images'][$path] = ['to' => $url, 'at' => gmdate('c')];
    save_content($content, $by, 'Replaced photo ' . $path);
}

function restore_image(string $path, string $by): void
{
    $content = load_content();
    if (isset($content['images'][$path])) {
        unset($content['images'][$path]);
        save_content($content, $by, 'Restored original photo ' . $path);
    }
}

function add_extra(string $key, array $files, string $title, string $by): int
{
    if (!isset(extra_keys()[$key])) {
        throw new UserError('Unknown gallery.');
    }
    $content = load_content();
    $n = 0;
    foreach ($files as $file) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $content['extra'][$key][] = ['src' => store_upload($file, basename($key)), 'title' => text_cut(trim($title), 200), 'at' => gmdate('c')];
        $n++;
    }
    if (!$n) {
        throw new UserError('Choose at least one photo.');
    }
    save_content($content, $by, "Added $n photo" . ($n > 1 ? 's' : '') . ' to ' . extra_keys()[$key]);
    return $n;
}

function remove_extra(string $key, string $src, string $by): void
{
    $content = load_content();
    $list = $content['extra'][$key] ?? [];
    $content['extra'][$key] = array_values(array_filter($list, function ($i) use ($src) {
        return ($i['src'] ?? '') !== $src;
    }));
    if (!$content['extra'][$key]) {
        unset($content['extra'][$key]);
    }
    save_content($content, $by, 'Removed an added photo from ' . (extra_keys()[$key] ?? $key));
}

function move_extra(string $key, string $src, int $dir, string $by): void
{
    $content = load_content();
    $list = array_values($content['extra'][$key] ?? []);
    foreach ($list as $i => $item) {
        $j = $i + $dir;
        if (($item['src'] ?? '') === $src && isset($list[$j])) {
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
            $content['extra'][$key] = $list;
            save_content($content, $by, 'Reordered added photos in ' . (extra_keys()[$key] ?? $key));
            return;
        }
    }
}

function history(): array
{
    $files = glob(DATA_DIR . '/history/*.json') ?: [];
    rsort($files);
    $out = [];
    foreach ($files as $f) {
        $c = read_json($f, []);
        $out[] = ['file' => basename($f), 'updated' => $c['updated'] ?? null, 'by' => $c['updatedBy'] ?? '', 'summary' => $c['summary'] ?? ''];
    }
    return $out;
}

function restore_history(string $name, string $by): void
{
    if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9]{6}-[0-9a-f]{4}\.json$/', $name) || !is_file(DATA_DIR . '/history/' . $name)) {
        throw new UserError('That version does not exist.');
    }
    $old = read_json(DATA_DIR . '/history/' . $name, []);
    $content = ['text' => $old['text'] ?? [], 'images' => $old['images'] ?? [], 'extra' => $old['extra'] ?? [], 'collections' => $old['collections'] ?? null];
    save_content($content, $by, 'Went back to the version of ' . ($old['updated'] ?? $name));
}

// ---------------------------------------------------------------- uploads

function upload_error(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'That photo is larger than the server accepts (' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:
            return 'The upload was interrupted. Please try again.';
        case UPLOAD_ERR_NO_FILE:
            return 'Choose a photo first.';
        default:
            return 'The upload failed (code ' . $code . ').';
    }
}

/** Normalises $_FILES['x'] for single and multiple inputs into a list of files. */
function files_of(string $name): array
{
    $f = $_FILES[$name] ?? null;
    if (!$f) {
        return [];
    }
    if (!is_array($f['name'])) {
        return [$f];
    }
    $out = [];
    foreach ($f['name'] as $i => $_) {
        $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/**
 * Validates an uploaded photo, re-encodes it (which drops anything that is not pixels),
 * scales it to at most MAX_SIDE px and stores it under /uploads/cms. Returns its URL.
 */
function store_upload(array $file, string $hint): string
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        throw new UserError(upload_error($err));
    }
    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp) && PHP_SAPI !== 'cli') {
        throw new UserError('The upload failed. Please try again.');
    }
    if (!function_exists('imagecreatefromstring')) {
        throw new UserError('This server cannot process photos (the PHP GD extension is off).');
    }
    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) {
        $types[] = IMAGETYPE_WEBP;
    }
    if (!$info || !in_array($info[2], $types, true)) {
        throw new UserError('Upload a JPG, PNG or WebP photo.');
    }
    [$w, $h] = $info;
    if ($w < 1 || $h < 1 || $w * $h > MAX_PIXELS) {
        throw new UserError('That photo is too large in pixels. Use one under 50 megapixels.');
    }
    $src = @imagecreatefromstring((string) file_get_contents($tmp));
    if (!$src) {
        throw new UserError('That photo could not be read. Try saving it as JPG first.');
    }
    $src = apply_exif_orientation($src, $tmp, $info[2]);
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, MAX_SIDE / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $webp = function_exists('imagewebp');
    $dst = imagecreatetruecolor($nw, $nh);
    if ($webp) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    ensure_dir(UPLOAD_DIR, 0755);
    protect_uploads();
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($hint)), '-') ?: 'photo';
    $name = substr($slug, 0, 40) . '-' . gmdate('Ymd') . '-' . bin2hex(random_bytes(4)) . ($webp ? '.webp' : '.jpg');
    $ok = $webp ? imagewebp($dst, UPLOAD_DIR . '/' . $name, 82) : imagejpeg($dst, UPLOAD_DIR . '/' . $name, 86);
    imagedestroy($dst);
    if (!$ok) {
        throw new UserError('The photo could not be saved on the server.');
    }
    @chmod(UPLOAD_DIR . '/' . $name, 0644);
    return UPLOAD_URL . '/' . $name;
}

function apply_exif_orientation($img, string $file, int $type)
{
    if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
        return $img;
    }
    $exif = @exif_read_data($file);
    $o = (int) ($exif['Orientation'] ?? 1);
    $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
    if ($angle) {
        $rotated = imagerotate($img, $angle, 0);
        if ($rotated) {
            imagedestroy($img);
            return $rotated;
        }
    }
    return $img;
}

/** Uploads are data, never code: no scripts, no listings. */
function protect_uploads(): void
{
    $file = DOC_ROOT . '/uploads/.htaccess';
    if (is_file($file)) {
        return;
    }
    file_put_contents($file, implode("\n", [
        'Options -Indexes -ExecCGI',
        'RemoveHandler .php .phtml .phar .php3 .php4 .php5 .php7 .php8 .pl .py .cgi .shtml',
        'RemoveType .php .phtml .phar',
        '<FilesMatch "(?i)\.(php[0-9]?|phtml|phar|pl|py|cgi|sh|shtml|html?|svg|js)$">',
        '  <IfModule mod_authz_core.c>',
        '    Require all denied',
        '  </IfModule>',
        '  <IfModule !mod_authz_core.c>',
        '    Deny from all',
        '  </IfModule>',
        '</FilesMatch>',
        '<IfModule mod_headers.c>',
        '  Header set X-Content-Type-Options "nosniff"',
        '</IfModule>',
        '',
    ]));
}
