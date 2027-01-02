<?php

namespace App\Services\PtMas;

use App\Models\Ingredient;
use App\Models\SupplyOrder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderRevisionService
{
    public function editable(SupplyOrder $order): bool
    {
        return in_array($order->status, ['pending', 'confirmed', 'preparing'], true) && ! $order->monthly_invoice_id && ! $order->delivered_at;
    }

    public function history(SupplyOrder $order): Builder
    {
        return DB::table('order_revisions')->where('supply_order_id', $order->id);
    }

    public function version(SupplyOrder $order): int
    {
        return 1 + $this->history($order)->where('status', 'approved')->count();
    }

    public function catalog(SupplyOrder $order): array
    {
        $periods = $order->items->pluck('price_period_id')->filter()->unique();
        if ($periods->count() > 1) {
            return [];
        }
        $prices = $periods->isEmpty()
            ? PricePeriodService::pricesOn($order->order_date->toDateString(), (int) $order->customer_id)
            : json_decode(DB::table('price_periods')->whereNotNull('published_at')->where('id', $periods->first())->value('prices') ?? '[]', true, 512, JSON_THROW_ON_ERROR);

        return Ingredient::where('is_active', true)->whereIn('id', array_keys($prices))
            ->whereNotIn('id', $order->items->pluck('ingredient_id')->filter())->orderBy('name')->get(['id', 'name', 'unit'])
            ->filter(fn (Ingredient $i): bool => UnitNormalizer::normalize($i->unit) === UnitNormalizer::normalize($prices[$i->id]['unit']))
            ->map(fn (Ingredient $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'price' => (float) $prices[$i->id]['price']])->keyBy('id')->all();
    }

    public function view(SupplyOrder $order, bool $admin): array
    {
        $files = $admin ? DB::table('operational_evidence')->where('kind', 'revision')->whereIn('record_id', $this->history($order)->select('id'))->pluck('id', 'record_id') : [];
        $entries = $this->history($order)->latest('id')->get();
        $actors = $admin ? DB::table('users')->whereIn('id', $entries->pluck('decided_by')->filter()->unique())->pluck('name', 'id') : [];
        $history = $entries->map(function (object $entry) use ($admin, $files, $actors): array {
            $row = (array) $entry;
            $row['evidence_id'] = $files[$entry->id] ?? null;
            $row['changes'] = json_decode($entry->changes, true, 512, JSON_THROW_ON_ERROR);
            if ($admin) {
                $row['decision_actor'] = $actors[$entry->decided_by] ?? null;
            } else {
                unset($row['requested_by'],$row['decided_by']);
            }

            return $row;
        });
        $editable = $this->editable($order);
        $periodIds = $order->items->pluck('price_period_id')->filter()->unique()->values();
        $periodMeta = null;
        if ($periodIds->count() === 1) {
            $periodRow = DB::table('price_periods')
                ->where('id', $periodIds->first())
                ->first(['id', 'customer_id', 'starts_on', 'ends_on']);
            if ($periodRow) {
                $periodMeta = [
                    'id' => (int) $periodRow->id,
                    'starts_on' => (string) $periodRow->starts_on,
                    'ends_on' => (string) $periodRow->ends_on,
                    'scope' => $periodRow->customer_id !== null ? 'customer' : 'global',
                ];
            }
        } elseif ($periodIds->isEmpty()) {
            try {
                $quote = PricePeriodService::quote($order->order_date->toDateString(), (int) $order->customer_id);
                $periodMeta = [
                    'id' => $quote->id,
                    'starts_on' => (string) $quote->startsOn,
                    'ends_on' => (string) $quote->endsOn,
                    'scope' => $quote->scope,
                ];
            } catch (ValidationException) {
                $periodMeta = null;
            }
        }

        return [
            'admin' => $admin, 'editable' => $editable, 'history' => $history,
            'version' => 1 + $history->where('status', 'approved')->count(),
            'po' => $order->external_po_number ?: ($order->intake?->parsed_payload['po_number'] ?? $order->order_number),
            'order_date' => $order->order_date->toDateString(),
            'delivery_date' => $order->delivery_date->toDateString(),
            'current_total' => round((float) $order->items->sum(static fn ($item): float => round((float) $item->quantity * (float) $item->unit_sell_price, 2)), 2),
            'price_period' => $periodMeta,
            'catalog' => $editable ? array_values($this->catalog($order)) : [],
            'lines' => $order->items->map(fn ($item): array => ['id' => $item->id, 'name' => $item->raw_item_name, 'unit' => $item->unit, 'quantity' => (float) $item->quantity, 'price' => (float) $item->unit_sell_price])->values(),
        ];
    }

    public function preview(SupplyOrder $order, array $changes): array
    {
        $lines = $order->items->keyBy('id');
        $catalog = $this->catalog($order);
        $result = [];
        $remaining = $lines->count();
        foreach ($changes as $change) {
            $id = (int) $change['line'];
            $action = $change['action'];
            $line = $lines->get($id);
            $new = $catalog[-$id] ?? null;
            if ((! $line && (! $new || $action !== 'add')) || isset($result[$id])) {
                throw ValidationException::withMessages(['revision' => 'Periksa barang, harga periode PO dan baris ganda.']);
            }
            $old = (float) ($line?->quantity ?? 0);
            $qty = (float) ($change['quantity'] ?? 0);
            $after = round(match ($action) {
                'add' => $old + $qty,'subtract' => $old - $qty,'set' => $qty,'cancel' => 0,
            }, 3);
            if (($action !== 'cancel' && ($qty <= 0 || $after <= 0)) || $after > 9999999.999 || $after === $old) {
                throw ValidationException::withMessages(['revision' => 'Jumlah akhir harus positif dan berubah. Pilih Batalkan untuk menghapus satu barang.']);
            }
            $remaining += ! $line ? 1 : ($after == 0 ? -1 : 0);
            $price = (float) ($line?->unit_sell_price ?? $new['price']);
            $result[$id] = ['line' => $id, 'action' => $action, 'quantity' => $qty, 'name' => $line?->raw_item_name ?? $new['name'], 'unit' => $line?->unit ?? $new['unit'], 'old' => $old, 'after' => $after, 'delta' => round($after - $old, 3), 'price' => $price, 'difference' => round(round($after * $price, 2) - round($old * $price, 2), 2)];
        }
        if (! $remaining) {
            throw ValidationException::withMessages(['revision' => 'Minimal satu barang harus tetap ada dalam PO.']);
        }

        return array_values($result);
    }

    public function apply(SupplyOrder $order, array $changes): void
    {
        if ($this->preview($order, $changes) != $changes) {
            throw ValidationException::withMessages(['revision' => 'Data pesanan atau harga berubah. Tolak dan ajukan kembali.']);
        }
        foreach ($changes as $row) {
            $qty = $row['after'];
            $line = $order->items->find($row['line']);
            if ($qty == 0) {
                $line->delete();

                continue;
            }
            if (! $line) {
                $ingredient = Ingredient::findOrFail(-$row['line']);
                $line = $order->items()->make([
                    'ingredient_id' => $ingredient->id, 'price_period_id' => $order->items->pluck('price_period_id')->filter()->first() ?? PricePeriodService::quote($order->order_date->toDateString(), (int) $order->customer_id)->id,
                    'raw_item_name' => $row['name'], 'unit' => $row['unit'], 'unit_sell_price' => $row['price'], 'unit_cost_price' => $ingredient->standard_price ?? 0,
                ]);
            }
            if ($line->exists && $line->reserved_quantity > $qty) {
                $line->trimReceiptAllocations($qty);
            }
            $line->reserved_quantity = min((float) $line->reserved_quantity, $qty);
            $line->fill(['quantity' => $qty, 'delivered_quantity' => null, 'subtotal_sell' => round($qty * $row['price'], 2), 'subtotal_cost' => round($qty * $line->unit_cost_price, 2)])->save();
        }
        $order->recalculateTotals();
    }
}
