<?php
// Server-side markup of the collection regions (<Live region="..."> in the React pages).
//
// The static export holds an empty <div data-wmp-region="name"></div> there, marked for client
// rendering: in the browser React renders the region from window.__WMP_DATA__ and throws this
// markup away. It exists for search engines, link previews and the first paint, so it mirrors
// the React components (src/components/live/*, sub/DetailPage, sub/IndexPage, ...) closely,
// but a difference only shows until the page's script runs.
//
// Texts and photos come straight from the items; page texts (the trainer note) and the banner
// use their built values, which engine.php then swaps for the admin's edits like on any page.

declare(strict_types=1);

defined('WMP_CMS') || exit;

function h(string $s): string
{
    return react_escape($s);
}

function icon(string $name): string
{
    $paths = [
        'home' => '<path d="m3 11 9-7 9 7M5.5 9.5V20h13V9.5"></path>',
        'chevron' => '<path d="m6 9 6 6 6-6"></path>',
        'left' => '<path d="m15 5-7 7 7 7"></path>',
        'right' => '<path d="m9 5 7 7-7 7"></path>',
        'arrow-right' => '<path d="M4 12h16M14 6l6 6-6 6"></path>',
        'arrow-left' => '<path d="M20 12H4M10 6l-6 6 6 6"></path>',
        'search' => '<circle cx="11" cy="11" r="7.5"></circle><path d="m17 17 4 4"></path>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function banner(): string
{
    return (string) (collections_default()['hero'][1] ?? '');
}

/** @param array<int, array{0:string,1:string}> $siblings [label, href] */
function r_subvisual(string $section, string $href, string $current, array $siblings): string
{
    $crumb = '<span class="crumb-current">' . h($current) . '</span>';
    if ($siblings) {
        $crumb = '<div class="crumb-menu"><button type="button" aria-expanded="false"><span>' . h($current) . '</span>' . icon('chevron') . '</button><ul>';
        foreach ($siblings as [$label, $to]) {
            $crumb .= '<li><a tabindex="-1" href="' . h($to) . '">' . h($label) . '</a></li>';
        }
        $crumb .= '</ul></div>';
    }
    $up = strtoupper($section);
    return '<div class="sub-visual" style="background-image:linear-gradient(rgba(0,0,0,.45), rgba(0,0,0,.45)), url(' . h(banner()) . ')">'
        . '<div class="inner vis-txt"><p class="vis-tit"><span>' . h($up) . '</span></p><p class="vis-em"><span>Let&#x27;s Make Zero Accidents</span></p></div>'
        . '<nav class="crumb" aria-label="Breadcrumb"><div class="inner"><a aria-label="Home" href="/">' . icon('home') . '</a><span class="dot" aria-hidden="true"></span>'
        . '<a href="' . h($href) . '">' . h($up) . '</a><span class="dot" aria-hidden="true"></span>' . $crumb . '</div></nav></div>';
}

function r_viewer(array $images, string $alt): string
{
    $out = '<div class="viewer"><div class="viewer-main">';
    if ($images) {
        $out .= '<img src="' . h($images[0]) . '" alt="' . h($alt . ', image 1') . '" style="object-fit:cover;transform-origin:center"/>';
    }
    $out .= '</div>';
    if (count($images) > 1) {
        $out .= '<div class="viewer-thumbs"><button type="button" class="nav" aria-label="Previous image">' . icon('left') . '</button><div class="list">';
        foreach ($images as $n => $src) {
            $out .= '<button type="button"' . ($n === 0 ? ' class="is-on"' : '') . ' aria-label="Show image ' . ($n + 1) . '"><img src="' . h($src) . '" alt="" loading="lazy"/></button>';
        }
        $out .= '</div><button type="button" class="nav" aria-label="Next image">' . icon('right') . '</button></div>';
    }
    return $out . '</div>';
}

/** Blocks.tsx: headings, paragraphs and lists. */
function r_blocks(array $blocks): string
{
    $out = '<div class="blocks">';
    foreach ($blocks as $b) {
        if ($b['type'] === 'list') {
            $out .= '<ul>';
            foreach ($b['items'] as $item) {
                $out .= '<li>' . h($item) . '</li>';
            }
            $out .= '</ul>';
            continue;
        }
        $t = (string) $b['text'];
        $heading = $b['type'] === 'h' || (text_length($t) < 60 && substr($t, -1) === '?');
        $out .= $heading ? '<h2>' . h($t) . '</h2>' : '<p>' . h($t) . '</p>';
    }
    return $out . '</div>';
}

function r_note(bool $compact): string
{
    $label = manifest_text('trainingNote.label');
    $text = manifest_text('trainingNote.text');
    if ($label === '' && $text === '') {
        return '';
    }
    return '<aside class="trainer-note' . ($compact ? ' is-compact' : '') . '"' . ($compact ? '' : ' data-reveal="true"') . '>'
        . '<span class="label">' . h($label) . '</span><p>' . h($text) . '</p></aside>';
}

function r_contact_btn(string $label, string $href = '/contact'): string
{
    return '<a class="view-btn" href="' . h($href) . '">' . h($label) . ' ' . icon('arrow-right') . '</a>';
}

/** The markup of one region, or null when the region does not apply (then the page keeps its placeholder). */
function render_region(string $name, ?array $ctx): ?string
{
    $data = public_data();
    switch ($name) {
        case 'products-catalog':
            return r_catalog($data['products']);
        case 'product-detail':
            return $ctx ? r_product($ctx['item'], $data['products']) : null;
        case 'index-services':
        case 'index-training':
            $kind = substr($name, 6);
            return r_index($kind, $data[$kind]);
        case 'detail-services':
        case 'detail-training':
            return $ctx ? r_page($ctx['kind'], $ctx['item'], $data[$ctx['kind']]) : null;
        case 'blog-list':
            return r_blog_list($data['blog']);
        case 'blog-post':
            return $ctx ? r_blog_post($ctx['item']) : null;
    }
    return null;
}

function r_catalog(array $products): string
{
    $out = '<div class="product-list inner"><aside class="side-menu" aria-label="Filter products"><div class="cate"><div class="tit"><span>Product Type</span><button type="button" class="refresh">Refresh</button></div><ul>';
    foreach (CATEGORIES as $id => $label) {
        $n = count(array_filter($products, function ($p) use ($id) {
            return $p['category'] === $id;
        }));
        $out .= '<li><label><span class="check"><input type="checkbox"/><span>' . h($label) . '</span></span><span class="num">' . $n . '</span></label></li>';
    }
    $out .= '</ul></div><div class="cate"><div class="tit"><span>Search</span></div><div class="search"><input placeholder="Search for a product" aria-label="Search for a product" value=""/>' . icon('search') . '</div></div></aside>';
    $out .= '<div class="right"><div class="filter"><span class="total">Total <b>' . count($products) . '</b></span></div>';
    if (!$products) {
        return $out . '<p class="no-data">No products match your filter.</p></div></div>';
    }
    $out .= '<ul class="prd-list">';
    foreach ($products as $p) {
        $out .= '<li><a href="/products/' . h($p['slug']) . '"><div class="img"><img src="' . h($p['images'][0] ?? '') . '" alt="' . h($p['model'] . ' ' . $p['type']) . '" loading="lazy"/>'
            . '<span class="badge">' . h(CATEGORIES[$p['category']]) . '</span></div><strong>' . h($p['model']) . '</strong><p>' . h($p['description'][0] ?? '') . '</p></a></li>';
    }
    return $out . '</ul></div></div>';
}

function r_product(array $item, array $products): string
{
    $p = public_item('products', $item);
    $same = array_values(array_filter($products, function ($x) use ($p) {
        return $x['category'] === $p['category'];
    }));
    $siblings = array_map(function ($x) {
        return [$x['model'], '/products/' . $x['slug']];
    }, $same);
    $related = array_slice(array_values(array_filter($same, function ($x) use ($p) {
        return $x['slug'] !== $p['slug'];
    })), 0, 3);

    $info = '<span class="badge">' . h(CATEGORIES[$p['category']]) . '</span>'
        . '<h1>' . h(isset($p['modelNote']) ? $p['model'] . ' (' . $p['modelNote'] . ')' : $p['model']) . '</h1>'
        . '<strong class="type">' . h($p['type']) . '</strong><div class="blocks">';
    foreach ($p['description'] as $d) {
        $info .= '<p>' . h($d) . '</p>';
    }
    if ($p['features']) {
        $info .= '<h2>KEY FEATURES</h2><ul>';
        foreach ($p['features'] as $f) {
            $b = $f['title'] !== '' ? '<b>' . h($f['text'] !== '' ? $f['title'] . ': ' : $f['title']) . '</b>' : '';
            $info .= '<li>' . $b . h($f['text']) . '</li>';
        }
        $info .= '</ul>';
    }
    $info .= '</div>' . r_contact_btn('Ask About This Product');

    $out = r_subvisual('Products', '/products', $p['model'], $siblings)
        . '<div class="sub-wrap inner"><div class="sub-title"><p class="h" data-reveal="true">Product</p></div>'
        . '<article class="thumb-wrap" data-reveal="true">' . r_viewer($p['images'], $p['model']) . '<div class="thumb-info">' . $info . '</div></article>';
    if ($related) {
        $out .= '<section class="related"><h2 data-reveal="true">Related Products</h2><ul class="card-grid product-cards">';
        foreach ($related as $r) {
            $out .= '<li data-reveal="true"><a href="/products/' . h($r['slug']) . '"><span class="img"><img src="' . h($r['images'][0] ?? '') . '" alt="' . h($r['model']) . '" loading="lazy"/></span>'
                . '<strong>' . h($r['model']) . '</strong><span class="desc">' . h($r['type']) . '</span></a></li>';
        }
        $out .= '</ul></section>';
    }
    return $out . '</div>';
}

function page_labels(string $kind): array
{
    return $kind === 'services'
        ? ['section' => 'Services', 'badge' => 'Service', 'title' => 'Our Services', 'intro' => 'We are here for Our Clients']
        : ['section' => 'Training', 'badge' => 'Training', 'title' => 'Safety Training', 'intro' => 'Building people competence for high-risk work'];
}

function r_index(string $kind, array $pages): string
{
    $l = page_labels($kind);
    $siblings = array_map(function ($x) use ($kind) {
        return [$x['name'], "/$kind/" . $x['slug']];
    }, $pages);
    $out = r_subvisual($l['section'], "/$kind", $l['title'], $siblings)
        . '<div class="sub-wrap inner"><div class="sub-title"><h1 data-reveal="true">' . h($l['title']) . '</h1><p data-reveal="true">' . h($l['intro']) . '</p></div>'
        . ($kind === 'training' ? r_note(false) : '') . '<ul class="feature-list">';
    foreach ($pages as $p) {
        $out .= '<li data-reveal="true"><a href="/' . $kind . '/' . h($p['slug']) . '"><img src="' . h($p['images'][0] ?? '') . '" alt="" loading="lazy"/><h2>' . h($p['name']) . '</h2></a>'
            . '<p>' . h(first_paragraph($p['blocks'])) . '</p></li>';
    }
    return $out . '</ul></div>';
}

function r_page(string $kind, array $item, array $pages): string
{
    $l = page_labels($kind);
    $page = public_item($kind, $item);
    $siblings = array_map(function ($x) use ($kind) {
        return [$x['name'], "/$kind/" . $x['slug']];
    }, $pages);
    $out = r_subvisual($l['section'], "/$kind", $page['name'], $siblings)
        . '<div class="sub-wrap inner"><div class="sub-title"><p class="h" data-reveal="true">' . h($l['section']) . '</p></div>'
        . '<article class="thumb-wrap" data-reveal="true">' . r_viewer($page['images'], $page['name'])
        . '<div class="thumb-info"><span class="badge">' . h($l['badge']) . '</span><h1>' . h($page['name']) . '</h1>'
        . ($kind === 'training' ? r_note(true) : '') . r_blocks($page['blocks']) . r_contact_btn('Contact Us') . '</div></article>';
    $related = array_values(array_filter($pages, function ($x) use ($page) {
        return $x['slug'] !== $page['slug'];
    }));
    if ($related) {
        $out .= '<section class="related"><h2 data-reveal="true">Other ' . h($l['section']) . '</h2><ul class="card-grid">';
        foreach ($related as $r) {
            $out .= '<li data-reveal="true"><a href="/' . $kind . '/' . h($r['slug']) . '"><span class="img"><img src="' . h($r['images'][0] ?? '') . '" alt="" loading="lazy"/><b>' . h($r['name']) . '</b></span>'
                . '<span class="desc">' . h(first_paragraph($r['blocks'])) . '</span></a></li>';
        }
        $out .= '</ul></section>';
    }
    return $out . '</div>';
}

function r_blog_list(array $posts): string
{
    $out = r_subvisual('Blog', '/blog', 'Blog', [])
        . '<div class="sub-wrap inner"><div class="sub-title"><h1 data-reveal="true">Blog</h1><p data-reveal="true">Read The Latest Articles from Our Blog Post</p></div>'
        . '<p class="total-line">Total <b>' . count($posts) . '</b></p><ul class="blog-grid">';
    foreach ($posts as $b) {
        $out .= '<li data-reveal="true"><a href="/blog/' . h($b['slug']) . '"><span class="img"><img src="' . h($b['image']) . '" alt="" loading="lazy"/></span>'
            . '<span class="body"><time dateTime="' . h($b['date']) . '">' . h(date_label($b['date'])) . '</time><strong>' . h($b['title']) . '</strong><span class="desc">' . h($b['excerpt']) . '</span></span></a></li>';
    }
    return $out . '</ul></div>';
}

function r_blog_post(array $item): string
{
    $b = public_item('blog', $item);
    $out = r_subvisual('Blog', '/blog', $b['title'], [])
        . '<article class="sub-wrap inner post"><header class="sub-title"><time dateTime="' . h($b['date']) . '" data-reveal="true">' . h(date_label($b['date'])) . '</time>'
        . '<h1 data-reveal="true">' . h($b['title']) . '</h1></header><div class="post-body" data-reveal="true">'
        . ($b['image'] !== '' ? '<img class="post-cover" src="' . h($b['image']) . '" alt="' . h($b['title']) . '"/>' : '')
        . r_blocks($b['blocks']);
    if ($b['inlineImages']) {
        $out .= '<div class="post-inline">';
        foreach ($b['inlineImages'] as $src) {
            $out .= '<img src="' . h($src) . '" alt="" loading="lazy"/>';
        }
        $out .= '</div>';
    }
    return $out . '<a class="view-btn" href="/blog">' . icon('arrow-left') . ' Back to Blog</a></div></article>';
}
