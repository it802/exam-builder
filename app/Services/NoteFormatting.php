<?php

namespace App\Services;

use App\Models\Note;
use Throwable;

/** تنسيق مذكرة: Gemini بيقرا الملف ويرجّع محتواه منظم، في الخلفية زي استخراج الأسئلة */
class NoteFormatting
{
    public function __construct(private GeminiQuestionExtractor $gemini) {}

    public function start(Note $note): void
    {
        $note->update(['status' => 'processing', 'error' => null]);

        if (app()->runningUnitTests() || ! config('services.gemini.background', true)) {
            $this->run($note);

            return;
        }

        DocumentExtraction::spawn(['artisan', 'notes:format', (string) $note->id], storage_path('logs/note-'.$note->id.'.log'));
    }

    /** @return int عدد الأجزاء، أو -1 لو فشل */
    public function run(Note $note): int
    {
        @set_time_limit(0);
        $note->update(['status' => 'processing', 'error' => null]);

        try {
            $content = $this->gemini->noteContent($note->absolutePath(), $note->pages);
            $note->deleteImages(); // صور التنسيق القديم (المحتوى الجديد ليه أماكن صور جديدة)
            $note->update(['content' => $content, 'status' => 'done', 'formatted_at' => now()]);

            return count($content['blocks']);
        } catch (Throwable $e) {
            report($e);
            $note->update(['status' => 'failed', 'error' => $e->getMessage()]);

            return -1;
        }
    }
}
