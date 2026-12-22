<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tax_document_sequences', 'payment_environment')) {
            Schema::table('tax_document_sequences', function (Blueprint $table): void {
                $table->string('payment_environment', 8)->default('test')->after('financial_year');
            });
        }
        if (Schema::hasIndex('tax_document_sequences', 'tax_document_sequences_scope_unique')) {
            Schema::table('tax_document_sequences', function (Blueprint $table): void {
                $table->dropUnique('tax_document_sequences_scope_unique');
            });
        }
        if (! Schema::hasIndex('tax_document_sequences', 'tax_document_sequences_env_scope_unique')) {
            Schema::table('tax_document_sequences', function (Blueprint $table): void {
                $table->unique(
                    ['document_type', 'financial_year', 'payment_environment', 'issuer_type', 'issuer_user_id'],
                    'tax_document_sequences_env_scope_unique',
                );
            });
        }

        if (! Schema::hasColumn('tax_documents', 'payment_environment')) {
            Schema::table('tax_documents', function (Blueprint $table): void {
                $table->string('payment_environment', 8)->default('test')->after('financial_year');
            });
        }
        if (! Schema::hasIndex('tax_documents', 'tax_documents_buyer_env_status_idx')) {
            Schema::table('tax_documents', function (Blueprint $table): void {
                $table->index(
                    ['buyer_id', 'payment_environment', 'status', 'issued_at'],
                    'tax_documents_buyer_env_status_idx',
                );
            });
        }

        DB::table('tax_documents')->orderBy('id')->chunkById(100, function ($documents): void {
            foreach ($documents as $document) {
                $snapshot = is_string($document->payment_snapshot)
                    ? json_decode($document->payment_snapshot, true)
                    : (array) $document->payment_snapshot;
                $environment = data_get($snapshot, 'environment');
                if (in_array($environment, ['test', 'live'], true)) {
                    DB::table('tax_documents')->where('id', $document->id)->update([
                        'payment_environment' => $environment,
                    ]);
                }
            }
        });

        $this->replacePurchaseUniqueIndex(
            'purchases',
            'buyer_id',
            'design_id',
            'purchases_buyer_id_design_id_unique',
            'purchases_buyer_design_environment_unique',
        );
        $this->replacePurchaseUniqueIndex(
            'folder_purchases',
            'buyer_id',
            'folder_id',
            'folder_purchases_buyer_id_folder_id_unique',
            'folder_purchases_buyer_folder_environment_unique',
        );
        $this->replacePurchaseUniqueIndex(
            'catalog_purchases',
            'buyer_id',
            'catalog_id',
            'catalog_purchases_buyer_id_catalog_id_unique',
            'catalog_purchases_buyer_catalog_environment_unique',
        );
    }

    public function down(): void
    {
        Schema::table('catalog_purchases', function (Blueprint $table): void {
            $table->dropUnique('catalog_purchases_buyer_catalog_environment_unique');
            $table->unique(['buyer_id', 'catalog_id']);
        });
        Schema::table('folder_purchases', function (Blueprint $table): void {
            $table->dropUnique('folder_purchases_buyer_folder_environment_unique');
            $table->unique(['buyer_id', 'folder_id']);
        });
        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropUnique('purchases_buyer_design_environment_unique');
            $table->unique(['buyer_id', 'design_id']);
        });

        Schema::table('tax_documents', function (Blueprint $table): void {
            $table->dropIndex('tax_documents_buyer_env_status_idx');
            $table->dropColumn('payment_environment');
        });
        Schema::table('tax_document_sequences', function (Blueprint $table): void {
            $table->dropUnique('tax_document_sequences_env_scope_unique');
            $table->dropColumn('payment_environment');
            $table->unique(
                ['document_type', 'financial_year', 'issuer_type', 'issuer_user_id'],
                'tax_document_sequences_scope_unique',
            );
        });
    }

    private function replacePurchaseUniqueIndex(
        string $tableName,
        string $buyerColumn,
        string $itemColumn,
        string $oldUnique,
        string $environmentUnique,
    ): void {
        $buyerIndex = $tableName.'_environment_migration_buyer_idx';
        $itemIndex = $tableName.'_environment_migration_item_idx';

        if (! Schema::hasIndex($tableName, $buyerIndex)) {
            Schema::table($tableName, function (Blueprint $table) use ($buyerColumn, $buyerIndex): void {
                $table->index($buyerColumn, $buyerIndex);
            });
        }
        if (! Schema::hasIndex($tableName, $itemIndex)) {
            Schema::table($tableName, function (Blueprint $table) use ($itemColumn, $itemIndex): void {
                $table->index($itemColumn, $itemIndex);
            });
        }
        if (Schema::hasIndex($tableName, $oldUnique)) {
            Schema::table($tableName, function (Blueprint $table) use ($oldUnique): void {
                $table->dropUnique($oldUnique);
            });
        }
        if (! Schema::hasIndex($tableName, $environmentUnique)) {
            Schema::table($tableName, function (Blueprint $table) use ($buyerColumn, $itemColumn, $environmentUnique): void {
                $table->unique([$buyerColumn, $itemColumn, 'payment_environment'], $environmentUnique);
            });
        }
    }
};
