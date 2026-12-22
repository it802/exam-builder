@extends('layouts.app')
@section('title', 'لوحة التحكم')
@section('subtitle', 'نظرة عامة على ملفاتك وبنك الأسئلة والامتحانات')
@section('actions')
    <a href="{{ route('documents.index') }}#upload" class="btn-primary">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
        رفع ملف PDF
    </a>
@endsection

@section('content')
    @unless ($geminiReady)
        <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center">
            <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700">!</div>
            <div class="flex-1 text-sm text-amber-900">
                <p class="font-bold">مفتاح Gemini غير مضبوط بعد</p>
                <p>أضف <code class="rounded bg-amber-100 px-1" dir="ltr">GEMINI_API_KEY</code> في ملف <code class="rounded bg-amber-100 px-1">.env</code> لتفعيل استخراج الأسئلة. يمكنك الحصول عليه مجاناً من Google AI Studio.</p>
            </div>
        </div>
    @endunless

    {{-- Hero --}}
    <section class="relative mb-8 overflow-hidden rounded-3xl bg-gradient-to-l from-brand-700 via-brand-600 to-indigo-700 p-6 text-white sm:p-10">
        <div class="absolute -left-10 -top-10 h-56 w-56 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute bottom-0 left-40 h-40 w-40 rounded-full bg-amber-300/20 blur-2xl"></div>
        <div class="relative max-w-2xl">
            <span class="badge bg-white/15 text-white ring-1 ring-white/20 mb-4">مدعوم بـ Gemini AI ✦</span>
            <h2 class="text-2xl font-extrabold leading-snug sm:text-3xl">من ملف أسئلة ممسوح إلى ورقة امتحان بهويتك في دقائق</h2>
            <p class="mt-3 text-white/80 leading-relaxed">ارفع أي ملف PDF (نصي أو صور ممسوحة)، وسيستخرج الذكاء الاصطناعي كل الأسئلة بأنواعها وخياراتها. اختر ما تريد ورتّبه، ثم صدّر PDF بشعارك وألوانك.</p>
        </div>
        <ol class="relative mt-8 grid gap-3 sm:grid-cols-4">
            @foreach (['ارفع ملف PDF', 'استخراج تلقائي بالذكاء الاصطناعي', 'اختر الأسئلة ورتّبها', 'صدّر PDF بهويتك'] as $i => $step)
                <li class="flex items-center gap-3 rounded-2xl bg-white/10 px-4 py-3 ring-1 ring-white/15">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-400 text-sm font-extrabold text-slate-900">{{ $i + 1 }}</span>
                    <span class="text-sm font-semibold">{{ $step }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Stats --}}
    <div class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ([
            ['ملفات مرفوعة', $stats['documents'], 'bg-sky-100 text-sky-700', route('documents.index')],
            ['سؤال في البنك', $stats['questions'], 'bg-emerald-100 text-emerald-700', route('questions.index')],
            ['امتحان', $stats['exams'], 'bg-violet-100 text-violet-700', route('exams.index')],
            ['ملفات فشل استخراجها', $stats['failed'], 'bg-rose-100 text-rose-700', route('documents.index')],
        ] as [$label, $value, $color, $link])
            <a href="{{ $link }}" class="card p-5 transition hover:-translate-y-0.5 hover:shadow-md">
                <p class="text-sm font-semibold text-slate-500">{{ $label }}</p>
                <p class="mt-2 flex items-end justify-between">
                    <span class="text-3xl font-extrabold text-slate-900">{{ number_format($value) }}</span>
                    <span class="h-2.5 w-10 rounded-full {{ $color }}"></span>
                </p>
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Recent documents --}}
        <section class="card xl:col-span-2">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h3 class="font-bold text-slate-900">آخر الملفات</h3>
                <a href="{{ route('documents.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($documents as $doc)
                    <a href="{{ route('documents.show', $doc) }}" class="flex items-center gap-4 px-5 py-3.5 hover:bg-slate-50">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-rose-50 text-xs font-extrabold text-rose-600">PDF</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold text-slate-800">{{ $doc->title }}</span>
                            <span class="block text-xs text-slate-500">{{ $doc->pages ? $doc->pages.' صفحة · ' : '' }}{{ $doc->created_at->diffForHumans() }}</span>
                        </span>
                        <span class="text-sm font-bold text-slate-700">{{ $doc->questions_count }} <span class="font-normal text-slate-400">سؤال</span></span>
                        @include('partials.status-badge', ['status' => $doc->status, 'label' => $doc->statusLabel()])
                    </a>
                @empty
                    <div class="px-5 py-12 text-center text-sm text-slate-500">لا توجد ملفات بعد. <a class="font-semibold text-brand-600" href="{{ route('documents.index') }}#upload">ارفع أول ملف</a></div>
                @endforelse
            </div>
        </section>

        <div class="space-y-6">
            <section class="card">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h3 class="font-bold text-slate-900">آخر الامتحانات</h3>
                    <a href="{{ route('exams.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">عرض الكل</a>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($exams as $exam)
                        <a href="{{ route('exams.edit', $exam) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50">
                            <span class="truncate font-semibold text-slate-800">{{ $exam->title }}</span>
                            <span class="badge bg-violet-50 text-violet-700">{{ $exam->questions_count }} سؤال</span>
                        </a>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">لم تنشئ امتحانات بعد.</p>
                    @endforelse
                </div>
            </section>

            <section class="card p-5">
                <h3 class="mb-4 font-bold text-slate-900">الأسئلة حسب النوع</h3>
                @php($max = max(1, $byType->max() ?? 1))
                <div class="space-y-3">
                    @foreach (\App\Models\Question::TYPES as $key => $label)
                        <div>
                            <div class="mb-1 flex justify-between text-xs font-semibold text-slate-600"><span>{{ $label }}</span><span>{{ $byType[$key] ?? 0 }}</span></div>
                            <div class="h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-brand-500" style="width: {{ (($byType[$key] ?? 0) / $max) * 100 }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
@endsection
