<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Question;
use App\Services\ExamPdfRenderer;
use Illuminate\Http\Request;
use Mpdf\Output\Destination;

class ExamController extends Controller
{
    private const SOLVED_NOTE = 'الأسئلة المحلولة هتنزل بإجاباتها، واللي من غير إجابة هتفضل فاضية (لو عاوز الكل فاضي شيل علامة "إظهار إجابات الأسئلة المحلولة" واحفظ).';

    public function index()
    {
        $exams = Exam::withCount('questions')->latest()->paginate(15);

        return view('exams.index', compact('exams'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'subject' => ['nullable', 'string', 'max:190'],
            'question_ids' => ['nullable', 'array'],
            'question_ids.*' => ['integer', 'exists:questions,id'],
        ], ['title.required' => 'اكتب عنوان الامتحان.']);

        $exam = Exam::create([
            'title' => $data['title'],
            'subject' => $data['subject'] ?? null,
            'instructions' => "اقرأ الأسئلة جيداً قبل الإجابة.\nأجب عن جميع الأسئلة.",
        ]);

        $added = $exam->appendQuestions($data['question_ids'] ?? []);
        $solved = $exam->solveIfAnswered();

        return redirect()->route('exams.edit', $exam)
            ->with('success', 'تم إنشاء الامتحان'.($added ? " وإضافة {$added} سؤال." : '.').($solved ? ' '.self::SOLVED_NOTE : ''));
    }

    public function edit(Exam $exam)
    {
        $exam->load('questions.document');

        return view('exams.edit', compact('exam'));
    }

    public function update(Request $request, Exam $exam)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'subject' => ['nullable', 'string', 'max:190'],
            'grade' => ['nullable', 'string', 'max:190'],
            'term' => ['nullable', 'string', 'max:190'],
            'duration' => ['nullable', 'string', 'max:100'],
            'total_marks' => ['nullable', 'numeric', 'min:0'],
            'instructions' => ['nullable', 'string', 'max:3000'],
            'order' => ['nullable', 'array'],
            'order.*' => ['integer'],
            'marks' => ['nullable', 'array'],
            'marks.*' => ['nullable', 'numeric', 'min:0'],
            'top_spacing' => ['nullable', 'numeric', 'between:0,150'],
        ]);
        $data['top_spacing'] = (float) ($data['top_spacing'] ?? 0);

        $exam->update($data + [
            'show_title' => $request->boolean('show_title'),
            'show_info_table' => $request->boolean('show_info_table'),
            'show_student_fields' => $request->boolean('show_student_fields'),
            'group_by_type' => $request->boolean('group_by_type'),
            'show_solutions' => $request->boolean('show_solutions'),
        ] + ($request->has('cover_field') ? ['show_cover' => $request->boolean('show_cover')] : [])); // خانة الغلاف بتظهر بس لو في غلاف مرفوع

        foreach ($data['order'] ?? [] as $position => $questionId) {
            $exam->questions()->updateExistingPivot($questionId, [
                'position' => $position + 1,
                'marks' => $data['marks'][$questionId] ?? null,
            ]);
        }

        if ($request->input('then') === 'preview') {
            return redirect()->route('exams.pdf', $exam);
        }

        return back()->with('success', 'تم حفظ الامتحان.');
    }

    /** إضافة أسئلة مختارة لامتحان موجود أو جديد */
    public function addQuestions(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:questions,id'],
            'exam_id' => ['nullable', 'integer', 'exists:exams,id'],
            'new_title' => ['required_without:exam_id', 'nullable', 'string', 'max:190'],
        ], [
            'ids.required' => 'اختر سؤالاً واحداً على الأقل.',
            'new_title.required_without' => 'اختر امتحاناً أو اكتب عنوان امتحان جديد.',
        ]);

        $exam = ! empty($data['exam_id'])
            ? Exam::findOrFail($data['exam_id'])
            : Exam::create([
                'title' => $data['new_title'],
                'instructions' => "اقرأ الأسئلة جيداً قبل الإجابة.\nأجب عن جميع الأسئلة.",
            ]);

        $added = $exam->appendQuestions($data['ids']);
        // أي سؤال محلول يتضاف (لامتحان جديد أو موجود) ينزل بإجابته؛ اللي من غير إجابة يفضل فاضي
        $solved = Question::whereIn('id', $data['ids'])->whereNotNull('answer')->where('answer', '!=', '')->exists()
            && $exam->solveIfAnswered();

        return redirect()->route('exams.edit', $exam)->with('success', "تمت إضافة {$added} سؤال للامتحان.".($solved ? ' '.self::SOLVED_NOTE : ''));
    }

    public function removeQuestion(Exam $exam, Question $question)
    {
        $exam->questions()->detach($question->id);

        return back()->with('success', 'تم حذف السؤال من الامتحان (ما زال موجوداً في بنك الأسئلة).');
    }

    public function duplicate(Exam $exam)
    {
        $copy = $exam->replicate();
        $copy->title = $exam->title.' (نسخة)';
        $copy->save();

        foreach ($exam->questions as $q) {
            $copy->questions()->attach($q->id, ['position' => $q->pivot->position, 'marks' => $q->pivot->marks]);
        }

        return redirect()->route('exams.edit', $copy)->with('success', 'تم نسخ الامتحان.');
    }

    public function pdf(Request $request, Exam $exam, ExamPdfRenderer $renderer)
    {
        @set_time_limit(120);
        $download = $request->boolean('download');
        $content = $renderer->render($exam, $request->boolean('answers'), Destination::STRING_RETURN);
        $name = rawurlencode($exam->title.($request->boolean('answers') ? ' - نموذج الإجابة' : '').'.pdf');

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline')."; filename=\"exam.pdf\"; filename*=UTF-8''{$name}",
        ]);
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return redirect()->route('exams.index')->with('success', 'تم حذف الامتحان.');
    }
}
