@extends('layouts.app')
@section('title', 'بنك الأسئلة')
@section('subtitle', 'كل الأسئلة المستخرجة من ملفاتك — ابحث، فلتر، واختر لإضافتها لامتحان')
@section('actions')
    <a href="{{ route('questions.create') }}" class="btn-secondary">+ سؤال يدوي</a>
@endsection

@section('content')
    <form method="GET" class="card mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_180px_150px_220px_auto]">
        <input name="q" value="{{ request('q') }}" class="input" placeholder="ابحث في نص السؤال أو الموضوع...">
        <select name="type" class="input">
            <option value="">كل الأنواع</option>
            @foreach (\App\Models\Question::TYPES as $k => $v)
                <option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <select name="difficulty" class="input">
            <option value="">كل المستويات</option>
            @foreach (\App\Models\Question::DIFFICULTIES as $k => $v)
                <option value="{{ $k }}" @selected(request('difficulty') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <select name="document" class="input">
            <option value="">كل الملفات</option>
            @foreach ($documents as $doc)
                <option value="{{ $doc->id }}" @selected((string) request('document') === (string) $doc->id)>{{ $doc->title }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <button class="btn-primary flex-1">بحث</button>
            @if (request()->hasAny(['q', 'type', 'difficulty', 'document']))
                <a href="{{ route('questions.index') }}" class="btn-ghost">مسح</a>
            @endif
        </div>
    </form>

    @if ($questions->isEmpty())
        <div class="card px-5 py-20 text-center">
            <p class="text-lg font-bold text-slate-700">لا توجد أسئلة</p>
            <p class="mt-1 text-sm text-slate-500">ارفع ملف PDF واستخرج منه الأسئلة، أو غيّر الفلاتر.</p>
            <a href="{{ route('documents.index') }}#upload" class="btn-primary mt-5">رفع ملف</a>
        </div>
    @else
        <div x-data="picker(@js($questions->pluck('id')))">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-500">عرض {{ $questions->firstItem() }}–{{ $questions->lastItem() }} من {{ $questions->total() }} سؤال</p>
                <div class="flex items-center gap-2">
                    <button type="button" @click="toggleAll()" class="btn-secondary btn-sm" x-text="allSelected ? 'إلغاء تحديد الصفحة' : 'تحديد كل الصفحة'"></button>
                    <form method="POST" action="{{ route('questions.bulk-destroy') }}" x-show="selected.length" x-cloak
                          onsubmit="return confirm('حذف الأسئلة المختارة نهائياً من البنك وكل الامتحانات؟')">
                        @csrf @method('DELETE')
                        <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                        <button class="btn-danger btn-sm">حذف المختار</button>
                    </form>
                </div>
            </div>
            <div class="space-y-3 pb-28">
                @foreach ($questions as $question)
                    @include('partials.question-card', ['showDocument' => true])
                @endforeach
            </div>
            <div class="pb-24">{{ $questions->links() }}</div>
            @include('partials.selection-bar')
        </div>
    @endif
@endsection
