<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\ExamPdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BrandingController extends Controller
{
    public function edit()
    {
        return view('branding.edit', [
            'brand' => Setting::brand(),
            'fonts' => ExamPdfRenderer::BUILTIN_FONTS,
            'geminiReady' => filled(config('services.gemini.key')),
            'geminiModel' => config('services.gemini.model'),
            'gdEnabled' => extension_loaded('gd'),
            'iniFile' => php_ini_loaded_file(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:190'],
            'brand_subtitle' => ['nullable', 'string', 'max:190'],
            'header_right' => ['nullable', 'string', 'max:500'],
            'header_left' => ['nullable', 'string', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:300'],
            'end_text' => ['nullable', 'string', 'max:100'],
            'end_spacing' => ['nullable', 'numeric', 'between:0,100'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'text_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'font_family' => ['required', 'string'],
            'font_size' => ['required', 'numeric', 'between:9,20'],
            'watermark_text' => ['nullable', 'string', 'max:60'],
            'question_numbering' => ['required', 'in:arabic,latin'],
            'margin_top' => ['required', 'numeric', 'between:5,120'],
            'margin_bottom' => ['required', 'numeric', 'between:5,80'],
            'margin_side' => ['required', 'numeric', 'between:5,40'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:4096'],
            'letterhead' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:20480'],
            'font' => ['nullable', 'file', 'max:15360'],
            'cover' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:20480'],
        ], [
            'logo.mimes' => 'الشعار يجب أن يكون PNG أو JPG.',
            'letterhead.mimes' => 'الورقة الرسمية يجب أن تكون PDF أو صورة PNG / JPG.',
            'cover.mimes' => 'الغلاف يجب أن يكون PDF أو صورة PNG / JPG.',
        ]);

        // نتأكد إن ملف الـ PDF يمكن استخدامه كقالب قبل حفظه
        foreach (['letterhead', 'cover'] as $input) {
            if ($request->hasFile($input) && strtolower($request->file($input)->getClientOriginalExtension()) === 'pdf') {
                $pages = ExamPdfRenderer::templatePageCount($request->file($input)->getRealPath());
                if ($pages === null) {
                    return back()->withInput()->withErrors([$input => 'تعذر قراءة ملف الـ PDF (قد يكون محمياً بكلمة مرور أو بصيغة غير مدعومة). جرّب حفظه من جديد بـ "Save as PDF" أو ارفعه كصورة.']);
                }
            }
        }

        $brand = Setting::brand();
        $values = collect($data)->except(['logo', 'letterhead', 'font', 'cover'])->map(fn ($v) => $v ?? '')->all();
        $values['watermark_logo'] = $request->boolean('watermark_logo') ? '1' : '0';
        $values['show_page_numbers'] = $request->boolean('show_page_numbers') ? '1' : '0';

        foreach (['logo' => 'logo_path', 'letterhead' => 'letterhead_path', 'cover' => 'cover_path'] as $input => $key) {
            if ($request->boolean("remove_{$input}")) {
                $brand[$key] && Storage::disk('public')->delete($brand[$key]);
                $values[$key] = null;
            }
            if ($request->hasFile($input)) {
                $brand[$key] && Storage::disk('public')->delete($brand[$key]);
                $values[$key] = $request->file($input)->store('branding', 'public');
            }
        }

        if ($request->hasFile('font')) {
            $ext = strtolower($request->file('font')->getClientOriginalExtension());
            if (! in_array($ext, ['ttf', 'otf'], true)) {
                return back()->withErrors(['font' => 'الخط يجب أن يكون ملف TTF.'])->withInput();
            }
            $brand['font_path'] && Storage::disk('public')->delete($brand['font_path']);
            $values['font_path'] = $request->file('font')->storeAs('branding/fonts', 'brand-'.time().'.'.$ext, 'public');
            $values['font_family'] = 'brand';
        }

        if ($values['font_family'] === 'brand' && ! ($values['font_path'] ?? $brand['font_path'])) {
            $values['font_family'] = 'xbriyaz';
        }

        Setting::saveMany($values);

        $saved = array_filter([
            $request->hasFile('logo') ? 'الشعار' : null,
            $request->hasFile('letterhead') ? 'الورقة الرسمية' : null,
            $request->hasFile('font') ? 'الخط' : null,
            $request->hasFile('cover') ? 'الغلاف' : null,
        ]);

        return back()->with('success', 'تم حفظ الهوية'.($saved ? ' ورفع: '.implode('، ', $saved) : '').'. جرّب معاينة أي امتحان لرؤية النتيجة.');
    }
}
