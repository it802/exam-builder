<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** القيم الافتراضية للهوية */
    public const BRAND_DEFAULTS = [
        'brand_name' => 'اسم المؤسسة التعليمية',
        'brand_subtitle' => 'إدارة الامتحانات والتقويم',
        'header_right' => "وزارة التربية\nالمنطقة التعليمية",
        'header_left' => "العام الدراسي 2026 / 2027\n",
        'footer_text' => 'مع تمنياتنا لكم بالتوفيق والنجاح',
        'end_text' => 'End of Questions', // آخر سطر بعد الأسئلة (فاضي = يختفي)
        'end_spacing' => '6',             // مم بين آخر سؤال وجملة النهاية
        'primary_color' => '#1e3a8a',
        'secondary_color' => '#f59e0b',
        'text_color' => '#111827',
        'logo_path' => null,
        'cover_path' => null,        // غلاف (PDF أو صورة A4) بيتحط أول صفحة في الامتحان
        'letterhead_path' => null,   // صورة ورقة رسمية كاملة A4 كخلفية
        'font_path' => null,          // خط خاص TTF
        'font_family' => 'xbriyaz',   // خط مدمج افتراضي
        'font_size' => '13',
        'watermark_text' => '',
        'watermark_logo' => '0',
        'show_page_numbers' => '1',
        'question_numbering' => 'arabic', // arabic | latin
        'margin_top' => '45',
        'margin_bottom' => '22',
        'margin_side' => '15',
    ];

    public static function brand(): array
    {
        $stored = Cache::rememberForever('brand_settings', fn () => static::query()->pluck('value', 'key')->all());

        return array_merge(self::BRAND_DEFAULTS, array_intersect_key($stored, self::BRAND_DEFAULTS));
    }

    public static function saveMany(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('brand_settings');
    }
}
