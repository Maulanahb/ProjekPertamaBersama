<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Services\PtMas\PricePeriodService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PricePeriodController extends Controller
{
    public function index(): \Inertia\Response
    {
        return Inertia::render('PricePeriods/Index', [
            'catalog' => Ingredient::where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit', 'selling_price']),
            'periods' => DB::table('price_periods')->latest('id')->get()->map(function (object $row): object {
                $row->prices = json_decode($row->prices, true);

                return $row;
            }),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];

        return response()->json(PricePeriodService::quote($date));
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate(['id' => 'nullable|integer', 'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on', 'prices' => 'required|array', 'prices.*' => 'nullable|numeric|min:0|max:999999999999|decimal:0,2']);
        $prices = [];
        foreach (Ingredient::where('is_active', true)->get(['id', 'name', 'unit']) as $item) {
            $value = $data['prices'][$item->id] ?? null;
            if ($value !== null) {
                $prices[$item->id] = ['name' => $item->name, 'unit' => $item->unit, 'price' => (float) $value];
            }
        }
        if (count($prices) !== count(array_filter($data['prices'], fn (mixed $v): bool => $v !== null))) {
            throw ValidationException::withMessages(['prices' => 'Daftar barang berubah. Muat ulang katalog.']);
        }
        $attributes = ['starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'prices' => json_encode($prices, JSON_THROW_ON_ERROR), 'updated_at' => now()];
        if (isset($data['id'])) {
            abort_unless(DB::table('price_periods')->where('id', $data['id'])->whereNull('published_at')->update($attributes), 409);
        } else {
            DB::table('price_periods')->insert($attributes + ['created_by' => $request->user()->id, 'created_at' => now()]);
        }

        return back()->with('success', 'Draf harga tersimpan.');
    }

    public function publish(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            DB::table('price_periods')->orderBy('id')->lockForUpdate()->get(['id']);
            $row = DB::table('price_periods')->find($id);
            abort_unless($row, 404);
            if ($row->published_at) {
                return;
            }
            $other = DB::table('price_periods')->whereNotNull('published_at')->where('starts_on', '<=', $row->ends_on)->where('ends_on', '>=', $row->starts_on)->first();
            if ($other) {
                throw ValidationException::withMessages(['period' => "Bentrok dengan {$other->starts_on} sampai {$other->ends_on}. Draf tetap tersimpan."]);
            }
            if (! json_decode($row->prices, true)) {
                throw ValidationException::withMessages(['period' => 'Isi setidaknya satu harga sebelum menerbitkan.']);
            }
            DB::table('price_periods')->where('id', $id)->update(['published_at' => now(), 'updated_at' => now()]);
        });

        return back()->with('success', 'Periode harga diterbitkan.');
    }

    public function pdf(int $id): Response
    {
        $row = DB::table('price_periods')->whereNotNull('published_at')->find($id);
        abort_unless($row, 404);

        return Pdf::loadView('pdf.price-period', ['period' => $row, 'prices' => json_decode($row->prices, true)])->download("penawaran-{$row->starts_on}.pdf");
    }
}
