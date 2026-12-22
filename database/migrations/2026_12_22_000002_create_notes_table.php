<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// المذكرات والملخصات: ملف يترفع ويتعاد تنسيقه بالهوية (مش استخراج أسئلة)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('original_name');
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('pages')->nullable();
            $table->string('status')->default('uploaded');
            $table->text('error')->nullable();
            $table->json('content')->nullable();
            $table->boolean('show_cover')->default(true);
            $table->timestamp('formatted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
