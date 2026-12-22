<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id')->unique();
            $table->foreignId('design_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 40);
            $table->text('explanation')->nullable();
            $table->string('status', 24)->default('pending');
            $table->string('idempotency_key', 100);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('moderation_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['reporter_id', 'idempotency_key'], 'design_reports_reporter_idempotency_unique');
            $table->index(['status', 'created_at']);
            $table->index(['design_id', 'status']);
            $table->index(['reporter_id', 'created_at']);
        });

        $now = now();
        DB::table('modules')->updateOrInsert(
            ['slug' => 'design_reports'],
            [
                'name' => 'Design Reports',
                'description' => 'Review reports submitted against marketplace designs.',
                'is_active' => true,
                'sort_order' => 47,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
        $moduleId = DB::table('modules')->where('slug', 'design_reports')->value('id');

        foreach (['read', 'manage'] as $action) {
            $slug = "design_reports.{$action}";
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                [
                    'module_id' => $moduleId,
                    'name' => ucfirst($action).' Design Reports',
                    'action' => $action,
                    'description' => null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            $permissionId = DB::table('permissions')->where('slug', $slug)->value('id');
            $roleSlugs = $action === 'read' ? ['super_admin', 'admin', 'staff'] : ['super_admin', 'admin'];
            foreach ($roleSlugs as $roleSlug) {
                $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
                if ($roleId !== null) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'assigned_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('slug', ['design_reports.read', 'design_reports.manage'])->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        DB::table('modules')->where('slug', 'design_reports')->delete();
        Schema::dropIfExists('design_reports');
    }
};
