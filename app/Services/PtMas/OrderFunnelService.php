<?php

namespace App\Services\PtMas;

use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;

class OrderFunnelService
{
    /**
     * Satu PO dapat dipecah per peruntukan. Tahap selesai setelah seluruh
     * bagiannya selesai, termasuk bila invoice terbit pada bulan berikutnya.
     *
     * @return list<array{label:string,count:int,conversion_percent:?float,lead_hours:?float}>
     */
    public function forPeriod(string $period, ?int $customerId): array
    {
        $start = Carbon::parse($period.'-01')->startOfDay();
        $end = $start->copy()->addMonth();
        $now = now();
        $orders = OrderIntake::query()
            ->from('order_intakes as po')
            ->leftJoin('supply_orders as so', static function (JoinClause $join): void {
                $join->on(static function (JoinClause $keys): void {
                    $keys->on('so.intake_id', '=', 'po.id')
                        ->orOn(static function (JoinClause $legacy): void {
                            $legacy->whereNull('so.intake_id')->on('so.id', '=', 'po.supply_order_id');
                        });
                })->whereNull('so.deleted_at');
            })
            ->leftJoin('monthly_invoices as inv', static function (JoinClause $join): void {
                $join->on('inv.id', '=', 'so.monthly_invoice_id')->on('inv.customer_id', '=', 'so.customer_id');
            })
            ->where('po.status', '!=', 'customer_draft')
            ->where('po.created_at', '<', $end)
            ->where('po.created_at', '<=', $now)
            ->where(function ($query) use ($start): void {
                $query->where('po.created_at', '>=', $start)
                    ->orWhere(function ($portal) use ($start): void {
                        $portal->where('po.updated_at', '>=', $start)
                            ->whereNotNull('po.parsed_payload->submitted_at');
                    });
            })
            ->when($customerId !== null, fn ($query) => $query->where('po.customer_id', $customerId))
            ->select(['po.id', 'po.status', 'po.created_at', 'po.parsed_payload->submitted_at as submitted_at', 'po.approved_at', 'so.status as fulfillment',
                'so.confirmed_at', 'so.delivered_at', 'so.nota_number', 'inv.status as billing', 'inv.issued_at', 'inv.paid_at'])
            ->orderBy('po.id')
            ->toBase()->cursor()->chunkWhile(fn ($row, $key, $chunk) => $row->id === $chunk->first()->id);

        $labels = ['PO masuk', 'Disetujui', 'Terkirim', 'Nota final', 'Invoice terbit', 'Lunas'];
        $counts = $hours = $samples = array_fill(0, count($labels), 0);
        foreach ($orders as $parts) {
            $po = $parts->first();
            $submitted = OrderIntake::submissionTime($po->submitted_at) ?? Carbon::parse($po->created_at);
            if ($submitted->lt($start) || $submitted->gte($end) || $submitted->gt($now)) {
                continue;
            }
            $counts[0]++;
            if ($po->status !== 'approved') {
                continue;
            }

            $stages = [
                1 => true,
                2 => $parts->every(fn ($part) => $part->fulfillment === 'delivered'),
                3 => $parts->every(fn ($part) => filled($part->nota_number)),
                4 => $parts->every(fn ($part) => in_array($part->billing, MonthlyInvoice::FINAL_STATUSES, true)),
                5 => $parts->every(fn ($part) => $part->billing === MonthlyInvoice::STATUS_PAID),
            ];
            $latest = static fn (string $field): ?string => $parts->contains(fn ($part) => $part->$field === null)
                ? null : $parts->max($field);
            $times = [$submitted->toDateTimeString(), $po->approved_at ?? $latest('confirmed_at'),
                $latest('delivered_at'), $latest('delivered_at'), $latest('issued_at'), $latest('paid_at')];

            foreach ($stages as $index => $complete) {
                if (! $complete) {
                    break;
                }
                $counts[$index]++;
                // Nota terbit bersama realisasi, tanpa timestamp terpisah.
                if ($index === 3 || ! $times[$index] || ! $times[$index - 1]) {
                    continue;
                }
                $seconds = strtotime($times[$index]) - strtotime($times[$index - 1]);
                if ($seconds >= 0) {
                    $hours[$index] += $seconds / 3600;
                    $samples[$index]++;
                }
            }
        }

        $result = [];
        foreach ($labels as $index => $label) {
            $base = $counts[$index - 1] ?? 0;
            $result[] = [
                'label' => $label,
                'count' => $counts[$index],
                'conversion_percent' => $base ? round(100 * $counts[$index] / $base, 2) : null,
                'lead_hours' => $samples[$index] ? round($hours[$index] / $samples[$index], 2) : null,
            ];
        }

        return $result;
    }
}
