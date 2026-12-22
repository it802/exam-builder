<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // مسافة إضافية (مم) بين رأس الورقة (اللوجو/الترويسة) وأول سؤال في الصفحة الأولى
            $table->float('top_spacing')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('top_spacing');
        });
    }
};
