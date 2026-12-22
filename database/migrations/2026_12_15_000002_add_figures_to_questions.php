<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('figure_path')->nullable()->after('has_figure');   // صورة الرسمة المقصوصة
            $table->json('figure_box')->nullable()->after('figure_path');     // [ymin, xmin, ymax, xmax] من 0 إلى 1000 (من Gemini)
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn(['figure_path', 'figure_box']);
        });
    }
};
