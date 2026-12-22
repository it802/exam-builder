<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** يبني ورقة الامتحان PDF بهوية المؤسسة باستخدام mPDF (دعم كامل للعربي و RTL) */
class ExamPdfRenderer
{
    public const BUILTIN_FONTS = [
        'xbriyaz' => 'XB Riyaz (عربي كلاسيكي)',
        'dejavusans' => 'DejaVu Sans (عربي حديث)',
        'dejavusanscondensed' => 'DejaVu Sans Condensed',
        'timesnewroman' => 'Times New Roman (إنجليزي زي Word)',
    ];

    /** أماكن ملفات Times New Roman على الجهاز (ويندوز / لينكس) — بنستخدمها من مكانها من غير ما ننسخها */
    private const TIMES_DIRS = ['C:\\Windows\\Fonts', '/usr/share/fonts/truetype/msttcorefonts', '/usr/share/fonts/TTF'];

    private function timesFontDir(): ?string
    {
        foreach (self::TIMES_DIRS as $dir) {
            if (is_file($dir.DIRECTORY_SEPARATOR.'times.ttf') && is_file($dir.DIRECTORY_SEPARATOR.'timesbd.ttf')) {
                return $dir;
            }
        }

        return null;
    }

    public function render(Exam $exam, bool $withAnswers = false, string $destination = Destination::INLINE): string
    {
        $brand = Setting::brand();
        $exam->load('questions.document');

        $mpdf = $this->makeMpdf($brand);
        $mpdf->SetTitle($exam->title.($withAnswers ? ' - نموذج الإجابة' : ''));
        $mpdf->SetAuthor($brand['brand_name']);

        if (filled($brand['watermark_text'])) {
            $mpdf->SetWatermarkText($brand['watermark_text'], 0.06);
            $mpdf->showWatermarkText = true;
        } elseif ($brand['watermark_logo'] === '1' && ($logo = $this->assetPath($brand['logo_path']))) {
            $mpdf->SetWatermarkImage($logo, 0.07, [110, 110]);
            $mpdf->showWatermarkImage = true;
        }

        // الورقة الرسمية: PDF → قالب متجه (vector) لكل صفحة بجودته الأصلية، صورة → خلفية
        $letterhead = $this->assetPath($brand['letterhead_path']);
        $letterheadIsPdf = $letterhead && strtolower(pathinfo($letterhead, PATHINFO_EXTENSION)) === 'pdf';
        if ($letterheadIsPdf) {
            // صفحة واحدة: تتكرر على كل الصفحات. صفحتين: الأولى للصفحة الأولى والثانية لباقي الصفحات.
            $mpdf->SetDocTemplate($letterhead, true);
        }

        $html = view('pdf.exam', [
            'exam' => $exam,
            'brand' => $brand,
            'withAnswers' => $withAnswers,
            'logo' => $this->assetPath($brand['logo_path']),
            'letterhead' => $letterheadIsPdf ? null : $letterhead,
            'hasLetterhead' => (bool) $letterhead,
            'num' => fn ($n) => $this->number($n, $brand['question_numbering']),
        ])->render();

        // المسافات بين الوسوم ملهاش لازمة في الطباعة، وبتكبّر الـ HTML في الامتحانات الطويلة
        $html = preg_replace('/>\s+</', '> <', $html) ?? $html;
        // mPDF بيرفض أي HTML أكبر من pcre.backtrack_limit (مليون حرف افتراضيًا)
        if (strlen($html) * 2 > (int) ini_get('pcre.backtrack_limit')) {
            ini_set('pcre.backtrack_limit', (string) (strlen($html) * 2));
        }

        $mpdf->WriteHTML($html);

        $file = str($exam->title)->replaceMatches('/[\\\\\/:*?"<>|]+/', '-')->limit(80, '')
            .($withAnswers ? ' - نموذج الإجابة' : '').'.pdf';

        // غلاف الهوية أول صفحة: الامتحان بيتبني زي ما هو (ترقيم صفحاته من 1) وبعدين نحط الغلاف قبله
        $cover = ($exam->show_cover ?? true) ? $this->assetPath($brand['cover_path'] ?? null) : null;
        if ($cover) {
            $mpdf = $this->withCover($cover, $mpdf->Output('', Destination::STRING_RETURN), $exam->title.($withAnswers ? ' - نموذج الإجابة' : ''), $brand['brand_name']);
        }

        return $mpdf->Output($file, $destination) ?? '';
    }

    /** المذكرة بعد تنسيقها: نفس الهوية (الورقة الرسمية، العلامة المائية، الغلاف) بتصميم الملخصات */
    public function renderNote(\App\Models\Note $note, string $destination = Destination::INLINE): string
    {
        $brand = Setting::brand();
        // مسافة زيادة تحت الهيدر/الورقة الرسمية في كل الصفحات
        $mpdf = $this->makeMpdf($brand, max(0, min(60, (float) ($note->top_spacing ?? 8))));
        $mpdf->SetTitle($note->title);
        $mpdf->SetAuthor($brand['brand_name']);

        if (filled($brand['watermark_text'])) {
            $mpdf->SetWatermarkText($brand['watermark_text'], 0.06);
            $mpdf->showWatermarkText = true;
        } elseif ($brand['watermark_logo'] === '1' && ($logo = $this->assetPath($brand['logo_path']))) {
            $mpdf->SetWatermarkImage($logo, 0.07, [110, 110]);
            $mpdf->showWatermarkImage = true;
        }

        $letterhead = $this->assetPath($brand['letterhead_path']);
        $letterheadIsPdf = $letterhead && strtolower(pathinfo($letterhead, PATHINFO_EXTENSION)) === 'pdf';
        if ($letterheadIsPdf) {
            $mpdf->SetDocTemplate($letterhead, true);
        }

        $html = view('pdf.note', [
            'note' => $note,
            'brand' => $brand,
            'logo' => $this->assetPath($brand['logo_path']),
            'letterhead' => $letterheadIsPdf ? null : $letterhead,
            'hasLetterhead' => (bool) $letterhead,
        ])->render();
        $html = preg_replace('/>\s+</', '> <', $html) ?? $html;
        if (strlen($html) * 2 > (int) ini_get('pcre.backtrack_limit')) {
            ini_set('pcre.backtrack_limit', (string) (strlen($html) * 2));
        }
        $this->writeWithFittedImages($mpdf, $html);

        $cover = $note->show_cover ? $this->assetPath($brand['cover_path'] ?? null) : null;
        if ($cover) {
            $mpdf = $this->withCover($cover, $mpdf->Output('', Destination::STRING_RETURN), $note->title, $brand['brand_name']);
        }

        $file = str($note->title)->replaceMatches('/[\\\\\/:*?"<>|]+/', '-')->limit(80, '').'.pdf';

        return $mpdf->Output($file, $destination) ?? '';
    }

    /**
     * يكتب الـ HTML على أجزاء، وعند كل صورة (<!--FITIMG:...-->) يشوف المساحة الفاضية في الصفحة:
     * لو الصورة مش مكفّية بس ممكن تتصغّر لحد 45% من حجمها (ومش أقل من 25مم طول) بتتصغّر وتملا باقي الصفحة،
     * غير كده بتنزل الصفحة اللي بعدها بحجمها.
     */
    private function writeWithFittedImages(Mpdf $mpdf, string $html): void
    {
        $parts = preg_split('/<!--FITIMG:([A-Za-z0-9+\/=]+)-->/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (count($parts) === 1) {
            $mpdf->WriteHTML($html);

            return;
        }

        $mpdf->WriteHTML($parts[0], \Mpdf\HTMLParserMode::DEFAULT_MODE, true, false);
        for ($i = 1; $i < count($parts); $i += 2) {
            $d = json_decode(base64_decode($parts[$i]), true) ?: [];
            $w = (float) ($d['w'] ?? 50);
            $h = (float) ($d['h'] ?? 30);
            $captionH = filled($d['caption'] ?? null) ? 5 : 0;
            $room = $mpdf->h - $mpdf->bMargin - $mpdf->y - 2.5 - $captionH - 1.5; // margin-top 6pt + هامش أمان
            if ($h > $room && $room >= max(25, $h * 0.45)) {
                $w *= $room / $h;
                $h = $room;
            }
            $img = '<div style="text-align: center; margin-top: 6pt; page-break-inside: avoid;">'
                .'<img src="'.e($d['src'] ?? '').'" width="'.round($w, 1).'mm" height="'.round($h, 1).'mm">'
                .($captionH ? '<div style="color: #64748b; font-size: '.($d['fs'] ?? 10).'pt; margin-top: 2pt;" dir="'.e($d['dir'] ?? 'ltr').'">'.$d['caption'].'</div>' : '')
                .'</div>';
            $mpdf->WriteHTML($img, \Mpdf\HTMLParserMode::HTML_BODY, false, false);
            $last = $i + 2 >= count($parts);
            $mpdf->WriteHTML($parts[$i + 1], \Mpdf\HTMLParserMode::HTML_BODY, false, $last);
        }
    }

    /** ملف جديد: صفحات الغلاف (PDF أو صورة A4 مالية الصفحة) + صفحات الامتحان بجودتها (vector) */
    private function withCover(string $cover, string $examPdf, string $title, string $author): Mpdf
    {
        $tmp = storage_path('app/mpdf-tmp');
        $out = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp,
            'margin_top' => 0, 'margin_bottom' => 0, 'margin_left' => 0, 'margin_right' => 0, 'margin_header' => 0, 'margin_footer' => 0]);
        $out->SetTitle($title);
        $out->SetAuthor($author);

        $placePage = function ($tpl) use ($out) {
            $size = $out->getTemplateSize($tpl);
            $out->AddPageByArray(['orientation' => $size['width'] > $size['height'] ? 'L' : 'P', 'sheet-size' => [$size['width'], $size['height']]]);
            $out->useTemplate($tpl, 0, 0, $size['width'], $size['height']);
        };

        try {
            if (strtolower(pathinfo($cover, PATHINFO_EXTENSION)) === 'pdf') {
                $pages = $out->setSourceFile($cover);
                for ($i = 1; $i <= $pages; $i++) {
                    $placePage($out->importPage($i));
                }
            } else {
                $out->AddPage();
                $out->Image($cover, 0, 0, 210, 297, '', '', true, false);
            }
        } catch (\Throwable $e) {
            report($e); // غلاف بايظ ما يوقفش تصدير الامتحان
        }

        $pages = $out->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($examPdf));
        for ($i = 1; $i <= $pages; $i++) {
            $placePage($out->importPage($i));
        }

        return $out;
    }

    private function makeMpdf(array $brand, float $extraTop = 0): Mpdf
    {
        $defaultFontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $defaultFontData = (new FontVariables)->getDefaults()['fontdata'];

        $fontDirs = $defaultFontDirs;
        $fontData = $defaultFontData;
        $font = array_key_exists($brand['font_family'], self::BUILTIN_FONTS) ? $brand['font_family'] : 'xbriyaz';

        // Times New Roman من خطوط الجهاز. لو مش موجود: FreeSerif (نسخة مجانية شبهه جاية مع mPDF)
        if ($font === 'timesnewroman') {
            if ($dir = $this->timesFontDir()) {
                $fontDirs[] = $dir;
                $italic = is_file($dir.DIRECTORY_SEPARATOR.'timesi.ttf');
                $fontData['timesnewroman'] = [
                    'R' => 'times.ttf',
                    'B' => 'timesbd.ttf',
                    'I' => $italic ? 'timesi.ttf' : 'times.ttf',
                    'BI' => is_file($dir.DIRECTORY_SEPARATOR.'timesbi.ttf') ? 'timesbi.ttf' : 'timesbd.ttf',
                ];
            } else {
                $font = 'freeserif';
            }
        }

        // خط خاص بالهوية (TTF مرفوع من صفحة الإعدادات)
        if ($brand['font_family'] === 'brand' && ($custom = $this->assetPath($brand['font_path']))) {
            $fontDirs[] = dirname($custom);
            $fontData['brandfont'] = [
                'R' => basename($custom),
                'B' => basename($custom),
                'useOTL' => 0xFF,
                'useKashida' => 75,
            ];
            $font = 'brandfont';
        }

        $tmp = storage_path('app/mpdf-tmp');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }

        // مع الترويسة المولّدة: الهامش العلوي يُحسب تلقائياً من ارتفاعها.
        // مع الورقة الرسمية (صورة خلفية): نستخدم الهامش المضبوط في الإعدادات كما هو.
        $hasLetterhead = (bool) $this->assetPath($brand['letterhead_path']);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tmp,
            'fontDir' => $fontDirs,
            'fontdata' => $fontData,
            'default_font' => $font,
            'default_font_size' => (float) $brand['font_size'],
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => $font !== 'brandfont',
            'autoArabic' => true,
            'margin_top' => ($hasLetterhead ? (float) $brand['margin_top'] : 8) + $extraTop,
            'margin_bottom' => (float) $brand['margin_bottom'],
            'margin_left' => (float) $brand['margin_side'],
            'margin_right' => (float) $brand['margin_side'],
            'margin_header' => 6,
            'margin_footer' => 6,
            'setAutoTopMargin' => $hasLetterhead ? false : 'stretch',
            'autoMarginPadding' => 4 + $extraTop,
            // ما نصغّرش أي سؤال عشان يلحق آخر الصفحة: السؤال اللي مش هيكفي ينزل الصفحة اللي بعدها بحجمه الطبيعي
            'shrink_tables_to_fit' => 1,
        ]);
        $mpdf->SetDirectionality('rtl');

        return $mpdf;
    }

    private function assetPath(?string $relative): ?string
    {
        if (blank($relative) || ! Storage::disk('public')->exists($relative)) {
            return null;
        }

        return Storage::disk('public')->path($relative);
    }

    /** عدد صفحات ملف PDF إذا كان يمكن استخدامه كقالب، أو null إذا تعذر */
    public static function templatePageCount(string $path): ?int
    {
        try {
            $reader = new \setasign\Fpdi\PdfReader\PdfReader(
                new \setasign\Fpdi\PdfParser\PdfParser(\setasign\Fpdi\PdfParser\StreamReader::createByFile($path))
            );
            $count = $reader->getPageCount();
            $reader->getPage(1); // نتأكد إن الصفحة نفسها تُقرأ

            return $count > 0 ? $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function number(int|string $n, string $style = 'arabic'): string
    {
        return $style === 'arabic'
            ? strtr((string) $n, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩'])
            : (string) $n;
    }
}
