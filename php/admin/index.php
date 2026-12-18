<?php
// WM Pratama admin panel: change the website's texts and photos without a rebuild.
// Every request: session -> (POST: CSRF, action, redirect) -> page.

declare(strict_types=1);

require dirname(__DIR__) . '/cms/bootstrap.php';
require dirname(__DIR__) . '/cms/admin-lib.php';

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
layout($title, $body, $user, $page);

// ------------------------------------------------------------------ views

function layout(string $title, string $body, ?array $user, string $page): void
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $nav = [
        'home' => 'Dashboard',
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
<link rel="stylesheet" href="/admin/admin.css?v=1">
<script src="/admin/admin.js?v=1" defer></script>
</head>
<body class="<?= $user ? 'app' : 'auth' ?>">
<?php if ($user) : ?>
<header class="top">
  <a class="brand" href="/admin/"><img src="/images/brand/logo.webp" alt="" width="62" height="32"><span>Website admin</span></a>
  <nav>
    <?php foreach ($nav as $key => $label) : ?>
      <a href="/admin/<?= $key === 'home' ? '' : '?p=' . $key ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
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
  <p>Pick a page to change its texts or photos. Changes go live on <a href="/" target="_blank" rel="noopener">wmpratama.co.id</a> as soon as you save them, and every change can be undone from <a href="/admin/?p=history">History</a>.</p>
  <?php if ($content['updated']) : ?>
    <p class="muted">Last change: <?= e(when($content['updated'])) ?> by <?= e($content['updatedBy']) ?>.</p>
  <?php endif; ?>
</div>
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
