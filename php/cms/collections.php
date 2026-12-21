<?php
// Collections: products, services, training and blog posts.
//
// Unlike the page texts (fixed slots in the built pages, see engine.php), these can be added,
// changed, hidden and removed in the admin panel. The build writes the default content to
// cms/collections.json; once the admin saves a collection, content.json "collections" holds
// the whole set and wins over the build (so it is in History like every other edit).
//
// The website reads them in two ways:
//   - the browser: window.__WMP_DATA__ from cms/data.php (public_data_json()), which the React
//     components inside <Live> render from;
//   - search engines and the first paint: render.php writes the same markup into the page.

declare(strict_types=1);

defined('WMP_CMS') || exit;

const TEMPLATE_SLUG = 'wmp-template';

/** kind => labels and the page the items are listed on. */
const KINDS = [
    'products' => ['label' => 'Products', 'one' => 'product', 'title' => 'Product'],
    'services' => ['label' => 'Services', 'one' => 'service', 'title' => 'Service'],
    'training' => ['label' => 'Training', 'one' => 'training', 'title' => 'Training'],
    'blog' => ['label' => 'Blog', 'one' => 'blog post', 'title' => 'Blog post'],
];

const CATEGORIES = ['portable' => 'Portable Gas Detector', 'fixed' => 'Fixed Gas Detector'];

function is_kind(string $kind): bool
{
    return isset(KINDS[$kind]);
}

/** The collections as built (cms/collections.json). */
function collections_default(): array
{
    static $d = null;
    if ($d === null) {
        $d = read_json(CMS_DIR . '/collections.json', []);
        foreach (array_keys(KINDS) as $k) {
            $d[$k] = is_array($d[$k] ?? null) ? array_values($d[$k]) : [];
        }
        $d['hero'] = is_array($d['hero'] ?? null) ? $d['hero'] : [];
    }
    return $d;
}

/** All items per kind, hidden ones included: the admin's version if there is one, else the build's. */
function collections(?array $content = null): array
{
    $content = $content ?? load_content();
    $saved = $content['collections'] ?? null;
    $out = [];
    foreach (array_keys(KINDS) as $k) {
        $list = is_array($saved) && is_array($saved[$k] ?? null) ? $saved[$k] : collections_default()[$k];
        $out[$k] = array_values(array_filter($list, 'is_array'));
    }
    return $out;
}

function visible_items(array $items): array
{
    return array_values(array_filter($items, function ($i) {
        return empty($i['hidden']) && is_string($i['slug'] ?? null);
    }));
}

/** A visible item by slug, or null. */
function find_item(string $kind, string $slug): ?array
{
    if (!is_kind($kind) || $slug === TEMPLATE_SLUG) {
        return null;
    }
    foreach (visible_items(collections()[$kind]) as $item) {
        if ($item['slug'] === $slug) {
            return $item;
        }
    }
    return null;
}

/** The current slug of a visible item that used to be at $slug (renamed in the admin), or null. */
function renamed_item(string $kind, string $slug): ?string
{
    if (!is_kind($kind)) {
        return null;
    }
    foreach (visible_items(collections()[$kind]) as $item) {
        if (in_array($slug, (array) ($item['formerSlugs'] ?? []), true)) {
            return $item['slug'];
        }
    }
    return null;
}

function str_list($v): array
{
    return array_values(array_filter(array_map('strval', is_array($v) ? $v : []), function ($s) {
        return $s !== '';
    }));
}

function clean_blocks($blocks): array
{
    $out = [];
    foreach (is_array($blocks) ? $blocks : [] as $b) {
        $type = (string) ($b['type'] ?? '');
        if ($type === 'list') {
            $items = str_list($b['items'] ?? []);
            if ($items) {
                $out[] = ['type' => 'list', 'items' => $items];
            }
        } elseif (($type === 'h' || $type === 'p') && (string) ($b['text'] ?? '') !== '') {
            $out[] = ['type' => $type, 'text' => (string) $b['text']];
        }
    }
    return $out;
}

/** The fields the website uses, in the shape of src/lib/shared.ts. */
function public_item(string $kind, array $i): array
{
    switch ($kind) {
        case 'products':
            $p = [
                'slug' => (string) $i['slug'],
                'category' => isset(CATEGORIES[$i['category'] ?? '']) ? $i['category'] : 'portable',
                'model' => (string) ($i['model'] ?? ''),
                'type' => (string) ($i['type'] ?? ''),
                'description' => str_list($i['description'] ?? []),
                'features' => array_values(array_map(function ($f) {
                    return ['title' => (string) ($f['title'] ?? ''), 'text' => (string) ($f['text'] ?? '')];
                }, array_filter(is_array($i['features'] ?? null) ? $i['features'] : [], 'is_array'))),
                'images' => str_list($i['images'] ?? []),
            ];
            if ((string) ($i['modelNote'] ?? '') !== '') {
                $p['modelNote'] = (string) $i['modelNote'];
            }
            return $p;
        case 'blog':
            return [
                'slug' => (string) $i['slug'],
                'title' => (string) ($i['title'] ?? ''),
                'date' => (string) ($i['date'] ?? ''),
                'image' => (string) ($i['image'] ?? ''),
                'excerpt' => (string) ($i['excerpt'] ?? ''),
                'blocks' => clean_blocks($i['blocks'] ?? []),
                'inlineImages' => str_list($i['inlineImages'] ?? []),
            ];
        default:
            return [
                'slug' => (string) $i['slug'],
                'name' => (string) ($i['name'] ?? ''),
                'images' => str_list($i['images'] ?? []),
                'blocks' => clean_blocks($i['blocks'] ?? []),
            ];
    }
}

/** Visible items of every kind in the website's shape, plus the banner photos. */
function public_data(): array
{
    $c = collections();
    $out = [];
    foreach (array_keys(KINDS) as $k) {
        $out[$k] = array_map(function ($i) use ($k) {
            return public_item($k, $i);
        }, visible_items($c[$k]));
    }
    $out['hero'] = collections_default()['hero'];
    return $out;
}

/** window.__WMP_DATA__ as JSON, with photos replaced in the admin swapped in. */
function public_data_json(): string
{
    static $json = null;
    if ($json === null) {
        $json = (string) json_encode(public_data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $paths = cms_rules()['paths'];
        if ($paths) {
            $json = strtr($json, $paths);
        }
    }
    return $json;
}

function data_version(): string
{
    return substr(sha1(public_data_json()), 0, 12);
}

// ---------------------------------------------------------------- texts derived from items

/** Same as firstParagraph() in src/lib/shared.ts: the first paragraph longer than 60 characters. */
function first_paragraph(array $blocks): string
{
    foreach ($blocks as $b) {
        if (($b['type'] ?? '') === 'p' && strlen((string) ($b['text'] ?? '')) > 60 && text_length((string) $b['text']) > 60) {
            return (string) $b['text'];
        }
    }
    return '';
}

function text_length(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : (int) preg_match_all('/./us', $s);
}

/** "2022-06-23" -> "Jun 23rd, 2022", as dateLabel() in src/lib/shared.ts. */
function date_label(string $iso): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m)) {
        return $iso;
    }
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $d = (int) $m[3];
    $suffix = ($d % 100 >= 11 && $d % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$d % 10] ?? 'th');
    return ($months[(int) $m[2] - 1] ?? '') . ' ' . $d . $suffix . ', ' . $m[1];
}

/** The display name of an item in the admin and in page titles. */
function item_name(string $kind, array $i): string
{
    switch ($kind) {
        case 'products':
            return (string) ($i['model'] ?? '');
        case 'blog':
            return (string) ($i['title'] ?? '');
        default:
            return (string) ($i['name'] ?? '');
    }
}

function item_image(string $kind, array $i): string
{
    return $kind === 'blog' ? (string) ($i['image'] ?? '') : (string) (str_list($i['images'] ?? [])[0] ?? '');
}

/** <title>, description and share photo of a detail page, as the build would have made them. */
function item_meta(string $kind, array $i): array
{
    switch ($kind) {
        case 'products':
            $title = trim(($i['model'] ?? '') . ' ' . ($i['type'] ?? ''));
            $desc = (string) (str_list($i['description'] ?? [])[0] ?? '');
            break;
        case 'services':
            $title = (string) ($i['name'] ?? '');
            $desc = first_paragraph(clean_blocks($i['blocks'] ?? []));
            break;
        case 'training':
            $title = ($i['name'] ?? '') . ' Training';
            $desc = first_paragraph(clean_blocks($i['blocks'] ?? []));
            break;
        default:
            $title = (string) ($i['title'] ?? '');
            $desc = (string) ($i['excerpt'] ?? '');
    }
    return ['title' => $title, 'description' => $desc, 'image' => item_image($kind, $i)];
}

// ---------------------------------------------------------------- page texts the regions use

/** The built (original) value of a page text from the manifest; edits are applied afterwards by engine.php. */
function manifest_text(string $id): string
{
    foreach (manifest()['sections'] as $s) {
        foreach ($s['fields'] as $f) {
            if ($f['id'] === $id) {
                return (string) $f['value'];
            }
        }
    }
    return '';
}
