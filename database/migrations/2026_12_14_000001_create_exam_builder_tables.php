<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ملفات PDF المرفوعة
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('original_name');
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('pages')->nullable();
            $table->string('status')->default('uploaded'); // uploaded | processing | done | failed
            $table->text('error')->nullable();
            $table->string('subject')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamps();
        });

        // بنك الأسئلة المستخرجة
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type')->default('essay'); // mcq | true_false | essay | fill_blank | matching | other
            $table->text('text');
            $table->json('options')->nullable();
            $table->text('answer')->nullable();
            $table->string('topic')->nullable();
            $table->string('difficulty')->nullable(); // easy | medium | hard
            $table->unsignedInteger('page')->nullable();
            $table->string('number')->nullable(); // رقم السؤال في الملف الأصلي
            $table->boolean('has_figure')->default(false);
            $table->string('language', 5)->default('ar');
            $table->timestamps();
        });

        // الامتحانات / الأوراق المُصدّرة
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subject')->nullable();
            $table->string('grade')->nullable();
            $table->string('term')->nullable();
            $table->string('duration')->nullable();
            $table->decimal('total_marks', 8, 2)->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('show_student_fields')->default(true);
            $table->boolean('group_by_type')->default(true);
            $table->timestamps();
        });

        Schema::create('exam_question', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->decimal('marks', 6, 2)->nullable();
            $table->unique(['exam_id', 'question_id']);
        });

        // إعدادات الهوية (key / value)
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('exam_question');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('documents');
    }
};
