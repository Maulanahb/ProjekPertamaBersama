<?php

namespace App\Http\Requests;

use App\Models\MaterialReceipt;

class UpdateMaterialReceiptRequest extends StoreMaterialReceiptRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        /** @var MaterialReceipt|null $receipt */
        $receipt = $this->route('materialReceipt');

        return $receipt !== null && $receipt->isPendingConfirmation();
    }
}
