@extends('layouts.app')
@section('title', 'الامتحانات')
@section('subtitle', 'أوراق الامتحانات التي أنشأتها — عدّل، رتّب، وصدّر بهويتك')

@section('content')
    <form method="POST" action="{{ route('exams.store') }}" class="card mb-6 flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
        @csrf
        <div class="flex-1">
            <label class="label">عنوان امتحان جديد</label>
            <input name="title" class="input" placeholder="مثال: اختبار الفترة الأولى - رياضيات" required>
        </div>
        <div class="sm:w-64">
            <label class="label">المادة</label>
            <input name="subject" class="input">
        </div>
        <button class="btn-primary">إنشاء امتحان</button>
    </form>

    @if ($exams->isEmpty())
        <div class="card px-5 py-20 text-center">
            <p class="text-lg font-bold text-slate-700">لا توجد امتحانات بعد</p>
            <p class="mt-1 text-sm text-slate-500">أنشئ امتحاناً من هنا، أو اختر أسئلة من <a href="{{ route('questions.index') }}" class="font-semibold text-brand-600">بنك الأسئلة</a> وأضفها لامتحان جديد.</p>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($exams as $exam)
                <article class="card flex flex-col p-5 transition hover:shadow-md">
                    <div class="mb-3 flex items-start justify-between gap-3">
                        <a href="{{ route('exams.edit', $exam) }}" class="text-lg font-bold leading-snug text-slate-900 hover:text-brand-600">{{ $exam->title }}</a>
                        <span class="badge shrink-0 bg-violet-50 text-violet-700">{{ $exam->questions_count }} سؤال</span>
                    </div>
                    <dl class="mb-5 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                        @if ($exam->subject)<div>المادة: <span class="text-slate-700">{{ $exam->subject }}</span></div>@endif
                        @if ($exam->grade)<div>الصف: <span class="text-slate-700">{{ $exam->grade }}</span></div>@endif
                        <div>آخر تعديل: <span class="text-slate-700">{{ $exam->updated_at->diffForHumans() }}</span></div>
                    </dl>
                    <div class="mt-auto flex flex-wrap gap-2">
                        <a href="{{ route('exams.edit', $exam) }}" class="btn-secondary btn-sm">تعديل</a>
                        <a href="{{ route('exams.pdf', $exam) }}" target="_blank" class="btn-secondary btn-sm">معاينة PDF</a>
                        <a href="{{ route('exams.pdf', [$exam, 'download' => 1]) }}" class="btn-primary btn-sm">تحميل</a>
                        <form method="POST" action="{{ route('exams.destroy', $exam) }}" class="mr-auto" onsubmit="return confirm('حذف الامتحان؟ الأسئلة ستبقى في البنك.')">
                            @csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-rose-600">حذف</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-6">{{ $exams->links() }}</div>
    @endif
@endsection
