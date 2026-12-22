<?php

namespace App\Console\Commands;

use App\Models\Note;
use App\Services\NoteFormatting;
use Illuminate\Console\Command;

class FormatNote extends Command
{
    protected $signature = 'notes:format {note : رقم المذكرة}';

    protected $description = 'إعادة تنسيق مذكرة/ملخص PDF بالهوية بواسطة Gemini';

    public function handle(NoteFormatting $formatting): int
    {
        $note = Note::findOrFail($this->argument('note'));
        $count = $formatting->run($note);

        if ($count < 0) {
            $this->error($note->fresh()->error);

            return self::FAILURE;
        }
        $this->info("تم تنسيق {$count} جزء.");

        return self::SUCCESS;
    }
}
