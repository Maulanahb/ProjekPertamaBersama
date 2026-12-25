<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class IndonesianValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_validation_exception_summary_uses_indonesian_plural_phrase(): void
    {
        $validator = Validator::make([], [
            'delta_amount' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'min:3'],
            'paid_amount' => ['required', 'numeric'],
        ]);

        try {
            $validator->validate();
            $this->fail('ValidationException seharusnya dilempar.');
        } catch (ValidationException $exception) {
            $summary = $exception->getMessage();

            $this->assertStringNotContainsString('more error', $summary);
            $this->assertStringContainsString('(dan 2 kesalahan lainnya)', $summary);
            $this->assertStringContainsString('nominal koreksi', strtolower($summary));
            $this->assertStringNotContainsString('delta_amount', $summary);
        }
    }

    public function test_invoice_correction_validation_returns_indonesian_json_without_raw_attribute_names(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $invoice = MonthlyInvoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-VAL-001',
            'billing_period' => now()->format('Y-m'),
            'status' => 'issued',
            'subtotal_amount' => 100000,
            'adjustment_amount' => 0,
            'total_amount' => 100000,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/monthly-invoices/{$invoice->id}/corrections", [
                'delta_amount' => '',
                'reason' => '',
            ]);

        $response->assertUnprocessable();

        $message = (string) $response->json('message');
        $errors = $response->json('errors');

        $this->assertStringNotContainsString('more error', $message);
        $this->assertStringNotContainsString('delta_amount', $message);
        $this->assertStringNotContainsString('reason', $message);
        $this->assertArrayHasKey('delta_amount', $errors);
        $this->assertArrayHasKey('reason', $errors);
        $this->assertStringNotContainsString('delta_amount', implode(' ', $errors['delta_amount']));
        $this->assertStringNotContainsString('reason', implode(' ', $errors['reason']));
    }
}
