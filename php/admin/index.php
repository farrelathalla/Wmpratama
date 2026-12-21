<?php
// WM Pratama admin panel: change the website's texts and photos without a rebuild.
// Every request: session -> (POST: CSRF, action, redirect) -> page.

declare(strict_types=1);

require dirname(__DIR__) . '/cms/bootstrap.php';
require dirname(__DIR__) . '/cms/admin-lib.php';
require dirname(__DIR__) . '/cms/engine.php';
require dirname(__DIR__) . '/cms/collections.php';
require dirname(__DIR__) . '/cms/admin-items.php';

// X-Frame-Options and Referrer-Policy come from admin/.htaccess (CSP frame-ancestors covers hosts without mod_headers).
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

start_session();

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function go(string $query = ''): void
{
    header('Location: /admin/' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
}

function back_to(): string
{
    $to = (string) ($_POST['back'] ?? '');
    return preg_match('/^p=[A-Za-z0-9_=&%.-]*$/', $to) ? $to : '';
}

$user = current_user();
$page = (string) ($_GET['p'] ?? 'home');

// ------------------------------------------------------------------ actions (POST)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            throw new UserError('That upload is larger than the server accepts (' . ini_get('post_max_size') . '). Use smaller or fewer photos.');
        }
        check_csrf();
        if ($action === 'login') {
            login((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
            go();
        }
        if (!$user) {
            go('p=login');
        }
        $by = $user['email'];
        switch ($action) {
            case 'logout':
                audit($by, 'Signed out');
                logout();
                go('p=login');
                // no break
            case 'save_texts':
                $n = save_texts((string) $_POST['section'], (array) ($_POST['t'] ?? []), $by);
                flash('ok', $n ? "Saved. $n change" . ($n > 1 ? 's are' : ' is') . ' live on the website.' : 'Nothing changed.');
                break;
            case 'replace_image':
                replace_image((string) $_POST['path'], files_of('photo')[0] ?? ['error' => UPLOAD_ERR_NO_FILE], $by);
                flash('ok', 'Photo replaced. It is live on the website.');
                break;
            case 'restore_image':
                restore_image((string) $_POST['path'], $by);
                flash('ok', 'The original photo is back.');
                break;
            case 'add_extra':
                $n = add_extra((string) $_POST['key'], files_of('photos'), (string) ($_POST['title'] ?? ''), $by);
                flash('ok', "Added $n photo" . ($n > 1 ? 's' : '') . '.');
                break;
            case 'remove_extra':
                remove_extra((string) $_POST['key'], (string) $_POST['src'], $by);
                flash('ok', 'Photo removed.');
                break;
            case 'move_extra':
                move_extra((string) $_POST['key'], (string) $_POST['src'], (int) $_POST['dir'] < 0 ? -1 : 1, $by);
                break;
            case 'save_item':
                $kind = (string) ($_POST['kind'] ?? '');
                $slug = save_item($kind, (string) ($_POST['orig'] ?? ''), $_POST, $by);
                flash('ok', empty($_POST['visible']) ? 'Saved. It is hidden from the website until you tick "Show on the website".' : 'Saved. It is live on the website.');
                go('p=item&kind=' . rawurlencode($kind) . '&slug=' . rawurlencode($slug));
                // no break
            case 'delete_item':
                delete_item((string) $_POST['kind'], (string) $_POST['slug'], $by);
                flash('ok', 'Removed from the website. History still has it, if you need it back.');
                go('p=items&kind=' . rawurlencode((string) $_POST['kind']));
                // no break
            case 'move_item':
                $to = (string) ($_POST['to'] ?? '');
                move_item((string) $_POST['kind'], (string) $_POST['slug'], in_array($to, ['top', 'bottom'], true) ? $to : ((int) $to < 0 ? -1 : 1), $by);
                break;
            case 'hide_item':
            case 'show_item':
                set_item_hidden((string) $_POST['kind'], (string) $_POST['slug'], $action === 'hide_item', $by);
                flash('ok', $action === 'hide_item' ? 'Hidden from the website.' : 'Shown on the website again.');
                break;
            case 'restore_history':
                restore_history((string) $_POST['file'], $by);
                flash('ok', 'The website is back to that version.');
                break;
            case 'password':
                if (!password_verify((string) $_POST['current'], $user['hash'])) {
                    throw new UserError('Your current password is wrong.');
                }
                if ((string) $_POST['new'] !== (string) $_POST['confirm']) {
                    throw new UserError('The two new passwords are different.');
                }
                set_password($by, (string) $_POST['new']);
                audit($by, 'Changed own password');
                flash('ok', 'Password changed.');
                break;
            case 'add_user':
                add_user((string) $_POST['email'], (string) $_POST['name'], (string) $_POST['password']);
                audit($by, 'Added admin ' . $_POST['email']);
                flash('ok', 'Admin added. Share the password with them privately.');
                break;
            case 'delete_user':
                if (strcasecmp((string) $_POST['email'], $by) === 0) {
                    throw new UserError('You cannot delete your own account.');
                }
                delete_user((string) $_POST['email']);
                audit($by, 'Deleted admin ' . $_POST['email']);
                flash('ok', 'Admin removed.');
                break;
            case 'reset_user':
                set_password((string) $_POST['email'], (string) $_POST['password']);
                audit($by, 'Reset password of ' . $_POST['email']);
                flash('ok', 'Password reset. Share it with them privately.');
                break;
            default:
                throw new UserError('Unknown action.');
        }
    } catch (UserError $e) {
        flash('error', $e->getMessage());
        if ($action === 'login') {
            go('p=login');
        }
    } catch (Throwable $e) {
        error_log('wmp-admin: ' . $e);
        flash('error', 'Something went wrong on the server. Nothing was changed. (' . $e->getMessage() . ')');
    }
    go(back_to());
}

// ------------------------------------------------------------------ pages (GET)
if (!$user && $page !== 'login') {
    go('p=login');
}
if ($user && $page === 'login') {
    go();
}

$content = load_content();
if ($page === 'section' && !isset(sections()[(string) ($_GET['id'] ?? '')])) {
    flash('error', 'That page does not exist.');
    go();
}
$kind = (string) ($_GET['kind'] ?? '');
if (in_array($page, ['items', 'item'], true) && !is_kind($kind)) {
    go();
}
$editing = null;
if ($page === 'item' && isset($_GET['slug'])) {
    $editing = admin_item($kind, (string) $_GET['slug']);
    if (!$editing) {
        flash('error', 'That item does not exist (any more).');
        go('p=items&kind=' . rawurlencode($kind));
    }
}
ob_start();
switch ($page) {
    case 'login':
        $title = 'Sign in';
        view_login();
        break;
    case 'section':
        $s = section((string) ($_GET['id'] ?? ''));
        $title = $s['title'];
        view_section($s, $content);
        break;
    case 'items':
        $title = KINDS[$kind]['label'];
        view_items($kind);
        break;
    case 'item':
        $title = $editing ? item_name($kind, $editing) : 'New ' . KINDS[$kind]['one'];
        view_item($kind, $editing);
        break;
    case 'photos':
        $title = 'All photos';
        view_photos($content);
        break;
    case 'history':
        $title = 'History';
        view_history();
        break;
    case 'account':
        $title = 'My account';
        view_account($user);
        break;
    case 'users':
        $title = 'Admins';
        view_users($user);
        break;
    default:
        $title = 'Dashboard';
        view_home($content);
}
$body = ob_get_clean();
layout($title, $body, $user, in_array($page, ['items', 'item'], true) ? "items:$kind" : $page);

// ------------------------------------------------------------------ views

function layout(string $title, string $body, ?array $user, string $page): void
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $nav = [
        'home' => 'Dashboard',
        'items:products' => 'Products',
        'items:services' => 'Services',
        'items:training' => 'Training',
        'items:blog' => 'Blog',
        'photos' => 'All photos',
        'history' => 'History',
        'users' => 'Admins',
        'account' => 'My account',
    ];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · WMP Admin</title>
<link rel="icon" href="/icon.png">
<link rel="stylesheet" href="/admin/admin.css?v=2">
<script src="/admin/admin.js?v=2" defer></script>
</head>
<body class="<?= $user ? 'app' : 'auth' ?>">
<?php if ($user) : ?>
<header class="top">
  <a class="brand" href="/admin/"><img src="/images/brand/logo.webp" alt="" width="62" height="32"><span>Website admin</span></a>
  <nav>
    <?php foreach ($nav as $key => $label) : ?>
      <a href="/admin/<?= $key === 'home' ? '' : '?p=' . str_replace('items:', 'items&amp;kind=', $key) ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="/" target="_blank" rel="noopener">View website ↗</a>
  </nav>
  <form method="post" class="logout">
    <?= csrf_field() ?><input type="hidden" name="action" value="logout">
    <span><?= e($user['name']) ?></span><button type="submit" class="link">Sign out</button>
  </form>
</header>
<?php endif; ?>
<main class="wrap">
  <?php foreach ($flashes as [$type, $msg]) : ?>
    <p class="flash <?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><?= e($msg) ?></p>
  <?php endforeach; ?>
  <?= $body ?>
</main>
</body>
</html>
<?php
}

function view_login(): void
{
    ?>
<div class="login">
  <img src="/images/brand/logo.webp" alt="WMP Winarto Mitra Pratama" width="154" height="80">
  <h1>Website admin</h1>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="login">
    <label>Email<input type="email" name="email" autocomplete="username" required autofocus></label>
    <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
    <button type="submit" class="btn primary">Sign in</button>
  </form>
</div>
<?php
}

function edited_counts(array $s, array $content): array
{
    $t = 0;
    foreach ($s['fields'] as $f) {
        if (field_value($f, $content) !== $f['value']) {
            $t++;
        }
    }
    $i = 0;
    foreach ($s['images'] as $img) {
        if (image_now($img['path'], $content) !== $img['path']) {
            $i++;
        }
    }
    $x = !empty($s['extra']) ? count($content['extra'][$s['extra']] ?? []) : 0;
    return [$t, $i, $x];
}

function view_home(array $content): void
{
    $groups = [];
    foreach (manifest()['sections'] as $s) {
        $groups[$s['group']][] = $s;
    }
    ?>
<div class="intro">
  <h1>Website content</h1>
  <p>Pick a list or a page to change its texts or photos. Changes go live on <a href="/" target="_blank" rel="noopener">wmpratama.co.id</a> as soon as you save them, and every change can be undone from <a href="/admin/?p=history">History</a>.</p>
  <?php if ($content['updated']) : ?>
    <p class="muted">Last change: <?= e(when($content['updated'])) ?> by <?= e($content['updatedBy']) ?>.</p>
  <?php endif; ?>
</div>
<section class="card">
  <h2>Products, services, training and blog</h2>
  <p class="muted">Add, change, hide or remove items. New items get their own page on the website and appear in the lists, menus and search.</p>
  <ul class="kinds">
    <?php $all = collections($content); foreach (KINDS as $k => $info) : $n = count(visible_items($all[$k])); $hidden = count($all[$k]) - $n; ?>
      <li><a href="/admin/?p=items&amp;kind=<?= e($k) ?>"><?= e($info['label']) ?></a> <span class="meta"><?= $n ?> on the website<?= $hidden ? " · $hidden hidden" : '' ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
<div class="groups">
  <?php foreach ($groups as $group => $list) : ?>
    <section class="card">
      <h2><?= e($group) ?></h2>
      <ul class="sections">
        <?php foreach ($list as $s) : [$t, $i, $x] = edited_counts($s, $content); ?>
          <li>
            <a href="/admin/?p=section&amp;id=<?= e(rawurlencode($s['id'])) ?>"><?= e($s['title']) ?></a>
            <span class="meta"><?= count($s['fields']) ?> texts · <?= count($s['images']) ?> photos</span>
            <?php if ($t || $i || $x) : ?><span class="pill">edited</span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endforeach; ?>
</div>
<?php
}

function when(?string $iso): string
{
    if (!$iso) {
        return '';
    }
    $t = new DateTime($iso);
    $t->setTimezone(new DateTimeZone('Asia/Jakarta'));
    return $t->format('j M Y, H:i') . ' WIB';
}

function image_card(array $img, array $content, string $back, string $label): void
{
    $now = image_now($img['path'], $content);
    $replaced = $now !== $img['path'];
    ?>
<figure class="photo">
  <a href="<?= e($now) ?>" target="_blank" rel="noopener" class="thumb"><img src="<?= e($now) ?>" alt="" loading="lazy"></a>
  <figcaption>
    <strong><?= e($label) ?></strong>
    <?php if ($replaced) : ?><span class="pill">replaced</span><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="upload">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="replace_image">
      <input type="hidden" name="path" value="<?= e($img['path']) ?>">
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <label class="btn small">Replace…<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-autosubmit required></label>
    </form>
    <?php if ($replaced) : ?>
      <form method="post" data-confirm="Put the original photo back?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="restore_image">
        <input type="hidden" name="path" value="<?= e($img['path']) ?>">
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit" class="link">Restore original</button>
      </form>
    <?php endif; ?>
  </figcaption>
</figure>
<?php
}

function view_section(array $s, array $content): void
{
    $back = 'p=section&id=' . rawurlencode($s['id']);
    ?>
<p class="crumbs"><a href="/admin/">Dashboard</a> › <?= e($s['group']) ?></p>
<div class="intro row">
  <h1><?= e($s['title']) ?></h1>
  <a class="btn" href="<?= e($s['url']) ?>" target="_blank" rel="noopener">View this page ↗</a>
</div>

<?php if ($s['images']) : ?>
<section class="card">
  <h2>Photos</h2>
  <p class="muted">Replace a photo with a JPG, PNG or WebP. It is resized and optimised automatically. Some photos are used on more than one page; they change everywhere.</p>
  <div class="photos">
    <?php foreach ($s['images'] as $img) {
        image_card($img, $content, $back, $img['label']);
    } ?>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($s['extra'])) : $key = $s['extra']; $list = $content['extra'][$key] ?? []; ?>
<section class="card">
  <h2>Added photos</h2>
  <p class="muted"><?= $key === 'gallery' ? 'New photos appear after the existing gallery items.' : 'New photos appear after the photos above, in the photo viewer of this page.' ?></p>
  <?php if ($list) : ?>
    <div class="photos">
      <?php foreach ($list as $n => $item) : ?>
        <figure class="photo">
          <a href="<?= e($item['src']) ?>" target="_blank" rel="noopener" class="thumb"><img src="<?= e($item['src']) ?>" alt="" loading="lazy"></a>
          <figcaption>
            <strong><?= e($item['title'] !== '' ? $item['title'] : 'Added photo ' . ($n + 1)) ?></strong>
            <div class="inline">
              <?php foreach ([-1 => '← Earlier', 1 => 'Later →'] as $dir => $lbl) : if (($dir < 0 && $n === 0) || ($dir > 0 && $n === count($list) - 1)) { continue; } ?>
                <form method="post">
                  <?= csrf_field() ?><input type="hidden" name="action" value="move_extra"><input type="hidden" name="back" value="<?= e($back) ?>">
                  <input type="hidden" name="key" value="<?= e($key) ?>"><input type="hidden" name="src" value="<?= e($item['src']) ?>"><input type="hidden" name="dir" value="<?= $dir ?>">
                  <button type="submit" class="link"><?= e($lbl) ?></button>
                </form>
              <?php endforeach; ?>
              <form method="post" data-confirm="Remove this photo from the website?">
                <?= csrf_field() ?><input type="hidden" name="action" value="remove_extra"><input type="hidden" name="back" value="<?= e($back) ?>">
                <input type="hidden" name="key" value="<?= e($key) ?>"><input type="hidden" name="src" value="<?= e($item['src']) ?>">
                <button type="submit" class="link danger">Remove</button>
              </form>
            </div>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="add-photos">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_extra">
    <input type="hidden" name="key" value="<?= e($key) ?>">
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <label>Photos<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required></label>
    <?php if ($key === 'gallery') : ?><label>Title (shown under the photo)<input type="text" name="title" maxlength="200" placeholder="e.g. H2S Training at Client Site, 2026"></label><?php endif; ?>
    <button type="submit" class="btn primary">Add photos</button>
  </form>
</section>
<?php endif; ?>
<?php if ($s['fields']) : ?>
<section class="card">
  <h2>Texts</h2>
  <p class="muted">Edit a text and press <b>Save texts</b>. Clear a field to bring back the original wording.</p>
  <form method="post" class="texts" data-dirty-guard>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_texts">
    <input type="hidden" name="section" value="<?= e($s['id']) ?>">
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?php foreach ($s['fields'] as $f) : $now = field_value($f, $content); $edited = $now !== $f['value']; ?>
      <div class="field<?= $edited ? ' is-edited' : '' ?>">
        <label for="f-<?= e(md5($f['id'])) ?>"><?= e($f['label']) ?>
          <?php if ($edited) : ?><span class="pill">edited</span><?php endif; ?>
        </label>
        <?php if (!empty($f['multiline']) || text_len($now) > 90) : ?>
          <textarea id="f-<?= e(md5($f['id'])) ?>" name="t[<?= e($f['id']) ?>]" rows="<?= max(3, min(12, (int) ceil(text_len($now) / 90))) ?>"><?= e($now) ?></textarea>
        <?php else : ?>
          <input id="f-<?= e(md5($f['id'])) ?>" type="text" name="t[<?= e($f['id']) ?>]" value="<?= e($now) ?>">
        <?php endif; ?>
        <?php if (!empty($f['shared'])) : ?><p class="hint">This exact text appears in <?= (int) $f['shared'] ?> places; changing it here changes all of them.</p><?php endif; ?>
        <?php if (!empty($f['also'])) : ?><p class="hint">The matching link (call, WhatsApp or email) updates too.</p><?php endif; ?>
        <?php if ($edited) : ?><details class="hint"><summary>Original text</summary><p><?= nl2br(e($f['value'])) ?></p></details><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <div class="actions sticky"><button type="submit" class="btn primary">Save texts</button></div>
  </form>
</section>
<?php endif; ?>

<?php
}

function view_photos(array $content): void
{
    $names = ['hero' => 'Large banners', 'products' => 'Products', 'services' => 'Services', 'training' => 'Training', 'gallery' => 'Gallery', 'blog' => 'Blog', 'brand' => 'Logo and brand'];
    $groups = array_fill_keys(array_keys($names), []);
    foreach (manifest()['images'] as $img) {
        $groups[explode('/', $img['path'])[2] ?? 'other'][] = $img;
    }
    $groups = array_filter($groups);
    ?>
<div class="intro">
  <h1>All photos</h1>
  <p>Every photo on the website. Replacing one here changes it on every page that uses it.</p>
</div>
<?php foreach ($groups as $g => $list) : ?>
  <section class="card">
    <h2><?= e($names[$g] ?? ucfirst($g)) ?></h2>
    <div class="photos">
      <?php foreach ($list as $img) {
          image_card($img, $content, 'p=photos', $img['usedIn'] ? implode(' · ', $img['usedIn']) : basename($img['path']));
      } ?>
    </div>
  </section>
<?php endforeach; ?>
<?php
}

function view_history(): void
{
    $list = history();
    $c = load_content();
    ?>
<div class="intro">
  <h1>History</h1>
  <p>Each save keeps the version before it. Going back to a version restores all texts and photos as they were then (the current version is kept here too).</p>
</div>
<section class="card">
  <?php if ($c['updated']) : ?>
    <p><b>Now:</b> <?= e(when($c['updated'])) ?> · <?= e($c['updatedBy']) ?> · <?= e(read_json(content_file(), [])['summary'] ?? '') ?></p>
  <?php endif; ?>
  <?php if (!$list) : ?>
    <p class="muted">No earlier versions yet.</p>
  <?php else : ?>
    <table class="table">
      <thead><tr><th>Version from</th><th>Saved by</th><th>What that save did</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($list as $h) : ?>
        <tr>
          <td><?= e($h['updated'] ? when($h['updated']) : 'Original website') ?></td>
          <td><?= e($h['by']) ?></td>
          <td><?= e($h['summary']) ?></td>
          <td>
            <form method="post" data-confirm="Make the website look like this version again?">
              <?= csrf_field() ?><input type="hidden" name="action" value="restore_history"><input type="hidden" name="back" value="p=history">
              <input type="hidden" name="file" value="<?= e($h['file']) ?>">
              <button type="submit" class="link">Go back to this</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
<?php
}

function view_account(array $user): void
{
    ?>
<div class="intro"><h1>My account</h1><p><?= e($user['name']) ?> · <?= e($user['email']) ?></p></div>
<section class="card narrow">
  <h2>Change password</h2>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="back" value="p=account">
    <label>Current password<input type="password" name="current" autocomplete="current-password" required></label>
    <label>New password (at least 10 characters)<input type="password" name="new" autocomplete="new-password" minlength="10" required></label>
    <label>New password again<input type="password" name="confirm" autocomplete="new-password" minlength="10" required></label>
    <button type="submit" class="btn primary">Change password</button>
  </form>
</section>
<?php
}

function view_users(array $me): void
{
    ?>
<div class="intro"><h1>Admins</h1><p>People who can sign in to this panel.</p></div>
<section class="card">
  <table class="table">
    <thead><tr><th>Name</th><th>Email</th><th>Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach (users() as $u) : ?>
      <tr>
        <td><?= e($u['name']) ?></td>
        <td><?= e($u['email']) ?></td>
        <td><?= e(when($u['created'] ?? null)) ?></td>
        <td class="inline">
          <?php if (strcasecmp($u['email'], $me['email']) !== 0) : ?>
            <form method="post" class="inline" data-prompt="New password for <?= e($u['email']) ?> (at least 10 characters):" data-prompt-field="password">
              <?= csrf_field() ?><input type="hidden" name="action" value="reset_user"><input type="hidden" name="back" value="p=users">
              <input type="hidden" name="email" value="<?= e($u['email']) ?>"><input type="hidden" name="password" value="">
              <button type="submit" class="link">Reset password</button>
            </form>
            <form method="post" data-confirm="Remove <?= e($u['email']) ?>? They will no longer be able to sign in.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_user"><input type="hidden" name="back" value="p=users">
              <input type="hidden" name="email" value="<?= e($u['email']) ?>">
              <button type="submit" class="link danger">Remove</button>
            </form>
          <?php else : ?><span class="muted">you</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<section class="card narrow">
  <h2>Add an admin</h2>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_user"><input type="hidden" name="back" value="p=users">
    <label>Name<input type="text" name="name" required></label>
    <label>Email<input type="email" name="email" required></label>
    <label>Password (at least 10 characters)<input type="text" name="password" minlength="10" required autocomplete="off"></label>
    <button type="submit" class="btn primary">Add admin</button>
  </form>
</section>
<?php
}

function item_meta_line(string $kind, array $i): string
{
    switch ($kind) {
        case 'products':
            return (CATEGORIES[$i['category'] ?? ''] ?? '') . ' · ' . ($i['type'] ?? '');
        case 'blog':
            return date_label((string) ($i['date'] ?? ''));
        default:
            return first_paragraph(clean_blocks($i['blocks'] ?? []));
    }
}

function item_action(string $kind, string $slug, string $action, string $label, array $extra = [], string $class = 'link', string $confirm = ''): void
{
    ?><form method="post"<?= $confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '' ?>>
  <?= csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="back" value="p=items&amp;kind=<?= e($kind) ?>">
  <input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="hidden" name="slug" value="<?= e($slug) ?>">
  <?php foreach ($extra as $k => $v) : ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
  <button type="submit" class="<?= e($class) ?>"><?= e($label) ?></button>
</form><?php
}

function view_items(string $kind): void
{
    $info = KINDS[$kind];
    $items = collections()[$kind];
    $last = count($items) - 1;
    ?>
<div class="intro row">
  <div>
    <h1><?= e($info['label']) ?></h1>
    <p>The order here is the order on the website<?= $kind === 'products' ? ' (product list, home page slider and menus)' : ($kind === 'blog' ? '' : ' (list page, home page and menu)') ?>. Hidden items stay here but are not on the website.</p>
  </div>
  <a class="btn primary" href="/admin/?p=item&amp;kind=<?= e($kind) ?>">+ Add <?= e($info['one']) ?></a>
</div>
<section class="card">
  <?php if (!$items) : ?>
    <p class="muted">Nothing here yet.</p>
  <?php else : ?>
  <table class="table items">
    <thead><tr><th></th><th><?= e($info['title']) ?></th><th>On the website</th><th>Order</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $n => $i) : $slug = (string) $i['slug']; $img = item_image($kind, $i); $hidden = !empty($i['hidden']); ?>
      <tr<?= $hidden ? ' class="is-hidden"' : '' ?>>
        <td class="thumb-cell"><?php if ($img !== '') : ?><img src="<?= e($img) ?>" alt="" loading="lazy"><?php endif; ?></td>
        <td>
          <a class="item-name" href="/admin/?p=item&amp;kind=<?= e($kind) ?>&amp;slug=<?= e(rawurlencode($slug)) ?>"><?= e(item_name($kind, $i)) ?></a>
          <span class="meta clamp"><?= e(item_meta_line($kind, $i)) ?></span>
        </td>
        <td>
          <?php if ($hidden) : ?><span class="pill">hidden</span><?php else : ?><a href="/<?= e($kind) ?>/<?= e(rawurlencode($slug)) ?>" target="_blank" rel="noopener">/<?= e($kind) ?>/<?= e($slug) ?> ↗</a><?php endif; ?>
        </td>
        <td><div class="inline order">
          <?php if ($n > 0) { item_action($kind, $slug, 'move_item', '↑', ['to' => '-1'], 'link', ''); } ?>
          <?php if ($n < $last) { item_action($kind, $slug, 'move_item', '↓', ['to' => '1'], 'link', ''); } ?>
          <?php if ($n > 1) { item_action($kind, $slug, 'move_item', 'Top', ['to' => 'top'], 'link', ''); } ?>
        </div></td>
        <td><div class="inline">
          <a class="link" href="/admin/?p=item&amp;kind=<?= e($kind) ?>&amp;slug=<?= e(rawurlencode($slug)) ?>">Edit</a>
          <?php item_action($kind, $slug, $hidden ? 'show_item' : 'hide_item', $hidden ? 'Show' : 'Hide'); ?>
          <?php item_action($kind, $slug, 'delete_item', 'Remove', [], 'link danger', 'Remove "' . item_name($kind, $i) . '" from the website? (History keeps a copy.)'); ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php
}

/** Kept photos with position and remove controls, then the upload box. */
function photo_editor(string $field, array $photos, string $label, string $hint): void
{
    ?>
<section class="card">
  <h2><?= e($label) ?></h2>
  <p class="muted"><?= e($hint) ?></p>
  <?php if ($photos) : ?>
    <div class="photos">
      <?php foreach ($photos as $n => $src) : ?>
        <figure class="photo">
          <a href="<?= e($src) ?>" target="_blank" rel="noopener" class="thumb"><img src="<?= e($src) ?>" alt="" loading="lazy"></a>
          <figcaption>
            <input type="hidden" name="<?= e($field) ?>_src[<?= $n ?>]" value="<?= e($src) ?>">
            <label class="inline-label">Position <input type="number" name="<?= e($field) ?>_pos[<?= $n ?>]" value="<?= $n + 1 ?>" min="1" step="1" class="pos"></label>
            <label class="check"><input type="checkbox" name="<?= e($field) ?>_del[<?= $n ?>]" value="1"> Remove this photo</label>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <label class="upload-new">Add photos (JPG, PNG or WebP; you can pick several)<input type="file" name="<?= e($field) ?>_new[]" accept="image/jpeg,image/png,image/webp" multiple></label>
</section>
<?php
}

function view_item(string $kind, ?array $item): void
{
    $info = KINDS[$kind];
    $new = $item === null;
    $item = $item ?? ['hidden' => false];
    $slug = (string) ($item['slug'] ?? '');
    $back = 'p=items&amp;kind=' . e($kind);
    ?>
<p class="crumbs"><a href="/admin/">Dashboard</a> › <a href="/admin/?<?= $back ?>"><?= e($info['label']) ?></a></p>
<div class="intro row">
  <h1><?= $new ? 'New ' . e($info['one']) : e(item_name($kind, $item)) ?></h1>
  <?php if (!$new && empty($item['hidden'])) : ?><a class="btn" href="/<?= e($kind) ?>/<?= e(rawurlencode($slug)) ?>" target="_blank" rel="noopener">View on the website ↗</a><?php endif; ?>
</div>

<form method="post" enctype="multipart/form-data" class="item-form" data-dirty-guard>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_item">
  <input type="hidden" name="kind" value="<?= e($kind) ?>">
  <input type="hidden" name="orig" value="<?= e($slug) ?>">
  <input type="hidden" name="back" value="<?= $new ? 'p=item&amp;kind=' . e($kind) : 'p=item&amp;kind=' . e($kind) . '&amp;slug=' . e(rawurlencode($slug)) ?>">

  <section class="card">
    <h2>Texts</h2>
    <div class="stack">
    <?php if ($kind === 'products') : ?>
      <div class="two">
        <label>Model (shown as the product name)<input type="text" name="model" value="<?= e($item['model'] ?? '') ?>" maxlength="120" required placeholder="e.g. SP-SGT-L"></label>
        <label>Category<select name="category" required>
          <?php foreach (CATEGORIES as $id => $label) : ?><option value="<?= e($id) ?>"<?= ($item['category'] ?? '') === $id ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></label>
      </div>
      <label>Product type<input type="text" name="type" value="<?= e($item['type'] ?? '') ?>" maxlength="200" required placeholder="e.g. Maintainable Single Gas Detector with Backlight"></label>
      <label>Model note <span class="opt">(optional, shown in brackets after the model)</span><input type="text" name="modelNote" value="<?= e($item['modelNote'] ?? '') ?>" maxlength="60" placeholder="e.g. Pump"></label>
      <label>Description <span class="opt">(each line is a paragraph; the first one is also the short text in the product list)</span>
        <textarea name="description" rows="8"><?= e(implode("\n\n", str_list($item['description'] ?? []))) ?></textarea></label>
      <label>Key features <span class="opt">(one per line: "Title: explanation", or just a title)</span>
        <textarea name="features" rows="8" placeholder="Enhanced Alarm System: Visual, audible (95 dB) and vibration alarms.&#10;Replaceable Sensor and Battery"><?= e(features_to_text(is_array($item['features'] ?? null) ? $item['features'] : [])) ?></textarea></label>
    <?php elseif ($kind === 'blog') : ?>
      <label>Title<input type="text" name="title" value="<?= e($item['title'] ?? '') ?>" maxlength="200" required></label>
      <label>Date<input type="date" name="date" value="<?= e($item['date'] ?? gmdate('Y-m-d')) ?>" required></label>
      <label>Summary <span class="opt">(shown in the blog list and on Google)</span><textarea name="excerpt" rows="3" maxlength="600" required><?= e($item['excerpt'] ?? '') ?></textarea></label>
      <label>Article<textarea name="content" rows="16"><?= e(blocks_to_text($item['blocks'] ?? [])) ?></textarea></label>
      <?php content_help(); ?>
    <?php else : ?>
      <label>Name<input type="text" name="name" value="<?= e($item['name'] ?? '') ?>" maxlength="120" required placeholder="<?= $kind === 'services' ? 'e.g. Spool Pipe Fabrication' : 'e.g. Confined Space' ?>"></label>
      <label>Content <span class="opt">(the first paragraph longer than a line is also the short text in lists)</span><textarea name="content" rows="16"><?= e(blocks_to_text($item['blocks'] ?? [])) ?></textarea></label>
      <?php content_help(); ?>
    <?php endif; ?>
    </div>
  </section>

  <?php if ($kind === 'blog') : ?>
    <section class="card">
      <h2>Cover photo</h2>
      <?php if (!empty($item['image'])) : ?><p><a href="<?= e($item['image']) ?>" target="_blank" rel="noopener"><img class="cover-now" src="<?= e($item['image']) ?>" alt=""></a></p><?php endif; ?>
      <label class="upload-new"><?= empty($item['image']) ? 'Choose the cover photo' : 'Replace the cover photo' ?><input type="file" name="cover_new" accept="image/jpeg,image/png,image/webp"<?= empty($item['image']) ? ' required' : '' ?>></label>
    </section>
    <?php photo_editor('inlineImages', str_list($item['inlineImages'] ?? []), 'Photos in the article', 'Shown below the text. Optional.'); ?>
  <?php else : ?>
    <?php photo_editor('images', str_list($item['images'] ?? []), 'Photos', 'The first photo is the one in lists and on the home page. Change the position numbers to reorder. At least one photo is needed.'); ?>
  <?php endif; ?>

  <section class="card">
    <h2>Publishing</h2>
    <div class="stack">
      <label>Web address <span class="opt">(letters, numbers and dashes; leave empty to make it from the name)</span>
        <span class="slug"><span>wmpratama.co.id/<?= e($kind) ?>/</span><input type="text" name="slug" value="<?= e($slug) ?>" maxlength="80"></span></label>
      <?php if (!$new) : ?><p class="hint">If you change it, the old address keeps working and leads to the new one.</p><?php endif; ?>
      <label class="check"><input type="checkbox" name="visible" value="1"<?= empty($item['hidden']) ? ' checked' : '' ?>> Show on the website</label>
    </div>
  </section>
  <div class="actions sticky"><button type="submit" class="btn primary"><?= $new ? 'Add ' . e($info['one']) : 'Save changes' ?></button> <a class="btn" href="/admin/?<?= $back ?>">Cancel</a></div>
</form>

<?php if (!$new) : ?>
<section class="card danger-zone">
  <h2>Remove</h2>
  <p class="muted">Takes it off the website. History keeps a copy, so it can be brought back.</p>
  <?php item_action($kind, $slug, 'delete_item', 'Remove this ' . $info['one'], [], 'btn danger', 'Remove "' . item_name($kind, $item) . '" from the website?'); ?>
</section>
<?php endif; ?>
<?php
}

function content_help(): void
{
    ?>
<details class="hint">
  <summary>How to write headings and lists</summary>
  <p>Each line is a paragraph. Start a line with <code>## </code> for a heading and with <code>- </code> for a list item:</p>
  <pre>## What is Chemical Cleaning?
Chemical cleaning uses targeted chemical solutions to dissolve scale and fouling.

## Course content
- Recognition of confined spaces
- Emergency procedures</pre>
</details>
<?php
}
