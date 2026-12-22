<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class QuestionController extends Controller
{
    public function index(Request $request)
    {
        $questions = Question::query()
            ->with('document:id,title')
            ->when($request->filled('q'), fn ($q) => $q->where(function ($w) use ($request) {
                $w->where('text', 'like', '%'.$request->q.'%')
                    ->orWhere('topic', 'like', '%'.$request->q.'%');
            }))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('difficulty'), fn ($q) => $q->where('difficulty', $request->difficulty))
            ->when($request->filled('document'), fn ($q) => $q->where('document_id', $request->document))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('questions.index', [
            'questions' => $questions,
            'documents' => Document::orderBy('title')->get(['id', 'title']),
            'exams' => Exam::latest()->get(['id', 'title']),
        ]);
    }

    public function create(Request $request)
    {
        return view('questions.form', [
            'question' => new Question(['type' => 'mcq', 'language' => 'ar']),
            'examId' => $request->integer('exam') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $question = Question::create($this->validated($request));
        $this->handleFigureUpload($request, $question);

        if ($examId = $request->integer('exam')) {
            Exam::findOrFail($examId)->appendQuestions([$question->id]);

            return redirect()->route('exams.edit', $examId)->with('success', 'تمت إضافة السؤال للامتحان.');
        }

        return redirect()->route('questions.index')->with('success', 'تم إضافة السؤال لبنك الأسئلة.');
    }

    public function edit(Request $request, Question $question)
    {
        return view('questions.form', [
            'question' => $question,
            'examId' => null,
            'back' => $request->input('back', url()->previous()),
        ]);
    }

    public function update(Request $request, Question $question)
    {
        $question->update($this->validated($request));
        $this->handleFigureUpload($request, $question);

        $back = $request->input('back');

        return ($back && str_starts_with($back, url('/')) ? redirect($back) : redirect()->route('questions.index'))
            ->with('success', 'تم حفظ التعديلات.');
    }

    public function destroy(Request $request, Question $question)
    {
        $question->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'تم حذف السؤال.');
    }

    /** حفظ صورة الرسمة: ملف مرفوع (image) أو صورة مقصوصة من المتصفح (data = data:image/png;base64,...) */
    public function storeFigure(Request $request, Question $question)
    {
        $request->validate([
            'image' => ['required_without:data', 'nullable', 'image', 'mimes:png,jpg,jpeg', 'max:8192'],
            'data' => ['required_without:image', 'nullable', 'string', 'max:15000000'],
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('figures', 'public');
        } else {
            if (! preg_match('#^data:image/(png|jpeg);base64,(.+)$#s', $request->input('data'), $m)
                || ! ($bytes = base64_decode($m[2], true))
                || ! @getimagesizefromstring($bytes)) {
                return response()->json(['ok' => false, 'message' => 'صورة غير صالحة.'], 422);
            }
            $path = 'figures/q'.$question->id.'-'.now()->format('YmdHis').'.'.($m[1] === 'jpeg' ? 'jpg' : 'png');
            Storage::disk('public')->put($path, $bytes);
        }

        if ($question->figure_path) {
            Storage::disk('public')->delete($question->figure_path);
        }
        $question->update(['figure_path' => $path, 'has_figure' => true]);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'url' => $question->figureUrl()])
            : back()->with('success', 'تم حفظ الرسمة.');
    }

    /** Gemini يعيد بناء صورة الرسمة كجدول منسّق */
    public function storeFigureTable(Question $question, \App\Services\GeminiQuestionExtractor $gemini)
    {
        if (! $question->figureAbsolutePath()) {
            return response()->json(['ok' => false, 'message' => 'قص الرسمة الأول، وبعدين حوّلها لجدول.'], 422);
        }

        try {
            $table = $gemini->tableFromImage($question->figureAbsolutePath());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if (! $table) {
            return response()->json(['ok' => false, 'message' => 'Gemini شاف إن الرسمة دي مش جدول، فهتفضل صورة.'], 422);
        }

        $question->update(['figure_table' => $table, 'has_figure' => true]);

        return response()->json(['ok' => true, 'html' => view('partials.figure-table', ['table' => $table, 'rtl' => $question->isRtl()])->render()]);
    }

    public function destroyFigureTable(Question $question)
    {
        $question->update(['figure_table' => null]);

        return response()->json(['ok' => true]);
    }

    public function destroyFigure(Request $request, Question $question)
    {
        if ($question->figure_path) {
            Storage::disk('public')->delete($question->figure_path);
        }
        $question->update(['figure_path' => null]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'تم حذف الرسمة.');
    }

    public function bulkDestroy(Request $request)
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        Question::whereIn('id', $ids)->delete();

        return back()->with('success', 'تم حذف '.count($ids).' سؤال.');
    }

    /** رفع/حذف الرسمة من نموذج تعديل السؤال */
    private function handleFigureUpload(Request $request, Question $question): void
    {
        $request->validate(['figure' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:8192'], 'table_text' => ['nullable', 'array']]);

        // تعديل نصوص خلايا الجدول أو حذفه
        if ($request->boolean('remove_figure_table')) {
            $question->update(['figure_table' => null]);
        } elseif ($question->hasTable() && is_array($request->input('table_text'))) {
            $question->update(['figure_table' => \App\Support\FigureTable::withTexts($question->figure_table, $request->input('table_text'))]);
        }

        if ($request->boolean('remove_figure') && $question->figure_path) {
            Storage::disk('public')->delete($question->figure_path);
            $question->update(['figure_path' => null]);
        }
        if ($request->hasFile('figure')) {
            if ($question->figure_path) {
                Storage::disk('public')->delete($question->figure_path);
            }
            $question->update(['figure_path' => $request->file('figure')->store('figures', 'public'), 'has_figure' => true]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Question::TYPES))],
            'text' => ['required', 'string', 'max:10000'],
            'options' => ['nullable', 'array'],
            'options.*' => ['nullable', 'string', 'max:2000'],
            'answer' => ['nullable', 'string', 'max:5000'],
            'topic' => ['nullable', 'string', 'max:190'],
            'difficulty' => ['nullable', Rule::in(array_keys(Question::DIFFICULTIES))],
            'language' => ['required', Rule::in(['ar', 'en', 'fr'])],
            'has_figure' => ['nullable', 'boolean'],
        ], ['text.required' => 'نص السؤال مطلوب.']);

        $options = array_values(array_filter(array_map('trim', $data['options'] ?? []), fn ($o) => $o !== ''));
        $data['options'] = in_array($data['type'], ['mcq', 'matching'], true) && $options ? $options : null;
        $data['has_figure'] = $request->boolean('has_figure');

        return $data;
    }
}
