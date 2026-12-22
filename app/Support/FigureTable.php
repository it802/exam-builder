<?php

namespace App\Support;

/**
 * جدول السؤال بعد ما Gemini يعيد بناءه.
 * الشكل المخزن: ['rows' => [[['text' => '', 'colspan' => 1, 'rowspan' => 1, 'header' => false], ...], ...]]
 * الخلايا مرتبة بترتيب القراءة (في الجدول العربي: أول خلية = أقصى اليمين) ويتعرض بـ dir=rtl.
 */
class FigureTable
{
    public const MAX_ROWS = 40;

    public const MAX_COLS = 15;

    /** يقبل رد Gemini (rows[].cells[] أو rows[][]) ويرجع جدول نظيف أو null */
    public static function normalize(mixed $table): ?array
    {
        if (! is_array($table)) {
            return null;
        }
        if (array_key_exists('is_table', $table) && $table['is_table'] === false) {
            return null;
        }

        $rows = [];
        foreach (array_slice((array) ($table['rows'] ?? []), 0, self::MAX_ROWS) as $row) {
            $cells = is_array($row) && array_key_exists('cells', $row) ? (array) $row['cells'] : (array) $row;
            $clean = [];
            foreach (array_slice($cells, 0, self::MAX_COLS) as $cell) {
                if (! is_array($cell)) {
                    $cell = ['text' => (string) $cell];
                }
                $clean[] = [
                    'text' => mb_substr(trim((string) ($cell['text'] ?? '')), 0, 500),
                    'colspan' => max(1, min(self::MAX_COLS, (int) ($cell['colspan'] ?? 1))),
                    'rowspan' => max(1, min(self::MAX_ROWS, (int) ($cell['rowspan'] ?? 1))),
                    'header' => (bool) ($cell['header'] ?? false),
                ];
            }
            if ($clean) {
                $rows[] = $clean;
            }
        }

        $rows = self::mergeHeaderGaps($rows);

        // جدول حقيقي = صفين على الأقل أو خليتين
        $cellCount = array_sum(array_map('count', $rows));

        return count($rows) >= 1 && $cellCount >= 2 ? ['rows' => $rows] : null;
    }

    /**
     * عنوان بيمتد بطول صفّين (زي "الاسم المعرب" جنب "علامة إعرابه" ← أصلية/فرعية):
     * أحياناً Gemini بيكتبه rowspan=1 ويحط تحته خلية فاضية في صف العناوين التاني.
     * هنا بندمجهم: الخلية الفاضية تحت عنوان، في صف فيه عناوين ← تتشال والعنوان ياخد rowspan+1.
     */
    private static function mergeHeaderGaps(array $rows): array
    {
        for ($r = 0; $r + 1 < count($rows); $r++) {
            $next = $rows[$r + 1];
            $nextHasHeaders = (bool) array_filter($next, fn ($c) => $c['header'] && $c['text'] !== '');
            $spansIntoRow = false; // خلايا من صفوف أعلى نازلة للصف ده؟ (نتجنب الحالات المعقدة)
            for ($k = 0; $k < $r; $k++) {
                foreach ($rows[$k] as $c) {
                    $spansIntoRow = $spansIntoRow || $c['rowspan'] > $r - $k;
                }
            }
            if (! $nextHasHeaders || $spansIntoRow) {
                continue;
            }

            // موقع كل خلية بالأعمدة في الصفين (مع حساب rowspan من الصف r)
            $occupied = [];
            $col = 0;
            $owner = [];
            foreach ($rows[$r] as $i => $c) {
                for ($j = 0; $j < $c['colspan']; $j++) {
                    $owner[$col + $j] = $i;
                    if ($c['rowspan'] > 1) {
                        $occupied[$col + $j] = true;
                    }
                }
                $col += $c['colspan'];
            }

            $col = 0;
            $keep = [];
            foreach ($next as $c) {
                while (! empty($occupied[$col])) {
                    $col++;
                }
                $above = $owner[$col] ?? null;
                $aboveCell = $above !== null ? $rows[$r][$above] : null;
                if ($c['text'] === '' && $c['colspan'] === 1 && $aboveCell && $aboveCell['header']
                    && $aboveCell['rowspan'] === 1 && $aboveCell['colspan'] === 1) {
                    $rows[$r][$above]['rowspan'] = 2;
                } else {
                    $keep[] = $c;
                }
                $col += $c['colspan'];
            }
            $rows[$r + 1] = $keep;

            // الحالة التانية: Gemini شال الخلية الفاضية بس ما عملش rowspan.
            // لو صف العناوين التاني عرضه = عرض العناوين المدموجة (colspan>1) بس،
            // يبقى باقي عناوين الصف الأول لازم تمتد لتحت (rowspan=2).
            $width = fn ($cells) => array_sum(array_column($cells, 'colspan'));
            $merged = array_filter($rows[$r], fn ($c) => $c['colspan'] > 1);
            $alreadyDown = array_filter($rows[$r], fn ($c) => $c['rowspan'] > 1);
            if ($merged && $width($keep) === $width($merged) && $width($keep) < $width($rows[$r]) - $width($alreadyDown)) {
                foreach ($rows[$r] as $i => $c) {
                    if ($c['colspan'] === 1 && $c['rowspan'] === 1) {
                        $rows[$r][$i]['rowspan'] = 2;
                    }
                }
            }
        }

        return array_values(array_filter($rows));
    }

    /** يحدّث نصوص الخلايا من نموذج التعديل: texts[r][c] */
    public static function withTexts(array $table, array $texts): array
    {
        foreach ($table['rows'] as $r => $row) {
            foreach ($row as $c => $cell) {
                if (isset($texts[$r][$c])) {
                    $table['rows'][$r][$c]['text'] = mb_substr(trim((string) $texts[$r][$c]), 0, 500);
                }
            }
        }

        return $table;
    }

    /** Schema لـ Gemini */
    public static function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'is_table' => ['type' => 'BOOLEAN'],
                'rows' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'cells' => [
                                'type' => 'ARRAY',
                                'items' => [
                                    'type' => 'OBJECT',
                                    'properties' => [
                                        'text' => ['type' => 'STRING'],
                                        'colspan' => ['type' => 'INTEGER'],
                                        'rowspan' => ['type' => 'INTEGER'],
                                        'header' => ['type' => 'BOOLEAN'],
                                    ],
                                    'required' => ['text'],
                                    'propertyOrdering' => ['text', 'colspan', 'rowspan', 'header'],
                                ],
                            ],
                        ],
                        'required' => ['cells'],
                    ],
                ],
            ],
            'required' => ['rows'],
            'propertyOrdering' => ['is_table', 'rows'],
        ];
    }

    public const RULES = 'أعد بناء الجدول خلية خلية: rows بالترتيب من أعلى لأسفل، وcells في كل صف بترتيب القراءة '
        .'(في الجدول العربي أول خلية هي أقصى اليمين). الخلية المدموجة تُكتب مرة واحدة مع colspan (عدد الأعمدة) أو rowspan (عدد الصفوف)، '
        .'ولا تكتب الخلايا التي تغطيها (مثلاً عنوان عمود يمتد بطول صفّي العناوين يأخذ rowspan = 2 ولا تضع تحته خلية فارغة). header = true لخلايا العناوين. الخلايا الفارغة (مكان إجابة الطالب) اكتبها نصاً فارغاً "" '
        .'واحتفظ بكل صفوفها. انسخ النص كما هو بدون تصحيح أو إجابة. تجاهل العلامات المائية وأي كلام خارج حدود الجدول.';
}
