<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('creator_settlement_documents', 'batch_number')) {
            Schema::table('creator_settlement_documents', function (Blueprint $table): void {
                $table->unsignedInteger('batch_number')->default(1)->after('period_end');
            });
        }

        if (! $this->indexExists('creator_settlement_documents', 'creator_settlement_seller_fk_idx')) {
            Schema::table('creator_settlement_documents', function (Blueprint $table): void {
                $table->index('seller_id', 'creator_settlement_seller_fk_idx');
            });
        }

        if ($this->indexExists('creator_settlement_documents', 'creator_settlement_scope_unique')) {
            Schema::table('creator_settlement_documents', function (Blueprint $table): void {
                $table->dropUnique('creator_settlement_scope_unique');
            });
        }

        if (! $this->indexExists('creator_settlement_documents', 'creator_settlement_batch_unique')) {
            Schema::table('creator_settlement_documents', function (Blueprint $table): void {
                $table->unique(
                    ['seller_id', 'payment_environment', 'document_type', 'period_start', 'period_end', 'batch_number'],
                    'creator_settlement_batch_unique',
                );
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('creator_settlement_documents', 'creator_settlement_batch_unique')) {
            Schema::table('creator_settlement_documents', fn (Blueprint $table) => $table->dropUnique('creator_settlement_batch_unique'));
        }
        if (! $this->indexExists('creator_settlement_documents', 'creator_settlement_scope_unique')) {
            Schema::table('creator_settlement_documents', function (Blueprint $table): void {
                $table->unique(
                    ['seller_id', 'payment_environment', 'document_type', 'period_start', 'period_end'],
                    'creator_settlement_scope_unique',
                );
            });
        }
        if (Schema::hasColumn('creator_settlement_documents', 'batch_number')) {
            Schema::table('creator_settlement_documents', fn (Blueprint $table) => $table->dropColumn('batch_number'));
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('{$table}')"))
                ->contains(fn (object $row) => $row->name === $index);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
