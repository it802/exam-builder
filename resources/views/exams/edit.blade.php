@extends('layouts.app')
@section('title', $exam->title)
@section('subtitle', 'رتّب الأسئلة بالسحب، حدد الدرجات، ثم صدّر الورقة بهويتك')
@section('actions')
    <form method="POST" action="{{ route('exams.duplicate', $exam) }}">@csrf<button class="btn-ghost hidden sm:inline-flex">نسخ</button></form>
@endsection

@section('content')
    <form method="POST" action="{{ route('exams.update', $exam) }}" x-data="examBuilder" class="grid gap-6 xl:grid-cols-[1fr_360px]">
        @csrf @method('PUT')

        {{-- Questions --}}
        <section class="min-w-0">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-lg font-bold text-slate-900">أسئلة الامتحان <span class="font-normal text-slate-400">({{ $exam->questions->count() }})</span></h3>
                <div class="flex flex-wrap items-center gap-2">
                    <div x-data="{ v: 1 }" class="flex items-center gap-1 rounded-xl border border-slate-200 bg-white p-1">
                        <input type="number" step="0.5" min="0" x-model="v" class="w-16 rounded-lg px-2 py-1 text-sm focus:outline-none">
                        <button type="button" @click="fillMarks(v)" class="btn-ghost btn-sm">درجة لكل الأسئلة</button>
                    </div>
                    <a href="{{ route('questions.index') }}" class="btn-secondary btn-sm">+ من بنك الأسئلة</a>
                    <a href="{{ route('questions.create', ['exam' => $exam->id]) }}" class="btn-secondary btn-sm">+ سؤال يدوي</a>
                </div>
            </div>

            @if ($exam->questions->isEmpty())
                <div class="card px-5 py-16 text-center">
                    <p class="font-bold text-slate-700">لا توجد أسئلة في هذا الامتحان</p>
                    <p class="mt-1 text-sm text-slate-500">اذهب إلى بنك الأسئلة أو صفحة أي ملف، اختر الأسئلة، ثم اضغط "إضافة للامتحان".</p>
                </div>
            @endif

            <ol x-ref="list" class="space-y-3">
                @foreach ($exam->questions as $question)
                    @php($letters = $question->isRtl() ? ['أ','ب','ج','د','هـ','و','ز','ح'] : ['a','b','c','d','e','f','g','h'])
                    <li class="card flex gap-3 p-4">
                        <input type="hidden" name="order[]" value="{{ $question->id }}">
                        <div class="flex flex-col items-center gap-2">
                            <span class="drag-handle grid h-9 w-9 cursor-grab place-items-center rounded-xl bg-slate-100 text-slate-400 hover:bg-slate-200 active:cursor-grabbing" title="اسحب لإعادة الترتيب">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>
                            </span>
                            <span data-index class="text-sm font-extrabold text-brand-700"></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1.5 flex flex-wrap items-center gap-2">
                                @include('partials.type-badge')
                                @if ($question->document)<span class="truncate text-xs text-slate-400">{{ $question->document->title }}</span>@endif
                            </div>
                            <p class="font-semibold leading-relaxed text-slate-900" dir="{{ $question->isRtl() ? 'rtl' : 'ltr' }}">{!! \App\Support\RichText::render($question->text) !!}</p>
                            @if ($question->options)
                                <p class="mt-1.5 text-sm text-slate-500" dir="{{ $question->isRtl() ? 'rtl' : 'ltr' }}">
                                    @foreach ($question->options as $i => $o)<span class="ml-3"><b>{{ $letters[$i] ?? $i + 1 }})</b> {{ $o }}</span>@endforeach
                                </p>
                            @endif
                            @include('partials.question-figure')
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-2">
                            <label class="flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                                الدرجة
                                <input type="number" step="0.25" min="0" data-mark name="marks[{{ $question->id }}]" value="{{ $question->pivot->marks + 0 ?: '' }}" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-sm text-slate-800 focus:border-brand-500 focus:outline-none">
                            </label>
                            <div class="flex gap-1">
                                <a href="{{ route('questions.edit', [$question, 'back' => url()->current()]) }}" class="btn-ghost btn-sm">تعديل</a>
                                <button type="submit" form="remove-{{ $question->id }}" class="btn-ghost btn-sm text-rose-600">إزالة</button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- Settings --}}
        <aside class="space-y-5">
            <section class="card space-y-4 p-5 xl:sticky xl:top-24">
                <h3 class="font-bold text-slate-900">بيانات ورقة الامتحان</h3>
                <div>
                    <label class="label">عنوان الامتحان</label>
                    <input name="title" value="{{ old('title', $exam->title) }}" class="input" required>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label">المادة</label><input name="subject" value="{{ old('subject', $exam->subject) }}" class="input"></div>
                    <div><label class="label">الصف</label><input name="grade" value="{{ old('grade', $exam->grade) }}" class="input"></div>
                    <div><label class="label">الفترة / الفصل</label><input name="term" value="{{ old('term', $exam->term) }}" class="input"></div>
                    <div><label class="label">الزمن</label><input name="duration" value="{{ old('duration', $exam->duration) }}" class="input" placeholder="ساعتان"></div>
                </div>
                <div>
                    <label class="label">الدرجة الكلية</label>
                    <input name="total_marks" type="number" step="0.5" value="{{ old('total_marks', $exam->total_marks + 0 ?: '') }}" class="input" :placeholder="total ? 'مجموع الأسئلة: ' + total : ''">
                    <p class="mt-1 text-xs text-slate-500" x-show="total" x-cloak>مجموع درجات الأسئلة: <b x-text="total"></b></p>
                </div>
                <div>
                    <label class="label">التعليمات</label>
                    <textarea name="instructions" rows="3" class="input">{{ old('instructions', $exam->instructions) }}</textarea>
                </div>
                <div class="space-y-2 rounded-xl bg-slate-50 p-3">
                    <p class="text-xs font-bold text-slate-500">رأس ورقة الامتحان</p>
                    @if (\App\Models\Setting::brand()['cover_path'])
                        <input type="hidden" name="cover_field" value="1">
                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="show_cover" value="1" @checked($exam->show_cover) class="h-4 w-4 accent-brand-600"> الغلاف أول صفحة <span class="font-normal text-slate-500">(من الهوية)</span></label>
                    @else
                        <p class="text-xs text-slate-500">تقدر تضيف غلاف بهويتك أول صفحة من <a href="{{ route('branding.edit') }}" class="font-semibold text-brand-700 underline">الهوية</a>.</p>
                    @endif
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_title" value="1" @checked($exam->show_title) class="h-4 w-4 accent-brand-600"> شريط عنوان الامتحان</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_info_table" value="1" @checked($exam->show_info_table) class="h-4 w-4 accent-brand-600"> جدول البيانات (المادة، الصف، الزمن، عدد الأسئلة...)</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_student_fields" value="1" @checked($exam->show_student_fields) class="h-4 w-4 accent-brand-600"> خانات اسم الطالب والفصل والدرجة</label>
                    <div class="border-t border-slate-200 pt-2" x-data="{ s: @js((float) old('top_spacing', $exam->top_spacing)) }">
                        <label class="flex items-center justify-between text-sm">
                            <span>مسافة قبل أول سؤال</span>
                            <span class="flex items-center gap-1">
                                <input type="number" name="top_spacing" x-model.number="s" min="0" max="150" step="1" class="input w-20 px-2 py-1 text-center">
                                <span class="text-xs text-slate-500">مم</span>
                            </span>
                        </label>
                        <input type="range" x-model.number="s" min="0" max="80" step="1" class="mt-1 w-full accent-brand-600">
                        <p class="text-xs text-slate-500">بتبعد أول سؤال عن الهيدر/اللوجو في الصفحة الأولى بس. دوس "حفظ ومعاينة PDF" تشوف النتيجة.</p>
                    </div>
                </div>
                @php($answeredCount = $exam->questions->filter(fn ($q) => filled(trim((string) $q->answer)))->count())
                <div class="rounded-xl p-3 {{ $exam->show_solutions ? 'bg-rose-50 ring-1 ring-rose-200' : 'bg-slate-50' }}">
                    <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="show_solutions" value="1" @checked($exam->show_solutions) class="h-4 w-4 accent-rose-600"> إظهار إجابات الأسئلة المحلولة <span class="font-normal text-slate-500">(السؤال اللي ليه إجابة ينزل محلول بالأخضر، واللي من غير إجابة يفضل فاضي)</span></label>
                    <p class="mt-1 text-xs text-slate-500">
                        @if ($answeredCount)
                            {{ $answeredCount }} من {{ $exam->questions->count() }} سؤال ليهم إجابة محفوظة. الاختيار الصح بيتعلّم، وصح/خطأ بيتحط ✓ أو ✗، وأكمل بيتملا الفراغ، والباقي الإجابة بتتكتب تحت السؤال.
                        @else
                            مفيش أسئلة في الامتحان ليها إجابة محفوظة. تقدر تكتب الإجابة من "تعديل" السؤال.
                        @endif
                    </p>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="group_by_type" value="1" @checked($exam->group_by_type) class="h-4 w-4 accent-brand-600"> تجميع الأسئلة حسب النوع (السؤال الأول، الثاني...)</label>

                <div class="grid gap-2 border-t border-slate-100 pt-4">
                    <button class="btn-secondary">حفظ</button>
                    <button name="then" value="preview" formtarget="_blank" class="btn-primary">حفظ ومعاينة PDF</button>
                    <div class="grid grid-cols-2 gap-2">
                        <a href="{{ route('exams.pdf', [$exam, 'download' => 1]) }}" class="btn-secondary btn-sm">تحميل الورقة</a>
                        <a href="{{ route('exams.pdf', [$exam, 'answers' => 1]) }}" target="_blank" class="btn-secondary btn-sm">نموذج الإجابة</a>
                    </div>
                    <a href="{{ route('branding.edit') }}" class="text-center text-xs font-semibold text-brand-600 hover:underline">تعديل الهوية (الشعار، الألوان، الخط)</a>
                </div>
            </section>
        </aside>
    </form>

    @foreach ($exam->questions as $question)
        <form id="remove-{{ $question->id }}" method="POST" action="{{ route('exams.remove-question', [$exam, $question]) }}" class="hidden">@csrf @method('DELETE')</form>
    @endforeach
@endsection
