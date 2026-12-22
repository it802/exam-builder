<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentExtraction;
use App\Services\PdfPageCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DocumentController extends Controller
{
    public function index()
    {
        $documents = Document::withCount('questions')->latest()->paginate(15);

        return view('documents.index', compact('documents'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf', 'max:51200'], // 50MB
            'subject' => ['nullable', 'string', 'max:190'],
        ], [
            'files.required' => 'اختر ملف PDF واحد على الأقل.',
            'files.*.mimes' => 'الملفات المسموحة PDF فقط.',
            'files.*.max' => 'أقصى حجم للملف 50 ميجا.',
        ]);

        $created = [];
        foreach ($request->file('files') as $file) {
            $path = $file->store('documents', 'local');
            $created[] = Document::create([
                'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'size' => $file->getSize(),
                'pages' => PdfPageCounter::count(Storage::disk('local')->path($path)),
                'subject' => $request->input('subject'),
            ]);
        }

        // ملف واحد → نروح لصفحته ونبدأ الاستخراج تلقائياً
        if (count($created) === 1) {
            return redirect()->route('documents.show', [$created[0], 'autostart' => 1]);
        }

        return redirect()->route('documents.index')
            ->with('success', 'تم رفع '.count($created).' ملفات. افتح كل ملف لبدء الاستخراج.');
    }

    public function show(Request $request, Document $document)
    {
        $document->load('questions');

        return view('documents.show', [
            'document' => $document,
            'autostart' => $request->boolean('autostart') && $document->status === 'uploaded',
        ]);
    }

    public function file(Document $document)
    {
        return response()->file($document->absolutePath(), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="document.pdf"',
            'Cache-Control' => 'private, max-age=86400', // المتصفح يحمّله مرة واحدة
        ]);
    }

    /** يبدأ الاستخراج في الخلفية ويرجع فوراً؛ الصفحة تتابع الحالة عبر extractStatus */
    public function extract(Request $request, Document $document, DocumentExtraction $extraction): JsonResponse
    {
        if ($document->status === 'processing' && ! $this->isStale($document)) {
            return $this->statusPayload($document);
        }

        try {
            $extraction->start($document, $request->boolean('replace', true));
        } catch (Throwable $e) {
            report($e);
            $document->update(['status' => 'failed', 'error' => 'تعذر تشغيل الاستخراج: '.$e->getMessage()]);
        }

        return $this->statusPayload($document->fresh());
    }

    public function extractStatus(Document $document): JsonResponse
    {
        if ($document->status === 'processing' && $this->isStale($document)) {
            $document->update(['status' => 'failed', 'error' => 'توقف الاستخراج بدون نتيجة (ربما أُغلق السيرفر). اضغط إعادة الاستخراج.']);
        }

        return $this->statusPayload($document);
    }

    private function statusPayload(Document $document): JsonResponse
    {
        $ok = $document->status !== 'failed';

        return response()->json([
            'ok' => $ok,
            'status' => $document->status,
            'count' => $document->status === 'done' ? $document->questions()->count() : null,
            'elapsed' => (int) $document->updated_at?->diffInSeconds(now(), true),
            'message' => $ok ? null : $document->error,
        ], $ok ? 200 : 422);
    }

    /** "جارٍ الاستخراج" من أكثر من 25 دقيقة = العملية ماتت */
    private function isStale(Document $document): bool
    {
        return $document->updated_at && $document->updated_at->lt(now()->subMinutes(25));
    }

    public function update(Request $request, Document $document)
    {
        $document->update($request->validate([
            'title' => ['required', 'string', 'max:190'],
            'subject' => ['nullable', 'string', 'max:190'],
        ]));

        return back()->with('success', 'تم حفظ بيانات الملف.');
    }

    public function destroy(Document $document)
    {
        Storage::disk('local')->delete($document->path);
        $document->questions()->whereDoesntHave('exams')->delete();
        $document->delete();

        return redirect()->route('documents.index')->with('success', 'تم حذف الملف.');
    }
}
