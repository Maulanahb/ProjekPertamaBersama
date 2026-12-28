<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Supplier;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    private function likeOperator(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    /**
     * Netralkan payload formula spreadsheet (CSV/Excel Formula Injection / DDE) pada nilai sel.
     */
    public static function neutralizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $string = (string) $value;
        if ($string === '' || $string === '-') {
            return $string;
        }

        $trimmedLeft = ltrim($string, " \t\r\n");
        $firstChar = $string[0];
        $firstNonSpace = $trimmedLeft !== '' ? $trimmedLeft[0] : '';

        if (
            in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)
            || in_array($firstNonSpace, ['=', '+', '-', '@'], true)
        ) {
            return "'".$string;
        }

        return $string;
    }

    /**
     * @param  list<mixed>  $row
     * @return list<string>
     */
    public static function sanitizeCsvRow(array $row): array
    {
        return array_map([self::class, 'neutralizeCsvCell'], $row);
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<array-key, list<mixed>>  $rows
     */
    public function downloadExcel(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $headersResponse = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, self::sanitizeCsvRow($headers), ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($handle, self::sanitizeCsvRow($row), ',', '"', '');
            }

            fclose($handle);
        }, 200, $headersResponse);
    }

    /**
     * @param  list<string>  $headers
     * @param  Closure(Model): list<mixed>  $rowMapper
     */
    public function streamCsv(string $filename, Builder $query, array $headers, Closure $rowMapper): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $headers, $rowMapper) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, self::sanitizeCsvRow($headers), ',', '"', '');

            foreach ($query->lazyById(100) as $record) {
                fputcsv($handle, self::sanitizeCsvRow($rowMapper($record)), ',', '"', '');
            }

            fclose($handle);
        }, "{$filename}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    public function customerQuery(?string $search = null): Builder
    {
        $query = Customer::query();
        $like = $this->likeOperator();

        if ($search) {
            $query->where(function (Builder $q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('city', $like, "%{$search}%")
                    ->orWhere('phone', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    public function customerHeaders(): array
    {
        return ['ID', 'Nama Rumah Sakit / Klien', 'Kota', 'No. Telepon', 'Email', 'Alamat', 'Kanal PO Utama', 'TOP (Hari)', 'Status'];
    }

    /**
     * @return list<mixed>
     */
    public function mapCustomer(Customer $c): array
    {
        return [
            $c->id,
            $c->name,
            $c->city ?? '-',
            $c->phone ?? '-',
            $c->email ?? '-',
            $c->address ?? '-',
            strtoupper((string) ($c->preferred_intake_channel ?? 'manual')),
            (int) ($c->payment_term_days ?? 30),
            $c->is_active ? 'Aktif' : 'Non-Aktif',
        ];
    }

    public function exportCustomers(?string $search = null): array
    {
        $headers = $this->customerHeaders();
        $rows = [];
        $data = [];

        foreach ($this->customerQuery($search)->lazyById(100) as $c) {
            $rows[] = $this->mapCustomer($c);
            $data[] = $c;
        }

        return ['headers' => $headers, 'rows' => $rows, 'data' => $data];
    }

    public function ingredientQuery(?string $search = null): Builder
    {
        $query = Ingredient::query();
        $like = $this->likeOperator();

        if ($search) {
            $query->where(function (Builder $q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('category', $like, "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    public function ingredientHeaders(bool $includeBuyPrice = true, bool $includeStock = true, ?bool $includeSellPrice = null): array
    {
        $includeSellPrice ??= $includeBuyPrice;
        $headers = ['ID', 'Nama Bahan (SKU)', 'Kategori', 'Satuan'];
        if ($includeStock) {
            $headers[] = 'Stok Saat Ini';
            $headers[] = 'Stok Minimum';
            $headers[] = 'Status Stok';
        }
        if ($includeSellPrice) {
            $headers[] = 'Harga Jual Kontrak';
        }
        if ($includeBuyPrice) {
            $headers[] = 'Harga Beli Pasar';
        }

        return $headers;
    }

    /**
     * @return list<mixed>
     */
    public function mapIngredient(Ingredient $i, bool $includeBuyPrice = true, bool $includeStock = true, ?bool $includeSellPrice = null): array
    {
        $includeSellPrice ??= $includeBuyPrice;

        $row = [
            $i->id,
            $i->name,
            $i->category ?? 'Umum',
            $i->unit,
        ];

        if ($includeStock) {
            $status = 'Aman';
            if ($i->current_stock <= 0) {
                $status = 'Habis';
            } elseif ($i->current_stock <= $i->minimum_stock) {
                $status = 'Kritis';
            }

            $row[] = number_format((float) $i->current_stock, 2, ',', '.');
            $row[] = number_format((float) $i->minimum_stock, 2, ',', '.');
            $row[] = $status;
        }

        if ($includeSellPrice) {
            $row[] = (float) ($i->selling_price ?? 0) > 0 ? 'Rp '.number_format((float) $i->selling_price, 0, ',', '.') : '-';
        }

        if ($includeBuyPrice) {
            $row[] = (float) ($i->standard_price ?? 0) > 0 ? 'Rp '.number_format((float) $i->standard_price, 0, ',', '.') : '-';
        }

        return $row;
    }

    public function exportIngredients(?string $search = null, bool $includeBuyPrice = true, bool $includeStock = true, ?bool $includeSellPrice = null): array
    {
        $headers = $this->ingredientHeaders($includeBuyPrice, $includeStock, $includeSellPrice);
        $rows = [];
        $data = [];

        foreach ($this->ingredientQuery($search)->lazyById(100) as $i) {
            $rows[] = $this->mapIngredient($i, $includeBuyPrice, $includeStock, $includeSellPrice);
            $data[] = $i;
        }

        return ['headers' => $headers, 'rows' => $rows, 'data' => $data];
    }

    public function supplierQuery(?string $search = null): Builder
    {
        $query = Supplier::query();
        $like = $this->likeOperator();

        if ($search) {
            $query->where(function (Builder $q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('phone', $like, "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    public function supplierHeaders(): array
    {
        return ['ID', 'Nama Vendor / Pasar', 'No. Telepon', 'Email', 'Alamat', 'Catatan', 'Status'];
    }

    /**
     * @return list<mixed>
     */
    public function mapSupplier(Supplier $s): array
    {
        return [
            $s->id,
            $s->name,
            $s->phone ?? '-',
            $s->email ?? '-',
            $s->address ?? '-',
            $s->notes ?? '-',
            $s->is_active ? 'Aktif' : 'Non-Aktif',
        ];
    }

    public function exportSuppliers(?string $search = null): array
    {
        $headers = $this->supplierHeaders();
        $rows = [];
        $data = [];

        foreach ($this->supplierQuery($search)->lazyById(100) as $s) {
            $rows[] = $this->mapSupplier($s);
            $data[] = $s;
        }

        return ['headers' => $headers, 'rows' => $rows, 'data' => $data];
    }
}
