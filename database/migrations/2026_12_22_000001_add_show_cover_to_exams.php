<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // غلاف الهوية أول صفحة (لو مرفوع في الهوية) — يتقفل لكل امتحان لوحده
            $table->boolean('show_cover')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('show_cover');
        });
    }
};
