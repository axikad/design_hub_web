<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('document_type', 32);
            $table->string('financial_year', 9);
            $table->string('issuer_type', 32);
            $table->unsignedBigInteger('issuer_user_id')->default(0);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(
                ['document_type', 'financial_year', 'issuer_type', 'issuer_user_id'],
                'tax_document_sequences_scope_unique',
            );
        });

        Schema::create('tax_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id')->unique();
            $table->string('document_type', 32);
            $table->string('issuer_type', 32);
            $table->string('document_number', 100)->unique();
            $table->string('financial_year', 9);
            $table->string('purchase_type', 20);
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('payment_order_id')->nullable();
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issuer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('currency', 8)->default('INR');
            $table->json('issuer_snapshot');
            $table->json('recipient_snapshot');
            $table->json('item_snapshot');
            $table->json('tax_snapshot');
            $table->json('payment_snapshot');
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
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('tax_documents')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['issuer_type', 'purchase_type', 'purchase_id'],
                'tax_documents_purchase_unique',
            );
            $table->index(['buyer_id', 'status', 'issued_at']);
            $table->index(['purchase_type', 'purchase_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_documents');
        Schema::dropIfExists('tax_document_sequences');
    }
};
