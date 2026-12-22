<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGemini(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $payload = ['questions' => [
            ['type' => 'mcq', 'number' => '1', 'text' => 'ما عاصمة الكويت؟', 'options' => ['الكويت', 'الرياض', 'القاهرة', 'عمّان'], 'answer' => 'الكويت', 'page' => 1, 'language' => 'ar', 'difficulty' => 'easy'],
            ['type' => 'true_false', 'text' => 'الماء يغلي عند 100 درجة مئوية.', 'answer' => 'صح', 'page' => 1, 'language' => 'ar'],
            ['type' => 'essay', 'text' => 'Explain photosynthesis briefly.', 'page' => 2, 'language' => 'en'],
            ['type' => 'fill_blank', 'text' => 'عدد أيام الأسبوع ____ أيام.', 'answer' => 'سبعة', 'page' => 2, 'language' => 'ar'],
        ]];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)]]], 'finishReason' => 'STOP']],
            ]),
        ]);
    }

    public function test_full_flow_upload_extract_select_and_export_pdf(): void
    {
        Storage::fake('local');
        $this->fakeGemini();

        // 1) upload
        $pdf = UploadedFile::fake()->createWithContent('bank.pdf', "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n%%EOF");
        $this->post('/documents', ['files' => [$pdf]])->assertRedirect();
        $document = Document::firstOrFail();

        // 2) extract
        $this->postJson("/documents/{$document->id}/extract")->assertOk()->assertJson(['ok' => true, 'count' => 4]);
        $this->assertSame('done', $document->fresh()->status);
        $this->assertSame(4, Question::count());
        $this->get("/documents/{$document->id}")->assertOk()->assertSee('ما عاصمة الكويت؟');

        Http::assertSent(fn ($r) => str_contains($r->url(), ':generateContent')
            && $r['contents'][0]['parts'][0]['inline_data']['mime_type'] === 'application/pdf');

        // 3) select questions → new exam
        $ids = Question::pluck('id')->all();
        $this->post('/exams/add-questions', ['ids' => $ids, 'new_title' => 'اختبار تجريبي'])->assertRedirect();
        $exam = Exam::firstOrFail();
        $this->assertCount(4, $exam->questions);

        // 4) update marks + order
        $this->put("/exams/{$exam->id}", [
            'title' => 'اختبار تجريبي', 'subject' => 'عام', 'order' => array_reverse($ids),
            'marks' => array_fill_keys($ids, 2), 'show_student_fields' => 1, 'group_by_type' => 1,
        ])->assertRedirect();
        $this->assertEquals(2, $exam->fresh()->questions->first()->pivot->marks);

        // 5) PDF export (paper + answer key)
        $res = $this->get("/exams/{$exam->id}/pdf");
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf?answers=1")->getContent());
    }

    public function test_branding_with_logo_is_applied_to_pdf(): void
    {
        Storage::fake('public');
        $this->post('/branding', [
            'brand_name' => 'مدرسة النجاح', 'brand_subtitle' => 'قسم الامتحانات',
            'primary_color' => '#0f766e', 'secondary_color' => '#f59e0b', 'text_color' => '#111111',
            'font_family' => 'dejavusans', 'font_size' => 12, 'question_numbering' => 'latin',
            'margin_top' => 40, 'margin_bottom' => 20, 'margin_side' => 15,
            'watermark_logo' => 1, 'show_page_numbers' => 1,
            'logo' => UploadedFile::fake()->image('logo.png', 300, 300),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('مدرسة النجاح', \App\Models\Setting::brand()['brand_name']);
        Storage::disk('public')->assertExists(\App\Models\Setting::brand()['logo_path']);

        $exam = Exam::create(['title' => 'امتحان']);
        $exam->appendQuestions([Question::create(['type' => 'essay', 'text' => 'اشرح', 'language' => 'ar'])->id]);

        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf")->getContent());
    }

    public function test_exam_header_parts_can_be_hidden(): void
    {
        $exam = Exam::create(['title' => 'مادة تكنولوجيا']);
        $q = Question::create(['type' => 'essay', 'text' => 'اشرح', 'language' => 'ar']);
        $exam->appendQuestions([$q->id]);
        $this->assertTrue($exam->fresh()->show_title);

        // الصندوق غير محدد = مخفي
        $this->put("/exams/{$exam->id}", ['title' => 'مادة تكنولوجيا', 'order' => [$q->id]])->assertRedirect();
        $exam->refresh();
        $this->assertFalse($exam->show_title);
        $this->assertFalse($exam->show_info_table);
        $this->assertFalse($exam->show_student_fields);

        $html = view('pdf.exam', [
            'exam' => $exam->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => false,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();
        $this->assertStringNotContainsString('class="title"', $html);
        $this->assertStringNotContainsString('class="meta"', $html);
        $this->assertStringNotContainsString('اسم الطالب', $html);
        $this->assertStringContainsString('اشرح', $html);

        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf")->getContent());
        $this->get("/exams/{$exam->id}/edit")->assertOk()->assertSee('شريط عنوان الامتحان');
    }

    public function test_question_figure_is_saved_and_rendered_in_pdf(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $doc = \App\Models\Document::create(['title' => 'x', 'original_name' => 'x.pdf', 'path' => 'documents/x.pdf', 'size' => 10, 'status' => 'done']);
        $q = Question::create(['document_id' => $doc->id, 'type' => 'essay', 'text' => 'أكمل جدول الصواب', 'language' => 'ar',
            'has_figure' => true, 'figure_box' => [100, 200, 400, 800], 'page' => 3]);
        $this->assertSame([100, 200, 400, 800], $q->fresh()->figure_box);
        $this->assertSame(3, $q->cropperPayload()['page']);

        // صورة مقصوصة من المتصفح
        $img = imagecreatetruecolor(300, 120);
        imagefilledrectangle($img, 0, 0, 299, 119, imagecolorallocate($img, 30, 60, 160));
        ob_start(); imagepng($img); $png = ob_get_clean();
        $this->postJson("/questions/{$q->id}/figure", ['data' => 'data:image/png;base64,'.base64_encode($png)])
            ->assertOk()->assertJson(['ok' => true]);
        $q->refresh();
        $this->assertNotNull($q->figure_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($q->figure_path);

        $this->postJson("/questions/{$q->id}/figure", ['data' => 'data:image/png;base64,bm90IGFuIGltYWdl'])->assertStatus(422);

        $exam = Exam::create(['title' => 'منطق']);
        $exam->appendQuestions([$q->id]);
        $pdf = $this->get("/exams/{$exam->id}/pdf")->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThanOrEqual(1, substr_count($pdf, '/Subtype /Image'));
        $this->get("/exams/{$exam->id}/edit")->assertOk()->assertSee('إعادة قص الرسمة');

        $old = $q->figure_path;
        $this->deleteJson("/questions/{$q->id}/figure")->assertOk();
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($old);
    }

    public function test_gemini_figure_box_is_normalized(): void
    {
        $m = new \ReflectionMethod(\App\Services\GeminiQuestionExtractor::class, 'normalizeBox');
        $ex = app(\App\Services\GeminiQuestionExtractor::class);
        $this->assertSame([0, 10, 500, 1000], $m->invoke($ex, [-5, 10, 500, 1200]));
        $this->assertNull($m->invoke($ex, [1, 2, 3]));
        $this->assertNull($m->invoke($ex, [100, 100, 105, 900]));
        $this->assertNull($m->invoke($ex, null));
    }

    public function test_questions_keep_the_order_they_were_selected_in(): void
    {
        $essay = Question::create(['type' => 'essay', 'text' => 'سؤال مقالي أول', 'language' => 'ar']);
        $mcq = Question::create(['type' => 'mcq', 'text' => 'سؤال اختيار تاني', 'options' => ['أ', 'ب'], 'language' => 'ar']);
        $tf = Question::create(['type' => 'true_false', 'text' => 'سؤال صح وخطأ تالت', 'language' => 'ar']);

        // اختيار بترتيب: مقالي، صح وخطأ، اختيار
        $this->post('/exams/add-questions', ['ids' => [$essay->id, $tf->id, $mcq->id], 'new_title' => 'ترتيب'])->assertRedirect();
        $exam = Exam::latest('id')->first();
        $this->assertFalse($exam->group_by_type);
        $this->assertSame([$essay->id, $tf->id, $mcq->id], $exam->questions->pluck('id')->all());

        $render = fn () => view('pdf.exam', [
            'exam' => $exam->fresh()->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => false,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();
        $positions = fn ($html) => array_map(fn ($t) => mb_strpos($html, $t), ['سؤال مقالي أول', 'سؤال صح وخطأ تالت', 'سؤال اختيار تاني']);

        $p = $positions($render());
        $this->assertTrue($p[0] < $p[1] && $p[1] < $p[2], 'PDF يحافظ على ترتيب الاختيار');

        // حتى مع التجميع حسب النوع: المجموعات بترتيب أول ظهور
        $exam->update(['group_by_type' => true]);
        $p = $positions($render());
        $this->assertTrue($p[0] < $p[1] && $p[1] < $p[2], 'المجموعات بترتيب الاختيار');
    }

    public function test_figure_image_is_rebuilt_as_table_and_rendered(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['services.gemini.key' => 'k', 'services.gemini.fallback_models' => []]);
        $img = imagecreatetruecolor(200, 80);
        ob_start(); imagepng($img); $png = ob_get_clean();
        \Illuminate\Support\Facades\Storage::disk('public')->put('figures/t.png', $png);
        $q = Question::create(['type' => 'fill_blank', 'text' => 'حدد الاسم المعرب', 'language' => 'ar', 'has_figure' => true, 'figure_path' => 'figures/t.png']);

        $table = ['is_table' => true, 'rows' => [
            ['cells' => [['text' => 'الاسم المعرب', 'rowspan' => 2, 'header' => true], ['text' => 'علامة إعرابه', 'colspan' => 2, 'header' => true]]],
            ['cells' => [['text' => 'أصلية', 'header' => true], ['text' => 'فرعية', 'header' => true]]],
            ['cells' => [['text' => ''], ['text' => ''], ['text' => '']]],
        ]];
        Http::fake(['*' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($table, JSON_UNESCAPED_UNICODE)]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"is_table":false,"rows":[]}']]]]]])]);

        $res = $this->postJson("/questions/{$q->id}/figure-table")->assertOk();
        $this->assertStringContainsString('colspan="2"', $res->json('html'));
        $this->assertStringContainsString('rowspan="2"', $res->json('html'));
        $q->refresh();
        $this->assertTrue($q->hasTable());
        $this->assertSame('علامة إعرابه', $q->figure_table['rows'][0][1]['text']);

        // تعديل خلية من صفحة السؤال
        $this->put("/questions/{$q->id}", ['type' => 'fill_blank', 'text' => $q->text, 'language' => 'ar', 'table_text' => [0 => [1 => 'علامة الإعراب']]])->assertRedirect();
        $this->assertSame('علامة الإعراب', $q->fresh()->figure_table['rows'][0][1]['text']);

        $exam = Exam::create(['title' => 'جدول']);
        $exam->appendQuestions([$q->id]);
        $html = view('pdf.exam', [
            'exam' => $exam->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => false,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();
        $this->assertStringContainsString('علامة الإعراب', $html);
        $this->assertStringNotContainsString('<img src', $html); // جدول بدل الصورة
        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf")->getContent());

        // "مش جدول" → يفضل صورة
        $this->postJson("/questions/{$q->id}/figure-table")->assertStatus(422);
        $this->deleteJson("/questions/{$q->id}/figure-table")->assertOk();
        $this->assertFalse($q->fresh()->hasTable());
    }

    public function test_header_gap_under_column_title_becomes_rowspan(): void
    {
        // نفس رد Gemini الحقيقي على جدول "الاسم المعرب / علامة إعرابه"
        $t = \App\Support\FigureTable::normalize(['is_table' => true, 'rows' => [
            ['cells' => [['text' => 'الاسم المعرب', 'header' => true], ['text' => 'علامة إعرابه', 'colspan' => 2, 'header' => true]]],
            ['cells' => [['text' => ''], ['text' => 'أصلية', 'header' => true], ['text' => 'فرعية', 'header' => true]]],
            ['cells' => [['text' => ''], ['text' => ''], ['text' => '']]],
            ['cells' => [['text' => ''], ['text' => ''], ['text' => '']]],
        ]]);
        $this->assertSame(2, $t['rows'][0][0]['rowspan']);
        $this->assertSame(['أصلية', 'فرعية'], array_column($t['rows'][1], 'text'));
        $this->assertCount(3, $t['rows'][2]); // صفوف الإجابة زي ما هي
        $this->assertCount(4, $t['rows']);

        // الرد التاني الحقيقي: من غير الخلية الفاضية ومن غير rowspan
        $t = \App\Support\FigureTable::normalize(['is_table' => true, 'rows' => [
            ['cells' => [['text' => 'الاسم المعرب', 'header' => true], ['text' => 'علامة إعرابه', 'colspan' => 2, 'header' => true]]],
            ['cells' => [['text' => 'أصلية', 'header' => true], ['text' => 'فرعية', 'header' => true]]],
            ['cells' => [['text' => ''], ['text' => ''], ['text' => '']]],
        ]]);
        $this->assertSame(2, $t['rows'][0][0]['rowspan']);
        $this->assertSame(1, $t['rows'][0][1]['rowspan']);
        $this->assertCount(2, $t['rows'][1]);

        // جدول عادي من غير دمج ما يتغيرش
        $t = \App\Support\FigureTable::normalize(['rows' => [
            ['cells' => [['text' => 'أ', 'header' => true], ['text' => 'ب', 'header' => true]]],
            ['cells' => [['text' => '1'], ['text' => '2']]],
        ]]);
        $this->assertSame(1, $t['rows'][0][0]['rowspan']);
        $this->assertCount(2, $t['rows'][1]);
    }

    public function test_question_text_keeps_colors_bold_and_manual_spacing(): void
    {
        $text = "Practically, determine how to delete a program.\n  [color=#dc2626]1- Use the [b]Uninstall[/b] command[/color]\n[color=javascript:x]<script>[/color] [b]open";
        $html = \App\Support\RichText::render($text);

        $this->assertStringContainsString('&nbsp;&nbsp;<span style="color: #dc2626;">1- Use the <b>Uninstall</b> command</span>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);   // مفيش HTML من المستخدم
        $this->assertStringNotContainsString('[', $html);            // علامات غلط أو من غير قفل اتشالت
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertSame("Practically, determine how to delete a program.\n  1- Use the Uninstall command\n<script> open", \App\Support\RichText::plain($text));

        $q = Question::create(['type' => 'essay', 'text' => $text, 'language' => 'en']);
        $this->get('/questions')->assertSee('<span style="color: #dc2626;">', false);
        $exam = Exam::create(['title' => 'ألوان']);
        $exam->appendQuestions([$q->id]);
        $this->get("/exams/{$exam->id}/edit")->assertSee('<b>Uninstall</b>', false);
        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf")->getContent());
        $this->get("/questions/{$q->id}/edit")->assertOk()->assertSee('richEditor', false);
    }

    public function test_manual_space_before_first_question(): void
    {
        $q = Question::create(['type' => 'essay', 'text' => 'سؤال', 'language' => 'ar']);
        $exam = Exam::create(['title' => 'مسافة']);
        $exam->appendQuestions([$q->id]);
        $this->assertSame(0.0, $exam->fresh()->top_spacing);

        $this->put("/exams/{$exam->id}", ['title' => 'مسافة', 'top_spacing' => 25])->assertRedirect();
        $this->assertSame(25.0, $exam->fresh()->top_spacing);
        $this->get("/exams/{$exam->id}/edit")->assertSee('name="top_spacing"', false);

        $html = view('pdf.exam', [
            'exam' => $exam->fresh()->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => false,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();
        $this->assertStringContainsString('height: 25mm', $html);
        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf")->getContent());

        $this->put("/exams/{$exam->id}", ['title' => 'مسافة', 'top_spacing' => ''])->assertRedirect();
        $this->assertSame(0.0, $exam->fresh()->top_spacing);
        $this->put("/exams/{$exam->id}", ['title' => 'مسافة', 'top_spacing' => 500])->assertSessionHasErrors('top_spacing');
    }

    public function test_times_new_roman_font_and_english_end_text(): void
    {
        $q = Question::create(['type' => 'essay', 'text' => 'Practically, determine how to delete a program.', 'language' => 'en']);
        $exam = Exam::create(['title' => 'Times']);
        $exam->appendQuestions([$q->id]);
        $view = fn () => view('pdf.exam', [
            'exam' => $exam->fresh()->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => false,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();

        $this->assertStringContainsString('— End of Questions —', $view());
        // جملة النهاية جوه نفس البلوك اللي ما يتقسمش مع آخر سؤال
        $this->assertMatchesRegularExpression('~page-break-inside: avoid.*?Practically.*?End of Questions.*?</table>~s', $view());
        $this->assertStringNotContainsString('انتهت الأسئلة', $view());

        $this->get('/branding')->assertSee('Times New Roman')->assertSee('name="end_text"', false);
        $this->post('/branding', $this->brandingPayload(['font_family' => 'timesnewroman', 'end_text' => '']))->assertRedirect();
        $this->assertSame('timesnewroman', \App\Models\Setting::brand()['font_family']);
        $this->assertStringNotContainsString('End of Questions', $view()); // فاضية = تختفي

        // نص ومسافة يدوي
        $this->get('/branding')->assertSee('name="end_spacing"', false);
        $this->post('/branding', $this->brandingPayload(['font_family' => 'timesnewroman', 'end_text' => 'Good Luck', 'end_spacing' => 20]))->assertRedirect();
        $html = $view();
        $this->assertStringContainsString('padding: 20mm 0 0 0;', $html);
        $this->assertStringContainsString('dir="ltr" style="margin: 0; text-align: center;">— Good Luck —', $html);
        $this->post('/branding', $this->brandingPayload(['end_spacing' => 500]))->assertSessionHasErrors('end_spacing');

        $pdf = $this->get("/exams/{$exam->id}/pdf")->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        if (is_file('C:\\Windows\\Fonts\\times.ttf')) {
            $this->assertMatchesRegularExpression('/TimesNewRoman/i', $pdf); // الخط الحقيقي اتضمّن في الملف
        }
    }

    public function test_solved_questions_print_their_answers_in_place(): void
    {
        $mcq = Question::create(['type' => 'mcq', 'text' => '0.2 × 40 =', 'options' => ['0.8', '800', '80', '8'], 'answer' => '8', 'language' => 'en']);
        $mcqLetter = Question::create(['type' => 'mcq', 'text' => 'عاصمة مصر', 'options' => ['الإسكندرية', 'القاهرة'], 'answer' => 'ب', 'language' => 'ar']);
        $tf = Question::create(['type' => 'true_false', 'text' => 'الشمس نجم', 'answer' => 'صح', 'language' => 'ar']);
        $blank = Question::create(['type' => 'fill_blank', 'text' => 'The ____ is red and the ____ is blue.', 'answer' => 'apple | sky', 'language' => 'en']);
        $essay = Question::create(['type' => 'essay', 'text' => 'How to uninstall a program?', 'answer' => "1- Open the Control Panel.\n2- Click Uninstall.", 'language' => 'en']);
        $plain = Question::create(['type' => 'essay', 'text' => 'Explain.', 'language' => 'en']);

        // اختيار الأسئلة دي في امتحان جديد ← ورقة محلولة تلقائياً
        $this->post('/exams/add-questions', ['ids' => [$mcq->id, $mcqLetter->id, $tf->id, $blank->id, $essay->id, $plain->id], 'new_title' => 'محلول'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'محلولة'));
        $exam = Exam::latest('id')->first();
        $this->assertTrue($exam->show_solutions);

        $render = fn ($withAnswers = false) => view('pdf.exam', [
            'exam' => $exam->fresh()->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => $withAnswers,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();
        $html = $render();

        $opt = fn ($letter, $text) => '~solved-opt"[^>]*>\s*<table class="opt-box"[^>]*><tr><td class="box"[^>]*>\s*<table[^>]*><tr>\s*<td class="letter letter-ok">'.$letter.'</td>\s*<td[^>]*>'.$text.'~u';
        $this->assertMatchesRegularExpression($opt('d', '8</td>'), $html);   // 8 مش 0.8 ولا 80
        $this->assertMatchesRegularExpression($opt('ب', 'القاهرة'), $html);                          // الإجابة بالحرف
        $this->assertMatchesRegularExpression('~class="tf-ans">&nbsp;<span class="mark">✓</span> (True|صح)&nbsp;~u', $html);               // صح وخطأ
        $this->assertStringContainsString('The <span class="fill">&nbsp;<b>apple</b>&nbsp;</span> is red and the <span class="fill">&nbsp;<b>sky</b>&nbsp;</span> is blue.', $html);         // أكمل
        $this->assertMatchesRegularExpression('~class="solved".*?Answer</div>\s*1- Open the Control Panel\.<br>\s*2- Click Uninstall\.~s', $html);         // مقالي بسطوره في صندوق
        $this->assertSame(1, substr_count($html, 'class="line"') / 3); // السؤال اللي ملوش إجابة بس هو اللي ليه سطور فاضية

        // نموذج الإجابة بيفضل زي ما هو
        $this->assertStringContainsString('opt-ok correct"', $render(true));

        // قفلها ← ورقة فاضية
        $this->put("/exams/{$exam->id}", ['title' => 'محلول'])->assertRedirect();
        $this->assertFalse($exam->fresh()->show_solutions);
        $html = $render();
        $this->assertStringNotContainsString('class="solved', $html);
        $this->assertStringNotContainsString('class="mark"', $html);
        $this->assertStringNotContainsString('apple', $html);
        $this->get("/exams/{$exam->id}/edit")->assertSee('إظهار إجابات الأسئلة المحلولة');

        // أسئلة من غير إجابات ← الامتحان الجديد مش محلول
        $this->post('/exams/add-questions', ['ids' => [$plain->id], 'new_title' => 'فاضي'])->assertRedirect();
        $this->assertFalse(Exam::latest('id')->first()->show_solutions);
        $this->assertStringStartsWith('%PDF', $this->get("/exams/{$exam->id}/pdf")->getContent());
    }

    public function test_solution_parsing_edge_cases(): void
    {
        $S = \App\Support\Solution::class;
        $this->assertSame([2], $S::correctOptions(['a', 'b', 'c'], '(c)'));
        $this->assertSame([1], $S::correctOptions(['Paris', 'Cairo'], 'b) Cairo'));
        $this->assertSame([1], $S::correctOptions(['3', '0.693'], 'The answer is 0.693'));
        $this->assertSame([], $S::correctOptions(['1', '2'], 'none'));
        $this->assertFalse($S::trueFalse('خطأ، والصحيح ...'));
        $this->assertTrue($S::trueFalse('True'));
        $this->assertNull($S::trueFalse('maybe'));
        $this->assertNull($S::fillBlanks('a ____ b ____', 'one', '#dc2626')); // جزء واحد وفراغين ← تحت السؤال
        $this->assertSame('892', $S::clean('Answer: 892'));
        $this->assertSame('القاهرة', $S::clean('الإجابة: القاهرة'));
        $q = new Question(['type' => 'fill_blank', 'text' => '89.2 × 10 = _____', 'answer' => 'Answer: 892']);
        $this->assertSame('89.2 × 10 = [color=#dc2626][b]892[/b][/color]', $S::for($q)->filledText);
        // الإجابة مكتوبة يدوي جوه نص السؤال ← ما تتكررش تحته
        $q = new Question(['type' => 'other', 'text' => "Name the tag.\n[color=#1d4ed8]Function: it links the HTML page[/color]", 'answer' => 'Function: it links the HTML page']);
        $this->assertNull($S::for($q)->block);
    }

    public function test_file_with_questions_then_model_answers_stays_as_in_file(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'test-key', 'services.gemini.fallback_models' => []]);
        $payload = ['questions' => [
            // الجزء الأول: أسئلة بس
            ['type' => 'mcq', 'text' => '0.2 × 40 =', 'options' => ['0.8', '800', '80', '8'], 'page' => 2, 'language' => 'en'],
            ['type' => 'fill_blank', 'text' => "Complete the following.\n89.2 × 10 = ____", 'page' => 3, 'language' => 'en'],
            ['type' => 'fill_blank', 'text' => "Complete the following.\n192 × 0.01 = ____", 'page' => 3, 'language' => 'en'],
            ['type' => 'essay', 'text' => 'Explain photosynthesis.', 'page' => 4, 'language' => 'en'],
            // الجزء التاني: نفس الأسئلة محلولة
            ['type' => 'mcq', 'text' => '0.2 × 40 =', 'options' => ['0.8', '800', '80', '8'], 'answer' => '8', 'page' => 22, 'language' => 'en'],
            ['type' => 'fill_blank', 'text' => '192 × 0.01 = ____________', 'answer' => '1.92', 'page' => 23, 'language' => 'en'],
            ['type' => 'fill_blank', 'text' => '89.2 × 10 = _____', 'answer' => 'Answer: 892', 'page' => 23, 'language' => 'en'],
        ]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)]]], 'finishReason' => 'STOP']],
        ])]);

        $pdf = UploadedFile::fake()->createWithContent('with-answers.pdf', "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n%%EOF");
        $this->post('/documents', ['files' => [$pdf]])->assertRedirect();
        $doc = Document::firstOrFail();
        $this->postJson("/documents/{$doc->id}/extract")->assertOk()->assertJsonPath('count', 7);

        // الأسئلة زي الملف بالظبط: الجزء الأول من غير إجابات، والجزء المحلول بإجاباته — من غير دمج ولا حذف
        $qs = Question::orderBy('id')->get();
        $this->assertCount(7, $qs);
        $this->assertSame([null, null, null, null, '8', '1.92', 'Answer: 892'], $qs->pluck('answer')->all());

        // اختيار الأسئلة المحلولة بس ← امتحان محلول
        $solvedIds = $qs->filter(fn ($q) => $q->answer)->pluck('id')->all();
        $this->post('/exams/add-questions', ['ids' => $solvedIds, 'new_title' => 'G5 محلول'])->assertRedirect();
        $this->assertTrue(Exam::latest('id')->first()->show_solutions);

        // اختيار أسئلة الجزء الأول ← امتحان فاضي
        $this->post('/exams/add-questions', ['ids' => $qs->take(4)->pluck('id')->all(), 'new_title' => 'G5 فاضي'])->assertRedirect();
        $mixed = Exam::latest('id')->first();
        $this->assertFalse($mixed->show_solutions);

        // نفس الامتحان (موجود): نضيف النسخة المحلولة من "0.2 × 40" ← تنزل محلولة، والنسخة الأولى تفضل فاضية
        $this->post('/exams/add-questions', ['ids' => [$qs[4]->id], 'exam_id' => $mixed->id])->assertRedirect();
        $this->assertTrue($mixed->fresh()->show_solutions);
        $html = view('pdf.exam', [
            'exam' => $mixed->fresh()->load('questions'), 'brand' => \App\Models\Setting::brand(), 'withAnswers' => false,
            'logo' => null, 'letterhead' => null, 'hasLetterhead' => false, 'num' => fn ($n) => (string) $n,
        ])->render();
        $this->assertSame(2, substr_count($html, '0.2 × 40 ='));           // السؤال مرتين
        $this->assertSame(1, substr_count($html, 'solved-opt"'));         // واحد بس محلول (8 متعلّم)
        $this->assertSame(1, substr_count($html, '<pagebreak />'));       // المحلول بيبدأ صفحة جديدة
        $this->assertLessThan(strpos($html, 'solved-opt"'), strpos($html, '<pagebreak />'));
        $this->assertStringNotContainsString('892', $html);               // أسئلة أكمل اللي من غير إجابة فضلت فاضية
    }

    private function brandingPayload(array $extra = []): array
    {
        return array_merge([
            'brand_name' => 'مدرسة', 'primary_color' => '#0f766e', 'secondary_color' => '#f59e0b', 'text_color' => '#111111',
            'font_family' => 'xbriyaz', 'font_size' => 12, 'question_numbering' => 'arabic',
            'margin_top' => 40, 'margin_bottom' => 25, 'margin_side' => 15,
        ], $extra);
    }

    public function test_branding_cover_is_the_first_page(): void
    {
        Storage::fake('public');
        $tmp = storage_path('app/mpdf-tmp');
        is_dir($tmp) || mkdir($tmp, 0775, true);
        $pageCount = fn (string $pdf) => (new \setasign\Fpdi\PdfReader\PdfReader(new \setasign\Fpdi\PdfParser\PdfParser(\setasign\Fpdi\PdfParser\StreamReader::createByString($pdf))))->getPageCount();

        $exam = Exam::create(['title' => 'بغلاف']);
        $exam->appendQuestions([Question::create(['type' => 'essay', 'text' => 'اشرح.', 'language' => 'ar'])->id]);
        $this->assertSame(1, $pageCount($this->get("/exams/{$exam->id}/pdf")->getContent()));
        $this->get("/exams/{$exam->id}/edit")->assertSee('تقدر تضيف غلاف');

        // غلاف PDF
        $c = new \Mpdf\Mpdf(['tempDir' => $tmp]);
        $c->WriteHTML('<h1>MY COVER</h1>');
        $this->post('/branding', $this->brandingPayload(['cover' => UploadedFile::fake()->createWithContent('cover.pdf', $c->Output('', 'S'))]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $path = \App\Models\Setting::brand()['cover_path'];
        Storage::disk('public')->assertExists($path);
        $this->get('/branding')->assertSee('الغلاف محفوظ');

        $this->assertSame(2, $pageCount($this->get("/exams/{$exam->id}/pdf")->getContent()));             // غلاف + الامتحان
        $this->assertSame(2, $pageCount($this->get("/exams/{$exam->id}/pdf?answers=1")->getContent()));

        // إخفاؤه لامتحان معيّن
        $this->get("/exams/{$exam->id}/edit")->assertSee('الغلاف أول صفحة');
        $this->put("/exams/{$exam->id}", ['title' => 'بغلاف', 'cover_field' => '1'])->assertRedirect();
        $this->assertFalse($exam->fresh()->show_cover);
        $this->assertSame(1, $pageCount($this->get("/exams/{$exam->id}/pdf")->getContent()));

        // غلاف صورة
        $this->put("/exams/{$exam->id}", ['title' => 'بغلاف', 'cover_field' => '1', 'show_cover' => '1'])->assertRedirect();
        $this->post('/branding', $this->brandingPayload(['cover' => UploadedFile::fake()->image('cover.png', 600, 848)]))->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path); // القديم اتشال
        $this->assertSame(2, $pageCount($this->get("/exams/{$exam->id}/pdf")->getContent()));

        // حذفه
        $this->post('/branding', $this->brandingPayload(['remove_cover' => '1']))->assertSessionHasNoErrors();
        $this->assertNull(\App\Models\Setting::brand()['cover_path']);
        $this->assertSame(1, $pageCount($this->get("/exams/{$exam->id}/pdf")->getContent()));
    }

    public function test_pdf_letterhead_is_used_as_page_template(): void
    {
        Storage::fake('public');

        // نصنع ورقة رسمية PDF من صفحتين
        $tmp = storage_path('app/mpdf-tmp');
        is_dir($tmp) || mkdir($tmp, 0775, true);
        $lh = new \Mpdf\Mpdf(['tempDir' => $tmp]);
        $lh->WriteHTML('<h1>LETTERHEAD PAGE ONE</h1>');
        $lh->AddPage();
        $lh->WriteHTML('<h1>LETTERHEAD PAGE TWO</h1>');
        $file = UploadedFile::fake()->createWithContent('letterhead.pdf', $lh->Output('', 'S'));

        $this->post('/branding', $this->brandingPayload(['letterhead' => $file]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $path = \App\Models\Setting::brand()['letterhead_path'];
        $this->assertStringEndsWith('.pdf', $path);
        Storage::disk('public')->assertExists($path);

        $exam = Exam::create(['title' => 'امتحان طويل']);
        $ids = [];
        for ($i = 0; $i < 40; $i++) {
            $ids[] = Question::create(['type' => 'essay', 'text' => "اشرح الفكرة رقم {$i} بالتفصيل.", 'language' => 'ar'])->id;
        }
        $exam->appendQuestions($ids);

        $pdf = $this->get("/exams/{$exam->id}/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThanOrEqual(2, preg_match_all('#/Subtype\s*/Form#', $pdf), 'قالب الورقة الرسمية لم يُضمَّن');
        $this->get('/branding')->assertOk()->assertSee('iframe', false);
    }

    public function test_unreadable_pdf_letterhead_is_rejected(): void
    {
        Storage::fake('public');
        $bad = UploadedFile::fake()->createWithContent('bad.pdf', "%PDF-1.7\nnot really a pdf");

        $this->post('/branding', $this->brandingPayload(['letterhead' => $bad]))->assertSessionHasErrors('letterhead');
        $this->assertNull(\App\Models\Setting::brand()['letterhead_path']);
    }

    public function test_pages_render(): void
    {
        foreach (['/', '/documents', '/questions', '/questions/create', '/exams', '/branding'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_extract_without_key_returns_clear_error(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => null]);
        Storage::disk('local')->put('documents/a.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'a', 'original_name' => 'a.pdf', 'path' => 'documents/a.pdf']);

        $this->postJson("/documents/{$doc->id}/extract")->assertStatus(422)->assertJsonPath('ok', false);
        $this->assertSame('failed', $doc->fresh()->status);
    }

    public function test_overloaded_model_falls_back_to_next_model(): void
    {
        Storage::fake('local');
        config([
            'services.gemini.key' => 'k',
            'services.gemini.model' => 'main-model',
            'services.gemini.fallback_models' => ['backup-model'],
            'services.gemini.retries' => 2,
        ]);
        $busy = ['error' => ['code' => 503, 'message' => 'This model is currently experiencing high demand.']];
        $ok = ['candidates' => [['content' => ['parts' => [['text' => '{"questions":[{"type":"essay","text":"سؤال"}]}']]], 'finishReason' => 'STOP']]];
        Http::fake([
            '*main-model:generateContent' => Http::response($busy, 503),
            '*backup-model:generateContent' => Http::response($ok),
        ]);
        Storage::disk('local')->put('documents/c.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'c', 'original_name' => 'c.pdf', 'path' => 'documents/c.pdf']);

        $this->postJson("/documents/{$doc->id}/extract")->assertOk()->assertJsonPath('count', 1);
        Http::assertSentCount(4); // 3 محاولات للأساسي + 1 للبديل
    }

    public function test_all_models_busy_gives_clear_message(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'k', 'services.gemini.fallback_models' => ['b'], 'services.gemini.retries' => 1]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'high demand']], 503)]);
        Storage::disk('local')->put('documents/d.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'd', 'original_name' => 'd.pdf', 'path' => 'documents/d.pdf']);

        $res = $this->postJson("/documents/{$doc->id}/extract")->assertStatus(422);
        $this->assertStringContainsString('ضغط كبير', $res->json('message'));
    }

    private function dailyQuotaError(string $delay = '60524.75s'): array
    {
        return ['error' => [
            'code' => 429, 'status' => 'RESOURCE_EXHAUSTED',
            'message' => 'You exceeded your current quota. * Quota exceeded for metric: generativelanguage.googleapis.com/generate_content_free_tier_requests, limit: 20. Please retry in 16h48m44.75s.',
            'details' => [
                ['@type' => 'type.googleapis.com/google.rpc.QuotaFailure', 'violations' => [[
                    'quotaMetric' => 'generativelanguage.googleapis.com/generate_content_free_tier_requests',
                    'quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier',
                ]]],
                ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => $delay],
            ],
        ]];
    }

    public function test_daily_quota_is_not_retried_and_gives_clear_message(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'k', 'services.gemini.model' => 'm1', 'services.gemini.fallback_models' => ['m2'], 'services.gemini.retries' => 3]);
        Http::fake(['*' => Http::response($this->dailyQuotaError(), 429)]);
        Storage::disk('local')->put('documents/q.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'q', 'original_name' => 'q.pdf', 'path' => 'documents/q.pdf']);

        $msg = $this->postJson("/documents/{$doc->id}/extract")->assertStatus(422)->json('message');
        $this->assertStringContainsString('الحد اليومي', $msg);
        $this->assertStringContainsString('16 ساعة و48 دقيقة', $msg);
        Http::assertSentCount(2); // طلب واحد لكل موديل، بدون إعادة محاولات
    }

    public function test_daily_quota_on_main_model_uses_fallback_for_all_chunks(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'k', 'services.gemini.model' => 'm1', 'services.gemini.fallback_models' => ['m2'], 'services.gemini.pages_per_chunk' => 2]);
        $ok = ['candidates' => [['content' => ['parts' => [['text' => '{"questions":[{"type":"essay","text":"س"}]}']]]]]];
        Http::fake([
            '*m1:generateContent' => Http::response($this->dailyQuotaError(), 429),
            '*m2:generateContent' => Http::response($ok),
        ]);
        Storage::disk('local')->put('documents/r.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'r', 'original_name' => 'r.pdf', 'path' => 'documents/r.pdf', 'pages' => 6]);

        $this->postJson("/documents/{$doc->id}/extract")->assertOk()->assertJsonPath('count', 3);
        Http::assertSentCount(4); // m1 مرة واحدة فقط، ثم m2 لكل دفعة من الـ 3
    }

    public function test_minimal_thinking_is_sent_and_dropped_if_unsupported(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'k', 'services.gemini.model' => 'gemini-3.5-flash', 'services.gemini.fallback_models' => []]);
        $ok = ['candidates' => [['content' => ['parts' => [['text' => '{"questions":[{"type":"essay","text":"س"}]}']]]]]];
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['message' => 'Thinking level is not supported for this model.']], 400)
            ->push($ok)]);
        Storage::disk('local')->put('documents/e.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'e', 'original_name' => 'e.pdf', 'path' => 'documents/e.pdf']);

        $this->postJson("/documents/{$doc->id}/extract")->assertOk()->assertJsonPath('count', 1);

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null)->all();
        $this->assertSame(['minimal', null], $sent);
    }

    public function test_truncated_json_is_salvaged(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'k']);
        $truncated = '{"questions":[{"type":"essay","text":"سؤال أول"},{"type":"essay","text":"سؤال ثا';
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $truncated]]], 'finishReason' => 'MAX_TOKENS']]])]);
        Storage::disk('local')->put('documents/b.pdf', '%PDF-1.4');
        $doc = Document::create(['title' => 'b', 'original_name' => 'b.pdf', 'path' => 'documents/b.pdf']);

        $this->postJson("/documents/{$doc->id}/extract")->assertOk()->assertJsonPath('count', 1);
    }
}
