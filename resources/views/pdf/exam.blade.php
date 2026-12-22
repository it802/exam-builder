@php
    $p = $brand['primary_color'];
    $s = $brand['secondary_color'];
    $ordinals = ['الأول','الثاني','الثالث','الرابع','الخامس','السادس','السابع','الثامن','التاسع','العاشر'];
    $instructionsByType = [
        'mcq' => 'اختر الإجابة الصحيحة مما يلي:',
        'true_false' => 'ضع كلمة (صح) أمام العبارة الصحيحة وكلمة (خطأ) أمام العبارة الخاطئة:',
        'fill_blank' => 'أكمل الفراغات التالية بما يناسبها:',
        'essay' => 'أجب عن الأسئلة التالية:',
        'matching' => 'صِل من العمود (أ) ما يناسبه من العمود (ب):',
        'other' => 'أجب عما يلي:',
    ];
    $solvedSheet = (bool) ($exam->show_solutions ?? false) && ! $withAnswers;
    $solvedColor = '#15803d'; // لون الإجابات في الورقة المحلولة (أخضر = صح)
    $sections = $exam->sections();
    $counter = 0;
    $solvedStarted = false; // أول سؤال محلول يبدأ صفحة جديدة
    $totalQuestions = collect($sections)->sum(fn ($s) => count($s['questions']));
    $endSpacing = round(max(0, (float) ($brand['end_spacing'] ?? 6)), 1); // مم بين آخر سؤال وجملة النهاية
    $sumMarks = fn ($qs) => $qs->sum(fn ($q) => (float) $q->pivot->marks);
    $fmt = fn ($m) => $num(rtrim(rtrim(number_format((float) $m, 2, '.', ''), '0'), '.'));
    // mPDF ما بيرسمش حواف مدورة لخانات الجداول، فالصناديق والدواير صور SVG في الخلفية
    $svgFile = function (string $svg) {
        $dir = storage_path('app/mpdf-tmp');
        is_dir($dir) || @mkdir($dir, 0775, true);
        $file = $dir.'/shape-'.md5($svg).'.svg';
        is_file($file) || file_put_contents($file, $svg);

        return str_replace('\\', '/', $file);
    };
    $circleFor = fn (string $stroke, string $fill) => $svgFile('<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 20 20"><circle cx="10" cy="10" r="9" fill="'.e($fill).'" stroke="'.e($stroke).'" stroke-width="1.4"/></svg>');
    // صندوق الإجابة الصح بحواف مدورة (mPDF ما بيدورش حواف خانات الجداول، فبنمط صورة SVG على مقاس الإجابة تقريبًا)
    $answerBox = function (string $text) use ($svgFile) {
        $w = (int) round((16 + mb_strlen($text) * 2.2) * 10); // عرض تقديري بالعُشر مم عشان الحواف ما تتمطّش
        return $svgFile('<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="85" viewBox="0 0 '.$w.' 85" preserveAspectRatio="none"><rect x="2" y="2" width="'.($w - 4).'" height="81" rx="18" ry="18" fill="#ecfdf5" stroke="#4ade80" stroke-width="3"/></svg>');
    };
    $circle = $circleFor($p, '#ffffff');
    $circleOk = $circleFor($solvedColor, $solvedColor);
@endphp
<html>
<head>
<style>
    @page {
        header: html_page-header;
        footer: html_page-footer;
        @if ($letterhead)
        background-image: url("{{ $letterhead }}");
        background-image-resize: 6;
        @endif
    }
    body { color: {{ $brand['text_color'] }}; line-height: 1.7; }
    .hdr td { vertical-align: middle; }
    .hdr-side { font-size: 9.5pt; color: #374151; width: 33%; line-height: 1.5; }
    .brand-name { font-size: 15pt; font-weight: bold; color: {{ $p }}; }
    .brand-sub { font-size: 9pt; color: #6b7280; }
    .rule { border-bottom: 2.5pt solid {{ $p }}; height: 1px; }
    .rule2 { border-bottom: 1pt solid {{ $s }}; height: 1px; margin-top: 1.5pt; }
    .title { background-color: {{ $p }}; color: #fff; text-align: center; font-size: 15pt; font-weight: bold; padding: 6pt; border-radius: 4pt; }
    .meta { width: 100%; border-collapse: collapse; margin-top: 6pt; font-size: 10.5pt; }
    .meta td { border: 0.6pt solid #cbd5e1; padding: 4pt 6pt; }
    .meta .k { background-color: #f1f5f9; font-weight: bold; color: {{ $p }}; width: 14%; }
    .student td { padding: 5pt 4pt; font-size: 11pt; }
    .dots { border-bottom: 0.8pt dotted #64748b; }
    .instr { margin-top: 8pt; border: 0.8pt solid {{ $s }}; background-color: #fffbeb; padding: 5pt 8pt; font-size: 10.5pt; border-radius: 4pt; }
    .section { margin-top: 12pt; background-color: #f8fafc; border-right: 4pt solid {{ $s }}; padding: 4pt 8pt; font-weight: bold; font-size: 12pt; color: {{ $p }}; }
    .section .marks { color: #475569; font-size: 10pt; font-weight: normal; }
    .q { margin-top: 6pt; padding-bottom: 4pt; border-bottom: 0.6pt solid #e2e8f0; page-break-inside: avoid; }
    .qhead { border-collapse: collapse; }
    .qhead td { padding: 0; vertical-align: top; }
    .qtext { font-weight: bold; }
    .qnum { background-color: {{ $p }}; color: #ffffff; font-weight: bold; font-size: {{ (float) $brand['font_size'] - 1 }}pt; }
    .qmarks { color: #64748b; font-size: 9pt; }
    .opts { border-collapse: separate; border-spacing: 5pt 3.5pt; margin-top: 1pt; }
    .opt { padding: 1.5pt 2pt; vertical-align: middle; font-size: {{ (float) $brand['font_size'] - 0.5 }}pt; }
    .opt-in { border-collapse: collapse; }
    .opt-in td { padding: 0; vertical-align: middle; }
    .opt-box { border-collapse: collapse; }
    .box { padding: 3.5pt 9pt; background-repeat: no-repeat; background-image-resize: 6; }
    .letter { width: 12.5pt; height: 12.5pt; background-image: url("{{ $circle }}"); background-repeat: no-repeat; background-position: center center; text-align: center; color: {{ $p }}; font-weight: bold; font-size: 7.5pt; }
    .opt-ok { color: #14532d; font-weight: bold; }
    .letter-ok { background-image: url("{{ $circleOk }}"); color: #ffffff; }
    .line { border-bottom: 0.6pt solid #cbd5e1; height: 18pt; }
    .tf { color: #64748b; white-space: nowrap; }
    .answer { color: #047857; font-weight: bold; font-size: 10.5pt; background-color: #ecfdf5; padding: 2pt 6pt; margin-top: 2pt; }
    /* ورقة محلولة */
    .mark { color: {{ $solvedColor }}; font-weight: bold; font-family: dejavusans; }
    .fill { color: #14532d; background-color: #dcfce7; font-weight: bold; text-decoration: underline; }
    .tf-ans { color: #14532d; background-color: #dcfce7; font-weight: bold; }
    .tf-ans .mark { color: {{ $solvedColor }}; }
    .solved { margin-top: 4pt; background-color: #f0fdf4; border: 0.6pt solid #bbf7d0; border-radius: 4pt; padding: 4pt 8pt 5pt 8pt; color: #14532d; }
    .solved-label { color: {{ $solvedColor }}; font-weight: bold; font-size: 8.5pt; margin-bottom: 1pt; }
    .figure-note { color: #b45309; font-size: 9pt; }
    .figure { text-align: center; margin: 4pt 0 2pt; }
    .ftr { font-size: 9pt; color: #6b7280; }
    .ltr { direction: ltr; text-align: left; }
    .end { text-align: center; margin-top: 16pt; color: {{ $p }}; font-weight: bold; }
</style>
</head>
<body>

{{-- Header (every page) --}}
<htmlpageheader name="page-header">
    @unless ($hasLetterhead)
        <table class="hdr" width="100%">
            <tr>
                <td class="hdr-side" style="text-align: right;">{!! nl2br(e($brand['header_right'])) !!}</td>
                <td style="text-align: center; width: 34%;">
                    @if ($logo)<img src="{{ $logo }}" style="height: 16mm;"><br>@endif
                    <span class="brand-name">{{ $brand['brand_name'] }}</span>
                    @if ($brand['brand_subtitle'])<br><span class="brand-sub">{{ $brand['brand_subtitle'] }}</span>@endif
                </td>
                <td class="hdr-side" style="text-align: left;">{!! nl2br(e($brand['header_left'])) !!}</td>
            </tr>
        </table>
        <div class="rule"></div><div class="rule2"></div>
    @endunless
</htmlpageheader>

{{-- Footer (every page) --}}
<htmlpagefooter name="page-footer">
    @unless ($hasLetterhead)
        <div class="rule2" style="margin-bottom: 3pt;"></div>
        <table width="100%" class="ftr">
            <tr>
                <td style="text-align: right;">{{ $brand['footer_text'] }}</td>
                <td style="text-align: left;">@if ($brand['show_page_numbers'] === '1')صفحة {PAGENO} من {nbpg}@endif</td>
            </tr>
        </table>
    @else
        @if ($brand['show_page_numbers'] === '1')<div class="ftr" style="text-align: center;">{PAGENO} / {nbpg}</div>@endif
    @endunless
</htmlpagefooter>

{{-- مسافة يدوية بين الهيدر وأول سؤال (الصفحة الأولى بس) --}}
@if (($exam->top_spacing ?? 0) > 0)
    <table width="100%" style="border-collapse: collapse;"><tr><td style="height: {{ round($exam->top_spacing, 1) }}mm; padding: 0; font-size: 1pt;">&nbsp;</td></tr></table>
@endif

{{-- Title & meta --}}
@if ($exam->show_title || $withAnswers)
    <div class="title">{{ $exam->title }}@if ($withAnswers) — نموذج الإجابة @endif</div>
@endif

@php
    $meta = array_filter([
        'المادة' => $exam->subject,
        'الصف' => $exam->grade,
        'الفترة' => $exam->term,
        'الزمن' => $exam->duration,
        'الدرجة الكلية' => $exam->total_marks ? $fmt($exam->total_marks) : ($sumMarks($exam->questions) ? $fmt($sumMarks($exam->questions)) : null),
        'عدد الأسئلة' => $exam->questions->count() ? $num($exam->questions->count()) : null,
    ]);
    $metaChunks = array_chunk($meta, 3, true);
@endphp
@if ($meta && $exam->show_info_table)
    <table class="meta">
        @foreach ($metaChunks as $row)
            <tr>
                @foreach ($row as $k => $v)
                    {{-- آخر خانة في صف ناقص تتمدد بدل ما نسيب خانات فاضية --}}
                    <td class="k">{{ $k }}</td><td @if ($loop->last && count($row) < 3) colspan="{{ 1 + 2 * (3 - count($row)) }}" @endif>{{ $v }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endif

@if ($exam->show_student_fields && ! $withAnswers)
    <table class="student" width="100%">
        <tr>
            <td width="15%" style="white-space: nowrap;"><b>اسم الطالب:</b></td><td class="dots" width="40%">&nbsp;</td>
            <td width="9%" style="white-space: nowrap;"><b>الفصل:</b></td><td class="dots" width="13%">&nbsp;</td>
            <td width="10%" style="white-space: nowrap;"><b>الدرجة:</b></td><td class="dots">&nbsp;</td>
        </tr>
    </table>
@endif

@if ($exam->instructions && ! $withAnswers)
    <div class="instr"><b>تعليمات:</b> {!! nl2br(e($exam->instructions)) !!}</div>
@endif

{{-- Questions --}}
@foreach ($sections as $si => $section)
    @if ($section['title'])
        @php $secMarks = $sumMarks($section['questions']); @endphp
        <div class="section">
            السؤال {{ $ordinals[$si] ?? $num($si + 1) }}: {{ $instructionsByType[$section['type']] ?? '' }}
            @if ($secMarks)<span class="marks">({{ $fmt($secMarks) }} درجة)</span>@endif
        </div>
    @endif

    @foreach ($section['questions'] as $q)
        @php
            $counter++;
            $rtl = $q->isRtl();
            $letters = $rtl ? ['أ','ب','ج','د','هـ','و','ز','ح'] : ['a','b','c','d','e','f','g','h'];
            $dir = $rtl ? 'rtl' : 'ltr';
            $align = $rtl ? 'right' : 'left';
            $opts = $q->options ?? [];
            $maxLen = $opts ? max(array_map('mb_strlen', $opts)) : 0;
            // زي التصميم: عمودين للاختيارات العادية، 4 للقصيرة جدًا، وعمود واحد للطويلة
            $cols = $maxLen <= 12 && count($opts) === 4 ? 4 : ($maxLen <= 45 ? 2 : 1);
            $near = $rtl ? 'right' : 'left';
            // ورقة محلولة: الإجابة في مكانها. نموذج الإجابة: نفس تعليم الاختيار الصح + سطر الإجابة
            $solved = $solvedSheet && filled(trim((string) $q->answer));
            $sol = ($solved || $withAnswers) ? \App\Support\Solution::for($q, $solvedColor) : null;
            $correctIdx = $sol ? $sol->options : [];
        @endphp
        @php
            $isLast = $counter === $totalQuestions;
            $endText = $isLast && filled($brand['end_text'] ?? '') ? $brand['end_text'] : null;
            // الأسئلة المحلولة تبدأ في صفحة جديدة (لو قبلها أسئلة من غير حل)
            $breakBefore = $solved && ! $solvedStarted && $counter > 1;
            if ($solved) {
                $solvedStarted = true;
            }
        @endphp
        @if ($breakBefore)<pagebreak />@endif
        {{-- آخر سؤال + جملة النهاية في بلوك واحد ما يتقسمش: يفضلوا مع بعض في نفس الصفحة --}}
        @if ($endText)<table width="100%" style="page-break-inside: avoid; border-collapse: collapse;"><tr><td style="padding: 0;">@endif
        <div class="q" dir="{{ $dir }}" style="text-align: {{ $align }};">
            <table class="qhead" width="100%" dir="{{ $dir }}"><tr>
                <td width="9mm" style="text-align: {{ $align }}; padding-top: 1pt; white-space: nowrap;"><span class="qnum">&nbsp;{{ $rtl ? $num($counter) : $counter }}&nbsp;</span></td>
                <td class="qtext" style="text-align: {{ $align }}; padding-{{ $rtl ? 'right' : 'left' }}: 3pt;">
                    @if ($solved && $sol->filledText !== null)
                        {{-- الفراغ متملي بالإجابة ومتظلل --}}
                        {!! preg_replace('~<span style="color: '.preg_quote($solvedColor, '~').';"><b>(.*?)</b></span>~u', '<span class="fill">&nbsp;<b>$1</b>&nbsp;</span>', \App\Support\RichText::render($sol->filledText)) !!}
                    @else
                        {!! \App\Support\RichText::render($q->text) !!}
                    @endif
                    @if ($q->type === 'true_false' && ! $withAnswers)
                        @if ($solved && $sol->trueFalse !== null)
                            <span class="tf-ans">&nbsp;<span class="mark">{{ $sol->trueFalse ? '✓' : '✗' }}</span> {{ $rtl ? ($sol->trueFalse ? 'صح' : 'خطأ') : ($sol->trueFalse ? 'True' : 'False') }}&nbsp;</span>
                        @else
                            <span class="tf"> ( .............. )</span>
                        @endif
                    @endif
                    @if ($q->has_figure && ! $q->figureAbsolutePath() && ! $q->hasTable())<br><span class="figure-note">[ هذا السؤال يعتمد على شكل في المصدر — أضفه من صفحة السؤال ]</span>@endif
                </td>
                @if ($q->pivot->marks)
                    <td width="12%" class="qmarks" style="text-align: {{ $rtl ? 'left' : 'right' }}; vertical-align: top;">({{ $fmt($q->pivot->marks) }})</td>
                @endif
            </tr></table>

            @if ($q->hasTable())
                {{-- جدول منسّق أعاد Gemini بناءه بدل الصورة --}}
                @include('partials.figure-table', ['table' => $q->figure_table, 'rtl' => $rtl, 'pdf' => true, 'color' => $p])
            @elseif ($figure = $q->figureAbsolutePath())
                @php
                    [$fw, $fh] = @getimagesize($figure) ?: [4, 3];
                    $figWidth = round(min(110, 70 * $fw / max(1, $fh)), 1); // أقصى عرض 110مم وأقصى ارتفاع 70مم
                @endphp
                <div class="figure"><img src="{{ $figure }}" style="width: {{ $figWidth }}mm;"></div>
            @endif

            @if ($opts && in_array($q->type, ['mcq', 'matching', 'other'], true))
                {{-- الحرف جوه دايرة، والإجابة الصح بس (في المحلول) جوه صندوق أخضر على مقاسها --}}
                <div style="padding-{{ $near }}: 6mm;">
                        <table class="opts" width="100%" dir="{{ $dir }}">
                            @foreach (array_chunk(array_values($opts), $cols, true) as $row)
                                <tr>
                                    @foreach ($row as $i => $opt)
                                        @php $right = in_array($i, $correctIdx, true); @endphp
                                        <td width="{{ floor(100 / $cols) }}%" class="opt {{ $right ? 'opt-ok '.($withAnswers ? 'correct' : 'solved-opt') : '' }}">
                                            @if ($right)<table class="opt-box" align="{{ $near }}"><tr><td class="box" style="background-image: url('{{ $answerBox($opt) }}');">@endif
                                            <table class="opt-in" @unless ($right) width="100%" @endunless align="{{ $near }}" dir="{{ $dir }}"><tr>
                                                <td class="letter{{ $right ? ' letter-ok' : '' }}">{{ $letters[$i] ?? $i + 1 }}</td>
                                                <td style="padding-{{ $near }}: 5pt; text-align: {{ $align }};">{{ $opt }}</td>
                                            </tr></table>
                                            @if ($right)</td></tr></table>@endif
                                        </td>
                                    @endforeach
                                    @for ($k = count($row); $k < $cols; $k++)<td></td>@endfor
                                </tr>
                            @endforeach
                        </table>
                </div>
            @endif

            @if ($withAnswers)
                @if ($q->answer)<div class="answer">الإجابة: {{ $q->answer }}</div>
                @else<div class="answer" style="color:#92400e; background-color:#fffbeb;">لم تُحدد إجابة</div>@endif
            @elseif ($solved && $sol->block !== null)
                {{-- الإجابة مكتوبة تحت السؤال بنفس سطورها ومسافاتها --}}
                <div class="solved" dir="{{ $dir }}" style="text-align: {{ $align }}; border-{{ $rtl ? 'right' : 'left' }}: 3pt solid {{ $solvedColor }}; margin-{{ $rtl ? 'right' : 'left' }}: 5mm;">
                    <div class="solved-label"><span class="mark">✓</span> {{ $rtl ? 'الإجابة' : 'Answer' }}</div>
                    {!! \App\Support\RichText::render($sol->block) !!}
                </div>
            @elseif ($q->type === 'essay' && ! $solved)
                @for ($l = 0; $l < 3; $l++)<div class="line"></div>@endfor
            @endif
        </div>
        @if ($endText)
            </td></tr>
            @php $endDir = preg_match('/\p{Arabic}/u', $endText) ? 'rtl' : 'ltr'; @endphp
            <tr><td align="center" style="padding: {{ $endSpacing }}mm 0 0 0;"><div class="end" dir="{{ $endDir }}" style="margin: 0; text-align: center;">— {{ $endText }} —</div></td></tr></table>
        @endif
    @endforeach
@endforeach

{{-- امتحان من غير أسئلة --}}
@if ($totalQuestions === 0 && filled($brand['end_text'] ?? ''))
    <div class="end" dir="{{ preg_match('/\p{Arabic}/u', $brand['end_text']) ? 'rtl' : 'ltr' }}">— {{ $brand['end_text'] }} —</div>
@endif
</body>
</html>
