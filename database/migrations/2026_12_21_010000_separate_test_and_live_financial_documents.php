<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_document_sequences', function (Blueprint $table): void {
            $table->dropUnique('tax_document_sequences_scope_unique');
            $table->string('payment_environment', 8)->default('test')->after('financial_year');
            $table->unique(
                ['document_type', 'financial_year', 'payment_environment', 'issuer_type', 'issuer_user_id'],
                'tax_document_sequences_env_scope_unique',
            );
        });

        Schema::table('tax_documents', function (Blueprint $table): void {
            $table->string('payment_environment', 8)->default('test')->after('financial_year');
            $table->index(
                ['buyer_id', 'payment_environment', 'status', 'issued_at'],
                'tax_documents_buyer_env_status_idx',
            );
        });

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

        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropUnique('purchases_buyer_id_design_id_unique');
            $table->unique(
                ['buyer_id', 'design_id', 'payment_environment'],
                'purchases_buyer_design_environment_unique',
            );
        });
        Schema::table('folder_purchases', function (Blueprint $table): void {
            $table->dropUnique('folder_purchases_buyer_id_folder_id_unique');
            $table->unique(
                ['buyer_id', 'folder_id', 'payment_environment'],
                'folder_purchases_buyer_folder_environment_unique',
            );
        });
        Schema::table('catalog_purchases', function (Blueprint $table): void {
            $table->dropUnique('catalog_purchases_buyer_id_catalog_id_unique');
            $table->unique(
                ['buyer_id', 'catalog_id', 'payment_environment'],
                'catalog_purchases_buyer_catalog_environment_unique',
            );
        });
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
};
