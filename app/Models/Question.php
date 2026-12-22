<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Question extends Model
{
    protected $fillable = [
        'document_id', 'type', 'text', 'options', 'answer', 'topic', 'difficulty',
        'page', 'number', 'has_figure', 'language', 'figure_path', 'figure_box', 'figure_table',
    ];

    protected $casts = [
        'options' => 'array',
        'has_figure' => 'boolean',
        'figure_box' => 'array',
        'figure_table' => 'array',
    ];

    public function hasTable(): bool
    {
        return ! empty($this->figure_table['rows']);
    }

    protected static function booted(): void
    {
        // حذف صورة الرسمة مع السؤال
        static::deleting(function (Question $q) {
            if ($q->figure_path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($q->figure_path);
            }
        });
    }

    public function figureUrl(): ?string
    {
        return $this->figure_path ? asset('storage/'.$this->figure_path) : null;
    }

    public function figureAbsolutePath(): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');

        return $this->figure_path && $disk->exists($this->figure_path) ? $disk->path($this->figure_path) : null;
    }

    /** بيانات أداة القص في المتصفح */
    public function cropperPayload(): ?array
    {
        if (! $this->document_id) {
            return null;
        }

        return [
            'id' => $this->id,
            'pdf' => route('documents.file', $this->document_id),
            'page' => $this->page ?: 1,
            'box' => $this->figure_box,
            'save' => route('questions.figure.store', $this->id),
        ];
    }

    public const TYPES = [
        'mcq' => 'اختيار من متعدد',
        'true_false' => 'صح أو خطأ',
        'fill_blank' => 'أكمل الفراغ',
        'essay' => 'مقالي / إجابة قصيرة',
        'matching' => 'توصيل',
        'other' => 'أخرى',
    ];

    public const DIFFICULTIES = [
        'easy' => 'سهل',
        'medium' => 'متوسط',
        'hard' => 'صعب',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class)->withPivot(['position', 'marks']);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function difficultyLabel(): ?string
    {
        return $this->difficulty ? (self::DIFFICULTIES[$this->difficulty] ?? $this->difficulty) : null;
    }

    public function isRtl(): bool
    {
        return in_array($this->language, ['ar', 'fa', 'ur', 'he'], true);
    }
}
