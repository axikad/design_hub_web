<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('seller_type', 32)->nullable();
            $table->string('legal_name')->nullable();
            $table->string('business_name')->nullable();
            $table->text('pan_encrypted')->nullable();
            $table->string('pan_last_four', 4)->nullable();
            $table->string('pan_verification_status', 20)->default('unverified');
            $table->date('birth_or_incorporation_date')->nullable();
            $table->string('tax_state_code', 2)->nullable();
            $table->boolean('gst_registered')->default(false);
            $table->string('gstin', 15)->nullable();
            $table->string('gstin_verification_status', 20)->default('not_provided');
            $table->text('address_encrypted')->nullable();
            $table->string('kyc_status', 24)->default('not_started')->index();
            $table->timestamp('kyc_submitted_at')->nullable();
            $table->timestamp('kyc_verified_at')->nullable();
            $table->timestamp('kyc_rejected_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->string('agreement_version')->nullable();
            $table->timestamp('agreement_accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_payout_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('account_holder_name')->nullable();
            $table->text('account_number_encrypted')->nullable();
            $table->string('account_number_last_four', 4)->nullable();
            $table->text('ifsc_encrypted')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('verification_status', 20)->default('unverified');
            $table->string('provider_reference')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_kyc_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id')->unique();
            $table->foreignId('seller_profile_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->string('private_disk', 40)->default('local');
            $table->string('encrypted_path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('verification_status', 20)->default('pending');
            $table->timestamp('uploaded_at');
            $table->timestamps();
            $table->unique(['seller_profile_id', 'document_type']);
        });

        Schema::create('seller_kyc_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['seller_profile_id', 'created_at']);
        });

        $now = now();
        $moduleId = DB::table('modules')->insertGetId([
            'name' => 'Seller KYC', 'slug' => 'seller_kyc', 'description' => 'Review seller identity and payout readiness.',
            'is_active' => true, 'sort_order' => 105, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $permissionIds = [];
        foreach (['read', 'update'] as $action) {
            $permissionIds[$action] = DB::table('permissions')->insertGetId([
                'module_id' => $moduleId, 'name' => ucfirst($action).' Seller KYC', 'slug' => "seller_kyc.{$action}",
                'action' => $action, 'description' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (['super_admin', 'admin'] as $roleSlug) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            if ($roleId === null) continue;
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId, 'permission_id' => $permissionId, 'assigned_by' => null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('slug', ['seller_kyc.read', 'seller_kyc.update'])->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        DB::table('modules')->where('slug', 'seller_kyc')->delete();
        Schema::dropIfExists('seller_kyc_events');
        Schema::dropIfExists('seller_kyc_documents');
        Schema::dropIfExists('seller_payout_accounts');
        Schema::dropIfExists('seller_profiles');
    }
};
