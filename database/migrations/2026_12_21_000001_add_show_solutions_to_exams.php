<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // ورقة محلولة: الإجابات المحفوظة بتتطبع في مكانها في ورقة الامتحان نفسها
            $table->boolean('show_solutions')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('show_solutions');
        });
    }
};
