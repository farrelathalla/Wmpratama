<?php
// Applies the admin's edits to a built page (.html) or React Server Components payload (.txt).
//
// Next.js writes every page twice: as HTML, and as an RSC "flight" payload (inline in the HTML
// for hydration, and as .txt files for client-side navigation). Both must say the same thing or
// React re-renders the page with the payload's version. So an edit is applied to:
//   - HTML text nodes and attribute values that equal the original text exactly,
//   - payload strings that equal the original text exactly (JSON rows and long "T" text rows,
//     whose byte length prefix is recomputed),
//   - every occurrence of a replaced photo path.
// Text is matched as a whole value, never as a substring, so "Fabrication" does not touch
// "Spool Pipe Fabrication".
//
// Every page also gets the live collections (cms/data.php) and, where the page has a
// collection region, its markup (render.php); detail pages are one template per kind whose
// placeholders are filled with the item's slug, title, description and photo.

declare(strict_types=1);

defined('WMP_CMS') || exit;

/** Builds the replacement rules from manifest.json + content.json, once per request. */
function cms_rules(): array
{
    static $rules = null;
    if ($rules !== null) {
        return $rules;
    }
    $fields = [];
    foreach (manifest()['sections'] as $s) {
        foreach ($s['fields'] as $f) {
            $fields[$f['id']] = $f;
        }
    }
    $images = [];
    foreach (manifest()['images'] as $i) {
        $images[$i['path']] = true;
    }
    $c = load_content();
    $text = [];
    foreach ($c['text'] as $id => $edit) {
        $f = $fields[$id] ?? null;
        $to = is_array($edit) ? trim((string) ($edit['to'] ?? '')) : '';
        // Skip edits made against text that a later deploy changed: the new text wins.
        if (!$f || ($edit['from'] ?? null) !== $f['value'] || $to === '' || $to === $f['value']) {
            continue;
        }
        $text[$f['value']] = $to;
        foreach ($f['also'] ?? [] as $a) {
            $text[$a['from']] = cms_template($a['to'], $to);
        }
    }
    $paths = [];
    foreach ($c['images'] as $from => $img) {
        $to = is_array($img) ? (string) ($img['to'] ?? '') : '';
        if (isset($images[$from]) && strpos($to, UPLOAD_URL . '/') === 0 && is_file(DOC_ROOT . $to)) {
            $paths[$from] = $to;
        }
    }
    $extra = [];
    foreach ($c['extra'] as $key => $list) {
        $items = [];
        foreach (is_array($list) ? $list : [] as $item) {
            $src = (string) ($item['src'] ?? '');
            if (strpos($src, UPLOAD_URL . '/') === 0 && is_file(DOC_ROOT . $src)) {
                $items[] = ['src' => $src, 'title' => (string) ($item['title'] ?? '')];
            }
        }
        if ($items) {
            $extra[$key] = $items;
        }
    }
    return $rules = ['text' => $text, 'paths' => $paths, 'extra' => $extra];
}

/** {value} = as typed, {tel} = digits and a leading +, {digits} = digits only. */
function cms_template(string $tpl, string $value): string
{
    $digits = preg_replace('/\D+/', '', $value);
    $tel = (strpos(ltrim($value), '+') === 0 ? '+' : '') . $digits;
    return strtr($tpl, ['{value}' => $value, '{tel}' => $tel, '{digits}' => $digits]);
}

function cms_has_rules(): bool
{
    $r = cms_rules();
    return $r['text'] || $r['paths'] || $r['extra'];
}

/** React's escaping for text and attribute values (escapeTextForBrowser). */
function react_escape(string $s): string
{
    return strtr($s, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#x27;']);
}

/** A string as it appears inside a flight JSON row, without the surrounding quotes. */
function flight_string(string $s): string
{
    if ($s !== '' && $s[0] === '$') {
        $s = '$' . $s; // flight escapes a leading "$" as "$$"
    }
    $json = json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
    return substr((string) $json, 1, -1);
}

function html_map(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (cms_rules()['text'] as $from => $to) {
            $f = react_escape($from);
            $t = react_escape($to);
            $map['>' . $f . '<'] = '>' . $t . '<';     // a whole text node (also between <!-- --> markers)
            $map['="' . $f . '"'] = '="' . $t . '"';   // a whole attribute value
        }
        $map += cms_rules()['paths'];
    }
    return $map;
}

function flight_map(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (cms_rules()['text'] as $from => $to) {
            $map['"' . flight_string($from) . '"'] = '"' . flight_string($to) . '"';
        }
        $map += cms_rules()['paths'];
    }
    return $map;
}

/**
 * Rewrites a flight payload row by row. Rows are "<hex id>:<json>\n", except text rows
 * "<hex id>:T<hex byte length>,<text>" which have no terminator and must keep a correct length.
 * $tokens (template pages): placeholder => value, replaced inside strings wherever they occur.
 */
function cms_flight(string $s, array $tokens = []): string
{
    $map = flight_map();
    $paths = cms_rules()['paths'];
    $text = cms_rules()['text'];
    if (!$map && !$tokens) {
        return $s;
    }
    $jsonTokens = [];
    foreach ($tokens as $from => $to) {
        $jsonTokens[$from] = substr((string) json_encode((string) $to, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS), 1, -1);
    }
    $out = '';
    $pos = 0;
    $len = strlen($s);
    while ($pos < $len) {
        if (preg_match('/\G([0-9a-fA-F]*):T([0-9a-fA-F]+),/', $s, $m, 0, $pos)) {
            $start = $pos + strlen($m[0]);
            $body = substr($s, $start, (int) hexdec($m[2]));
            $new = $text[$body] ?? $body;
            $new = $paths ? strtr($new, $paths) : $new;
            $new = $tokens ? strtr($new, $tokens) : $new;
            $out .= $m[1] . ':T' . dechex(strlen($new)) . ',' . $new;
            $pos = $start + strlen($body);
            continue;
        }
        $nl = strpos($s, "\n", $pos);
        $end = $nl === false ? $len : $nl + 1;
        $row = substr($s, $pos, $end - $pos);
        $row = $map ? strtr($row, $map) : $row;
        $out .= $jsonTokens ? strtr($row, $jsonTokens) : $row;
        $pos = $end;
    }
    return $out;
}

function cms_js_string(string $s): string
{
    $json = json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    // Same escaping Next.js uses for inline payloads (htmlEscapeJsonString).
    return strtr((string) $json, ['<' => '<', '>' => '>', '&' => '&', "\u{2028}" => ' ', "\u{2029}" => ' ']);
}

/**
 * Placeholders of a template page (src/lib/shared.ts TEMPLATE_SLUG / TEMPLATE_META) and the
 * item's values for them. $ctx = ['kind' => ..., 'item' => ...] from serve.php.
 */
function page_tokens(?array $ctx): array
{
    if (!$ctx) {
        return [];
    }
    $meta = item_meta($ctx['kind'], $ctx['item']);
    $image = $meta['image'] !== '' ? $meta['image'] : (string) (collections_default()['hero'][0] ?? '');
    return [
        TEMPLATE_SLUG => (string) $ctx['item']['slug'],
        '__WMP_TITLE__' => $meta['title'],
        '__WMP_DESC__' => $meta['description'],
        '__WMP_IMAGE__' => ltrim($image, '/'),
    ];
}

function cms_html(string $html, ?array $ctx = null): string
{
    $rules = cms_rules();
    $tokens = page_tokens($ctx);
    // 1. The inline flight payload: decode every chunk, rewrite it as one, put it back
    //    where the first chunk was.
    $open = '<script>self.__next_f.push([1,';
    $chunks = [];
    $parts = [];
    $pos = 0;
    while (($i = strpos($html, $open, $pos)) !== false) {
        $j = strpos($html, '])</script>', $i);
        if ($j === false) {
            break;
        }
        $literal = substr($html, $i + strlen($open), $j - $i - strlen($open));
        $decoded = json_decode($literal);
        if (!is_string($decoded)) {
            break;
        }
        $parts[] = substr($html, $pos, $i - $pos);
        $chunks[] = $decoded;
        $pos = $j + strlen('])</script>');
    }
    $parts[] = substr($html, $pos);
    // 2. The HTML around it: collection regions, template placeholders, then the edits (which
    //    also reach the region markup, e.g. an edited trainer note or a replaced banner photo).
    $htmlTokens = array_map('react_escape', $tokens);
    $map = html_map();
    foreach ($parts as $k => $p) {
        if (strpos($p, 'data-wmp-region="') !== false) {
            $p = (string) preg_replace_callback('#<div data-wmp-region="([a-z-]+)"></div>#', function ($m) use ($ctx) {
                try {
                    return render_region($m[1], $ctx) ?? $m[0];
                } catch (Throwable $e) {
                    error_log('wmp-cms region ' . $m[1] . ': ' . $e->getMessage());
                    return $m[0];
                }
            }, $p);
        }
        if ($htmlTokens) {
            $p = strtr($p, $htmlTokens);
        }
        $parts[$k] = $map ? strtr($p, $map) : $p;
    }
    if ($chunks) {
        $payload = $open . cms_js_string(cms_flight(implode('', $chunks), $tokens)) . '])</script>';
        $html = $parts[0] . $payload . implode('', array_slice($parts, 1));
    } else {
        $html = $parts[0];
    }
    // 3. The live collections for the React components, first thing in <head> (a blocking
    //    script, so it is there before the page's own scripts run), then the added photos.
    $tags = '<script src="/cms/data.php?v=' . data_version() . '"></script>';
    $at = stripos($html, '<head>');
    $html = $at === false ? $tags . $html : substr($html, 0, $at + 6) . $tags . substr($html, $at + 6);
    if ($rules['extra']) {
        $json = json_encode(['extra' => $rules['extra']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
        $tag = '<script>window.__WMP_CMS__=' . $json . '</script>';
        $at = stripos($html, '</head>');
        $html = $at === false ? $tag . $html : substr($html, 0, $at) . $tag . substr($html, $at);
    }
    return $html;
}

/** Returns the page with edits applied, cached per file + page + edit version. */
function cms_render(string $file, string $type, ?array $ctx = null): string
{
    $tokens = page_tokens($ctx);
    if ($type === 'txt' && !cms_has_rules() && !$tokens) {
        return (string) file_get_contents($file);
    }
    $key = sha1(implode('|', [
        $file, filemtime($file), @filemtime(content_file()), @filemtime(CMS_DIR . '/manifest.json'),
        @filemtime(CMS_DIR . '/collections.json'), $ctx ? $ctx['kind'] . '/' . $ctx['item']['slug'] : '',
    ]));
    $cache = DATA_DIR . '/cache/' . $key;
    if (is_file($cache)) {
        return (string) file_get_contents($cache);
    }
    $src = (string) file_get_contents($file);
    $out = $type === 'html' ? cms_html($src, $ctx) : cms_flight($src, $tokens);
    try {
        ensure_dir(DATA_DIR . '/cache');
        file_put_contents($cache . '.tmp', $out, LOCK_EX);
        @rename($cache . '.tmp', $cache);
    } catch (Throwable $e) {
        // A cache that cannot be written only costs speed.
    }
    return $out;
}
