<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creator_settlement_documents', function (Blueprint $table): void {
            $table->unsignedInteger('batch_number')->default(1)->after('period_end');
            $table->dropUnique('creator_settlement_scope_unique');
            $table->unique(
                ['seller_id', 'payment_environment', 'document_type', 'period_start', 'period_end', 'batch_number'],
                'creator_settlement_batch_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('creator_settlement_documents', function (Blueprint $table): void {
            $table->dropUnique('creator_settlement_batch_unique');
            $table->dropColumn('batch_number');
            $table->unique(
                ['seller_id', 'payment_environment', 'document_type', 'period_start', 'period_end'],
                'creator_settlement_scope_unique',
            );
        });
    }
};
