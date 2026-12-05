<?php
declare(strict_types=1);

// Small form helpers so every page renders fields the same way.

function f_text(string $name, string $label, string $value = '', ?string $error = null, array $o = []): string
{
    $id = 'f-' . $name;
    $type = $o['type'] ?? 'text';
    $attrs = '';
    foreach (['maxlength', 'placeholder', 'inputmode', 'min', 'max', 'step', 'autocomplete', 'list'] as $k) {
        if (isset($o[$k])) $attrs .= ' ' . $k . '="' . e($o[$k]) . '"';
    }
    if (!empty($o['required'])) $attrs .= ' required';
    if (!empty($o['readonly'])) $attrs .= ' readonly';
    $hint = '';
    $helpIcon = isset($o['hint']) && $o['hint'] !== '' ? ' ' . help((string) $o['hint']) : '';
    $err = $error ? '<p class="err" role="alert">' . e($error) . '</p>' : '';
    return '<div class="field"><label for="' . $id . '">' . e($label) . (!empty($o['required']) ? ' <span class="err">*</span>' : '') . $helpIcon . '</label>'
        . '<input id="' . $id . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '"' . $attrs . '>' . $hint . $err . '</div>';
}

function f_area(string $name, string $label, string $value = '', ?string $error = null, array $o = []): string
{
    $id = 'f-' . $name;
    $attrs = isset($o['maxlength']) ? ' maxlength="' . (int) $o['maxlength'] . '"' : '';
    $attrs .= isset($o['rows']) ? ' rows="' . (int) $o['rows'] . '"' : '';
    $hint = '';
    $helpIcon = isset($o['hint']) && $o['hint'] !== '' ? ' ' . help((string) $o['hint']) : '';
    $err = $error ? '<p class="err" role="alert">' . e($error) . '</p>' : '';
    return '<div class="field"><label for="' . $id . '">' . e($label) . (!empty($o['required']) ? ' <span class="err">*</span>' : '') . $helpIcon . '</label>'
        . '<textarea id="' . $id . '" name="' . e($name) . '"' . $attrs . '>' . e($value) . '</textarea>' . $hint . $err . '</div>';
}

function f_select(string $name, string $label, array $options, string $value = '', ?string $error = null, array $o = []): string
{
    $id = 'f-' . $name;
    $opts = '<option value="">' . e($o['placeholder'] ?? 'Choose…') . '</option>';
    foreach ($options as $k => $text) {
        $key = is_int($k) ? (string) $text : (string) $k;
        $opts .= '<option value="' . e($key) . '"' . ($key === $value ? ' selected' : '') . '>' . e((string) $text) . '</option>';
    }
    $hint = '';
    $helpIcon = isset($o['hint']) && $o['hint'] !== '' ? ' ' . help((string) $o['hint']) : '';
    $err = $error ? '<p class="err" role="alert">' . e($error) . '</p>' : '';
    return '<div class="field"><label for="' . $id . '">' . e($label) . (!empty($o['required']) ? ' <span class="err">*</span>' : '') . $helpIcon . '</label>'
        . '<select id="' . $id . '" name="' . e($name) . '">' . $opts . '</select>' . $hint . $err . '</div>';
}

function f_check(string $name, string $text, bool $checked, ?string $error = null): string
{
    return '<label class="check"><input type="checkbox" name="' . e($name) . '" value="yes"' . ($checked ? ' checked' : '') . '><span>' . e($text) . '</span></label>'
        . ($error ? '<p class="err" role="alert">' . e($error) . '</p>' : '');
}

function pill(string $status, array $labels = [], array $kinds = []): string
{
    $kind = $kinds[$status] ?? (in_array($status, ['approved', 'paid', 'live', 'verified', 'delivered'], true) ? 'ok' : (in_array($status, ['rejected', 'cancelled', 'refunded', 'out'], true) ? 'bad' : (in_array($status, ['draft', 'submitted', 'pending_review', 'changes_requested', 'needs_corrections', 'requested', 'low'], true) ? 'warn' : '')));
    return '<span class="pill' . ($kind ? ' pill-' . $kind : '') . '">' . e($labels[$status] ?? ucfirst(str_replace('_', ' ', $status))) . '</span>';
}

function tabs_nav(array $tabs, string $active, string $base, array $badges = []): string
{
    $out = '<nav class="tabs" aria-label="Sections">';
    foreach ($tabs as $key => $label) {
        $b = (int) ($badges[$key] ?? 0);
        $out .= '<a href="' . e($base . '?tab=' . $key) . '" class="' . ($key === $active ? 'active' : '') . '">' . e($label) . '<span class="badge-count' . ($b > 0 ? '' : ' hidden') . '" data-badge="' . e($label) . '">' . $b . '</span></a>';
    }
    return $out . '</nav>';
}

// Files named by the browser (e.g. "my photo.JPG") never reach disk with that name; this is only for display.
function post_array(string $key): array
{
    $v = $_POST[$key] ?? [];
    return is_array($v) ? $v : [];
}

// datetime-local values are Lagos time; the database and marketplace use UTC.
function local_to_iso(?string $v): ?string
{
    $v = trim((string) $v);
    if ($v === '') return null;
    try {
        return (new DateTimeImmutable($v, new DateTimeZone('Africa/Lagos')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    } catch (Throwable) {
        return null;
    }
}

function iso_to_local(?string $iso): string
{
    if (!$iso) return '';
    try {
        return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Africa/Lagos'))->format('Y-m-d\TH:i');
    } catch (Throwable) {
        return '';
    }
}

// One select with every selectable (most specific) category, grouped by its parents.
function category_select(?string $selected, ?string $error = null): string
{
    $all = categories_all();
    $groups = [];
    foreach (category_flat($all) as $row) {
        $c = $row['category'];
        if (category_children($c['id'], $all)) continue;
        if (!$c['active'] && $c['id'] !== $selected) continue;
        $chain = category_chain($c['id'], $all);
        $label = implode(' › ', array_map(fn ($x) => $x['name'], array_slice($chain, 0, -1)));
        $groups[$label][] = $c;
    }
    $html = '<option value="">Choose a category…</option>';
    foreach ($groups as $label => $items) {
        $html .= $label !== '' ? '<optgroup label="' . e($label) . '">' : '';
        foreach ($items as $c) $html .= '<option value="' . e($c['id']) . '"' . ($c['id'] === $selected ? ' selected' : '') . '>' . e($c['name']) . ($c['active'] ? '' : ' (hidden)') . '</option>';
        $html .= $label !== '' ? '</optgroup>' : '';
    }
    return '<div class="field"><label for="f-category_id">Category <span class="err">*</span> ' . help('Pick the most specific category that fits.') . '</label><select id="f-category_id" name="category_id">' . $html . '</select>'
        . '' . ($error ? '<p class="err" role="alert">' . e($error) . '</p>' : '') . '</div>';
}

function product_image_url(?string $path): string
{
    return $path ? '/files/product?p=' . rawurlencode($path) : '';
}

// Small inline icons (outline style). Names: store package chart wallet arrow-up-right arrow-right check user building file-check send bell truck undo shield
// A small "?" that shows a short explanation on hover, keyboard focus or tap. Keeps pages clean.
function help(string $text): string
{
    return '<button type="button" class="help" data-help="' . e($text) . '" aria-label="Help: ' . e(str_limit($text, 60)) . '">?</button>';
}

function icon(string $name, string $class = ''): string
{
    static $p = [
        'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-8 9"/>',
        'store' => '<path d="m3 9 1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/><path d="M10 20v-5h4v5"/>',
        'package' => '<path d="m7.5 4.3 9 5.2"/><path d="M21 8v8a2 2 0 0 1-1 1.7l-7 4a2 2 0 0 1-2 0l-7-4A2 2 0 0 1 3 16V8a2 2 0 0 1 1-1.7l7-4a2 2 0 0 1 2 0l7 4A2 2 0 0 1 21 8z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15v3"/><path d="M12 9v9"/><path d="M17 5v13"/>',
        'wallet' => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5"/><path d="M16 13h2"/>',
        'arrow-up-right' => '<path d="M7 17 17 7"/><path d="M7 7h10v10"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'building' => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4M10 10h4M10 14h4M10 18h4"/>',
        'file-check' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
        'shield' => '<path d="M12 3 4 6v6c0 4.5 3.3 8 8 9 4.7-1 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'spark' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/>',
        'truck' => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18h-5"/><path d="M14 9h4l4 4v4a1 1 0 0 1-1 1h-2"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'undo' => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'home' => '<path d="m3 10.5 9-7.5 9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'bag' => '<path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'chev' => '<path d="m9 6 6 6-6 6"/>',
        'more' => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
        'upload' => '<path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M5 20h14"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'back' => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2.5-3 4"/><path d="M12 17.5h.01"/>',
        'doc' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/>',
        'tag' => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><path d="M7.5 7.5h.01"/>',
        'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
        'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v8a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-8"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
    ];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

// The DDLX tote bag, drawn in SVG so it needs no downloads and cannot fail to load.
function tote_svg(): string
{
    return '<div class="tote-wrap" data-parallax><svg class="tote" viewBox="0 0 320 380" role="img" aria-label="DDLX tote bag">
  <g class="tote-ring"><ellipse cx="46" cy="270" rx="30" ry="12" fill="none" stroke="#c4cad8" stroke-width="9" transform="rotate(-24 46 270)"/></g>
  <path d="M96 128c0-62 128-62 128 0" fill="none" stroke="#3568f4" stroke-width="13" stroke-linecap="round"/>
  <path d="M118 128c0-44 84-44 84 0" fill="none" stroke="#2a54cc" stroke-width="11" stroke-linecap="round" opacity=".55"/>
  <path d="M66 126h188c8 0 14 6 15 14l22 192c1 10-7 18-17 18H46c-10 0-18-8-17-18l22-192c1-8 7-14 15-14z" fill="#3568f4"/>
  <path d="M66 126h188c8 0 14 6 15 14l3 28H48l3-28c1-8 7-14 15-14z" fill="#4a7bff"/>
  <rect x="86" y="226" width="148" height="76" rx="6" fill="#fff"/>
  <text x="160" y="277" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-weight="800" font-size="46" letter-spacing="2" fill="#111525">DDLX</text>
  <g transform="rotate(14 250 150)"><rect x="238" y="140" width="34" height="62" rx="5" fill="#2f6db5"/><circle cx="255" cy="152" r="4" fill="#fff"/></g>
</svg></div>';
}

/** Product text from the marketplace can contain HTML. This keeps simple formatting and drops everything else, so it reads as text and is safe. */
function rich_text(string $text): string
{
    $text = trim($text);
    if ($text === '') return '';
    if ($text === strip_tags($text)) return '<p>' . nl2br(e($text)) . '</p>';
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $text . '</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    $allowed = ['p', 'br', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'blockquote', 'img'];
    $heading = ['h2' => 'h4', 'h3' => 'h4', 'h4' => 'h4', 'h5' => 'h5', 'h6' => 'h5'];
    $walk = function (DOMNode $node) use (&$walk, $allowed, $heading) {
        foreach (iterator_to_array($node->childNodes) as $c) {
            if ($c->nodeType !== XML_ELEMENT_NODE) { if ($c->nodeType !== XML_TEXT_NODE) $node->removeChild($c); continue; }
            $tag = strtolower($c->nodeName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'svg', 'noscript'], true)) { $node->removeChild($c); continue; }
            $walk($c);
            if (!in_array($tag, $allowed, true)) { // unwrap: keep the text, drop the tag
                while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
                $node->removeChild($c);
                continue;
            }
            $keep = [];
            if ($tag === 'a') { $h = trim($c->getAttribute('href')); if (preg_match('#^(https?://|mailto:)#i', $h)) $keep['href'] = $h; $keep['rel'] = 'noopener nofollow'; $keep['target'] = '_blank'; }
            if ($tag === 'img') { $s = trim($c->getAttribute('src')); if (!preg_match('#^https://#i', $s)) { $node->removeChild($c); continue; } $keep = ['src' => $s, 'alt' => $c->getAttribute('alt'), 'loading' => 'lazy']; }
            foreach (iterator_to_array($c->attributes) as $a) $c->removeAttribute($a->nodeName);
            foreach ($keep as $k => $v) $c->setAttribute($k, $v);
            if (isset($heading[$tag])) { $n = $c->ownerDocument->createElement($heading[$tag]); while ($c->firstChild) $n->appendChild($c->firstChild); $node->replaceChild($n, $c); }
        }
    };
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) return '<p>' . nl2br(e(strip_tags($text))) . '</p>';
    $walk($body);
    $out = '';
    foreach ($body->childNodes as $c) $out .= $doc->saveHTML($c);
    $out = trim(str_replace("\xC2\xA0", ' ', $out));
    return '<div class="rich">' . $out . '</div>';
}

// ---------------------------------------------------------------- return cases (shared by sellers and admin)

// The top of a case card: number, item, status, the facts, what the customer said and what happens next.
function case_summary(array $c, string $role): string
{
    $photos = '';
    foreach ((array) json_decode((string) ($c['photos'] ?? '[]'), true) as $i => $ph) $photos .= '<a class="case-photo" href="' . e($ph) . '" target="_blank" rel="noopener">Photo ' . ($i + 1) . '</a>';
    $who = $role === 'admin' ? '<a href="/admin/seller?id=' . e($c['seller_id']) . '">' . e($c['store_name']) . '</a>' : '';
    $meta = ['<span>' . e(money((float) $c['line_total'], $c['currency'])) . '</span>', '<span>Order ' . e($c['number'] ?: $c['marketplace_order_id']) . '</span>', '<span>' . e($c['customer_name'] ?: 'Customer') . '</span>', '<span>Opened ' . e(human_date($c['created_at'], true)) . '</span>'];
    if ($who !== '') array_unshift($meta, '<span class="case-store">' . $who . '</span>');
    $how = $c['kind'] === 'refund_only' ? 'Refund without sending it back' : 'Item comes back first';
    return '<header class="case-head"><div><div class="case-ref">' . e((string) ($c['ref'] ?? 'Case')) . ' · ' . e($c['source'] === 'customer' ? 'Asked by the customer' : 'Opened by DDLX') . '</div><h3 class="case-title">' . e($c['item_name']) . '</h3></div>'
        . pill($c['status'], RETURN_LABEL, RETURN_KINDS) . '</header>'
        . '<div class="case-meta">' . implode('', $meta) . '</div>'
        . '<div class="case-said"><strong>' . e($c['reason']) . '</strong><span class="muted small"> · ' . e($how) . '</span>' . ($c['details'] !== '' ? '<p>' . e($c['details']) . '</p>' : '') . ($photos !== '' ? '<div class="case-photos">' . $photos . '</div>' : '') . '</div>'
        . ($c['next_step'] !== '' ? '<p class="case-next">' . e($c['next_step']) . '</p>' : '');
}

function case_history_html(array $events): string
{
    if (!$events) return '<p class="muted small">Nothing recorded yet.</p>';
    $h = '<ol class="timeline">';
    foreach ($events as $ev) $h .= '<li class="tl-' . e($ev['actor']) . '"><div class="tl-who">' . e(RETURN_ACTOR[$ev['actor']] ?? $ev['actor']) . '<span class="muted"> · ' . e(human_date($ev['created_at'], true)) . '</span></div><div class="tl-body">' . e($ev['body']) . '</div></li>';
    return $h . '</ol>';
}

/** One compact line in the cases list. Clicking it opens that case's dialog. */
function case_row(array $c, string $role): string
{
    $store = $role === 'admin' ? '<span class="crow-store">' . e($c['store_name']) . '</span>' : '';
    return '<button type="button" class="crow" data-case-open="case-' . e($c['id']) . '"><span class="crow-ref"><strong>' . e((string) ($c['ref'] ?? 'Case')) . '</strong><small>' . e(human_date($c['created_at'], false)) . '</small></span>'
        . '<span class="crow-main"><strong>' . e($c['item_name']) . '</strong><small>' . e($c['reason']) . ' · Order ' . e($c['number'] ?: $c['marketplace_order_id']) . '</small></span>'
        . $store . '<span class="crow-status">' . pill($c['status'], RETURN_LABEL, RETURN_KINDS) . '</span><span class="crow-amt">' . e(money((float) $c['line_total'], $c['currency'])) . '</span><span class="crow-go" aria-hidden="true">&rsaquo;</span></button>';
}

/** The full case in a dialog: details, what happens next, actions (passed in) and history (passed in). */
function case_modal(array $c, string $role, string $actions, string $history): string
{
    $photos = '';
    foreach ((array) json_decode((string) ($c['photos'] ?? '[]'), true) as $i => $ph) $photos .= '<a class="case-photo" href="' . e($ph) . '" target="_blank" rel="noopener">Photo ' . ($i + 1) . '</a>';
    $how = $c['kind'] === 'refund_only' ? 'Refund without sending it back' : 'Item comes back first';
    $dl = [];
    if ($role === 'admin') $dl['Store'] = '<a href="/admin/seller?id=' . e($c['seller_id']) . '">' . e($c['store_name']) . '</a>';
    $dl['Order'] = e($c['number'] ?: $c['marketplace_order_id']);
    $dl['Customer'] = e($c['customer_name'] ?: 'Customer');
    $dl['Item value'] = e(money((float) $c['line_total'], $c['currency']));
    $dl['Opened'] = e(human_date($c['created_at'], true));
    $dl['Started by'] = $c['source'] === 'customer' ? 'The customer' : 'DDLX';
    $grid = '';
    foreach ($dl as $k => $v) $grid .= '<div><dt>' . e($k) . '</dt><dd>' . $v . '</dd></div>';
    return '<dialog class="case-dlg" id="case-' . e($c['id']) . '"><div class="cd-head"><div><div class="case-ref">' . e((string) ($c['ref'] ?? 'Case')) . '</div><h3>' . e($c['item_name']) . '</h3></div>'
        . pill($c['status'], RETURN_LABEL, RETURN_KINDS) . '<button class="btn btn-sm btn-outline" type="button" data-case-close>Close</button></div>'
        . '<div class="cd-body">'
        . ($c['next_step'] !== '' ? '<p class="case-next">' . e($c['next_step']) . '</p>' : '')
        . '<section><h4>Request</h4><p class="cd-reason"><strong>' . e($c['reason']) . '</strong><span class="muted"> · ' . e($how) . '</span></p>' . ($c['details'] !== '' ? '<p class="cd-quote">' . e($c['details']) . '</p>' : '') . ($photos !== '' ? '<div class="case-photos">' . $photos . '</div>' : '') . '</section>'
        . '<section><h4>Details</h4><dl class="cd-grid">' . $grid . '</dl></section>'
        . ($actions !== '' ? '<section>' . $actions . '</section>' : '')
        . '<section><h4>History</h4>' . $history . '</section></div></dialog>';
}


// ---------- seller app shell ----------

// The app layout (bottom tabs on phones, sidebar on desktop) has two modes.
// "seller": verified sellers, including admins and staff who also sell, on every page outside /admin.
// "desk": admins and staff on the admin pages (and everywhere, for staff who do not sell).
function app_is_desk_user(array $u): bool
{
    return !empty($u['isAdmin']) || !empty($u['canReview']) || !empty($u['canOrders']) || !empty($u['canMessages']);
}

function app_mode(?array $u): string
{
    if ($u === null) return '';
    $path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $desk = app_is_desk_user($u);
    $seller = ($u['stage'] ?? '') === 'verified';
    $admin = $path === '/admin' || str_starts_with($path, '/admin/');
    if ($desk && $admin) return 'desk';
    if ($seller && !$admin) return 'seller';
    if ($desk && !$seller) return 'desk';
    return 'seller';
}

function app_shell_on(?array $u): bool
{
    return app_mode($u) !== '';
}

// Admins and staff who sell too need a way back to their desk from inside the app.
function app_desk_link(array $u): string
{
    return app_is_desk_user($u) ? '/admin' : '';
}

const APP_TABS = ['home' => ['Home', '/seller?tab=overview', 'home'], 'orders' => ['Orders', '/seller?tab=sales', 'bag'], 'products' => ['Products', '/seller?tab=products', 'package'], 'insights' => ['Insights', '/seller?tab=insights', 'chart'], 'settings' => ['Settings', '/seller?tab=settings', 'cog']];

// The desk's five tabs. "More" opens a sheet with everything else.
function desk_home(array $u): string
{
    if (!empty($u['isAdmin'])) return '/admin?tab=overview';
    if (!empty($u['canReview'])) return '/admin?tab=products';
    if (!empty($u['canOrders'])) return '/admin?tab=orders';
    return '/messages';
}

function app_tabs(?array $u): array
{
    if ($u === null || app_mode($u) !== 'desk') return APP_TABS;
    $t = [];
    if (!empty($u['isAdmin'])) $t['home'] = ['Home', '/admin?tab=overview', 'home'];
    if (!empty($u['isAdmin'])) $t['reviews'] = ['Reviews', '/admin?tab=applications', 'check'];
    elseif (!empty($u['canReview'])) $t['reviews'] = ['Reviews', '/admin?tab=products', 'check'];
    if (!empty($u['canOrders'])) $t['orders'] = ['Orders', '/admin?tab=orders', 'bag'];
    if (!empty($u['isAdmin'])) $t['sellers'] = ['Sellers', '/admin?tab=sellers', 'user'];
    $t['more'] = ['More', '', 'more'];
    return $t;
}

// Everything that is not a tab, for the More sheet: [label, href, icon, badge key].
function desk_more(array $u): array
{
    $m = [];
    if (!empty($u['canMessages'])) $m[] = ['Messages', '/messages', 'mail', 'messages'];
    if (!empty($u['isAdmin'])) {
        $m[] = ['Payouts', '/admin?tab=payouts', 'wallet', 'payouts'];
        $m[] = ['Customer refunds', '/admin?tab=refunds', 'undo', ''];
        $m[] = ['Sales', '/admin?tab=sales', 'tag', ''];
        $m[] = ['Discount codes', '/admin?tab=codes', 'gift', ''];
        $m[] = ['Promo and QR', '/admin?tab=promo', 'image', ''];
        $m[] = ['Categories', '/admin?tab=categories', 'package', ''];
        $m[] = ['Staff', '/admin?tab=staff', 'user', ''];
        $m[] = ['Activity', '/admin?tab=activity', 'doc', ''];
        $m[] = ['Legal pages', '/admin?tab=legal', 'file-check', ''];
        $m[] = ['Settings', '/admin?tab=settings', 'cog', ''];
    }
    return $m;
}

// Desktop sidebar: every desk page in view, grouped. Mobile keeps the five tabs and the More sheet.
function desk_groups(array $u): array
{
    $by = [];
    foreach (desk_more($u) as $m) $by[$m[0]] = $m;
    $take = static function (array $names) use ($by): array { $o = []; foreach ($names as $n) if (isset($by[$n])) $o[] = $by[$n]; return $o; };
    return array_values(array_filter([
        ['', $take(['Messages'])],
        ['Money', $take(['Payouts', 'Customer refunds'])],
        ['Marketing', $take(['Sales', 'Discount codes', 'Promo and QR'])],
        ['Catalog', $take(['Categories'])],
        ['System', $take(['Staff', 'Activity', 'Legal pages', 'Settings'])],
    ], static fn ($g) => $g[1] !== []));
}

function desk_state(string $path, string $tab, array $u): array
{
    $home = desk_home($u);
    if ($path === '/admin') {
        if ($tab === '') $tab = !empty($u['isAdmin']) ? 'overview' : (!empty($u['canReview']) ? 'products' : 'orders');
        $map = ['overview' => ['home', true], 'applications' => ['reviews', true], 'verifications' => ['reviews', true], 'products' => ['reviews', true], 'orders' => ['orders', true], 'returns' => ['orders', true], 'sellers' => ['sellers', true]];
        if (isset($map[$tab])) return ['active' => $map[$tab][0], 'root' => true, 'back' => ''];
    }
    return ['active' => 'more', 'root' => false, 'back' => $home];
}

// Where the current page sits: which bottom tab is lit, whether it is a tab's own page, and where the back arrow goes.
function app_state(string $path, string $tab = '', ?array $u = null): array
{
    if ($u !== null && app_mode($u) === 'desk') return desk_state($path, $tab, $u);
    $tab = $tab !== '' ? $tab : 'overview';
    if ($path === '/seller' || $path === '/') {
        $map = ['overview' => ['home', true, ''], 'insights' => ['insights', true, ''], 'sales' => ['orders', true, ''], 'returns' => ['orders', true, ''], 'products' => ['products', true, ''], 'inventory' => ['products', true, ''], 'promotions' => ['products', true, ''],
            'settings' => ['settings', true, ''], 'payouts' => ['home', false, '/seller?tab=overview'], 'store' => ['settings', false, '/seller?tab=settings'], 'promo' => ['settings', false, '/seller?tab=settings'], 'support' => ['settings', false, '/seller?tab=settings']];
        [$a, $root, $back] = $map[$tab] ?? ['home', true, ''];
        return ['active' => $a, 'root' => $root, 'back' => $back];
    }
    if (str_starts_with($path, '/products')) return ['active' => 'products', 'root' => false, 'back' => '/seller?tab=products'];
    if (str_starts_with($path, '/sales')) return ['active' => 'products', 'root' => false, 'back' => '/seller?tab=promotions'];
    return ['active' => 'settings', 'root' => false, 'back' => '/seller?tab=settings'];
}

// Rounded switcher shown under a tab's title ("Items | Stock | Promotions").
function app_pills(array $items, string $active): string
{
    $out = '<nav class="pills" aria-label="Sections">';
    foreach ($items as $key => [$label, $href, $badge]) {
        $out .= '<a href="' . e($href) . '" class="' . ($key === $active ? 'on' : '') . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . ((int) $badge > 0 ? '<span class="badge-count">' . (int) $badge . '</span>' : '') . '</a>';
    }
    return $out . '</nav>';
}
