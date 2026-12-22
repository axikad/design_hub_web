<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_settlement_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id')->unique();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('creator_invoice_authorization_id')->nullable();
            $table->foreignId('withdrawal_id')->nullable()->constrained('withdrawals')->nullOnDelete();
            $table->string('document_type', 32);
            $table->string('document_number', 100)->unique();
            $table->string('financial_year', 9);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('currency', 8)->default('INR');
            $table->string('payment_environment', 8);
            $table->text('issuer_snapshot_encrypted');
            $table->text('recipient_snapshot_encrypted');
            $table->json('tax_snapshot');
            $table->unsignedBigInteger('subtotal_paise');
            $table->unsignedBigInteger('cgst_paise')->default(0);
            $table->unsignedBigInteger('sgst_paise')->default(0);
            $table->unsignedBigInteger('igst_paise')->default(0);
            $table->unsignedBigInteger('total_paise');
            $table->string('status', 24)->default('generating');
            $table->string('pdf_disk', 40)->nullable();
            $table->string('pdf_path')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->text('generation_error')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(
                ['seller_id', 'payment_environment', 'document_type', 'period_start', 'period_end'],
                'creator_settlement_scope_unique',
            );
            $table->index(['payment_environment', 'status', 'period_end'], 'creator_settlement_status_idx');
            $table->foreign('creator_invoice_authorization_id', 'creator_settlement_authorization_fk')
                ->references('id')->on('creator_invoice_authorizations')->restrictOnDelete();
        });

        Schema::create('creator_settlement_document_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('creator_settlement_document_id');
            $table->foreignId('sale_earning_id')->unique()->constrained('sale_earnings')->restrictOnDelete();
            $table->string('item_type', 20);
            $table->string('item_public_id');
            $table->string('item_name');
            $table->string('sac', 12)->nullable();
            $table->unsignedBigInteger('supply_paise');
            $table->unsignedBigInteger('cgst_paise')->default(0);
            $table->unsignedBigInteger('sgst_paise')->default(0);
            $table->unsignedBigInteger('igst_paise')->default(0);
            $table->unsignedBigInteger('total_paise');
            $table->json('earning_snapshot');
            $table->timestamps();

            $table->foreign('creator_settlement_document_id', 'creator_settlement_items_document_fk')
                ->references('id')->on('creator_settlement_documents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_settlement_document_items');
        Schema::dropIfExists('creator_settlement_documents');
    }
};
