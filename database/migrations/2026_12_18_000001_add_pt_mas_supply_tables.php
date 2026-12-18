<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'customer_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreignId('customer_id')->nullable()->after('role')->constrained('customers')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('ingredients', 'selling_price')) {
            Schema::table('ingredients', function (Blueprint $table): void {
                $table->decimal('selling_price', 14, 2)->default(0)->after('standard_price');
            });
        }

        if (! Schema::hasColumn('customers', 'city')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->string('city', 100)->nullable()->after('address');
                $table->string('preferred_intake_channel', 30)->default('excel')->after('city');
                $table->unsignedSmallInteger('payment_term_days')->default(30)->after('preferred_intake_channel');
            });
        }

        if (! Schema::hasTable('customer_item_prices')) {
            Schema::create('customer_item_prices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->decimal('contract_price', 14, 2);
                $table->string('effective_period', 7)->default('2026-12');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['customer_id', 'ingredient_id', 'effective_period'], 'cip_customer_item_period_unique');
            });
        }

        if (! Schema::hasTable('customer_item_aliases')) {
            Schema::create('customer_item_aliases', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('alias_name');
                $table->string('normalized_alias');
                $table->string('unit_hint', 50)->nullable();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['customer_id', 'normalized_alias'], 'cia_customer_norm_idx');
            });
        }

        if (! Schema::hasTable('monthly_invoices')) {
            Schema::create('monthly_invoices', function (Blueprint $table): void {
                $table->id();
                $table->string('invoice_number')->unique();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('billing_period', 7);
                $table->date('issue_date');
                $table->date('due_date');
                $table->string('status', 30)->default('issued');
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->unsignedInteger('nota_count')->default(0);
                $table->timestamp('paid_at')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['customer_id', 'billing_period']);
            });
        }

        if (! Schema::hasTable('order_intakes')) {
            Schema::create('order_intakes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('source_type', 30);
                $table->string('parser_engine', 50)->nullable();
                $table->string('external_po_number')->nullable();
                $table->date('delivery_date')->nullable();
                $table->string('original_filename')->nullable();
                $table->string('mime_type', 120)->nullable();
                $table->string('file_path')->nullable();
                $table->string('file_hash', 64)->nullable()->index();
                $table->boolean('is_duplicate')->default(false);
                $table->longText('raw_text')->nullable();
                $table->json('parsed_payload')->nullable();
                $table->string('status', 30)->default('needs_review');
                $table->unsignedBigInteger('supply_order_id')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'status']);
                $table->index(['customer_id', 'external_po_number']);
            });
        }

        if (! Schema::hasTable('supply_orders')) {
            Schema::create('supply_orders', function (Blueprint $table): void {
                $table->id();
                $table->string('order_number')->unique();
                $table->string('nota_number')->nullable()->unique();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('intake_id')->nullable()->constrained('order_intakes')->nullOnDelete();
                $table->foreignId('monthly_invoice_id')->nullable()->constrained('monthly_invoices')->nullOnDelete();
                $table->string('external_po_number')->nullable();
                $table->string('source_type', 30)->default('portal');
                $table->date('order_date');
                $table->date('delivery_date');
                $table->string('status', 30)->default('pending');
                $table->decimal('total_sell_amount', 15, 2)->default(0);
                $table->decimal('total_cost_amount', 15, 2)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['customer_id', 'delivery_date']);
                $table->index(['status', 'delivery_date']);
                $table->index(['customer_id', 'monthly_invoice_id']);
            });
        }

        if (! Schema::hasTable('supply_order_items')) {
            Schema::create('supply_order_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->nullable()->constrained('ingredients')->nullOnDelete();
                $table->string('raw_item_name');
                $table->string('unit', 50);
                $table->decimal('quantity', 10, 3);
                $table->decimal('delivered_quantity', 10, 3)->nullable();
                $table->decimal('po_unit_price', 14, 2)->nullable();
                $table->decimal('unit_sell_price', 14, 2)->default(0);
                $table->decimal('unit_cost_price', 14, 2)->default(0);
                $table->decimal('subtotal_sell', 15, 2)->default(0);
                $table->decimal('subtotal_cost', 15, 2)->default(0);
                $table->boolean('has_price_discrepancy')->default(false);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ingredient_price_logs')) {
            Schema::create('ingredient_price_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->string('price_type', 30);
                $table->decimal('old_price', 14, 2)->default(0);
                $table->decimal('new_price', 14, 2)->default(0);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason')->nullable();
                $table->timestamp('recorded_at')->useCurrent();
                $table->timestamps();

                $table->index(['ingredient_id', 'price_type', 'recorded_at'], 'ipl_ing_type_time_idx');
            });
        }

        if (! Schema::hasTable('operational_expenses')) {
            Schema::create('operational_expenses', function (Blueprint $table): void {
                $table->id();
                $table->date('expense_date');
                $table->string('category', 40);
                $table->string('description');
                $table->decimal('amount', 15, 2);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['expense_date', 'category']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_expenses');
        Schema::dropIfExists('ingredient_price_logs');
        Schema::dropIfExists('supply_order_items');
        Schema::dropIfExists('supply_orders');
        Schema::dropIfExists('order_intakes');
        Schema::dropIfExists('monthly_invoices');
        Schema::dropIfExists('customer_item_aliases');
        Schema::dropIfExists('customer_item_prices');

        if (Schema::hasColumn('customers', 'city')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropColumn(['city', 'preferred_intake_channel', 'payment_term_days']);
            });
        }

        if (Schema::hasColumn('ingredients', 'selling_price')) {
            Schema::table('ingredients', function (Blueprint $table): void {
                $table->dropColumn('selling_price');
            });
        }

        if (Schema::hasColumn('users', 'customer_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('customer_id');
            });
        }
    }
};
