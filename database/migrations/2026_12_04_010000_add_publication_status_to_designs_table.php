<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designs', function (Blueprint $table): void {
            $table->string('publication_status', 20)->default('published')->after('publish_date')->index();
        });
    }

    public function down(): void
    {
        Schema::table('designs', function (Blueprint $table): void {
            $table->dropIndex(['publication_status']);
            $table->dropColumn('publication_status');
        });
    }
};
