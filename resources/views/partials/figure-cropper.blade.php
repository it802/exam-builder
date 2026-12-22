{{-- نافذة قص الرسمة من صفحة الـ PDF الأصلي. تُفتح بـ: $dispatch('crop-figure', {...}) --}}
<div x-data="figureCropper" @crop-figure.window="open($event.detail)" @keydown.escape.window="close()"
     x-show="show" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 sm:p-6">
    <div class="flex max-h-full w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" @click.outside="close()">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
            <div>
                <h3 class="font-bold text-slate-900">قص الرسمة من الملف</h3>
                <p class="text-xs text-slate-500">اسحب بالماوس لتحديد الرسمة على الصفحة، ثم اضغط حفظ.</p>
            </div>
            <div class="flex items-center gap-2 text-sm">
                <button type="button" class="btn-ghost btn-sm" @click="go(-1)" :disabled="page <= 1 || loading">→ السابقة</button>
                <span class="font-semibold text-slate-600">صفحة <span x-text="page"></span> / <span x-text="pages"></span></span>
                <button type="button" class="btn-ghost btn-sm" @click="go(1)" :disabled="page >= pages || loading">التالية ←</button>
            </div>
        </div>

        <div x-ref="stage" class="relative flex-1 overflow-auto bg-slate-100 p-3" style="scrollbar-gutter: stable;">
            <div class="relative mx-auto w-fit select-none" @pointerdown="down($event)" @pointermove="move($event)" @pointerup="up()" @pointerleave="up()" style="touch-action: none; cursor: crosshair;">
                <canvas x-ref="canvas" class="block bg-white shadow"></canvas>
                <div class="pointer-events-none absolute border-2 border-brand-600 bg-brand-500/15 shadow-[0_0_0_9999px_rgba(15,23,42,0.35)]" :style="rectStyle"></div>
            </div>
            <div x-show="loading" class="absolute inset-0 grid place-items-center bg-white/60 text-sm font-semibold text-slate-600">جارٍ تحميل الصفحة...</div>
        </div>

        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-slate-100 bg-slate-50 px-5 py-2.5 text-sm">
            <label class="flex items-center gap-2 font-semibold text-slate-700">
                <input type="checkbox" x-model="clean" class="h-4 w-4 accent-brand-600"> إزالة العلامة المائية
            </label>
            <label x-show="clean" class="flex flex-1 items-center gap-2 text-xs text-slate-500">
                <span class="whitespace-nowrap">أقوى</span>
                <input type="range" min="120" max="230" step="5" x-model="strength" class="w-full min-w-24 accent-brand-600">
                <span class="whitespace-nowrap">أخف</span>
            </label>
            <p class="w-full text-xs text-slate-400">المعاينة فوق بتوريك النتيجة، والرسمة بتتحفظ أبيض وأسود. لو فيها ألوان مهمة شيل العلامة.</p>
        </div>

        <div class="flex items-center justify-between gap-3 border-t border-slate-100 px-5 py-3">
            <p class="text-sm text-rose-600" x-text="error"></p>
            <div class="flex gap-2">
                <button type="button" class="btn-ghost" @click="close()">إلغاء</button>
                <button type="button" class="btn-primary" @click="save()" :disabled="!valid || saving" x-text="saving ? 'جارٍ الحفظ...' : 'حفظ الرسمة'"></button>
            </div>
        </div>
    </div>
</div>
