<?php

namespace Tests\Feature;

use App\Models\Note;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NoteFormattingTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGemini(array $payload): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)]]], 'finishReason' => 'STOP']],
        ])]);
    }

    private function upload(): Note
    {
        $pdf = UploadedFile::fake()->createWithContent('Revision Booklet.pdf', "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n%%EOF");
        $this->post('/notes', ['files' => [$pdf]])->assertRedirect();

        return Note::firstOrFail();
    }

    private function sample(): array
    {
        return [
            'title' => 'Final Revision Booklet – Units 1 & 2',
            'subtitle' => 'ICT • Primary 4',
            'language' => 'en',
            'blocks' => [
                ['type' => 'unit', 'tag' => 'UNIT 1 (LESSONS 1 – 6)', 'text' => 'The Role of Technology in Our Lives'],
                ['type' => 'lesson', 'tag' => 'UNIT 1 • L1', 'text' => 'Lesson 1: Tools of Scientific Exploration'],
                ['type' => 'paragraph', 'label' => 'Core Concept', 'text' => 'Scientists use **modern tools** to explore.'],
                ['type' => 'table', 'rows' => [['Tool', 'Zone', 'Function'], ['Rover C4', 'Underground', 'A **3D ground scanner**'], ['GPS', 'Above Ground']]],
                ['type' => 'note', 'label' => 'Exam Alert', 'text' => 'GPR uses **radar** (NOT satellites).'],
                ['type' => 'bullets', 'label' => 'Uses', 'items' => ['Writing documents', '  ', 'Playing games']],
                ['type' => 'numbered', 'items' => ['Restart the device', 'Check for updates']],
                ['type' => 'flow', 'label' => 'Data Processing Cycle', 'items' => ['Input', 'CPU', 'Output']],
                ['type' => 'table', 'rows' => [['Positive', 'Negative'], ['• Easy access. • Quick downloads.', '• Eye strain.']]],
                ['type' => 'video', 'text' => 'نوع مش معروف يتشال'],
                ['type' => 'paragraph', 'text' => '   '],
            ],
        ];
    }

    public function test_upload_format_preview_and_download_a_note(): void
    {
        Storage::fake('local');
        $this->fakeGemini($this->sample());

        $note = $this->upload();
        $this->assertSame('uploaded', $note->status);
        $this->get("/notes/{$note->id}?autostart=1")->assertOk()->assertSee('ابدأ التنسيق');

        // 9 أجزاء: النوع الغريب والفقرة الفاضية اتشالوا
        $this->postJson("/notes/{$note->id}/format")->assertOk()->assertJsonPath('status', 'done')->assertJsonPath('count', 9);
        $note->refresh();
        $this->assertSame('Final Revision Booklet – Units 1 & 2', $note->content['title']);
        $this->assertSame(['Writing documents', 'Playing games'], $note->blocks()[5]['items']);
        $this->assertSame(['GPS', 'Above Ground', ''], $note->blocks()[3]['rows'][2]); // صف ناقص اتكمّل
        $this->assertFalse($note->isRtl());

        $this->get("/notes/{$note->id}")->assertOk()->assertSee('المعاينة بهويتك')->assertSee('تحميل PDF');
        $this->get('/notes')->assertOk()->assertSee('Revision Booklet');

        // شكل الطباعة
        $html = view('pdf.note', ['note' => $note, 'brand' => \App\Models\Setting::brand(), 'logo' => null, 'letterhead' => null, 'hasLetterhead' => false])->render();
        $this->assertStringContainsString('Final Revision Booklet – Units 1 &amp; 2', $html);
        $this->assertStringContainsString('<span class="label">Core Concept:</span> Scientists use <b>modern tools</b> to explore.', $html);
        $this->assertStringContainsString('<span class="note-label">Exam Alert:</span> GPR uses <b>radar</b> (NOT satellites).', $html);
        $this->assertStringContainsString('UNIT&nbsp;1&nbsp;•&nbsp;L1', $html);                     // الشارة ما بتتقسمش
        $this->assertMatchesRegularExpression('~<span class="step">Input</span> <span class="arrow">→</span> <span class="step">CPU</span>~u', $html);
        $this->assertStringContainsString('• Easy access.<br>• Quick downloads.', $html);         // خلية فيها نقاط
        $this->assertStringContainsString('<span class="num">&nbsp;2&nbsp;</span>', $html);
        $this->assertStringNotContainsString('نوع مش معروف', $html);
        $this->assertStringNotContainsString('ICT • Primary 4', $html);                        // السطر الوصفي بتاع الملف الأصلي ما بيتطبعش

        $pdf = $this->get("/notes/{$note->id}/pdf");
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('attachment', $this->get("/notes/{$note->id}/pdf?download=1")->headers->get('Content-Disposition'));

        // شيل/رجّع: جزء كامل، صف جدول، نقطة
        $this->get("/notes/{$note->id}")->assertSee('تعديل المحتوى')->assertSee('Rover C4 | Underground');
        $this->postJson("/notes/{$note->id}/toggle", ['block' => 4])->assertOk()->assertJsonPath('hidden', true)->assertJsonPath('printable', 8);
        $this->postJson("/notes/{$note->id}/toggle", ['block' => 3, 'part' => 'row', 'index' => 2])->assertJsonPath('hidden', true);
        $this->postJson("/notes/{$note->id}/toggle", ['block' => 5, 'part' => 'item', 'index' => 0])->assertJsonPath('hidden', true);
        $this->postJson("/notes/{$note->id}/toggle", ['block' => 3, 'part' => 'row', 'index' => 0])->assertNotFound(); // صف العناوين ما يتشالش
        $this->postJson("/notes/{$note->id}/toggle", ['block' => 99])->assertNotFound();
        $html = view('pdf.note', ['note' => $note->fresh(), 'brand' => \App\Models\Setting::brand(), 'logo' => null, 'letterhead' => null, 'hasLetterhead' => false])->render();
        $this->assertStringNotContainsString('Exam Alert', $html);
        $this->assertStringNotContainsString('Above Ground', $html);
        $this->assertStringContainsString('Rover C4', $html);
        $this->assertStringNotContainsString('Writing documents', $html);
        $this->assertStringContainsString('Playing games', $html);
        $this->assertSame(['Writing documents', 'Playing games'], $note->fresh()->blocks()[5]['items']); // الأصل محفوظ
        $this->postJson("/notes/{$note->id}/toggle", ['block' => 4])->assertJsonPath('hidden', false);
        $this->assertStringContainsString('Exam Alert', view('pdf.note', ['note' => $note->fresh(), 'brand' => \App\Models\Setting::brand(), 'logo' => null, 'letterhead' => null, 'hasLetterhead' => false])->render());
        $this->assertStringStartsWith('%PDF', $this->get("/notes/{$note->id}/pdf")->getContent());

        // تحريك جزء لفوق/لتحت
        $before = $note->fresh()->blocks();
        $this->post("/notes/{$note->id}/move", ['block' => 4, 'dir' => 'up'])->assertRedirect("/notes/{$note->id}#block-3");
        $after = $note->fresh()->blocks();
        $this->assertSame([$before[4], $before[3]], [$after[3], $after[4]]);
        $this->post("/notes/{$note->id}/move", ['block' => 3, 'dir' => 'down'])->assertRedirect("/notes/{$note->id}#block-4");
        $this->assertSame($before, $note->fresh()->blocks());
        $this->post("/notes/{$note->id}/move", ['block' => 0, 'dir' => 'up'])->assertRedirect("/notes/{$note->id}#block-0"); // أول جزء: مفيش فوق
        $this->post("/notes/{$note->id}/move", ['block' => 99, 'dir' => 'up'])->assertNotFound();
        $this->get("/notes/{$note->id}")->assertSee('id="block-3"', false)->assertSee('نزّله تحت');

        $this->assertSame(8.0, $note->fresh()->top_spacing);
        $this->put("/notes/{$note->id}", ['title' => 'مذكرة المراجعة', 'top_spacing' => 14])->assertRedirect();
        $this->assertSame('مذكرة المراجعة', $note->fresh()->title);
        $this->assertSame(14.0, $note->fresh()->top_spacing);
        $this->put("/notes/{$note->id}", ['title' => 'x', 'top_spacing' => 99])->assertSessionHasErrors('top_spacing');
        $this->assertStringStartsWith('%PDF', $this->get("/notes/{$note->id}/pdf")->getContent());
        $this->assertFalse($note->fresh()->show_cover);

        $this->delete("/notes/{$note->id}")->assertRedirect('/notes');
        $this->assertSame(0, Note::count());
        Storage::disk('local')->assertMissing($note->path);
    }

    public function test_arabic_note_prints_right_to_left(): void
    {
        Storage::fake('local');
        $this->fakeGemini(['title' => 'مذكرة العلوم', 'language' => 'ar', 'blocks' => [
            ['type' => 'lesson', 'text' => 'الدرس الأول: الماء'],
            ['type' => 'flow', 'items' => ['تبخر', 'تكاثف', 'هطول']],
        ]]);

        $note = $this->upload();
        $this->postJson("/notes/{$note->id}/format")->assertOk()->assertJsonPath('count', 2);
        $note->refresh();
        $this->assertTrue($note->isRtl());

        $html = view('pdf.note', ['note' => $note, 'brand' => \App\Models\Setting::brand(), 'logo' => null, 'letterhead' => null, 'hasLetterhead' => false])->render();
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('<span class="step">تبخر</span> <span class="arrow">←</span>', $html);
        $this->assertStringStartsWith('%PDF', $this->get("/notes/{$note->id}/pdf")->getContent());
    }

    public function test_note_images_are_cropped_saved_and_printed(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->fakeGemini(['title' => 'T', 'language' => 'en', 'blocks' => [
            ['type' => 'bullets', 'items' => ['Flash Memory', 'Router']],
            ['type' => 'image', 'page' => 1, 'box' => [100, 600, 300, 950], 'text' => 'ACCESSORIES'],
            ['type' => 'image', 'page' => 0, 'box' => [100, 600, 300, 950]],   // من غير صفحة: يتشال
            ['type' => 'image', 'page' => 2, 'box' => [10, 10, 12, 12]],       // صغيرة أوي: تتشال
        ]]);

        $note = $this->upload();
        $this->postJson("/notes/{$note->id}/format")->assertOk()->assertJsonPath('count', 2);
        $note->refresh();
        $this->assertSame(['type' => 'image', 'page' => 1, 'box' => [100, 600, 300, 950], 'text' => 'ACCESSORIES'], $note->blocks()[1]);
        $this->assertSame([1], array_keys($note->pendingImages()));
        $this->assertCount(1, $note->printBlocks()); // الصورة لسه ما اتقصّتش
        $this->get("/notes/{$note->id}")->assertOk()->assertSee('جارٍ قص الصور')->assertSee('note-img-1', false)->assertSee('images\\\\\\/1', false);

        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $this->postJson("/notes/{$note->id}/images/1", ['data' => 'data:image/png;base64,bm90IGFuIGltYWdl'])->assertStatus(422);
        $this->postJson("/notes/{$note->id}/images/0", ['data' => $png])->assertNotFound(); // مش صورة
        $this->postJson("/notes/{$note->id}/images/1", ['data' => $png])->assertOk()->assertJsonStructure(['url']);
        $first = $note->fresh()->blocks()[1]['src'];
        Storage::disk('public')->assertExists($first);
        $this->postJson("/notes/{$note->id}/images/1", ['data' => $png])->assertOk(); // قص تاني: القديمة تتمسح
        Storage::disk('public')->assertMissing($first);

        $note->refresh();
        $this->assertSame([], $note->pendingImages());
        $html = view('pdf.note', ['note' => $note, 'brand' => \App\Models\Setting::brand(), 'logo' => null, 'letterhead' => null, 'hasLetterhead' => false])->render();
        $this->assertSame(1, preg_match('/<!--FITIMG:([A-Za-z0-9+\/=]+)-->/', $html, $m));
        $fit = json_decode(base64_decode($m[1]), true);
        $this->assertSame(Storage::disk('public')->path($note->blocks()[1]['src']), $fit['src']);
        $this->assertSame('ACCESSORIES', $fit['caption']);
        $this->assertStringStartsWith('%PDF', $this->get("/notes/{$note->id}/pdf")->getContent());

        $this->delete("/notes/{$note->id}");
        Storage::disk('public')->assertMissing($note->blocks()[1]['src']);
    }

    public function test_text_diagrams_become_cards_and_images_fit_the_page(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $filler = array_map(fn ($i) => ['type' => 'paragraph', 'text' => str_repeat("Line $i of filler text that takes space. ", 6)], range(1, 14));
        $this->fakeGemini(['title' => 'T', 'language' => 'en', 'blocks' => [
            ['type' => 'cards', 'rows' => [['STAGE 1', 'Data Collection', 'gather raw data'], ['STAGE 2', 'Data Storage']]],
            ['type' => 'cards', 'rows' => []], // فاضية: تتشال
            ...$filler,
            ['type' => 'image', 'page' => 1, 'box' => [100, 100, 600, 900]],
        ]]);

        $note = $this->upload();
        $this->postJson("/notes/{$note->id}/format")->assertOk()->assertJsonPath('count', 16);
        $note->refresh();
        $this->assertSame(['STAGE 2', 'Data Storage', ''], $note->blocks()[0]['rows'][1]);
        $this->get("/notes/{$note->id}")->assertSee('مراحل');

        // صورة 1000×600 بكسل
        $img = imagecreatetruecolor(1000, 600);
        ob_start();
        imagepng($img);
        $png = 'data:image/png;base64,'.base64_encode(ob_get_clean());
        $this->postJson("/notes/{$note->id}/images/15", ['data' => $png])->assertOk();

        $html = view('pdf.note', ['note' => $note->fresh(), 'brand' => \App\Models\Setting::brand(), 'logo' => null, 'letterhead' => null, 'hasLetterhead' => false])->render();
        $this->assertStringContainsString('&nbsp;STAGE&nbsp;1&nbsp;', $html);
        $this->assertStringContainsString('Data Collection', $html);
        $this->assertMatchesRegularExpression('/<!--FITIMG:[A-Za-z0-9+\/=]+-->/', $html); // الصورة لوحدها: بتتحط على قد المساحة
        $this->assertStringStartsWith('%PDF', $this->get("/notes/{$note->id}/pdf")->getContent());
    }

    public function test_empty_result_marks_the_note_as_failed(): void
    {
        Storage::fake('local');
        $this->fakeGemini(['title' => 'x', 'blocks' => []]);

        $note = $this->upload();
        $this->postJson("/notes/{$note->id}/format")->assertStatus(422)->assertJsonPath('status', 'failed');
        $this->assertStringContainsString('ما لقاش محتوى', $note->fresh()->error);
        $this->get("/notes/{$note->id}/pdf")->assertNotFound();
        $this->get("/notes/{$note->id}")->assertOk()->assertSee('ما لقاش محتوى');
    }
}
