<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Db};
use Orba\Infra\Metrics;

/** /reports: lead times per supplier (R-16). Permission purchase_order.manage. */
final class ReportController
{
    public static function index(): void
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('purchase_order.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        $days = in_array((int)($_GET['days'] ?? 90), [30, 90, 365], true) ? (int)$_GET['days'] : 90;
        View::render('reports/index', ['rows' => (new Metrics(Db::pdo()))->suppliers($u['organization_id'], $days), 'days' => $days, 'active' => 'reports']);
    }
}
