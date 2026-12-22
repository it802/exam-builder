<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="pdfjs-base" content="{{ asset('vendor/pdfjs') }}">
    <title>@yield('title', 'لوحة التحكم') — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased" x-data="{ menu: false }">
@php
    $nav = [
        ['dashboard', 'الرئيسية', 'M3 12l9-9 9 9M5 10v10h14V10', 'dashboard'],
        ['documents.index', 'ملفات PDF', 'M7 3h7l5 5v13H7zM14 3v5h5', 'documents.*'],
        ['questions.index', 'بنك الأسئلة', 'M9 9a3 3 0 115 2c-1 .6-2 1.2-2 2.5M12 17h.01M4 4h16v16H4z', 'questions.*'],
        ['exams.index', 'الامتحانات', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M9 12h6M9 16h4', 'exams.*'],
        ['notes.index', 'تنسيق المذكرات', 'M4 5h16M4 10h10M4 15h16M4 20h10', 'notes.*'],
        ['branding.edit', 'الهوية والإعدادات', 'M12 3a9 9 0 100 18c1 0 1.5-.8 1.5-1.5 0-.4-.2-.7-.4-1-.2-.3-.4-.6-.4-1 0-.8.7-1.5 1.5-1.5H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 11a1 1 0 100-2 1 1 0 000 2zM10.5 7.5a1 1 0 100-2 1 1 0 000 2zM15 8a1 1 0 100-2 1 1 0 000 2z', 'branding.*'],
    ];
@endphp

<div class="min-h-screen lg:flex">
    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 right-0 z-40 w-72 translate-x-full bg-gradient-to-b from-brand-900 to-slate-900 p-5 transition-transform lg:static lg:translate-x-0 flex flex-col"
           :class="menu && '!translate-x-0'">
        <a href="{{ route('dashboard') }}" class="mb-8 flex items-center gap-3 px-2">
            <span class="grid h-11 w-11 place-items-center rounded-2xl bg-white/10 text-amber-300 ring-1 ring-white/20">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.25v13m0-13C10.8 5.5 9.2 5 7.5 5S4.2 5.5 3 6.25v13C4.2 18.5 5.8 18 7.5 18s3.3.5 4.5 1.25m0-13C13.2 5.5 14.8 5 16.5 5s3.3.5 4.5 1.25v13C19.8 18.5 18.2 18 16.5 18s-3.3.5-4.5 1.25"/></svg>
            </span>
            <span>
                <span class="block text-lg font-extrabold text-white leading-tight">صانع الامتحانات</span>
                <span class="block text-xs text-slate-400">استخراج ذكي بـ Gemini AI</span>
            </span>
        </a>

        <nav class="space-y-1.5 flex-1">
            @foreach ($nav as [$route, $label, $icon, $pattern])
                <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($pattern) ? 'nav-active' : '' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    {{ $label }}
                </a>
            @endforeach
        </nav>

        <div class="mt-6 rounded-2xl bg-white/5 p-4 ring-1 ring-white/10">
            <p class="text-sm font-bold text-white">ابدأ بسرعة</p>
            <p class="mt-1 text-xs leading-relaxed text-slate-400">ارفع ملف أسئلة، اختر ما تريد، ثم صدّر ورقة امتحان بهويتك.</p>
            <a href="{{ route('documents.index') }}#upload" class="mt-3 inline-flex text-xs font-bold text-amber-300 hover:text-amber-200">رفع ملف جديد ←</a>
        </div>
    </aside>
    <div x-show="menu" x-cloak @click="menu=false" class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>

    {{-- Main --}}
    <div class="flex-1 min-w-0">
        <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/80 backdrop-blur">
            <div class="flex items-center gap-4 px-4 py-4 sm:px-8">
                <button class="btn-ghost lg:hidden" @click="menu=true" aria-label="القائمة">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-xl font-extrabold text-slate-900">@yield('title', 'لوحة التحكم')</h1>
                    @hasSection('subtitle')
                        <p class="truncate text-sm text-slate-500">@yield('subtitle')</p>
                    @endif
                </div>
                <div class="flex items-center gap-2">@yield('actions')</div>
            </div>
        </header>

        <main class="px-4 py-6 sm:px-8 sm:py-8">
            @if (session('success'))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)"
                     class="mb-6 flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M5 13l4 4L19 7"/></svg>
                    <span class="flex-1">{{ session('success') }}</span>
                    <button @click="show=false" class="text-emerald-600 hover:text-emerald-800">&times;</button>
                </div>
            @endif
            @if ($errors->any())
                <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                    <p class="font-bold mb-1">يرجى مراجعة ما يلي:</p>
                    <ul class="list-disc pr-5 space-y-0.5">
                        @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
@include('partials.figure-cropper')
@stack('scripts')
</body>
</html>
