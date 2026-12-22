<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            // جدول أعاد Gemini بناءه: {"rows": [[{"text","colspan","rowspan","header"}, ...], ...]}
            $table->json('figure_table')->nullable()->after('figure_box');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('figure_table');
        });
    }
};
