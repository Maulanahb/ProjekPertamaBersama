<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $query = Customer::query();

        if ($request->filled('search')) {
            $search = strtolower($request->string('search')->trim());
            $query->where(function ($q) use ($search): void {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(nota_code) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(city) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(phone) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(address) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(notes) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $allowedSorts = ['name', 'is_active', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $customers = $query
            ->orderBy($sort, $dir)
            ->orderBy('id', 'asc')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Customer $customer): array => $this->serializeCustomer($customer));

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'status' => (string) $request->query('status', ''),
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        return Inertia::render('Customers/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);
        $data['payment_term_days'] ??= 30;

        $customer = Customer::create($data);

        return redirect()
            ->route('customers.index', ['search' => $customer->name])
            ->with('success', "Data rumah sakit / klien \"{$customer->name}\" berhasil ditambahkan.");
    }

    /**
     * Display the specified resource.
     */
    public function show(Customer $customer): InertiaResponse
    {
        $activePeriod = DB::table('price_periods')
            ->whereNotNull('published_at')
            ->where('customer_id', $customer->id)
            ->orderByDesc('starts_on')
            ->first();

        $contractPrices = [];
        if ($activePeriod) {
            $decoded = json_decode((string) $activePeriod->prices, true) ?: [];
            foreach ($decoded as $ingredientId => $entry) {
                $contractPrices[] = [
                    'ingredient_id' => (int) $ingredientId,
                    'name' => (string) ($entry['name'] ?? ''),
                    'unit' => (string) ($entry['unit'] ?? ''),
                    'price' => (float) ($entry['price'] ?? 0),
                ];
            }
            usort($contractPrices, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        }

        return Inertia::render('Customers/Show', [
            'customer' => $this->serializeCustomer($customer),
            'activePricePeriod' => $activePeriod ? [
                'id' => (int) $activePeriod->id,
                'starts_on' => (string) $activePeriod->starts_on,
                'ends_on' => (string) $activePeriod->ends_on,
                'items_count' => count($contractPrices),
            ] : null,
            'contractPrices' => $contractPrices,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer): InertiaResponse
    {
        return Inertia::render('Customers/Edit', [
            'customer' => $this->serializeCustomer($customer),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $originalName = $customer->name;
        $data = $request->validated();
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : $customer->is_active;
        $data['payment_term_days'] ??= $customer->payment_term_days;

        $customer->update($data);

        $redirectParams = $customer->name !== $originalName
            ? ['search' => $customer->name]
            : [];

        return redirect()
            ->route('customers.index', $redirectParams)
            ->with('success', "Data rumah sakit / klien \"{$customer->name}\" berhasil diperbarui.");
    }

    /**
     * Toggle active status of the specified customer.
     */
    public function toggleStatus(Customer $customer): RedirectResponse
    {
        $newStatus = ! $customer->is_active;
        $customer->update(['is_active' => $newStatus]);

        $statusText = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Status rumah sakit / klien \"{$customer->name}\" berhasil {$statusText}.");
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        // Periksa apakah rumah sakit/klien sudah memiliki transaksi supply order / invoice
        $hasSupplyOrders = Schema::hasTable('supply_orders')
            && DB::table('supply_orders')->where('customer_id', $customer->id)->exists();

        $hasInvoices = Schema::hasTable('monthly_invoices')
            && DB::table('monthly_invoices')->where('customer_id', $customer->id)->exists();

        if ($hasSupplyOrders || $hasInvoices) {
            $customer->update(['is_active' => false]);

            return redirect()
                ->route('customers.index')
                ->with('success', "Rumah sakit / klien \"{$customer->name}\" telah memiliki riwayat supply order/invoice sehingga statusnya dinonaktifkan (data riwayat transaksi tetap terjaga).");
        }

        $name = $customer->name;
        $customer->delete();

        return redirect()
            ->route('customers.index')
            ->with('success', "Rumah sakit / klien \"{$name}\" berhasil dihapus.");
    }

    /**
     * Serialisasi eksplisit atribut Customer untuk dikirim ke halaman React Inertia.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     city: string|null,
     *     nota_code: string|null,
     *     nota_categories: array<int, string>,
     *     preferred_intake_channel: string,
     *     payment_term_days: int,
     *     phone: string|null,
     *     email: string|null,
     *     address: string|null,
     *     notes: string|null,
     *     is_active: bool,
     *     created_at_formatted: string|null
     * }
     */
    private function serializeCustomer(Customer $customer): array
    {
        return [
            'id' => (int) $customer->getKey(),
            'name' => $customer->name,
            'city' => $customer->city,
            'nota_code' => $customer->nota_code,
            'nota_categories' => $customer->nota_categories ?? [],
            'preferred_intake_channel' => $customer->preferred_intake_channel ?? 'manual',
            'payment_term_days' => (int) ($customer->payment_term_days ?? 30),
            'phone' => $customer->phone,
            'email' => $customer->email,
            'address' => $customer->address,
            'notes' => $customer->notes,
            'is_active' => $customer->isActive(),
            'created_at_formatted' => $customer->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
        ];
    }
}
