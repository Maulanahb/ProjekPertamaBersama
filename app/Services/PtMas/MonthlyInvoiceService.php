<?php

namespace App\Services\PtMas;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MonthlyInvoiceService
{
    public const PERIOD_PATTERN = '/^\d{4}-(0[1-9]|1[0-2])\z/';

    public const MAX_CUSTOM_PERIOD_DAYS = 366;

    /** @var list<string> */
    private const ALLOWED_PROOF_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public function validatePeriod(string $billingPeriod): Carbon
    {
        if (! preg_match(self::PERIOD_PATTERN, $billingPeriod)) {
            throw ValidationException::withMessages(['billing_period' => 'Periode penagihan harus berupa bulan yang valid (YYYY-MM).']);
        }

        return Carbon::createFromFormat('!Y-m', $billingPeriod);
    }

    /**
     * @return array{billing_period: string, start: string, end: string, is_custom: bool}
     */
    public function resolvePeriodWindow(?string $billingPeriod = null, ?string $periodStart = null, ?string $periodEnd = null): array
    {
        if ($periodStart === null && $periodEnd === null) {
            $month = $this->validatePeriod((string) $billingPeriod);

            return [
                'billing_period' => $billingPeriod,
                'start' => $month->copy()->startOfMonth()->toDateString(),
                'end' => $month->copy()->endOfMonth()->toDateString(),
                'is_custom' => false,
            ];
        }

        validator(['period_start' => $periodStart, 'period_end' => $periodEnd], [
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ])->validate();

        $start = Carbon::createFromFormat('!Y-m-d', $periodStart);
        $end = Carbon::createFromFormat('!Y-m-d', $periodEnd);
        if ($start->diffInDays($end) + 1 > self::MAX_CUSTOM_PERIOD_DAYS) {
            throw ValidationException::withMessages([
                'period_end' => 'Periode penagihan maksimal '.self::MAX_CUSTOM_PERIOD_DAYS.' hari.',
            ]);
        }

        return [
            'billing_period' => $start->format('Y-m'),
            'start' => $periodStart,
            'end' => $periodEnd,
            'is_custom' => ! MonthlyInvoice::coversFullMonth($start, $end),
        ];
    }

    /**
     * Ringkasan status piutang & penagihan untuk dashboard kartu FR-07.
     *
     * @return array{
     *     draft_count: int,
     *     draft_total: float,
     *     receivable_count: int,
     *     receivable_total: float,
     *     overdue_count: int,
     *     overdue_total: float,
     *     awaiting_verification_count: int,
     *     awaiting_verification_total: float,
     *     payment_mismatch_count: int,
     *     payment_mismatch_total: float,
     *     paid_count: int,
     *     paid_total: float
     * }
     */
    public function billingSummary(?Carbon $asOf = null): array
    {
        $today = ($asOf ?? today())->toDateString();
        $draft = MonthlyInvoice::STATUS_DRAFT;
        $issued = MonthlyInvoice::STATUS_ISSUED;
        $sent = MonthlyInvoice::STATUS_SENT;
        $paid = MonthlyInvoice::STATUS_PAID;

        $row = MonthlyInvoice::query()
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft_count,
                COALESCE(SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END), 0) AS draft_total,
                SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS receivable_count,
                COALESCE(SUM(CASE WHEN status IN (?, ?) THEN total_amount ELSE 0 END), 0) AS receivable_total,
                SUM(CASE WHEN status IN (?, ?) AND due_date < ? THEN 1 ELSE 0 END) AS overdue_count,
                COALESCE(SUM(CASE WHEN status IN (?, ?) AND due_date < ? THEN total_amount ELSE 0 END), 0) AS overdue_total,
                SUM(CASE WHEN status IN (?, ?) AND payment_proof_path IS NOT NULL AND payment_proof_path != '' THEN 1 ELSE 0 END) AS awaiting_verification_count,
                COALESCE(SUM(CASE WHEN status IN (?, ?) AND payment_proof_path IS NOT NULL AND payment_proof_path != '' THEN total_amount ELSE 0 END), 0) AS awaiting_verification_total,
                SUM(CASE WHEN status IN (?, ?) AND payment_check_note IS NOT NULL AND payment_check_note != '' THEN 1 ELSE 0 END) AS payment_mismatch_count,
                COALESCE(SUM(CASE WHEN status IN (?, ?) AND payment_check_note IS NOT NULL AND payment_check_note != '' THEN total_amount ELSE 0 END), 0) AS payment_mismatch_total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS paid_count,
                COALESCE(SUM(CASE WHEN status = ? THEN COALESCE(paid_amount, total_amount) ELSE 0 END), 0) AS paid_total",
                [
                    $draft,
                    $draft,
                    $issued, $sent,
                    $issued, $sent,
                    $issued, $sent, $today,
                    $issued, $sent, $today,
                    $issued, $sent,
                    $issued, $sent,
                    $issued, $sent,
                    $issued, $sent,
                    $paid,
                    $paid,
                ],
            )
            ->first();

        return [
            'draft_count' => (int) ($row?->draft_count ?? 0),
            'draft_total' => round((float) ($row?->draft_total ?? 0), 2),
            'receivable_count' => (int) ($row?->receivable_count ?? 0),
            'receivable_total' => round((float) ($row?->receivable_total ?? 0), 2),
            'overdue_count' => (int) ($row?->overdue_count ?? 0),
            'overdue_total' => round((float) ($row?->overdue_total ?? 0), 2),
            'awaiting_verification_count' => (int) ($row?->awaiting_verification_count ?? 0),
            'awaiting_verification_total' => round((float) ($row?->awaiting_verification_total ?? 0), 2),
            'payment_mismatch_count' => (int) ($row?->payment_mismatch_count ?? 0),
            'payment_mismatch_total' => round((float) ($row?->payment_mismatch_total ?? 0), 2),
            'paid_count' => (int) ($row?->paid_count ?? 0),
            'paid_total' => round((float) ($row?->paid_total ?? 0), 2),
        ];
    }

    /**
     * Klasifikasikan seluruh pesanan/nota pada 1 RS dan periode realisasi (delivered_at). Jadwal menjadi cadangan untuk nota lama.
     *
     * @return array<string, mixed>
     */
    public function inspectPeriodCandidates(int $customerId, ?string $billingPeriod, ?string $periodStart = null, ?string $periodEnd = null): array
    {
        $window = $this->resolvePeriodWindow($billingPeriod, $periodStart, $periodEnd);
        $period = [
            'billing_period' => $window['billing_period'],
            'period_start' => $window['start'],
            'period_end' => $window['end'],
        ];
        $period['period_label'] = (new MonthlyInvoice($period))->periodLabel();
        $period['is_custom_period'] = $window['is_custom'];
        $customer = $customerId > 0 ? Customer::query()->find($customerId) : null;

        if (! $customer instanceof Customer) {
            return [
                'customer_id' => null,
                'customer_name' => null,
                ...$period,
                'eligible_count' => 0,
                'eligible_total' => 0.0,
                'cancelled_count' => 0,
                'already_billed_count' => 0,
                'disputed_count' => 0,
                'not_delivered_count' => 0,
                'existing_draft' => null,
                'orders' => [],
            ];
        }

        $orders = SupplyOrder::query()
            ->where('customer_id', $customer->id)
            ->realizedInPeriod($window['start'], $window['end'])
            ->with([
                'monthlyInvoice:id,invoice_number,status',
                'intake:id,external_po_number,source_type',
                'items:id,supply_order_id,quantity,delivered_quantity,has_price_discrepancy,price_period_id',
            ])
            ->withCount('items')
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (SupplyOrder $order): string => $order->realizationDate()->toDateString().'-'.str_pad((string) $order->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $counts = [
            'eligible' => 0,
            'cancelled' => 0,
            'already_billed' => 0,
            'disputed' => 0,
            'not_delivered' => 0,
        ];
        $eligibleTotal = 0.0;
        $mappedOrders = [];

        foreach ($orders as $order) {
            if ($order->status === 'cancelled') {
                $category = 'cancelled';
                $categoryLabel = 'Nota Batal';
                $reason = 'Pesanan dibatalkan sehingga dikecualikan dari penagihan.';
            } elseif ($order->monthly_invoice_id !== null) {
                $category = 'already_billed';
                $categoryLabel = 'Sudah Tertagih';
                $invNumber = $order->monthlyInvoice?->invoice_number ?? '#'.$order->monthly_invoice_id;
                $invStatus = $order->monthlyInvoice?->statusLabel() ?? 'Tercatat';
                $reason = "Sudah masuk invoice {$invNumber} ({$invStatus}).";
            } elseif ($order->status === 'delivered' && $order->isBillingDisputed()) {
                $category = 'disputed';
                $categoryLabel = 'Masih Berselisih';
                $reason = (string) $order->billing_dispute_reason;
            } elseif ($order->status !== 'delivered') {
                $category = 'not_delivered';
                $categoryLabel = 'Belum Terkirim';
                $statusLabel = $this->supplyOrderStatusLabel((string) $order->status);
                $reason = "Pesanan masih berstatus {$statusLabel}, belum berstatus Terkirim.";
            } else {
                $category = 'eligible';
                $categoryLabel = 'Siap Ditagih';
                $reason = 'Pesanan terkirim dan memenuhi syarat masuk draf invoice.';
                $eligibleTotal += (float) $order->total_sell_amount;
            }

            $counts[$category]++;

            $hasReviewFlag = $order->items->contains(static function (SupplyOrderItem $item): bool {
                $qtyChanged = $item->delivered_quantity !== null
                    && abs((float) $item->delivered_quantity - (float) $item->quantity) > 0.001;

                return (bool) $item->has_price_discrepancy || $qtyChanged;
            });

            $mappedOrders[] = [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'nota_number' => $order->nota_number,
                'nota_category' => $order->nota_category,
                'external_po_number' => $order->external_po_number,
                'intake_id' => $order->intake_id,
                'order_date' => $order->order_date->toDateString(),
                'realization_date' => $order->delivered_at?->toDateString(),
                'scheduled_delivery_date' => $order->delivery_date->toDateString(),
                'status' => $order->status,
                'items_count' => (int) $order->items_count,
                'total_sell_amount' => round((float) $order->total_sell_amount, 2),
                'category' => $category,
                'category_label' => $categoryLabel,
                'reason' => $reason,
                'billing_dispute_reason' => $order->billing_dispute_reason,
                'has_review_flag' => $hasReviewFlag,
                'monthly_invoice_id' => $order->monthly_invoice_id,
                'invoice_number' => $order->monthlyInvoice?->invoice_number,
                'invoice_status' => $order->monthlyInvoice?->status,
                'order_url' => route('supply-orders.show', $order),
                'intake_url' => $order->intake_id !== null ? route('order-intakes.review', $order->intake_id) : null,
            ];
        }

        $existingDraft = $this->draftForPeriod($customer->id, $window)
            ->first(['id', 'invoice_number', 'nota_count', 'total_amount']);

        return [
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            ...$period,
            'eligible_count' => $counts['eligible'],
            'eligible_total' => round($eligibleTotal, 2),
            'cancelled_count' => $counts['cancelled'],
            'already_billed_count' => $counts['already_billed'],
            'disputed_count' => $counts['disputed'],
            'not_delivered_count' => $counts['not_delivered'],
            'existing_draft' => $existingDraft ? [
                'id' => $existingDraft->id,
                'invoice_number' => $existingDraft->invoice_number,
                'nota_count' => (int) $existingDraft->nota_count,
                'total_amount' => round((float) $existingDraft->total_amount, 2),
            ] : null,
            'orders' => $mappedOrders,
        ];
    }

    /**
     * @param  array{billing_period: string, start: string, end: string, is_custom: bool}  $window
     * @return Builder<MonthlyInvoice>
     */
    private function draftForPeriod(int $customerId, array $window): Builder
    {
        return MonthlyInvoice::query()
            ->where('customer_id', $customerId)
            ->where('status', MonthlyInvoice::STATUS_DRAFT)
            ->where(static function (Builder $period) use ($window): void {
                $period->whereDate('period_start', $window['start'])
                    ->whereDate('period_end', $window['end']);

                if (! $window['is_custom']) {
                    $period->orWhere(static function (Builder $legacy) use ($window): void {
                        $legacy->whereNull('period_start')->where('billing_period', $window['billing_period']);
                    });
                }
            })
            ->latest('id');
    }

    /**
     * Siapkan atau perbarui draf invoice untuk 1 RS pada periode realisasi (anti-duplikat & anti-kosong).
     */
    public function generateForCustomerPeriod(
        int $customerId,
        ?string $billingPeriod,
        ?User $actor = null,
        ?string $notes = null,
        ?string $periodStart = null,
        ?string $periodEnd = null,
    ): ?MonthlyInvoice {
        $window = $this->resolvePeriodWindow($billingPeriod, $periodStart, $periodEnd);

        return DB::transaction(function () use ($customerId, $window, $actor, $notes): ?MonthlyInvoice {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);

            $existingDraft = $this->draftForPeriod($customer->id, $window)->lockForUpdate()->first();
            if ($existingDraft && $existingDraft->period_start === null) {
                $existingDraft->update(['period_start' => $window['start'], 'period_end' => $window['end']]);
            }

            $eligibleOrders = SupplyOrder::query()
                ->where('customer_id', $customer->id)
                ->readyForBilling($window['start'], $window['end'])
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($eligibleOrders->isEmpty()) {
                return null;
            }

            foreach ($eligibleOrders as $order) {
                if (empty($order->nota_number)) {
                    $order->update(['nota_number' => SupplyOrder::generateNotaNumber($customer, $order->nota_category, $order->order_date)]);
                }
            }

            if ($existingDraft instanceof MonthlyInvoice) {
                SupplyOrder::query()
                    ->whereIn('id', $eligibleOrders->pluck('id')->all())
                    ->update(['monthly_invoice_id' => $existingDraft->id]);

                $allAttached = SupplyOrder::query()
                    ->where('monthly_invoice_id', $existingDraft->id)
                    ->lockForUpdate()
                    ->get();

                $newSubtotal = (float) $allAttached->sum('total_sell_amount');
                $newTotal = round($newSubtotal + (float) ($existingDraft->adjustment_amount ?? 0), 2);
                $addedCount = $eligibleOrders->count();

                $updates = [
                    'nota_count' => $allAttached->count(),
                    'total_amount' => $newTotal,
                    'audit_trail' => $existingDraft->appendAudit(
                        'draft_refreshed',
                        $actor,
                        "Rekap ulang menambahkan {$addedCount} nota baru ke draf tanpa duplikasi.",
                        ['added_count' => $addedCount, 'new_total' => $newTotal],
                    ),
                ];

                if ($notes !== null && trim($notes) !== '') {
                    $updates['notes'] = trim($notes);
                }

                $existingDraft->update($updates);

                return $existingDraft->fresh(['customer', 'supplyOrders.items']);
            }

            $termDays = max(0, (int) ($customer->payment_term_days ?? 30));
            $issueDate = today()->toDateString();
            $dueDate = today()->addDays($termDays)->toDateString();
            $total = round((float) $eligibleOrders->sum('total_sell_amount'), 2);
            $invoice = $this->createDraftWithUniqueNumber(
                $customer->id,
                $window,
                $issueDate,
                $dueDate,
                $termDays,
                $total,
                $eligibleOrders->count(),
                $notes,
                $actor,
            );

            SupplyOrder::query()
                ->whereIn('id', $eligibleOrders->pluck('id')->all())
                ->update(['monthly_invoice_id' => $invoice->id]);

            return $invoice->load(['customer', 'supplyOrders.items']);
        });
    }

    /**
     * Buat draf invoice otomatis untuk seluruh RS aktif yang memiliki nota siap tagih pada periode tertentu.
     */
    public function generateMonthlyDraftsForAllCustomers(string $billingPeriod, ?User $actor = null): int
    {
        $month = $this->validatePeriod($billingPeriod);
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $customerIds = SupplyOrder::query()
            ->readyForBilling($start, $end)
            ->distinct()
            ->orderBy('customer_id')
            ->pluck('customer_id');

        $generatedCount = 0;
        foreach ($customerIds as $customerId) {
            if ($this->generateForCustomerPeriod((int) $customerId, $billingPeriod, $actor) instanceof MonthlyInvoice) {
                $generatedCount++;
            }
        }

        return $generatedCount;
    }

    /**
     * Sinkronkan ulang isi draf invoice: lepas nota batal/berselisih dan tarik nota layak baru.
     *
     * @return array{invoice: MonthlyInvoice, added_count: int, removed_count: int}
     */
    public function refreshDraft(MonthlyInvoice $monthlyInvoice, User $actor): array
    {
        return DB::transaction(function () use ($monthlyInvoice, $actor): array {
            $customerId = (int) MonthlyInvoice::query()->whereKey($monthlyInvoice->id)->value('customer_id');
            if ($customerId <= 0) {
                abort(404);
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
            $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);
            if (! $locked->isDraft()) {
                throw ValidationException::withMessages(['invoice' => 'Hanya invoice berstatus Draf yang dapat direkap ulang.']);
            }

            $startDate = $locked->resolvedPeriodStart();
            $endDate = $locked->resolvedPeriodEnd();
            if ($startDate === null || $endDate === null) {
                throw ValidationException::withMessages(['invoice' => 'Periode tagihan invoice tidak valid. Perbaiki data periode terlebih dahulu.']);
            }
            $start = $startDate->toDateString();
            $end = $endDate->toDateString();

            $attachedOrders = SupplyOrder::query()
                ->where('monthly_invoice_id', $locked->id)
                ->lockForUpdate()
                ->get();

            $toDetachIds = [];
            foreach ($attachedOrders as $order) {
                $matchesCustomer = (int) $order->customer_id === (int) $locked->customer_id;
                $realDate = $order->realizationDate()->toDateString();
                $matchesPeriod = $realDate >= $start && $realDate <= $end;
                $isEligible = $order->status === 'delivered' && ! $order->isBillingDisputed();

                if (! $matchesCustomer || ! $matchesPeriod || ! $isEligible) {
                    $toDetachIds[] = $order->id;
                }
            }

            if ($toDetachIds !== []) {
                SupplyOrder::query()->whereIn('id', $toDetachIds)->update(['monthly_invoice_id' => null]);
            }

            $newEligible = SupplyOrder::query()
                ->where('customer_id', $locked->customer_id)
                ->readyForBilling($start, $end)
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($newEligible as $order) {
                if (empty($order->nota_number)) {
                    $order->update(['nota_number' => SupplyOrder::generateNotaNumber($customer, $order->nota_category, $order->order_date)]);
                }
            }

            if ($newEligible->isNotEmpty()) {
                SupplyOrder::query()
                    ->whereIn('id', $newEligible->pluck('id')->all())
                    ->update(['monthly_invoice_id' => $locked->id]);
            }

            $remainingOrders = SupplyOrder::query()
                ->where('monthly_invoice_id', $locked->id)
                ->lockForUpdate()
                ->get();

            if ($remainingOrders->isEmpty()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Rekap ulang dibatalkan karena tidak ada nota layak tersisa untuk draf ini. Selesaikan selisih nota atau koreksi tagihan terlebih dahulu.',
                ]);
            }

            $subtotal = (float) $remainingOrders->sum('total_sell_amount');
            $newTotal = round($subtotal + (float) ($locked->adjustment_amount ?? 0), 2);
            if ($newTotal < 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Rekap ulang dibatalkan karena total tagihan menjadi negatif setelah melepas nota. Sesuaikan koreksi tagihan terlebih dahulu.',
                ]);
            }

            $addedCount = $newEligible->count();
            $removedCount = count($toDetachIds);

            $updates = [
                'nota_count' => $remainingOrders->count(),
                'total_amount' => $newTotal,
            ];

            if ($addedCount > 0 || $removedCount > 0) {
                $updates['audit_trail'] = $locked->appendAudit(
                    'draft_refreshed',
                    $actor,
                    "Rekap ulang draf: +{$addedCount} nota masuk, -{$removedCount} nota dilepas.",
                    ['added_count' => $addedCount, 'removed_count' => $removedCount, 'new_total' => $newTotal],
                );
            }

            $locked->update($updates);

            return [
                'invoice' => $locked->fresh(['customer', 'supplyOrders.items']),
                'added_count' => $addedCount,
                'removed_count' => $removedCount,
            ];
        });
    }

    /**
     * Buang draf invoice secara atomik (melepaskan semua nota terkait kembali siap tagih).
     *
     * @return array{invoice_number: string, detached_count: int}
     */
    public function discardDraft(MonthlyInvoice $monthlyInvoice, User $actor): array
    {
        $proofPath = null;

        $result = DB::transaction(function () use ($monthlyInvoice, $actor, &$proofPath): array {
            $customerId = (int) MonthlyInvoice::query()->whereKey($monthlyInvoice->id)->value('customer_id');
            if ($customerId <= 0) {
                abort(404);
            }

            Customer::query()->lockForUpdate()->findOrFail($customerId);
            $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Hanya invoice berstatus Draf yang dapat dibuang.',
                ]);
            }

            $attachedOrders = SupplyOrder::query()
                ->where('monthly_invoice_id', $locked->id)
                ->lockForUpdate()
                ->get();

            $detachedCount = $attachedOrders->count();
            if ($detachedCount > 0) {
                SupplyOrder::query()
                    ->where('monthly_invoice_id', $locked->id)
                    ->update(['monthly_invoice_id' => null]);
            }

            $invoiceNumber = $locked->invoice_number;
            $invoiceId = $locked->id;
            $proofPath = $locked->payment_proof_path;

            $locked->delete();

            Log::info('monthly_invoice.draft_discarded', [
                'actor_id' => $actor->id,
                'monthly_invoice_id' => $invoiceId,
                'invoice_number' => $invoiceNumber,
                'customer_id' => $customerId,
                'detached_count' => $detachedCount,
            ]);

            return [
                'invoice_number' => $invoiceNumber,
                'detached_count' => $detachedCount,
            ];
        });

        if ($proofPath !== null) {
            Storage::disk('local')->delete($proofPath);
        }

        return $result;
    }

    /**
     * Terbitkan draf menjadi invoice final (piutang timbul satu kali setelah validasi ulang tiap nota).
     *
     * @return array{invoice: MonthlyInvoice, changed: bool}
     */
    public function issue(MonthlyInvoice $monthlyInvoice, User $actor, ?string $issueDate = null, ?string $notes = null): array
    {
        return DB::transaction(function () use ($monthlyInvoice, $actor, $issueDate, $notes): array {
            $customerId = (int) MonthlyInvoice::query()->whereKey($monthlyInvoice->id)->value('customer_id');
            if ($customerId <= 0) {
                abort(404);
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
            $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);
            if ($locked->isFinal()) {
                return ['invoice' => $locked, 'changed' => false];
            }

            $orders = SupplyOrder::query()
                ->where('monthly_invoice_id', $locked->id)
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($orders->isEmpty()) {
                throw ValidationException::withMessages(['invoice' => 'Draf tidak memiliki nota yang memenuhi syarat untuk diterbitkan.']);
            }

            $startDate = $locked->resolvedPeriodStart();
            $endDate = $locked->resolvedPeriodEnd();
            if ($startDate === null || $endDate === null) {
                throw ValidationException::withMessages(['invoice' => 'Periode tagihan invoice tidak valid. Perbaiki data periode terlebih dahulu.']);
            }
            $start = $startDate->toDateString();
            $end = $endDate->toDateString();
            $invalidReasons = [];
            $lastDelivery = $orders->max(static fn (SupplyOrder $order): Carbon => $order->realizationDate());
            foreach ($orders as $order) {
                $label = $order->nota_number ?: $order->order_number;
                $realDate = $order->realizationDate()->toDateString();
                if ((int) $order->customer_id !== (int) $locked->customer_id) {
                    $invalidReasons[] = "Nota {$label} bukan milik rumah sakit pada invoice ini.";
                } elseif ($order->status !== 'delivered') {
                    $statusLabel = $this->supplyOrderStatusLabel((string) $order->status);
                    $invalidReasons[] = "Nota {$label} belum berstatus Terkirim (status saat ini: {$statusLabel}).";
                } elseif ($order->isBillingDisputed()) {
                    $invalidReasons[] = "Nota {$label} masih berselisih: {$order->billing_dispute_reason}.";
                } elseif ($realDate < $start || $realDate > $end) {
                    $invalidReasons[] = "Nota {$label} memiliki tanggal realisasi di luar periode {$locked->periodLabel()}.";
                }
            }

            if ($invalidReasons !== []) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice belum dapat diterbitkan: '.implode(' ', $invalidReasons).' Jalankan Rekap Ulang Draf setelah menyelesaikan atau melepas nota bermasalah.',
                ]);
            }

            $resolvedIssueDate = $issueDate !== null && trim($issueDate) !== ''
                ? Carbon::createFromFormat('!Y-m-d', trim($issueDate))
                : today();
            if ($resolvedIssueDate->lt($lastDelivery)) {
                throw ValidationException::withMessages([
                    'issue_date' => 'Tanggal terbit tidak boleh mendahului pengiriman terakhir pada '.$lastDelivery->format('d/m/Y').'.',
                ]);
            }

            foreach ($orders as $order) {
                if (empty($order->nota_number)) {
                    $order->update(['nota_number' => SupplyOrder::generateNotaNumber($customer, $order->nota_category, $order->order_date)]);
                }
            }

            $subtotal = (float) $orders->sum('total_sell_amount');
            $totalAmount = round($subtotal + (float) ($locked->adjustment_amount ?? 0), 2);
            if ($totalAmount < 0) {
                throw ValidationException::withMessages(['invoice' => 'Total tagihan tidak boleh bernilai negatif. Periksa kembali koreksi tagihan.']);
            }

            $termDays = max(0, (int) ($customer->payment_term_days ?? 30));
            $dueDate = $resolvedIssueDate->copy()->addDays($termDays);

            $updates = [
                'status' => MonthlyInvoice::STATUS_ISSUED,
                'issue_date' => $resolvedIssueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'payment_term_days' => $termDays,
                'nota_count' => $orders->count(),
                'total_amount' => $totalAmount,
                'issued_at' => now(),
                'issued_by' => $actor->id,
                'audit_trail' => $locked->appendAudit(
                    'issued',
                    $actor,
                    "Invoice diterbitkan ({$orders->count()} nota, jatuh tempo {$dueDate->toDateString()}, termin {$termDays} hari). Piutang tercatat.",
                    ['total_amount' => $totalAmount, 'issue_date' => $resolvedIssueDate->toDateString(), 'due_date' => $dueDate->toDateString()],
                ),
            ];

            if ($notes !== null) {
                $updates['notes'] = trim($notes) !== '' ? trim($notes) : null;
            }

            $locked->update($updates);

            return ['invoice' => $locked->fresh(['customer', 'supplyOrders.items']), 'changed' => true];
        });
    }

    /**
     * Tandai invoice yang sudah diterbitkan sebagai Terkirim (setelah pengiriman manual WA/dokumen).
     *
     * @return array{invoice: MonthlyInvoice, changed: bool}
     */
    public function markSent(MonthlyInvoice $monthlyInvoice, User $actor, ?string $sentNote = null): array
    {
        return DB::transaction(function () use ($monthlyInvoice, $actor, $sentNote): array {
            $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);
            if ($locked->isDraft()) {
                throw ValidationException::withMessages(['invoice' => 'Terbitkan invoice terlebih dahulu sebelum menandai terkirim.']);
            }

            if ($locked->status === MonthlyInvoice::STATUS_SENT || $locked->isPaid()) {
                return ['invoice' => $locked, 'changed' => false];
            }

            $detail = 'Invoice ditandai terkirim ke rumah sakit.';
            if ($sentNote !== null && trim($sentNote) !== '') {
                $detail .= ' Catatan: '.trim($sentNote);
            }

            $locked->update([
                'status' => MonthlyInvoice::STATUS_SENT,
                'sent_at' => now(),
                'sent_by' => $actor->id,
                'audit_trail' => $locked->appendAudit('sent', $actor, $detail),
            ]);

            return ['invoice' => $locked->fresh(), 'changed' => true];
        });
    }

    /**
     * Catat koreksi tagihan (+/-) dengan jejak audit tanpa menimpa nilai nota asli.
     *
     * @return array{invoice: MonthlyInvoice, applied: bool}
     */
    public function recordCorrection(MonthlyInvoice $monthlyInvoice, float $deltaAmount, string $reason, User $actor, ?string $operationId = null): array
    {
        $cleanDelta = round($deltaAmount, 2);
        if (abs($cleanDelta) < 0.01) {
            throw ValidationException::withMessages(['delta_amount' => 'Nominal koreksi tidak boleh nol.']);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan koreksi tagihan wajib diisi.']);
        }

        $cleanOpId = $operationId !== null ? trim($operationId) : '';
        if ($cleanOpId === '') {
            throw ValidationException::withMessages(['operation_id' => 'ID operasi koreksi wajib disertakan untuk mencegah duplikasi.']);
        }

        return DB::transaction(function () use ($monthlyInvoice, $cleanDelta, $cleanReason, $actor, $cleanOpId): array {
            $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);

            foreach (is_array($locked->audit_trail) ? $locked->audit_trail : [] as $entry) {
                if (($entry['type'] ?? null) === 'correction' && ($entry['operation_id'] ?? null) === $cleanOpId) {
                    $prevDelta = round((float) ($entry['delta_amount'] ?? 0), 2);
                    $prevReason = trim((string) ($entry['reason'] ?? ''));

                    if (number_format($prevDelta, 2, '.', '') === number_format($cleanDelta, 2, '.', '') && $prevReason === $cleanReason) {
                        return ['invoice' => $locked, 'applied' => false];
                    }

                    throw ValidationException::withMessages([
                        'operation_id' => 'ID operasi koreksi sudah digunakan untuk nominal atau alasan berbeda. Muat ulang formulir untuk koreksi baru.',
                    ]);
                }
            }

            if ($locked->isPaid()) {
                throw ValidationException::withMessages(['invoice' => 'Invoice yang sudah Lunas tidak dapat dikoreksi lagi.']);
            }

            $normalizedReason = Str::lower(Str::squish($cleanReason));
            foreach (is_array($locked->audit_trail) ? $locked->audit_trail : [] as $entry) {
                if (($entry['type'] ?? null) === 'correction'
                    && round((float) ($entry['delta_amount'] ?? 0), 2) === $cleanDelta
                    && Str::lower(Str::squish((string) ($entry['reason'] ?? ''))) === $normalizedReason) {
                    throw ValidationException::withMessages([
                        'reason' => 'Koreksi dengan nominal dan alasan ini sudah tercatat. Periksa riwayat koreksi sebelum melanjutkan.',
                    ]);
                }
            }

            $previousTotal = round((float) $locked->total_amount, 2);
            $newAdjustment = round((float) ($locked->adjustment_amount ?? 0) + $cleanDelta, 2);
            $newTotal = round($locked->notaSubtotal() + $newAdjustment, 2);

            if ($newTotal < 0) {
                throw ValidationException::withMessages(['delta_amount' => 'Total tagihan setelah koreksi tidak boleh bernilai negatif.']);
            }

            $signedDelta = ($cleanDelta > 0 ? '+' : '-').'Rp '.number_format(abs($cleanDelta), 0, ',', '.');
            $meta = [
                'delta_amount' => $cleanDelta,
                'previous_total' => $previousTotal,
                'new_total' => $newTotal,
                'reason' => $cleanReason,
            ];
            if ($cleanOpId !== null) {
                $meta['operation_id'] = $cleanOpId;
            }

            $locked->update([
                'adjustment_amount' => $newAdjustment,
                'total_amount' => $newTotal,
                'audit_trail' => $locked->appendAudit(
                    'correction',
                    $actor,
                    "Koreksi tagihan {$signedDelta}: {$cleanReason}",
                    $meta,
                ),
            ]);

            return ['invoice' => $locked->fresh(), 'applied' => true];
        });
    }

    /**
     * Simpan bukti transfer secara privat tanpa mengubah status invoice menjadi Lunas.
     */
    public function attachPaymentProof(MonthlyInvoice $monthlyInvoice, UploadedFile $file, User $actor): MonthlyInvoice
    {
        $stored = $this->storePrivateProof($monthlyInvoice->id, $file);
        $oldPath = null;

        try {
            $updated = DB::transaction(function () use ($monthlyInvoice, $actor, $stored, &$oldPath): MonthlyInvoice {
                $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);
                if ($locked->isDraft()) {
                    throw ValidationException::withMessages(['invoice' => 'Terbitkan invoice terlebih dahulu sebelum melampirkan bukti transfer.']);
                }

                if ($locked->isPaid()) {
                    throw ValidationException::withMessages(['invoice' => 'Invoice yang sudah Lunas tidak dapat diubah bukti pembayarannya.']);
                }

                $oldPath = $locked->payment_proof_path;

                $locked->update([
                    'payment_proof_path' => $stored['path'],
                    'payment_proof_name' => $stored['name'],
                    'audit_trail' => $locked->appendAudit(
                        'proof_uploaded',
                        $actor,
                        "Bukti pembayaran ({$stored['name']}) diunggah ke penyimpanan privat. Status invoice tidak otomatis menjadi Lunas.",
                    ),
                ]);

                return $locked->fresh();
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored['path']);
            throw $e;
        }

        if ($oldPath !== null && $oldPath !== $stored['path']) {
            Storage::disk('local')->delete($oldPath);
        }

        return $updated;
    }

    /**
     * Verifikasi dana masuk dan catat pelunasan secara idempoten (tolak nominal tidak cocok).
     *
     * @param  array{paid_date: string, paid_amount: float|int|string, payment_reference?: ?string}  $data
     * @return array{invoice: MonthlyInvoice, outcome: 'paid'|'already_paid'|'mismatch', message: string}
     */
    public function recordPayment(MonthlyInvoice $monthlyInvoice, array $data, User $actor, ?UploadedFile $proofFile = null): array
    {
        $storedProof = $proofFile !== null ? $this->storePrivateProof($monthlyInvoice->id, $proofFile) : null;
        $oldProofPath = null;

        try {
            $result = DB::transaction(function () use ($monthlyInvoice, $data, $actor, $storedProof, &$oldProofPath): array {
                $locked = MonthlyInvoice::query()->lockForUpdate()->findOrFail($monthlyInvoice->id);
                if ($locked->isDraft()) {
                    throw ValidationException::withMessages(['invoice' => 'Terbitkan invoice terlebih dahulu sebelum mencatat pelunasan.']);
                }

                if ($locked->status === MonthlyInvoice::STATUS_ISSUED) {
                    throw ValidationException::withMessages(['invoice' => 'Tandai invoice sebagai Terkirim terlebih dahulu sebelum mencatat pelunasan.']);
                }

                if ($locked->isPaid()) {
                    if ($storedProof !== null) {
                        Storage::disk('local')->delete($storedProof['path']);
                    }

                    return [
                        'invoice' => $locked,
                        'outcome' => 'already_paid',
                        'message' => "Invoice {$locked->invoice_number} sudah berstatus Lunas.",
                    ];
                }

                $paidDate = trim((string) $data['paid_date']);
                $issueDateStr = $locked->issue_date?->toDateString();
                if ($issueDateStr !== null && $paidDate < $issueDateStr) {
                    throw ValidationException::withMessages([
                        'paid_date' => "Tanggal bayar ({$paidDate}) tidak boleh mendahului tanggal terbit invoice ({$issueDateStr}).",
                    ]);
                }

                $proofUpdates = [];
                if ($storedProof !== null) {
                    $oldProofPath = $locked->payment_proof_path;
                    $proofUpdates = [
                        'payment_proof_path' => $storedProof['path'],
                        'payment_proof_name' => $storedProof['name'],
                    ];
                }

                $received = round((float) $data['paid_amount'], 2);
                $expected = round((float) $locked->total_amount, 2);
                $diff = round($received - $expected, 2);

                if (abs($diff) >= 0.01) {
                    $receivedFmt = number_format($received, 0, ',', '.');
                    $expectedFmt = number_format($expected, 0, ',', '.');
                    $diffFmt = ($diff > 0 ? '+' : '-').'Rp '.number_format(abs($diff), 0, ',', '.');
                    $note = "Dana diterima Rp {$receivedFmt} tidak sesuai total tagihan Rp {$expectedFmt} (selisih {$diffFmt}). Invoice tetap belum lunas untuk pemeriksaan.";

                    $locked->update(array_merge($proofUpdates, [
                        'payment_check_note' => $note,
                        'audit_trail' => $locked->appendAudit(
                            'payment_mismatch',
                            $actor,
                            $note,
                            ['received_amount' => $received, 'expected_amount' => $expected, 'diff' => $diff],
                        ),
                    ]));

                    return [
                        'invoice' => $locked->fresh(),
                        'outcome' => 'mismatch',
                        'message' => $note,
                    ];
                }

                $reference = isset($data['payment_reference']) && trim((string) $data['payment_reference']) !== ''
                    ? trim((string) $data['payment_reference'])
                    : null;

                $detail = 'Pelunasan terverifikasi sebesar Rp '.number_format($expected, 0, ',', '.')." pada tanggal bayar {$paidDate}.";
                if ($reference !== null) {
                    $detail .= " Ref: {$reference}.";
                }

                $locked->update(array_merge($proofUpdates, [
                    'status' => MonthlyInvoice::STATUS_PAID,
                    'paid_at' => now(),
                    'paid_date' => $paidDate,
                    'paid_amount' => $expected,
                    'paid_by' => $actor->id,
                    'payment_reference' => $reference,
                    'payment_check_note' => null,
                    'audit_trail' => $locked->appendAudit(
                        'paid',
                        $actor,
                        $detail,
                        ['paid_amount' => $expected, 'paid_date' => $paidDate],
                    ),
                ]));

                return [
                    'invoice' => $locked->fresh(),
                    'outcome' => 'paid',
                    'message' => "Invoice {$locked->invoice_number} ditandai Lunas dan piutang diperbarui.",
                ];
            });
        } catch (Throwable $e) {
            if ($storedProof !== null) {
                Storage::disk('local')->delete($storedProof['path']);
            }
            throw $e;
        }

        if ($oldProofPath !== null && $storedProof !== null && $oldProofPath !== $storedProof['path']) {
            Storage::disk('local')->delete($oldProofPath);
        }

        return $result;
    }

    /**
     * @param  array{billing_period: string, start: string, end: string, is_custom: bool}  $window
     */
    private function createDraftWithUniqueNumber(
        int $customerId,
        array $window,
        string $issueDate,
        string $dueDate,
        int $termDays,
        float $total,
        int $notaCount,
        ?string $notes,
        ?User $actor,
    ): MonthlyInvoice {
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                return DB::transaction(static function () use ($customerId, $window, $issueDate, $dueDate, $termDays, $total, $notaCount, $notes, $actor): MonthlyInvoice {
                    $invoice = new MonthlyInvoice([
                        'invoice_number' => MonthlyInvoice::generateInvoiceNumber($window['billing_period']),
                        'customer_id' => $customerId,
                        'billing_period' => $window['billing_period'],
                        'period_start' => $window['start'],
                        'period_end' => $window['end'],
                        'issue_date' => $issueDate,
                        'due_date' => $dueDate,
                        'payment_term_days' => $termDays,
                        'status' => MonthlyInvoice::STATUS_DRAFT,
                        'total_amount' => $total,
                        'adjustment_amount' => 0,
                        'nota_count' => $notaCount,
                        'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                        'created_by' => $actor?->id,
                    ]);
                    $invoice->audit_trail = $invoice->appendAudit(
                        'draft_created',
                        $actor,
                        "Draf invoice disiapkan dari {$notaCount} nota terealisasi periode {$invoice->periodLabel()}.",
                        ['nota_count' => $notaCount, 'total_amount' => $total],
                    );
                    $invoice->save();

                    return $invoice;
                });
            } catch (QueryException $e) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                $isUniqueViolation = in_array($sqlState, ['23000', '23505'], true);
                if (! $isUniqueViolation || $attempts >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @return array{path: string, name: string}
     */
    private function storePrivateProof(int $invoiceId, UploadedFile $file): array
    {
        $extension = strtolower((string) ($file->guessExtension() ?: $file->extension()));
        if (! in_array($extension, self::ALLOWED_PROOF_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['payment_proof' => 'Format bukti transfer harus PDF, JPG, JPEG, PNG, atau WEBP.']);
        }

        $filename = sprintf('invoice-%d-%s.%s', $invoiceId, Str::uuid()->toString(), $extension);
        $path = $file->storeAs('payment-proofs', $filename, 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['payment_proof' => 'Gagal menyimpan file bukti transfer secara privat.']);
        }

        $originalName = trim(basename(str_replace('\\', '/', (string) $file->getClientOriginalName())));
        $safeName = $originalName !== '' ? Str::limit($originalName, 200, '') : $filename;

        return [
            'path' => $path,
            'name' => $safeName,
        ];
    }

    private function supplyOrderStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Konfirmasi',
            'confirmed' => 'Siap Disiapkan',
            'preparing' => 'Sedang Disiapkan',
            'delivered' => 'Terkirim',
            'cancelled' => 'Dibatalkan',
            default => $status,
        };
    }
}
