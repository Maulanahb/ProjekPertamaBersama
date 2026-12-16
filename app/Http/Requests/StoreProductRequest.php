<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->isProduksi();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:products,name'],
            'description' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:50'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'calories' => ['required', 'numeric', 'min:0'],
            'protein' => ['required', 'numeric', 'min:0'],
            'fat' => ['required', 'numeric', 'min:0'],
            'carbohydrates' => ['required', 'numeric', 'min:0'],
            'dietary_fiber' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'distinct', 'exists:ingredients,id'],
            'items.*.quantity_per_unit' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama menu / produk',
            'description' => 'deskripsi menu',
            'unit' => 'satuan porsi',
            'selling_price' => 'harga jual',
            'is_active' => 'status aktif',
            'calories' => 'kandungan kalori (kkal)',
            'protein' => 'kandungan protein (gram)',
            'fat' => 'kandungan lemak (gram)',
            'carbohydrates' => 'kandungan karbohidrat (gram)',
            'dietary_fiber' => 'serat pangan (gram)',
            'items' => 'komposisi bahan baku',
            'items.*.ingredient_id' => 'bahan baku',
            'items.*.quantity_per_unit' => 'takaran bahan per porsi',
            'items.*.unit' => 'satuan bahan',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama menu hidangan wajib diisi.',
            'name.unique' => 'Nama menu hidangan sudah terdaftar dalam sistem, silakan gunakan nama lain.',
            'unit.required' => 'Satuan porsi menu hidangan wajib diisi.',
            'selling_price.required' => 'Harga jual menu wajib diisi.',
            'selling_price.numeric' => 'Harga jual harus berupa angka.',
            'selling_price.min' => 'Harga jual tidak boleh bernilai negatif.',
            'is_active.boolean' => 'Status aktif menu harus bernilai aktif atau nonaktif.',
            'calories.required' => 'Kandungan kalori wajib diisi oleh staf produksi.',
            'protein.required' => 'Kandungan protein wajib diisi oleh staf produksi.',
            'fat.required' => 'Kandungan lemak wajib diisi oleh staf produksi.',
            'carbohydrates.required' => 'Kandungan karbohidrat wajib diisi oleh staf produksi.',
            'items.required' => 'Komposisi bahan baku wajib diisi minimal 1 bahan sebelum menyimpan menu baru.',
            'items.min' => 'Komposisi bahan baku wajib diisi minimal 1 bahan sebelum menyimpan menu baru.',
            'items.*.ingredient_id.required' => 'Pilih bahan baku pada setiap baris komposisi resep.',
            'items.*.ingredient_id.distinct' => 'Bahan baku yang sama tidak boleh dipilih lebih dari satu kali dalam satu menu.',
            'items.*.ingredient_id.exists' => 'Bahan baku yang dipilih tidak ditemukan dalam master bahan baku.',
            'items.*.quantity_per_unit.required' => 'Takaran bahan per porsi wajib diisi.',
            'items.*.quantity_per_unit.gt' => 'Takaran bahan per porsi harus lebih besar dari 0.',
            'items.*.unit.required' => 'Satuan takaran bahan wajib diisi.',
        ];
    }
}
