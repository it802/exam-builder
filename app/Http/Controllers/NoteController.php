<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Services\ExamPdfRenderer;
use App\Services\NoteFormatting;
use App\Services\PdfPageCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Mpdf\Output\Destination;
use Throwable;

/** المذكرات والملخصات: ترفع ملف، Gemini يطلّع محتواه منظم، ويتطبع بالهوية بتصميم أحلى */
class NoteController extends Controller
{
    public function index()
    {
        return view('notes.index', ['notes' => Note::latest()->paginate(15)]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf', 'max:51200'],
        ], [
            'files.required' => 'اختر ملف PDF واحد على الأقل.',
            'files.*.mimes' => 'الملفات المسموحة PDF فقط.',
            'files.*.max' => 'أقصى حجم للملف 50 ميجا.',
        ]);

        $created = [];
        foreach ($request->file('files') as $file) {
            $path = $file->store('notes', 'local');
            $created[] = Note::create([
                'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'size' => $file->getSize(),
                'pages' => PdfPageCounter::count(Storage::disk('local')->path($path)),
            ]);
        }

        if (count($created) === 1) {
            return redirect()->route('notes.show', [$created[0], 'autostart' => 1]);
        }

        return redirect()->route('notes.index')
            ->with('success', 'تم رفع '.count($created).' ملفات. افتح كل ملف لبدء التنسيق.');
    }

    public function show(Request $request, Note $note)
    {
        return view('notes.show', [
            'note' => $note,
            'autostart' => $request->boolean('autostart') && $note->status === 'uploaded',
        ]);
    }

    public function file(Note $note)
    {
        return response()->file($note->absolutePath(), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="original.pdf"',
        ]);
    }

    public function format(Note $note, NoteFormatting $formatting): JsonResponse
    {
        if ($note->status === 'processing' && ! $this->isStale($note)) {
            return $this->statusPayload($note);
        }

        try {
            $formatting->start($note);
        } catch (Throwable $e) {
            report($e);
            $note->update(['status' => 'failed', 'error' => 'تعذر تشغيل التنسيق: '.$e->getMessage()]);
        }

        return $this->statusPayload($note->fresh());
    }

    public function status(Note $note): JsonResponse
    {
        if ($note->status === 'processing' && $this->isStale($note)) {
            $note->update(['status' => 'failed', 'error' => 'توقف التنسيق بدون نتيجة (ربما أُغلق السيرفر). اضغط إعادة التنسيق.']);
        }

        return $this->statusPayload($note);
    }

    public function pdf(Request $request, Note $note, ExamPdfRenderer $renderer)
    {
        abort_unless($note->status === 'done' && $note->blocks(), 404);
        abort_unless($note->printBlocks(), 422, 'كل أجزاء المذكرة متشالة. رجّع جزء واحد على الأقل.');

        return response($renderer->renderNote($note, Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')
                .'; filename="note.pdf"; filename*=UTF-8\'\''.rawurlencode($note->title.'.pdf'),
        ]);
    }

    public function update(Request $request, Note $note)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'top_spacing' => ['nullable', 'numeric', 'min:0', 'max:60'],
        ]);
        $data['top_spacing'] = (float) ($data['top_spacing'] ?? 0);
        $note->update($data + ['show_cover' => $request->boolean('show_cover')]);

        return back()->with('success', 'تم الحفظ.');
    }

    /** شيل/رجّع جزء أو صف جدول أو نقطة من المطبوع */
    public function toggle(Request $request, Note $note): JsonResponse
    {
        abort_unless($note->status === 'done', 404);
        $data = $request->validate([
            'block' => ['required', 'integer', 'min:0'],
            'part' => ['nullable', 'in:row,item'],
            'index' => ['nullable', 'integer', 'min:0'],
        ]);
        $hidden = $note->toggleHidden((int) $data['block'], $data['part'] ?? null, isset($data['index']) ? (int) $data['index'] : null);

        return response()->json(['hidden' => $hidden, 'printable' => count($note->printBlocks()), 'v' => $note->updated_at?->getTimestampMs()]);
    }

    /** يحرّك جزء لفوق أو لتحت في ترتيب المذكرة */
    public function move(Request $request, Note $note)
    {
        abort_unless($note->status === 'done', 404);
        $data = $request->validate(['block' => ['required', 'integer', 'min:0'], 'dir' => ['required', 'in:up,down']]);
        $to = $note->moveBlock((int) $data['block'], $data['dir'] === 'up' ? -1 : 1);

        return redirect()->to(route('notes.show', $note).'#block-'.$to);
    }

    /** صورة اتقصّت في المتصفح من الملف الأصلي (pdf.js) مكان block من نوع image */
    public function image(Request $request, Note $note, int $block): JsonResponse
    {
        $data = $request->validate(['data' => ['required', 'string']]);
        if (! preg_match('#^data:image/png;base64,(.+)$#s', $data['data'], $m) || ! ($png = base64_decode($m[1], true)) || ! @getimagesizefromstring($png)) {
            return response()->json(['message' => 'الصورة مش صالحة.'], 422);
        }

        return response()->json(['url' => $note->saveImage($block, $png)]);
    }

    public function destroy(Note $note)
    {
        $note->deleteImages();
        Storage::disk('local')->delete($note->path);
        $note->delete();

        return redirect()->route('notes.index')->with('success', 'تم حذف الملف.');
    }

    private function statusPayload(Note $note): JsonResponse
    {
        $ok = $note->status !== 'failed';

        return response()->json([
            'ok' => $ok,
            'status' => $note->status,
            'count' => $note->status === 'done' ? count($note->blocks()) : null,
            'elapsed' => (int) $note->updated_at?->diffInSeconds(now(), true),
            'message' => $ok ? null : $note->error,
        ], $ok ? 200 : 422);
    }

    private function isStale(Note $note): bool
    {
        return $note->updated_at && $note->updated_at->lt(now()->subMinutes(25));
    }
}
