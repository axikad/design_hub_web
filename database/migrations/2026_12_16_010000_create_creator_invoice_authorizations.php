<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_invoice_authorizations', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id')->unique();
            $table->foreignId('seller_profile_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('draft')->index();
            $table->string('agreement_version', 40);
            $table->longText('agreement_text_snapshot');
            $table->char('agreement_sha256', 64);
            $table->text('gst_snapshot_encrypted')->nullable();
            $table->string('signature_disk', 40)->default('local');
            $table->string('signature_path')->nullable();
            $table->string('signature_original_name')->nullable();
            $table->string('signature_mime_type', 100)->nullable();
            $table->unsignedBigInteger('signature_size_bytes')->nullable();
            $table->char('signature_sha256', 64)->nullable();
            $table->string('signature_source', 16)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('accepted_ip', 45)->nullable();
            $table->text('accepted_user_agent')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->index(['seller_profile_id', 'created_at'], 'creator_invoice_auth_profile_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_invoice_authorizations');
    }
};
