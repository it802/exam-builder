<?php

namespace App\Support;

use App\Models\Question;

/**
 * بيحدد إجابة السؤال المحفوظة تتحط فين في ورقة محلولة:
 *  - اختيار من متعدد: الاختيار الصح يتعلّم
 *  - صح وخطأ: ✓ أو ✗ مكان القوسين
 *  - أكمل: الإجابة تتكتب مكان الفراغ
 *  - غير كدا (أو لو ما عرفناش نحطها في مكانها): الإجابة تتكتب تحت السؤال
 */
class Solution
{
    public const BLANK = '/_{3,}|\.{5,}|…{2,}/u';

    /** @var int[] أرقام الاختيارات الصح */
    public array $options = [];

    /** true = صح، false = خطأ، null = مش صح وخطأ أو مش واضح */
    public ?bool $trueFalse = null;

    /** نص السؤال بعد ملء الفراغات (بعلامات RichText) */
    public ?string $filledText = null;

    /** إجابة تتكتب تحت السؤال */
    public ?string $block = null;

    public static function letters(bool $rtl): array
    {
        return $rtl ? ['أ', 'ب', 'ج', 'د', 'هـ', 'و', 'ز', 'ح'] : ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
    }

    public static function for(Question $q, string $color = '#dc2626'): self
    {
        $s = new self;
        $answer = self::clean((string) $q->answer);
        if ($answer === '') {
            return $s;
        }

        if ($q->options) {
            $s->options = self::correctOptions($q->options, $answer);
        }

        if ($q->type === 'true_false') {
            $s->trueFalse = self::trueFalse($answer);
        }

        $fillable = $q->type === 'fill_blank' || ($q->type !== 'mcq' && ! $q->options);
        if ($fillable && ! ($q->type === 'true_false' && $s->trueFalse !== null)) {
            $s->filledText = self::fillBlanks((string) $q->text, $answer, $color);
        }

        $placed = $s->options || $s->trueFalse !== null || $s->filledText !== null;
        // لو الإجابة مكتوبة أصلاً جوه نص السؤال (اتكتبت فيه يدوي) ما نكررهاش
        $alreadyInText = mb_strlen($answer) >= 8
            && str_contains(self::norm(RichText::plain((string) $q->text)), mb_substr(self::norm($answer), 0, 60));
        if (! $placed && ! $alreadyInText) {
            $s->block = $answer;
        }

        return $s;
    }

    /** يشيل كلمة "Answer:" / "الإجابة:" اللي ساعات بتيجي في أول الإجابة */
    public static function clean(string $answer): string
    {
        $a = trim(RichText::plain($answer));

        return trim(preg_replace('/^(answer|ans|the answer|correct answer|الإجابة|الاجابة|الإجابه|الاجابه|الحل|الجواب)\s*[:：\-–]\s*/iu', '', $a));
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($s)));
    }

    /** @return int[] */
    public static function correctOptions(array $options, string $answer): array
    {
        $a = self::norm($answer);

        // 1) الإجابة هي نص الاختيار بالظبط
        $hits = array_keys(array_filter($options, fn ($o) => self::norm((string) $o) === $a));
        if ($hits) {
            return array_values($hits);
        }

        // 2) الإجابة حرف الاختيار: "ب" أو "(b)" أو "b) ..." أو "c - ..."
        foreach ([true, false] as $rtl) {
            foreach (self::letters($rtl) as $i => $letter) {
                if (! array_key_exists($i, $options)) {
                    continue;
                }
                $l = preg_quote(mb_strtolower($letter), '/');
                if (preg_match('/^\(?\s*'.$l.'\s*\)?\s*$/u', $a) || preg_match('/^\(?\s*'.$l.'\s*[\)\-–:.]\s*\S/u', $a)) {
                    return [$i];
                }
            }
        }

        // 3) الإجابة جملة فيها نص الاختيار (ناخد أطول اختيار موجود ككلمة كاملة)
        $best = null;
        $bestLen = 0;
        foreach ($options as $i => $o) {
            $o = self::norm((string) $o);
            if ($o !== '' && mb_strlen($o) > $bestLen
                && preg_match('/(^|[^\p{L}\p{N}.])'.preg_quote($o, '/').'($|[^\p{L}\p{N}])/u', $a)) {
                $best = $i;
                $bestLen = mb_strlen($o);
            }
        }

        return $best === null ? [] : [$best];
    }

    public static function trueFalse(string $answer): ?bool
    {
        $a = self::norm($answer);
        if (preg_match('/^\(?\s*(صح|صحيح|صحيحة|صواب|true|t|right|correct|yes|نعم|✓|✔|√)(\s|\)|\.|$|،|,|-)/u', $a)) {
            return true;
        }
        if (preg_match('/^\(?\s*(خطأ|خطا|خاطئ|خاطئة|غلط|false|f|wrong|incorrect|no|لا|✗|✘|×|x)(\s|\)|\.|$|،|,|-)/u', $a)) {
            return false;
        }

        return null;
    }

    /** يملا الفراغات بالإجابة. لو عدد الأجزاء مش مساوي لعدد الفراغات يرجع null */
    public static function fillBlanks(string $text, string $answer, string $color): ?string
    {
        $count = preg_match_all(self::BLANK, $text);
        if ($count === 0) {
            return null;
        }

        $parts = [$answer];
        if ($count > 1) {
            foreach (['/\s*\|\s*/u', '/\s*\n\s*/u', '/\s*[؛;]\s*/u', '/\s*[،,]\s*/u', '/\s+-\s+/u'] as $sep) {
                $try = array_values(array_filter(preg_split($sep, $answer), fn ($p) => $p !== ''));
                if (count($try) === $count) {
                    $parts = $try;
                    break;
                }
            }
            if (count($parts) !== $count) {
                return null;
            }
        }

        // ترقيم "1- ..." أو "(1) ..." قدام كل جزء يتشال
        $parts = array_map(fn ($p) => preg_replace('/^\(?\d+\s*[\)\-–.:]\s*/u', '', trim(str_replace(['[', ']'], '', $p))), $parts);
        $i = 0;

        return preg_replace_callback(self::BLANK, function () use (&$i, $parts, $color) {
            return '[color='.$color.'][b]'.$parts[$i++].'[/b][/color]';
        }, $text);
    }
}
