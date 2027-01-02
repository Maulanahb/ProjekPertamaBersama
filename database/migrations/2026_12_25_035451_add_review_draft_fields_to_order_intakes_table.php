<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_intakes', function (Blueprint $table): void {
            $table->foreignId('reviewed_by')->nullable()->after('uploaded_by')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->foreignId('approved_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->json('review_draft')->nullable()->after('parsed_payload');
            $table->unsignedInteger('review_version')->default(1)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('order_intakes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['approved_at', 'reviewed_at', 'review_draft', 'review_version']);
        });
    }
};
