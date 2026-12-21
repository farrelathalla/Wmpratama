<?php
// Admin panel: adding, editing, ordering, hiding and removing products, services, training and
// blog posts. The whole set is saved in content.json "collections" (see collections.php), so
// every change is in History like the page texts.

declare(strict_types=1);

defined('WMP_CMS') || exit;

const MAX_LONG_TEXT = 30000;

/** Changes the collections and saves them as one version. $fn receives and returns the collections. */
function edit_collections(callable $fn, string $by, string $summary): void
{
    $content = load_content();
    $content['collections'] = $fn(collections($content));
    save_content($content, $by, $summary);
}

/** An item by slug, hidden ones included. */
function admin_item(string $kind, string $slug): ?array
{
    foreach (collections()[$kind] ?? [] as $item) {
        if (($item['slug'] ?? null) === $slug) {
            return $item;
        }
    }
    return null;
}

function item_index(array $items, string $slug): int
{
    foreach ($items as $i => $item) {
        if (($item['slug'] ?? null) === $slug) {
            return $i;
        }
    }
    return -1;
}

function make_slug(string $s): string
{
    $s = strtolower(trim($s));
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($t) && $t !== '') {
            $s = strtolower($t);
        }
    }
    $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return substr($s, 0, 80) === $s ? $s : rtrim(substr($s, 0, 80), '-');
}

/** Non-empty lines, trimmed. */
function text_lines(string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', $s) ?: []), function ($l) {
        return $l !== '';
    }));
}

/**
 * The content box of services, training and blog posts:
 *   ## A heading
 *   A paragraph (each line is one paragraph)
 *   - A list item (consecutive "- " lines are one list)
 */
function text_to_blocks(string $s): array
{
    $blocks = [];
    $list = null;
    foreach (preg_split('/\R/u', $s) ?: [] as $line) {
        $t = trim($line);
        if (preg_match('/^[-*•]\s+(.+)$/u', $t, $m)) {
            if ($list === null) {
                $blocks[] = ['type' => 'list', 'items' => []];
                $list = count($blocks) - 1;
            }
            $blocks[$list]['items'][] = trim($m[1]);
            continue;
        }
        $list = null;
        if ($t === '') {
            continue;
        }
        if (preg_match('/^#+\s*(.+)$/u', $t, $m)) {
            $blocks[] = ['type' => 'h', 'text' => trim($m[1])];
        } else {
            $blocks[] = ['type' => 'p', 'text' => $t];
        }
    }
    return $blocks;
}

function blocks_to_text(array $blocks): string
{
    $out = [];
    foreach (clean_blocks($blocks) as $b) {
        if ($b['type'] === 'list') {
            $out[] = implode("\n", array_map(function ($i) {
                return '- ' . $i;
            }, $b['items']));
        } else {
            $out[] = ($b['type'] === 'h' ? '## ' : '') . $b['text'];
        }
    }
    return implode("\n\n", $out);
}

/** Key features, one per line: "Title: text" (or just a title). */
function text_to_features(string $s): array
{
    return array_map(function ($l) {
        $at = strpos($l, ': ');
        return $at === false ? ['title' => $l, 'text' => ''] : ['title' => trim(substr($l, 0, $at)), 'text' => trim(substr($l, $at + 2))];
    }, text_lines($s));
}

function features_to_text(array $features): string
{
    return implode("\n", array_map(function ($f) {
        $t = (string) ($f['title'] ?? '');
        $x = (string) ($f['text'] ?? '');
        return $t !== '' && $x !== '' ? "$t: $x" : ($t !== '' ? $t : $x);
    }, $features));
}

function posted(array $post, string $key, int $max, string $label, bool $required = false): string
{
    $v = trim(str_replace(["\r\n", "\r"], "\n", (string) ($post[$key] ?? '')));
    if ($required && $v === '') {
        throw new UserError("Fill in \"$label\".");
    }
    if (text_len($v) > $max) {
        throw new UserError("\"$label\" is too long (max $max characters).");
    }
    return $v;
}

/**
 * The photos of a form: the ones kept, in the order of their position numbers, then the new
 * uploads. Returns [kept paths, new uploads].
 */
function posted_photos(array $post, string $field, array $current): array
{
    $src = (array) ($post[$field . '_src'] ?? []);
    $pos = (array) ($post[$field . '_pos'] ?? []);
    $del = (array) ($post[$field . '_del'] ?? []);
    $kept = [];
    foreach ($src as $n => $path) {
        $path = (string) $path;
        if (!in_array($path, $current, true) || isset($del[$n])) {
            continue; // only photos the item already has can be kept
        }
        $kept[] = ['path' => $path, 'pos' => (float) ($pos[$n] ?? 0), 'n' => (int) $n];
    }
    usort($kept, function ($a, $b) {
        return [$a['pos'], $a['n']] <=> [$b['pos'], $b['n']];
    });
    $uploads = array_values(array_filter(files_of($field . '_new'), function ($f) {
        return ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }));
    return [array_column($kept, 'path'), $uploads];
}

/** Adds ($orig === '') or changes an item from the admin form. Returns its slug. */
function save_item(string $kind, string $orig, array $post, string $by): string
{
    if (!is_kind($kind)) {
        throw new UserError('Unknown list.');
    }
    $all = collections();
    $items = $all[$kind];
    $at = $orig === '' ? -1 : item_index($items, $orig);
    if ($orig !== '' && $at < 0) {
        throw new UserError('That item no longer exists (someone may have removed it).');
    }
    $item = $at >= 0 ? $items[$at] : [];

    // 1. Texts
    switch ($kind) {
        case 'products':
            $item['model'] = posted($post, 'model', 120, 'Model', true);
            $item['modelNote'] = posted($post, 'modelNote', 60, 'Model note');
            $item['type'] = posted($post, 'type', 200, 'Product type', true);
            $category = (string) ($post['category'] ?? '');
            if (!isset(CATEGORIES[$category])) {
                throw new UserError('Choose a category.');
            }
            $item['category'] = $category;
            $item['description'] = text_lines(posted($post, 'description', MAX_LONG_TEXT, 'Description'));
            $item['features'] = text_to_features(posted($post, 'features', MAX_LONG_TEXT, 'Key features'));
            $item['name'] = trim($item['type'] . ' ' . $item['model']);
            if ($item['modelNote'] === '') {
                unset($item['modelNote']);
            }
            $name = $item['model'];
            break;
        case 'blog':
            $item['title'] = posted($post, 'title', 200, 'Title', true);
            $date = posted($post, 'date', 10, 'Date');
            if ($date === '') {
                $date = gmdate('Y-m-d');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                throw new UserError('Enter the date as day, month and year.');
            }
            $item['date'] = $date;
            $item['excerpt'] = posted($post, 'excerpt', 600, 'Summary', true);
            $item['blocks'] = text_to_blocks(posted($post, 'content', MAX_LONG_TEXT, 'Article'));
            unset($item['dateLabel']);
            $name = $item['title'];
            break;
        default:
            $item['name'] = posted($post, 'name', 120, 'Name', true);
            $item['blocks'] = text_to_blocks(posted($post, 'content', MAX_LONG_TEXT, 'Content'));
            $name = $item['name'];
    }

    // 2. Web address
    $slug = make_slug(posted($post, 'slug', 120, 'Web address'));
    if ($slug === '') {
        $slug = make_slug($name);
    }
    if ($slug === '' || $slug === TEMPLATE_SLUG) {
        throw new UserError('Choose another web address (letters, numbers and dashes).');
    }
    foreach ($items as $n => $other) {
        if ($n !== $at && ($other['slug'] ?? null) === $slug) {
            throw new UserError("Another " . KINDS[$kind]['one'] . " already uses the web address /$kind/$slug. Choose another one.");
        }
    }

    // 3. Photos (uploaded last, once everything else is valid)
    $photoField = $kind === 'blog' ? 'inlineImages' : 'images';
    [$kept, $uploads] = posted_photos($post, $photoField, str_list($item[$photoField] ?? []));
    $cover = files_of('cover_new')[0] ?? null;
    $hasCover = $cover && ($cover['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($kind === 'blog') {
        if (!$hasCover && (string) ($item['image'] ?? '') === '') {
            throw new UserError('Add a cover photo.');
        }
    } elseif (!$kept && !$uploads) {
        throw new UserError('Add at least one photo.');
    }
    if ($kind === 'blog' && $hasCover) {
        $item['image'] = store_upload($cover, $slug . '-cover');
    }
    foreach ($uploads as $file) {
        $kept[] = store_upload($file, $slug);
    }
    $item[$photoField] = $kept;

    // 4. Visibility, old addresses, place in the list
    $item['hidden'] = empty($post['visible']);
    if ($orig !== '' && $orig !== $slug) {
        $item['formerSlugs'] = array_values(array_unique(array_merge(str_list($item['formerSlugs'] ?? []), [$orig])));
    }
    if (isset($item['formerSlugs'])) {
        $item['formerSlugs'] = array_values(array_diff(str_list($item['formerSlugs']), [$slug]));
    }
    $item['slug'] = $slug;
    $item['updated'] = gmdate('c');
    foreach ($items as $n => $other) {
        // A new item takes over an old address that another item still redirected.
        if ($n !== $at && in_array($slug, (array) ($other['formerSlugs'] ?? []), true)) {
            $items[$n]['formerSlugs'] = array_values(array_diff($other['formerSlugs'], [$slug]));
        }
    }
    if ($at >= 0) {
        $items[$at] = $item;
    } elseif ($kind === 'blog') {
        array_unshift($items, $item); // newest post first
    } else {
        $items[] = $item;
    }

    $verb = $at >= 0 ? 'Edited' : 'Added';
    edit_collections(function ($c) use ($kind, $items) {
        $c[$kind] = $items;
        return $c;
    }, $by, "$verb " . KINDS[$kind]['one'] . " \"$name\"");
    return $slug;
}

function delete_item(string $kind, string $slug, string $by): void
{
    $item = admin_item($kind, $slug);
    if (!$item) {
        throw new UserError('That item no longer exists.');
    }
    edit_collections(function ($c) use ($kind, $slug) {
        $c[$kind] = array_values(array_filter($c[$kind], function ($i) use ($slug) {
            return ($i['slug'] ?? null) !== $slug;
        }));
        return $c;
    }, $by, 'Removed ' . KINDS[$kind]['one'] . ' "' . item_name($kind, $item) . '"');
}

/** $to: -1 up, 1 down, 'top', 'bottom'. */
function move_item(string $kind, string $slug, $to, string $by): void
{
    $items = collections()[$kind] ?? [];
    $i = item_index($items, $slug);
    if ($i < 0) {
        throw new UserError('That item no longer exists.');
    }
    $item = $items[$i];
    array_splice($items, $i, 1);
    $j = $to === 'top' ? 0 : ($to === 'bottom' ? count($items) : max(0, min(count($items), $i + (int) $to)));
    array_splice($items, $j, 0, [$item]);
    edit_collections(function ($c) use ($kind, $items) {
        $c[$kind] = $items;
        return $c;
    }, $by, 'Reordered ' . strtolower(KINDS[$kind]['label']) . ' ("' . item_name($kind, $item) . '")');
}

function set_item_hidden(string $kind, string $slug, bool $hidden, string $by): void
{
    $item = admin_item($kind, $slug);
    if (!$item) {
        throw new UserError('That item no longer exists.');
    }
    edit_collections(function ($c) use ($kind, $slug, $hidden) {
        foreach ($c[$kind] as $n => $i) {
            if (($i['slug'] ?? null) === $slug) {
                $c[$kind][$n]['hidden'] = $hidden;
            }
        }
        return $c;
    }, $by, ($hidden ? 'Hid ' : 'Showed ') . KINDS[$kind]['one'] . ' "' . item_name($kind, $item) . '"');
}
