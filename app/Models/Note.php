<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** مذكرة أو ملخص مرفوع، Gemini بيطلّع محتواه منظم (عناوين، جداول، نقاط...) ونعيد طباعته بالهوية */
class Note extends Model
{
    protected $fillable = [
        'title', 'original_name', 'path', 'size', 'pages', 'status', 'error', 'content', 'show_cover', 'top_spacing', 'formatted_at',
    ];

    protected $casts = [
        'content' => 'array',
        'top_spacing' => 'float',
        'show_cover' => 'boolean',
        'formatted_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'uploaded' => 'بانتظار التنسيق',
        'processing' => 'جارٍ التنسيق',
        'done' => 'تم التنسيق',
        'failed' => 'فشل التنسيق',
    ];

    public function absolutePath(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** @return array<int, array<string, mixed>> */
    public function blocks(): array
    {
        return $this->content['blocks'] ?? [];
    }

    /**
     * الأجزاء اللي هتتطبع: من غير اللي المستخدم شاله (جزء كامل، أو صف من جدول، أو نقطة من قائمة).
     * الحذف مجرد علامة (hidden / hidden_rows / hidden_items) فيتلغي في أي وقت.
     *
     * @return array<int, array<string, mixed>>
     */
    public function printBlocks(): array
    {
        $out = [];
        foreach ($this->blocks() as $b) {
            if (! empty($b['hidden'])) {
                continue;
            }
            if (($b['type'] ?? '') === 'image' && ! $this->imagePath($b)) {
                continue; // لسه ما اتقصّتش
            }
            if (isset($b['rows'])) {
                $b['rows'] = array_values(array_filter($b['rows'], fn ($r, $i) => $i === 0 || ! in_array($i, $b['hidden_rows'] ?? [], true), ARRAY_FILTER_USE_BOTH));
                if (count($b['rows']) < 2 && ($b['type'] ?? '') === 'table') {
                    continue; // جدول اتشالت كل صفوفه
                }
            }
            if (isset($b['items'])) {
                $b['items'] = array_values(array_filter($b['items'], fn ($t, $i) => ! in_array($i, $b['hidden_items'] ?? [], true), ARRAY_FILTER_USE_BOTH));
                if (! $b['items'] && in_array($b['type'] ?? '', ['bullets', 'numbered', 'flow'], true) && blank($b['label'] ?? null)) {
                    continue;
                }
            }
            $out[] = $b;
        }

        return $out;
    }

    /** يشيل/يرجّع جزء كامل أو صف جدول أو نقطة قائمة. بيرجّع الحالة الجديدة (true = مخفي) */
    public function toggleHidden(int $block, ?string $part = null, ?int $index = null): bool
    {
        $content = $this->content;
        abort_unless(isset($content['blocks'][$block]), 404);
        $b = &$content['blocks'][$block];

        if ($part === null) {
            $hidden = $b['hidden'] = empty($b['hidden']);
        } else {
            $key = $part === 'row' ? 'hidden_rows' : 'hidden_items';
            $list = $part === 'row' ? ($b['rows'] ?? []) : ($b['items'] ?? []);
            abort_unless($index !== null && isset($list[$index]) && ! ($part === 'row' && $index === 0), 404);
            $set = $b[$key] ?? [];
            $hidden = ! in_array($index, $set, true);
            $b[$key] = $hidden ? array_values(array_unique([...$set, $index])) : array_values(array_diff($set, [$index]));
        }
        unset($b);

        $this->content = $content;
        $this->save();

        return $hidden;
    }

    /**
     * يحرّك جزء خطوة لفوق (-1) أو لتحت (+1). مسارات الصور بتفضل زي ما هي (src جوه الـ block نفسه).
     * بيرجّع المكان الجديد.
     */
    public function moveBlock(int $block, int $dir): int
    {
        $content = $this->content;
        $blocks = $content['blocks'] ?? [];
        abort_unless(isset($blocks[$block]), 404);
        $to = $block + ($dir < 0 ? -1 : 1);
        if ($to < 0 || $to >= count($blocks)) {
            return $block;
        }
        [$blocks[$block], $blocks[$to]] = [$blocks[$to], $blocks[$block]];
        $content['blocks'] = $blocks;
        $this->content = $content;
        $this->save();

        return $to;
    }

    /** المسار الكامل لصورة block من نوع image (لو اتقصّت) */
    public function imagePath(array $b): ?string
    {
        if (blank($b['src'] ?? null) || ! Storage::disk('public')->exists($b['src'])) {
            return null;
        }

        return Storage::disk('public')->path($b['src']);
    }

    /** الصور اللي Gemini حدد مكانها ولسه ما اتقصّتش من الملف الأصلي */
    public function pendingImages(): array
    {
        $out = [];
        foreach ($this->blocks() as $i => $b) {
            if (($b['type'] ?? '') === 'image' && ! $this->imagePath($b)) {
                $out[$i] = $b;
            }
        }

        return $out;
    }

    /** يحفظ صورة PNG (data URL من المتصفح) مكان block */
    public function saveImage(int $block, string $png): string
    {
        $content = $this->content;
        abort_unless(($content['blocks'][$block]['type'] ?? null) === 'image', 404);
        $old = $content['blocks'][$block]['src'] ?? null;
        $path = "note-images/{$this->id}/{$block}-".\Illuminate\Support\Str::random(8).'.png';
        Storage::disk('public')->put($path, $png);
        if ($old) {
            Storage::disk('public')->delete($old);
        }
        $content['blocks'][$block]['src'] = $path;
        $this->content = $content;
        $this->save();

        return Storage::disk('public')->url($path);
    }

    public function deleteImages(): void
    {
        Storage::disk('public')->deleteDirectory("note-images/{$this->id}");
    }

    /** نص قصير يوصف الجزء في صفحة التعديل */
    public static function blockPreview(array $b): string
    {
        $text = $b['text'] ?? '';
        if (filled($b['label'] ?? null)) {
            $text = $b['label'].': '.$text;
        }

        return trim(str_replace('**', '', $text));
    }

    public function isRtl(): bool
    {
        if (($this->content['language'] ?? null) === 'ar') {
            return true;
        }
        if (($this->content['language'] ?? null) === 'en') {
            return false;
        }

        return (bool) preg_match('/\p{Arabic}/u', json_encode($this->content, JSON_UNESCAPED_UNICODE) ?: '');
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
