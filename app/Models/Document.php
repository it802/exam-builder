<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Document extends Model
{
    protected $fillable = [
        'title', 'original_name', 'path', 'size', 'pages', 'status', 'error', 'subject', 'extracted_at',
    ];

    protected $casts = [
        'extracted_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'uploaded' => 'بانتظار الاستخراج',
        'processing' => 'جارٍ الاستخراج',
        'done' => 'تم الاستخراج',
        'failed' => 'فشل الاستخراج',
    ];

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('id');
    }

    public function absolutePath(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function humanSize(): string
    {
        $size = $this->size;
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }

        return round($size, 1).' '.$units[$i];
    }
}
