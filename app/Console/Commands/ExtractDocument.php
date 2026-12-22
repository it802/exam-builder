<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\DocumentExtraction;
use Illuminate\Console\Command;

class ExtractDocument extends Command
{
    protected $signature = 'documents:extract {document : رقم الملف} {--keep : إضافة الأسئلة بدون حذف القديمة}';

    protected $description = 'استخراج الأسئلة من ملف PDF بواسطة Gemini';

    public function handle(DocumentExtraction $extraction): int
    {
        $document = Document::findOrFail($this->argument('document'));
        $count = $extraction->run($document, ! $this->option('keep'));

        if ($count < 0) {
            $this->error($document->fresh()->error);

            return self::FAILURE;
        }
        $this->info("تم استخراج {$count} سؤال.");

        return self::SUCCESS;
    }
}
