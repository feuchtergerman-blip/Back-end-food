<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Permitir restaurant_id NULL para las categorías globales creadas por el Superadmin
        DB::statement('ALTER TABLE categories MODIFY restaurant_id BIGINT UNSIGNED NULL;');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE categories MODIFY restaurant_id BIGINT UNSIGNED NOT NULL;');
    }
};