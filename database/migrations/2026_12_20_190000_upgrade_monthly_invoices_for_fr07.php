<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('monthly_invoices', 'payment_term_days')) {
                $table->unsignedSmallInteger('payment_term_days')->nullable()->after('due_date');
            }

            if (! Schema::hasColumn('monthly_invoices', 'adjustment_amount')) {
                $table->decimal('adjustment_amount', 15, 2)->default(0)->after('total_amount');
            }

            if (! Schema::hasColumn('monthly_invoices', 'issued_at')) {
                $table->timestamp('issued_at')->nullable()->after('nota_count');
            }

            if (! Schema::hasColumn('monthly_invoices', 'issued_by')) {
                $table->foreignId('issued_by')->nullable()->after('issued_at')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('monthly_invoices', 'sent_at')) {
                $table->timestamp('sent_at')->nullable()->after('issued_by');
            }

            if (! Schema::hasColumn('monthly_invoices', 'sent_by')) {
                $table->foreignId('sent_by')->nullable()->after('sent_at')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('monthly_invoices', 'paid_date')) {
                $table->date('paid_date')->nullable()->after('paid_at');
            }

            if (! Schema::hasColumn('monthly_invoices', 'paid_amount')) {
                $table->decimal('paid_amount', 15, 2)->nullable()->after('paid_date');
            }

            if (! Schema::hasColumn('monthly_invoices', 'paid_by')) {
                $table->foreignId('paid_by')->nullable()->after('paid_amount')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('monthly_invoices', 'payment_reference')) {
                $table->string('payment_reference', 120)->nullable()->after('paid_by');
            }

            if (! Schema::hasColumn('monthly_invoices', 'payment_proof_path')) {
                $table->string('payment_proof_path', 255)->nullable()->after('payment_reference');
            }

            if (! Schema::hasColumn('monthly_invoices', 'payment_proof_name')) {
                $table->string('payment_proof_name', 255)->nullable()->after('payment_proof_path');
            }

            if (! Schema::hasColumn('monthly_invoices', 'payment_check_note')) {
                $table->text('payment_check_note')->nullable()->after('payment_proof_name');
            }

            if (! Schema::hasColumn('monthly_invoices', 'audit_trail')) {
                $table->json('audit_trail')->nullable()->after('notes');
            }

            $table->index(['status', 'due_date'], 'monthly_invoices_status_due_date_idx');
        });

        Schema::table('supply_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('supply_orders', 'billing_dispute_reason')) {
                $table->string('billing_dispute_reason', 255)->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('supply_orders', 'billing_dispute_reason')) {
                $table->dropColumn('billing_dispute_reason');
            }
        });

        Schema::table('monthly_invoices', function (Blueprint $table): void {
            $table->dropIndex('monthly_invoices_status_due_date_idx');

            foreach (['issued_by', 'sent_by', 'paid_by'] as $fk) {
                if (Schema::hasColumn('monthly_invoices', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }

            $columns = array_values(array_filter([
                'payment_term_days',
                'adjustment_amount',
                'issued_at',
                'sent_at',
                'paid_date',
                'paid_amount',
                'payment_reference',
                'payment_proof_path',
                'payment_proof_name',
                'payment_check_note',
                'audit_trail',
            ], static fn (string $col): bool => Schema::hasColumn('monthly_invoices', $col)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
