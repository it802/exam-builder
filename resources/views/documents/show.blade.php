@extends('layouts.app')
@section('title', $document->title)
@section('subtitle', ($document->pages ? $document->pages.' صفحة · ' : '').$document->humanSize().($document->subject ? ' · '.$document->subject : ''))
@section('actions')
    <a href="{{ route('documents.file', $document) }}" target="_blank" class="btn-secondary hidden sm:inline-flex">عرض الملف الأصلي</a>
@endsection

@section('content')
    @if (request('extracted') !== null)
        <div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
            ✓ تم استخراج {{ request('extracted') }} سؤال. راجع الأسئلة، عدّل ما يلزم، ثم اختر ما تريد إضافته للامتحان.
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="min-w-0 order-2 xl:order-1">
            {{-- Extraction panel --}}
            <section x-data="extractor(@js(route('documents.extract', $document)), @js(route('documents.extract-status', $document)), @js($autostart), @js($document->status === 'processing'), @js((int) $document->updated_at?->diffInSeconds(now(), true)))" class="card mb-6 p-5">
                <div x-show="!running" class="flex flex-col gap-4 sm:flex-row sm:items-center">
                    <div class="flex-1">
                        <div class="flex items-center gap-2">
                            <h3 class="font-bold text-slate-900">استخراج الأسئلة بالذكاء الاصطناعي</h3>
                            @include('partials.status-badge', ['status' => $document->status, 'label' => $document->statusLabel()])
                        </div>
                        <p class="mt-1 text-sm text-slate-500">
                            @if ($document->status === 'done')
                                آخر استخراج {{ $document->extracted_at?->diffForHumans() }}. إعادة الاستخراج تستبدل الأسئلة غير المستخدمة في امتحانات.
                            @else
                                Gemini سيقرأ كل صفحات الملف (حتى الممسوحة ضوئياً) ويستخرج الأسئلة بأنواعها وخياراتها.
                            @endif
                        </p>
                        @if ($document->status === 'failed' && $document->error)
                            <p x-show="!error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $document->error }}</p>
                        @endif
                        <p x-show="error" x-cloak x-text="error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700"></p>
                    </div>
                    <button @click="run()" class="btn-primary">
                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2l2.4 6.6L21 11l-6.6 2.4L12 20l-2.4-6.6L3 11l6.6-2.4z"/></svg>
                        {{ $document->status === 'done' ? 'إعادة الاستخراج' : 'ابدأ الاستخراج' }}
                    </button>
                </div>

                <div x-show="running" x-cloak class="py-4">
                    <div class="mb-5 flex items-center gap-4">
                        <span class="relative grid h-14 w-14 place-items-center">
                            <span class="absolute inset-0 animate-spin rounded-full border-4 border-brand-100 border-t-brand-600"></span>
                            <svg class="h-6 w-6 text-brand-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2l2.4 6.6L21 11l-6.6 2.4L12 20l-2.4-6.6L3 11l6.6-2.4z"/></svg>
                        </span>
                        <div>
                            <p class="font-bold text-slate-900">Gemini يحلل الملف الآن...</p>
                            <p class="text-sm text-slate-500">قد يستغرق ذلك من 20 ثانية إلى عدة دقائق حسب حجم الملف. الاستخراج شغال في الخلفية، فتقدر تتنقل في الموقع وترجع للصفحة دي. <span class="font-mono" x-text="elapsed + 'ث'"></span></p>
                        </div>
                    </div>
                    <ol class="grid gap-2 sm:grid-cols-4">
                        <template x-for="(s, i) in steps" :key="i">
                            <li class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold transition"
                                :class="i < step ? 'bg-emerald-50 text-emerald-700' : (i === step ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-200' : 'bg-slate-50 text-slate-400')">
                                <span x-text="i < step ? '✓' : (i + 1)"></span><span x-text="s"></span>
                            </li>
                        </template>
                    </ol>
                </div>
            </section>

            {{-- قص الرسومات تلقائياً من الأماكن التي حددها Gemini --}}
            @php
                $pendingFigures = $document->questions
                    ->filter(fn ($q) => $q->has_figure && $q->figure_box && ! $q->figure_path)
                    ->map(fn ($q) => $q->cropperPayload())->values();
                $missingFigures = $document->questions->filter(fn ($q) => $q->has_figure && ! $q->figure_box && ! $q->figure_path)->count();
            @endphp
            @if ($pendingFigures->isNotEmpty())
                <section x-data="autoFigures(@js($pendingFigures))" class="card mb-6 p-4">
                    <div class="flex items-center gap-3 text-sm">
                        <span x-show="running" class="h-5 w-5 animate-spin rounded-full border-2 border-brand-100 border-t-brand-600"></span>
                        <span x-show="!running" class="text-emerald-600">✓</span>
                        <p class="flex-1 font-semibold text-slate-700">
                            <span x-show="running">جارٍ قص الرسومات من الملف... <span x-text="done"></span> / <span x-text="items.length"></span></span>
                            <span x-show="!running" x-cloak>تم قص <span x-text="done - failed"></span> رسمة. راجعها، ولو قصّ أي رسمة مش مظبوط اضغط "إعادة قص الرسمة".</span>
                        </p>
                    </div>
                    <div class="mt-3 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-500 transition-all" :style="`width:${items.length ? done / items.length * 100 : 0}%`"></div></div>
                </section>
            @elseif ($missingFigures)
                <div class="mb-6 rounded-2xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800">
                    {{ $missingFigures }} سؤال فيه رسمة لم تُضف بعد. اضغط "✂ قص الرسمة من الملف" تحت كل سؤال وحدد الرسمة بالماوس، أو أعد الاستخراج ليحدد Gemini أماكن الرسومات تلقائياً.
                </div>
            @endif

            {{-- Questions --}}
            @if ($document->questions->isNotEmpty())
                <div x-data="picker(@js($document->questions->pluck('id')))">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h3 class="text-lg font-bold text-slate-900">الأسئلة المستخرجة <span class="font-normal text-slate-400">({{ $document->questions->count() }})</span></h3>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="toggleAll()" class="btn-secondary btn-sm" x-text="allSelected ? 'إلغاء تحديد الكل' : 'تحديد الكل'"></button>
                        </div>
                    </div>
                    <div class="space-y-3 pb-28">
                        @foreach ($document->questions as $question)
                            @include('partials.question-card')
                        @endforeach
                    </div>
                    @include('partials.selection-bar', ['exams' => \App\Models\Exam::latest()->get(['id', 'title'])])
                </div>
            @elseif ($document->status === 'done')
                <div class="card px-5 py-14 text-center text-slate-500">لم يتم العثور على أسئلة في هذا الملف.</div>
            @endif
        </div>

        {{-- Sidebar: preview + details --}}
        <aside class="order-1 space-y-6 xl:order-2">
            <section class="card overflow-hidden">
                <iframe src="{{ route('documents.file', $document) }}#toolbar=0&view=FitH" class="h-[420px] w-full bg-slate-100 xl:h-[520px]" title="معاينة الملف"></iframe>
            </section>
            <form method="POST" action="{{ route('documents.update', $document) }}" class="card space-y-4 p-5">
                @csrf @method('PUT')
                <h3 class="font-bold text-slate-900">بيانات الملف</h3>
                <div>
                    <label class="label">العنوان</label>
                    <input name="title" value="{{ old('title', $document->title) }}" class="input" required>
                </div>
                <div>
                    <label class="label">المادة</label>
                    <input name="subject" value="{{ old('subject', $document->subject) }}" class="input">
                </div>
                <div class="flex items-center justify-between">
                    <button class="btn-secondary btn-sm">حفظ</button>
                </div>
            </form>
            <form method="POST" action="{{ route('documents.destroy', $document) }}" onsubmit="return confirm('حذف الملف؟ الأسئلة المستخدمة في امتحانات ستبقى.')">
                @csrf @method('DELETE')
                <button class="btn-danger w-full">حذف الملف</button>
            </form>
        </aside>
    </div>
@endsection
