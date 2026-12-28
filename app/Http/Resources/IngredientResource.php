<?php

namespace App\Http\Resources;

use App\Models\Ingredient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ingredient
 */
class IngredientResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canAccessWarehouse = (bool) $user?->canAccessWarehouse();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();

        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category ?? 'Umum',
            'unit' => $this->unit,
            'notes' => $this->notes,
            'is_active' => (bool) $this->is_active,
        ];

        if ($canAccessWarehouse) {
            $data['current_stock'] = (float) $this->current_stock;
            $data['minimum_stock'] = (float) $this->minimum_stock;
            $data['is_low_stock'] = $this->current_stock <= $this->minimum_stock;
        }

        if ($isSuperAdmin) {
            $data['price_per_unit'] = $this->price_per_unit ? (float) $this->price_per_unit : null;
        }

        return $data;
    }
}
