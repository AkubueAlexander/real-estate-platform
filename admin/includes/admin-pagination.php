<?php
/** Backend pagination: builds links from the current query string so every filter is kept. */
function admin_pagination(int $page, int $total, int $perPage, string $noun = 'results'): string
{
    $pages = (int)ceil($total / $perPage);
    if ($pages <= 1) {
        return $total > 0 ? '<div class="small text-ex-muted pt-2">Showing all ' . number_format($total) . ' ' . e($noun) . '</div>' : '';
    }

    $q = $_GET;
    unset($q['notice'], $q['error']);
    $url = static function (int $p) use ($q): string {
        $q['page'] = $p;
        return '?' . http_build_query($q);
    };

    $show = array_unique(array_filter([1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2],
        static fn($n) => $n >= 1 && $n <= $pages));
    sort($show);

    $from = ($page - 1) * $perPage + 1;
    $to   = min($total, $page * $perPage);

    $html  = '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">';
    $html .= '<div class="small text-ex-muted">Showing ' . number_format($from) . '–' . number_format($to) . ' of ' . number_format($total) . '</div>';
    $html .= '<nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">';
    $html .= '<li class="page-item' . ($page <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . e($url(max(1, $page - 1))) . '" aria-label="Previous">&laquo;</a></li>';

    $prev = 0;
    foreach ($show as $n) {
        if ($n - $prev > 1) {
            $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }
        $html .= '<li class="page-item' . ($n === $page ? ' active' : '') . '"><a class="page-link" href="' . e($url($n)) . '">' . $n . '</a></li>';
        $prev = $n;
    }

    $html .= '<li class="page-item' . ($page >= $pages ? ' disabled' : '') . '"><a class="page-link" href="' . e($url(min($pages, $page + 1))) . '" aria-label="Next">&raquo;</a></li>';
    return $html . '</ul></nav></div>';
}