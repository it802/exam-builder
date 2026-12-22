<?php

namespace App\Support;

/**
 * تنسيق بسيط لنص السؤال:
 *   [color=#dc2626]نص ملوّن[/color]   [b]نص عريض[/b]
 * والمسافات اليدوية (أول السطر أو المتكررة) بتتحفظ زي ما هي.
 * نفس القواعد موجودة في JS (resources/views/partials/rich-editor.blade.php) للمعاينة.
 */
class RichText
{
    /** HTML آمن للعرض في الموقع والـ PDF */
    public static function render(?string $text): string
    {
        $html = e(str_replace(["\r\n", "\r"], "\n", (string) $text));

        // من الداخل للخارج، عشان التداخل (لون جوه لون أو عريض جوه لون) يشتغل
        do {
            $before = $html;
            $html = preg_replace('~\[color=(#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?)\]((?:(?!\[color=)(?!\[/color\]).)*?)\[/color\]~su', '<span style="color: $1;">$2</span>', $html);
            $html = preg_replace('~\[b\]((?:(?!\[b\])(?!\[/b\]).)*?)\[/b\]~su', '<b>$1</b>', $html);
        } while ($html !== $before);

        // علامات من غير قفل (أو لون غلط) تتشال
        $html = preg_replace('~\[/?(?:b|color(?:=[^\]]*)?)\]~u', '', $html);

        $lines = array_map(function ($line) {
            // تاب = 4 مسافات، والمسافات أول السطر تتحفظ
            $line = str_replace("\t", '    ', $line);
            $line = preg_replace_callback('/^ +/', fn ($m) => str_repeat('&nbsp;', strlen($m[0])), $line);

            // مسافتين أو أكتر جوه السطر تتحفظ كمان
            return preg_replace_callback('/ {2,}/', fn ($m) => ' '.str_repeat('&nbsp;', strlen($m[0]) - 1), $line);
        }, explode("\n", $html));

        return implode("<br>\n", $lines);
    }

    /** النص من غير علامات التنسيق (للبحث والمقارنة) */
    public static function plain(?string $text): string
    {
        return preg_replace('~\[/?(?:b|color(?:=[^\]]*)?)\]~u', '', (string) $text);
    }
}
