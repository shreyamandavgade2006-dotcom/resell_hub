<?php
/**
 * ReSell Hub — Shared helper functions
 * Escaping, money formatting, flash messages, notifications,
 * trust badges, fair price guide and small UI builders.
 */

require_once __DIR__ . '/../config/database.php';

/* ---------- Output helpers ---------- */

function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function money($n): string
{
    $n = (float) $n;
    $dec = ($n == floor($n)) ? 0 : 2;
    return '₹' . number_format($n, $dec);
}

function time_ago(?string $datetime): string
{
    if (!$datetime) return '';
    $t = strtotime($datetime);
    if ($t === false) return '';
    $diff = time() - $t;
    if ($diff < 60)      return 'just now';
    if ($diff < 3600)    return floor($diff / 60) . ' min ago';
    if ($diff < 86400)   return floor($diff / 3600) . ' hr ago';
    if ($diff < 2592000) return floor($diff / 86400) . ' days ago';
    return date('d M Y', $t);
}

/* ---------- Flash messages (survive one redirect) ---------- */

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Notifications (in-app bell) ---------- */

function add_notification(PDO $pdo, int $userId, string $message, ?string $link = null): void
{
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $message, $link]);
}

function notify_admins(PDO $pdo, string $message, ?string $link = null): void
{
    $stmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
    foreach ($stmt->fetchAll() as $admin) {
        add_notification($pdo, (int) $admin['id'], $message, $link);
    }
}

function unread_notifications(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/* ---------- Item condition checklist ---------- */

function checklist_items(): array
{
    return [
        'is_working'     => 'Item is fully working',
        'no_scratches'   => 'No scratches or dents',
        'bill_available' => 'Original bill available',
        'warranty_left'  => 'Warranty still remaining',
        'original_box'   => 'Original box & accessories',
    ];
}

function condition_label(string $c): string
{
    $map = [
        'excellent' => 'Excellent (like new)',
        'good'      => 'Good',
        'fair'      => 'Fair — shows use',
    ];
    return $map[$c] ?? ucfirst($c);
}

/* ---------- Status / UI chips ---------- */

function status_chip(string $s): string
{
    $map = [
        'pending'   => ['Pending review', 'chip-pending'],
        'approved'  => ['Live',           'chip-approved'],
        'rejected'  => ['Rejected',       'chip-rejected'],
        'sold'      => ['Sold',           'chip-sold'],
        'removed'   => ['Removed',        'chip-rejected'],
        'active'    => ['Active',         'chip-approved'],
        'blocked'   => ['Blocked',        'chip-rejected'],
        'open'      => ['Open',           'chip-pending'],
        'resolved'  => ['Resolved',       'chip-approved'],
        'placed'    => ['Request pending','chip-pending'],
        'completed' => ['Completed',      'chip-approved'],
        'cancelled' => ['Cancelled',      'chip-rejected'],
        'accepted'  => ['Accepted',       'chip-approved'],
    ];
    [$label, $class] = $map[$s] ?? [ucfirst($s), 'chip-neutral'];
    return '<span class="chip ' . $class . '">' . e($label) . '</span>';
}

function stars_html($rating): string
{
    $rating = (float) $rating;
    $html = '<span class="stars" title="' . number_format($rating, 1) . ' ★">';
    for ($i = 1; $i <= 5; $i++) {
        $cls = $i <= round($rating) ? 'on' : '';
        $html .= '<span class="star ' . $cls . '">★</span>';
    }
    return $html . '</span>';
}

function product_image_tag(array $p, string $class): string
{
    if (!empty($p['image']) && is_file(UPLOAD_PATH . '/' . $p['image'])) {
        return '<img class="' . $class . '" src="' . url('uploads/' . rawurlencode($p['image'])) . '" alt="' . e($p['title']) . '">';
    }
    $icon = $p['icon'] ?? '📦';
    return '<div class="' . $class . ' img-placeholder"><span>' . e($icon) . '</span></div>';
}

/* ---------- Seller trust badge ---------- */

function seller_stats(PDO $pdo, int $sellerId): array
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(AVG(r.rating), 0) AS avg_rating, COUNT(r.id) AS review_count
         FROM reviews r WHERE r.seller_id = ?"
    );
    $stmt->execute([$sellerId]);
    $r = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'completed'");
    $stmt->execute([$sellerId]);
    $deals = (int) $stmt->fetchColumn();

    return [
        'avg'     => round((float) $r['avg_rating'], 1),
        'reviews' => (int) $r['review_count'],
        'deals'   => $deals,
    ];
}

/**
 * Trust badge rules (as per project spec):
 *   Gold   — rating above 4 stars AND 10+ completed deals
 *   Silver — rating 3 to 4 stars AND 3+ completed deals
 *   Bronze — anything below that (under 3 stars or too few deals)
 *   New    — no completed deals yet
 */
function seller_badge(array $stats): array
{
    $avg = (float) $stats['avg'];
    $deals = (int) $stats['deals'];

    if ($deals === 0)                        return ['key' => 'new',    'label' => 'New Seller',    'class' => 'badge-new',    'icon' => '🌱'];
    if ($avg > 4 && $deals >= 10)            return ['key' => 'gold',   'label' => 'Gold Seller',   'class' => 'badge-gold',   'icon' => '🥇'];
    if ($avg >= 3 && $deals >= 3)            return ['key' => 'silver', 'label' => 'Silver Seller', 'class' => 'badge-silver', 'icon' => '🥈'];
    return ['key' => 'bronze', 'label' => 'Bronze Seller', 'class' => 'badge-bronze', 'icon' => '🥉'];
}

function badge_html(array $badge): string
{
    return '<span class="trust-badge ' . $badge['class'] . '" title="Based on seller rating and completed deals">'
        . $badge['icon'] . ' ' . e($badge['label']) . '</span>';
}

/* ---------- Fair Price Guide (one SQL AVG query) ---------- */

/**
 * Average price of comparable listings (same category + same condition,
 * currently live or already sold). Returns a verdict label:
 *   Good Deal  — at least 10% below the average
 *   Fair Price — within ±10% of the average
 *   Overpriced — more than 10% above the average
 */
function fair_price(PDO $pdo, array $product): array
{
    $stmt = $pdo->prepare(
        "SELECT AVG(price) AS avg_price, COUNT(*) AS cnt
         FROM products
         WHERE category_id = ? AND item_condition = ?
           AND status IN ('approved', 'sold')
           AND id <> ?"
    );
    $stmt->execute([(int) $product['category_id'], $product['item_condition'], (int) $product['id']]);
    $row = $stmt->fetch();

    $count = (int) $row['cnt'];
    $avg = $row['avg_price'] !== null ? round((float) $row['avg_price']) : null;

    if ($avg === null || $count < 1) {
        return ['avg' => null, 'count' => $count, 'key' => null, 'label' => 'Not enough data yet', 'class' => 'chip-neutral'];
    }

    $price = (float) $product['price'];
    if ($price <= $avg * 0.90)      { $key = 'good'; $label = 'Good Deal 🟢';   $class = 'chip-approved'; }
    elseif ($price <= $avg * 1.10)  { $key = 'fair'; $label = 'Fair Price 🟡';  $class = 'chip-pending';  }
    else                            { $key = 'over'; $label = 'Overpriced 🔴';  $class = 'chip-rejected'; }

    return ['avg' => $avg, 'count' => $count, 'key' => $key, 'label' => $label, 'class' => $class];
}

/* ---------- Misc ---------- */

function cities_list(): array
{
    return ['Nagpur', 'Mumbai', 'Pune', 'Nashik', 'Aurangabad', 'Amravati', 'Delhi',
            'Bengaluru', 'Hyderabad', 'Chennai', 'Kolkata', 'Jaipur', 'Indore', 'Bhopal'];
}

/* Length check that works with or without the mbstring extension */
function str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $ini = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if (preg_match('/./u', $p, $m)) {           // first UTF-8 character
            $ini .= function_exists('mb_strtoupper') ? mb_strtoupper($m[0]) : strtoupper($m[0]);
        }
    }
    return $ini ?: '?';
}
