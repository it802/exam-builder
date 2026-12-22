<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * تشغيل استخراج الأسئلة.
 * خادم php artisan serve على ويندوز يخدم طلباً واحداً في المرة، فلو الاستخراج اشتغل داخل الطلب
 * (ممكن ياخد دقائق لو Gemini عليه ضغط) الموقع كله يقف. لذلك نشغله في عملية PHP منفصلة في الخلفية.
 */
class DocumentExtraction
{
    public function __construct(private GeminiQuestionExtractor $extractor) {}

    /** يبدأ الاستخراج في الخلفية (أو مباشرة أثناء الاختبارات) */
    public function start(Document $document, bool $replace = true): void
    {
        $document->update(['status' => 'processing', 'error' => null]);

        if (app()->runningUnitTests() || ! config('services.gemini.background', true)) {
            $this->run($document, $replace);

            return;
        }

        $args = ['artisan', 'documents:extract', (string) $document->id];
        if (! $replace) {
            $args[] = '--keep';
        }
        self::spawn($args, storage_path('logs/extract-'.$document->id.'.log'));
    }

    /** يشغّل أمر artisan في عملية PHP منفصلة في الخلفية ويرجع فوراً */
    public static function spawn(array $args, string $log): void
    {
        $php = self::phpBinary();

        if (PHP_OS_FAMILY === 'Windows') {
            // Start-Process لا يورّث مقابض الخادم (منفذ 8765) للعملية الجديدة
            $q = fn ($s) => "'".str_replace("'", "''", $s)."'";
            $ps = 'Start-Process -WindowStyle Hidden -FilePath '.$q($php)
                .' -ArgumentList '.implode(',', array_map(fn ($a) => $q('"'.$a.'"'), $args))
                .' -WorkingDirectory '.$q(base_path())
                .' -RedirectStandardError '.$q($log);
            pclose(popen('powershell -NoProfile -NonInteractive -Command "'.str_replace('"', '\"', $ps).'"', 'r'));
        } else {
            $cmd = 'cd '.escapeshellarg(base_path()).' && '.escapeshellarg($php).' '.implode(' ', array_map('escapeshellarg', $args));
            exec($cmd.' > '.escapeshellarg($log).' 2>&1 &');
        }
    }

    /** الاستخراج الفعلي: يُستدعى من أمر documents:extract */
    public function run(Document $document, bool $replace = true): int
    {
        @set_time_limit(0);
        $document->update(['status' => 'processing', 'error' => null]);

        try {
            $questions = $this->extractor->extract($document->absolutePath(), $document->pages);

            DB::transaction(function () use ($document, $questions, $replace) {
                if ($replace) {
                    // نحذف فقط الأسئلة غير المستخدمة في امتحانات (مع صور رسوماتها)
                    $document->questions()->whereDoesntHave('exams')->get()->each->delete();
                }
                foreach ($questions as $q) {
                    $document->questions()->create($q);
                }

                $document->update(['status' => 'done', 'extracted_at' => now()]);
            });

            return count($questions);
        } catch (Throwable $e) {
            report($e);
            $document->update(['status' => 'failed', 'error' => $e->getMessage()]);

            return -1;
        }
    }

    /** مسار php.exe (تحت Apache يكون PHP_BINARY هو httpd فنرجع لمجلد PHP) */
    private static function phpBinary(): string
    {
        if (preg_match('/^php(-cli)?(\.exe)?$/i', basename(PHP_BINARY))) {
            return PHP_BINARY;
        }
        $candidate = PHP_BINDIR.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');

        return is_file($candidate) ? $candidate : 'php';
    }
}
