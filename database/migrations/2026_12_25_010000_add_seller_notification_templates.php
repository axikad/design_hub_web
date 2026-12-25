<?php

use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // The seeder only inserts missing event keys, preserving Admin edits and switches.
        (new NotificationTemplateSeeder)->addSellerTemplates();
    }

    public function down(): void
    {
        // Preserve editable templates and their links to notification history.
    }
};
