<?php
declare(strict_types=1);

function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) $cfg = require __DIR__ . '/../config/app.php';
    return $cfg;
}

function app_url(): string { return app_config()['url']; }

function asset(string $path): string
{
    $relative = 'assets/' . ltrim($path, '/');
    $full = __DIR__ . '/../' . $relative;
    $version = is_file($full) ? filemtime($full) : time();
    return rtrim(app_url(), '/') . '/' . $relative . '?v=' . $version;
}

function url(string $path = ''): string { return rtrim(app_url(), '/') . '/' . ltrim($path, '/'); }

function e(?string $v): string { return Security::e($v); }

function money(float $amount, string $currency = 'NGN'): string
{
    $symbols = ['NGN' => '₦', 'USD' => '$', 'GBP' => '£', 'EUR' => '€'];
    $symbol = $symbols[$currency] ?? $currency . ' ';
    return $symbol . number_format($amount, $amount == floor($amount) ? 0 : 2);
}

function slugify(string $text): string
{
    $text = preg_replace('/[^a-zA-Z0-9]+/', '-', $text);
    return strtolower(trim($text, '-'));
}

function old(string $field, $default = '')
{
    return e($_SESSION['_old'][$field] ?? $default);
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function time_ago(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 2592000) return floor($diff / 86400) . 'd ago';
    return date('M j, Y', strtotime($datetime));
}

function paginate_url(int $page, array $queryOverride = []): string
{
    $query = array_merge($_GET, $queryOverride, ['page' => $page]);
    return '?' . http_build_query($query);
}

function render_pagination(int $currentPage, int $totalItems, int $perPage): string
{
    $totalPages = (int)ceil($totalItems / max(1, $perPage));
    if ($totalPages <= 1) return '';
    $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $currentPage ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e(paginate_url($i)) . '">' . $i . '</a></li>';
    }
    $html .= '</ul></nav>';
    return $html;
}

function property_status_badge(string $status): array
{
    return match ($status) {
        'published' => ['Available', 'success'],
        'verified' => ['Verified', 'primary'],
        'reserved' => ['Under Offer', 'warning'],
        'pending_review' => ['Inspection Scheduled', 'info'],
        'sold' => ['Sold', 'danger'],
        'rented' => ['Rented', 'secondary'],
        default => [ucfirst(str_replace('_', ' ', $status)), 'secondary'],
    };
}
