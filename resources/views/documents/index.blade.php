@extends('layouts.app')
@section('title', 'ملفات PDF')
@section('subtitle', 'ارفع ملفات الأسئلة (نصية أو ممسوحة ضوئياً) ليتم استخراج الأسئلة منها')

@section('content')
    {{-- Upload --}}
    <form id="upload" method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data"
          x-data="uploader" class="card mb-8 p-5 sm:p-6" @submit="$refs.submit.disabled = true; $refs.submit.innerText = 'جارٍ الرفع...'">
        @csrf
        <label @dragover.prevent="dragging=true" @dragleave.prevent="dragging=false" @drop.prevent="dragging=false; add($event.dataTransfer.files)"
               :class="dragging ? 'border-brand-500 bg-brand-50' : 'border-slate-300 bg-slate-50/60 hover:border-brand-400 hover:bg-brand-50/40'"
               class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed px-6 py-12 text-center transition">
            <span class="mb-4 grid h-16 w-16 place-items-center rounded-2xl bg-white text-brand-600 shadow-sm ring-1 ring-slate-200">
                <svg class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7 9m5-5l5 5M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
            </span>
            <span class="text-lg font-bold text-slate-800">اسحب ملفات PDF هنا أو اضغط للاختيار</span>
            <span class="mt-1 text-sm text-slate-500">حتى 10 ملفات · 50 ميجا للملف · يدعم الملفات النصية والممسوحة ضوئياً</span>
            <input x-ref="input" type="file" name="files[]" accept="application/pdf,.pdf" multiple class="hidden" @change="add($event.target.files); ">
        </label>

        <template x-if="files.length">
            <div class="mt-5">
                <ul class="mb-4 grid gap-2 sm:grid-cols-2">
                    <template x-for="(file, i) in files" :key="file.name + i">
                        <li class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-rose-50 text-[10px] font-extrabold text-rose-600">PDF</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold" x-text="file.name"></span>
                                <span class="block text-xs text-slate-500" x-text="size(file.size)"></span>
                            </span>
                            <button type="button" @click="remove(i)" class="btn-ghost btn-sm text-rose-600">&times;</button>
                        </li>
                    </template>
                </ul>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <label class="label" for="subject">المادة (اختياري)</label>
                        <input id="subject" name="subject" class="input" placeholder="مثال: الرياضيات - الصف التاسع">
                    </div>
                    <button x-ref="submit" class="btn-primary sm:w-56">
                        رفع وبدء الاستخراج
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" d="M15 19l-7-7 7-7"/></svg>
                    </button>
                </div>
            </div>
        </template>
    </form>

    {{-- List --}}
    <section class="card overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-bold text-slate-900">كل الملفات <span class="text-slate-400 font-normal">({{ $documents->total() }})</span></h3></div>
        @if ($documents->isEmpty())
            <p class="px-5 py-16 text-center text-slate-500">لم ترفع أي ملفات بعد.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-right text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3">الملف</th>
                            <th class="px-5 py-3">المادة</th>
                            <th class="px-5 py-3">الصفحات</th>
                            <th class="px-5 py-3">الأسئلة</th>
                            <th class="px-5 py-3">الحالة</th>
                            <th class="px-5 py-3">تاريخ الرفع</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($documents as $doc)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <a href="{{ route('documents.show', $doc) }}" class="flex items-center gap-3">
                                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-rose-50 text-[10px] font-extrabold text-rose-600">PDF</span>
                                        <span>
                                            <span class="block font-semibold text-slate-800 hover:text-brand-600">{{ $doc->title }}</span>
                                            <span class="block text-xs text-slate-400">{{ $doc->humanSize() }}</span>
                                        </span>
                                    </a>
                                </td>
                                <td class="px-5 py-3.5 text-slate-600">{{ $doc->subject ?: '—' }}</td>
                                <td class="px-5 py-3.5 text-slate-600">{{ $doc->pages ?: '—' }}</td>
                                <td class="px-5 py-3.5 font-bold text-slate-800">{{ $doc->questions_count }}</td>
                                <td class="px-5 py-3.5">@include('partials.status-badge', ['status' => $doc->status, 'label' => $doc->statusLabel()])</td>
                                <td class="px-5 py-3.5 text-slate-500">{{ $doc->created_at->format('Y/m/d') }}</td>
                                <td class="px-5 py-3.5 text-left">
                                    <a href="{{ route('documents.show', $doc) }}" class="btn-secondary btn-sm">فتح</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-4">{{ $documents->links() }}</div>
        @endif
    </section>
@endsection
