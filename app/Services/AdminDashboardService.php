<?php

namespace App\Services;

use App\Enums\AccountRequestStatus;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PasswordResetStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserStatus;
use App\Models\ProductionPlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class AdminDashboardService
{
    /**
     * @return array{
     *     today: CarbonInterface, ordersToday: int, customerCount: int, activePlanCount: int, draftPlanCount: int,
     *     ingredientTotal: int, ingredientSafe: int, attentionCount: int, pendingRequestCount: int,
     *     requestsToday: int, requestsTodayPending: int, receiptsToday: int, pendingReceiptCount: int,
     *     userTotal: int, userActive: int, pendingResetCount: int, pendingAccountRequestCount: int,
     *     todayTarget: int, todayActual: int, plansToday: int, plansDoneToday: int, actionTotal: int,
     *     flow: list<array{role: string, title: string, value: string, unit: string, caption: string, progress: ?int, has: bool, href: string}>,
     *     actions: list<array{label: string, caption: string, count: int, tone: string, href: string}>,
     *     divisions: list<array{title: string, href: string, bar: array{label: string, text: string, pct: int}, rows: list<array{string, string}>}>,
     *     feed: Collection<int, array{at: Carbon, divisi: string, text: string, href: string}>,
     *     metrics: list<array{label: string, value: string, unit: string, caption: string, href: string, icon: string, valueClass: string}>
     * }
     */
    public function build(?CarbonInterface $today = null): array
    {
        $today ??= now();
        $todayStr = $today->toDateString();
        $todayStart = $today->copy()->startOfDay()->toDateTimeString();
        $todayEnd = $today->copy()->endOfDay()->toDateTimeString();
        $kpis = $this->kpis($todayStr, $todayStart, $todayEnd);
        $ordersToday = (int) ($kpis->orders_today ?? 0);
        $customerCount = (int) ($kpis->customer_count ?? 0);
        $activePlanCount = (int) ($kpis->active_plan_count ?? 0);
        $draftPlanCount = (int) ($kpis->draft_plan_count ?? 0);
        $ingredientTotal = (int) ($kpis->ingredient_total ?? 0);
        $ingredientSafe = (int) ($kpis->ingredient_safe ?? 0);
        $attentionCount = (int) ($kpis->attention_count ?? 0);
        $pendingRequestCount = (int) ($kpis->pending_request_count ?? 0);
        $requestsToday = (int) ($kpis->requests_today ?? 0);
        $requestsTodayPending = (int) ($kpis->requests_today_pending ?? 0);
        $receiptsToday = (int) ($kpis->receipts_today ?? 0);
        $pendingReceiptCount = (int) ($kpis->pending_receipt_count ?? 0);
        $userTotal = (int) ($kpis->user_total ?? 0);
        $userActive = (int) ($kpis->user_active ?? 0);
        $pendingResetCount = (int) ($kpis->pending_reset_count ?? 0);
        $pendingAccountRequestCount = (int) ($kpis->pending_account_request_count ?? 0);

        $todayPlans = ProductionPlan::query()
            ->select(['id', 'status', 'production_date'])
            ->with([
                'details:id,production_plan_id,planned_quantity',
                'details.production:id,production_plan_detail_id,actual_quantity',
            ])
            ->whereBetween('production_date', [$todayStr, $todayEnd])
            ->whereIn('status', ['scheduled', 'in_progress', 'completed'])
            ->get();
        $todayTarget = (int) $todayPlans->sum(fn (ProductionPlan $plan): int => $plan->totalPlannedQuantity());
        $todayActual = (int) $todayPlans->sum(fn (ProductionPlan $plan): int => $plan->totalActualQuantity());
        $plansToday = $todayPlans->count();
        $plansDoneToday = $todayPlans->filter(fn (ProductionPlan $plan): bool => $plan->status === ProductionPlanStatus::Completed)->count();

        $actionTotal = $pendingRequestCount + $pendingReceiptCount + $pendingResetCount + $pendingAccountRequestCount + $attentionCount + $draftPlanCount;

        $fmt = fn (int $value): string => number_format($value, 0, ',', '.');
        $pct = fn (int $part, int $total): int => $total > 0 ? (int) min(100, round($part / $total * 100)) : 0;

        $flow = [
            [
                'role' => 'Admin', 'title' => 'Pesanan masuk',
                'value' => $fmt($ordersToday), 'unit' => 'pesanan',
                'caption' => 'Pesanan katering hari ini',
                'progress' => null, 'has' => $ordersToday > 0,
                'href' => route('catering-orders.index'),
            ],
            [
                'role' => 'Produksi', 'title' => 'Rencana produksi',
                'value' => $fmt($plansToday), 'unit' => 'rencana',
                'caption' => $plansDoneToday.' dari '.$plansToday.' rencana selesai',
                'progress' => $pct($plansDoneToday, $plansToday), 'has' => $plansToday > 0,
                'href' => route('production-plans.index'),
            ],
            [
                'role' => 'Produksi → Gudang', 'title' => 'Permintaan bahan',
                'value' => $fmt($requestsToday), 'unit' => 'permintaan',
                'caption' => ($requestsToday - $requestsTodayPending).' dari '.$requestsToday.' sudah diverifikasi',
                'progress' => $pct($requestsToday - $requestsTodayPending, $requestsToday), 'has' => $requestsToday > 0,
                'href' => route('material-requests.index'),
            ],
            [
                'role' => 'Admin → Gudang', 'title' => 'Penerimaan bahan',
                'value' => $fmt($receiptsToday), 'unit' => 'terkonfirmasi',
                'caption' => $pendingReceiptCount > 0 ? $pendingReceiptCount.' menunggu konfirmasi gudang' : 'Bahan terkonfirmasi hari ini',
                'progress' => null, 'has' => $receiptsToday > 0 || $pendingReceiptCount > 0,
                'href' => route('material-receipts.index'),
            ],
            [
                'role' => 'Dapur', 'title' => 'Realisasi masak',
                'value' => $fmt($todayActual), 'unit' => 'porsi',
                'caption' => 'Target '.$fmt($todayTarget).' porsi',
                'progress' => $pct($todayActual, $todayTarget), 'has' => $todayTarget > 0,
                'href' => route('productions.index'),
            ],
        ];

        $actions = [
            ['label' => 'Permintaan akun staf baru',     'caption' => 'Menunggu persetujuan admin',        'count' => $pendingAccountRequestCount, 'tone' => 'warning', 'href' => route('admin.account-requests.index')],
            ['label' => 'Penerimaan bahan menunggu',     'caption' => 'Menunggu konfirmasi fisik gudang',  'count' => $pendingReceiptCount,        'tone' => 'warning', 'href' => route('material-receipts.index', ['status' => 'pending_confirmation'])],
            ['label' => 'Permintaan bahan menunggu',   'caption' => 'Perlu diverifikasi gudang',         'count' => $pendingRequestCount, 'tone' => 'warning', 'href' => route('material-requests.index')],
            ['label' => 'Permintaan reset password',   'caption' => 'Menunggu diproses admin',            'count' => $pendingResetCount,   'tone' => 'warning', 'href' => route('admin.password-resets.index')],
            ['label' => 'Stok menipis atau habis',     'caption' => 'Di bawah batas minimum',             'count' => $attentionCount,      'tone' => 'danger',  'href' => route('stock-cards.index')],
            ['label' => 'Rencana produksi draft',      'caption' => 'Belum dijadwalkan',                  'count' => $draftPlanCount,      'tone' => 'warning', 'href' => route('production-plans.index', ['status' => 'draft'])],
        ];

        $divisions = [
            [
                'title' => 'Produksi', 'href' => route('production-plans.index'),
                'bar' => ['label' => 'Realisasi porsi hari ini', 'text' => $fmt($todayActual).' / '.$fmt($todayTarget), 'pct' => $pct($todayActual, $todayTarget)],
                'rows' => [
                    ['Rencana aktif', $fmt($activePlanCount)],
                    ['Rencana draft', $fmt($draftPlanCount)],
                    ['Rencana hari ini', $fmt($plansToday)],
                ],
            ],
            [
                'title' => 'Gudang', 'href' => route('stock-cards.index'),
                'bar' => ['label' => 'Bahan dengan stok aman', 'text' => $fmt($ingredientSafe).' / '.$fmt($ingredientTotal), 'pct' => $pct($ingredientSafe, $ingredientTotal)],
                'rows' => [
                    ['Stok menipis atau habis', $fmt($attentionCount)],
                    ['Permintaan menunggu', $fmt($pendingRequestCount)],
                    ['Penerimaan hari ini', $fmt($receiptsToday)],
                ],
            ],
            [
                'title' => 'Admin', 'href' => route('admin.users.index'),
                'bar' => ['label' => 'Pengguna aktif', 'text' => $fmt($userActive).' / '.$fmt($userTotal), 'pct' => $pct($userActive, $userTotal)],
                'rows' => [
                    ['Pesanan hari ini', $fmt($ordersToday)],
                    ['Pelanggan terdaftar', $fmt($customerCount)],
                    ['Reset password menunggu', $fmt($pendingResetCount)],
                ],
            ],
        ];
        $metrics = [
            ['label' => 'Pesanan Hari Ini',  'value' => $fmt($ordersToday),   'unit' => 'pesanan', 'caption' => 'Pesanan katering terjadwal hari ini', 'href' => route('catering-orders.index'),  'icon' => 'clipboard', 'valueClass' => 'text-ink'],
            ['label' => 'Target Porsi',      'value' => $fmt($todayTarget),   'unit' => 'porsi',   'caption' => 'Terealisasi '.$fmt($todayActual).' porsi ('.$pct($todayActual, $todayTarget).'%)', 'href' => route('production-plans.index'), 'icon' => 'calendar', 'valueClass' => 'text-ink'],
            ['label' => 'Penerimaan Bahan',  'value' => $fmt($receiptsToday), 'unit' => 'hari ini', 'caption' => 'Bahan masuk dari supplier',            'href' => route('material-receipts.index'), 'icon' => 'check',     'valueClass' => 'text-primary'],
            ['label' => 'Perlu Tindakan',    'value' => $fmt($actionTotal),   'unit' => 'item',    'caption' => 'Permintaan, reset password, stok, draft', 'href' => '#perlu-tindakan',                'icon' => 'warning',   'valueClass' => $actionTotal > 0 ? 'text-danger-text' : 'text-ink'],
        ];

        return compact(
            'today', 'ordersToday', 'customerCount', 'activePlanCount', 'draftPlanCount',
            'ingredientTotal', 'ingredientSafe', 'attentionCount', 'pendingRequestCount',
            'requestsToday', 'requestsTodayPending', 'receiptsToday', 'pendingReceiptCount',
            'userTotal', 'userActive', 'pendingResetCount', 'pendingAccountRequestCount',
            'todayTarget', 'todayActual', 'plansToday', 'plansDoneToday', 'actionTotal',
            'flow', 'actions', 'divisions', 'metrics',
        ) + ['feed' => $this->activityFeed()];
    }

    private function kpis(string $todayStr, string $todayStart, string $todayEnd): stdClass
    {
        $receiptConfirmedVals = MaterialReceiptStatus::confirmedValues();
        $receiptPendingVals = MaterialReceiptStatus::pendingValues();
        $receiptConfirmedIn = implode(',', array_fill(0, count($receiptConfirmedVals), '?'));
        $receiptPendingIn = implode(',', array_fill(0, count($receiptPendingVals), '?'));

        return DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM catering_orders WHERE deleted_at IS NULL AND delivery_date >= ? AND delivery_date <= ?) AS orders_today,
                (SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL) AS customer_count,
                (SELECT COUNT(*) FROM production_plans WHERE deleted_at IS NULL AND status IN ('scheduled', 'in_progress')) AS active_plan_count,
                (SELECT COUNT(*) FROM production_plans WHERE deleted_at IS NULL AND status = 'draft') AS draft_plan_count,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ?) AS ingredient_total,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock > minimum_stock) AS ingredient_safe,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS attention_count,
                (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status IN ('pending', 'approved_waiting_delivery', 'partially_fulfilled', 'submitted', 'requested', 'menunggu', 'diajukan', 'waiting')) AS pending_request_count,
                (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?) AS requests_today,
                (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status IN ('pending', 'approved_waiting_delivery', 'partially_fulfilled', 'submitted', 'requested', 'menunggu', 'diajukan', 'waiting') AND created_at BETWEEN ? AND ?) AS requests_today_pending,
                (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptConfirmedIn}) AND receipt_date >= ? AND receipt_date <= ?) AS receipts_today,
                (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS pending_receipt_count,
                (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL) AS user_total,
                (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = ?) AS user_active,
                (SELECT COUNT(*) FROM password_reset_requests WHERE deleted_at IS NULL AND status = ?) AS pending_reset_count,
                (SELECT COUNT(*) FROM account_requests WHERE deleted_at IS NULL AND status = ?) AS pending_account_request_count",
            array_merge(
                [
                    $todayStr, $todayEnd,
                    true, true, true,
                    $todayStart, $todayEnd,
                    $todayStart, $todayEnd,
                ],
                $receiptConfirmedVals,
                [$todayStr, $todayEnd],
                $receiptPendingVals,
                [
                    UserStatus::Aktif->value,
                    PasswordResetStatus::Diajukan->value,
                    AccountRequestStatus::Diajukan->value,
                ]
            )
        );
    }

    /**
     * @return Collection<int, array{at: Carbon, divisi: string, text: string, href: string}>
     */
    private function activityFeed(): Collection
    {
        $feedRows = DB::select(
            "SELECT id, divisi, label, number, route_name, created_at FROM (
                SELECT id, 'Admin' AS divisi, 'Pesanan katering ' AS label, order_number AS number, 'catering-orders.show' AS route_name, created_at FROM (SELECT id, order_number, created_at FROM catering_orders WHERE deleted_at IS NULL AND created_at IS NOT NULL ORDER BY created_at DESC LIMIT 5) AS t1
                UNION ALL
                SELECT id, 'Admin' AS divisi, 'Purchase order ' AS label, order_number AS number, 'purchase-orders.show' AS route_name, created_at FROM (SELECT id, order_number, created_at FROM purchase_orders WHERE deleted_at IS NULL AND created_at IS NOT NULL ORDER BY created_at DESC LIMIT 5) AS t2
                UNION ALL
                SELECT id, 'Produksi' AS divisi, 'Rencana produksi ' AS label, plan_number AS number, 'production-plans.show' AS route_name, created_at FROM (SELECT id, plan_number, created_at FROM production_plans WHERE deleted_at IS NULL AND created_at IS NOT NULL ORDER BY created_at DESC LIMIT 5) AS t3
                UNION ALL
                SELECT id, 'Produksi' AS divisi, 'Permintaan bahan ' AS label, NULL AS number, 'material-requests.show' AS route_name, created_at FROM (SELECT id, created_at FROM material_requests WHERE deleted_at IS NULL AND created_at IS NOT NULL ORDER BY created_at DESC LIMIT 5) AS t4
                UNION ALL
                SELECT id, 'Gudang' AS divisi, 'Penerimaan bahan ' AS label, receipt_number AS number, 'material-receipts.show' AS route_name, created_at FROM (SELECT id, receipt_number, created_at FROM material_receipts WHERE deleted_at IS NULL AND created_at IS NOT NULL ORDER BY created_at DESC LIMIT 5) AS t5
            ) AS combined_feed
            ORDER BY created_at DESC
            LIMIT 8"
        );

        return collect($feedRows)->map(fn (stdClass $row): array => [
            'at' => Carbon::parse($row->created_at),
            'divisi' => $row->divisi,
            'text' => $row->label.($row->number ?? '#'.$row->id),
            'href' => route($row->route_name, $row->id),
        ]);
    }
}
