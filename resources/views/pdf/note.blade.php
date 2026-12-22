@php
    $p = $brand['primary_color'];
    $s = $brand['secondary_color'];
    $rtl = $note->isRtl();
    $dir = $rtl ? 'rtl' : 'ltr';
    $near = $rtl ? 'right' : 'left';
    $far = $rtl ? 'left' : 'right';
    $fs = (float) $brand['font_size'];
    // نص آمن + **كلمة** = بولد
    $fmt = fn ($t) => preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e((string) $t));
    // خلية جدول فيها كذا نقطة مفصولة بـ " • "
    $cell = function ($t) use ($fmt) {
        $parts = array_values(array_filter(array_map('trim', preg_split('/(?:^|\s+)•\s+/u', trim((string) $t))), fn ($x) => $x !== ''));

        return count($parts) > 1 ? '• '.implode('<br>• ', array_map($fmt, $parts)) : $fmt($t);
    };
    $blocks = $note->printBlocks();
    $content = $note->content ?? [];
    $title = filled($content['title'] ?? null) ? $content['title'] : $note->title;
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
    body { color: {{ $brand['text_color'] }}; line-height: 1.55; }
    .hdr td { vertical-align: middle; }
    .hdr-side { font-size: 9.5pt; color: #374151; width: 33%; line-height: 1.5; }
    .brand-name { font-size: 15pt; font-weight: bold; color: {{ $p }}; }
    .brand-sub { font-size: 9pt; color: #6b7280; }
    .rule { border-bottom: 2.5pt solid {{ $p }}; height: 1px; }
    .rule2 { border-bottom: 1pt solid {{ $s }}; height: 1px; margin-top: 1.5pt; }
    .ftr { font-size: 9pt; color: #6b7280; }

    .doc-title { color: {{ $p }}; font-size: {{ $fs + 9 }}pt; font-weight: bold; line-height: 1.25; }
    .doc-rule { border-bottom: 2.5pt solid {{ $p }}; margin: 3pt 0 8pt; }

    .unit { margin-top: 12pt; border-collapse: collapse; }
    .unit-tag { color: #64748b; font-size: {{ $fs - 2.5 }}pt; font-weight: bold; }
    .unit-text { color: {{ $p }}; font-size: {{ $fs + 4 }}pt; font-weight: bold; }

    .lesson { margin-top: 11pt; border-collapse: collapse; }
    .lesson td { background-color: {{ $p }}; color: #ffffff; font-weight: bold; font-size: {{ $fs + 1 }}pt; padding: 5pt 9pt; vertical-align: middle; }
    .pill { background-color: {{ $s }}; color: #1f2937; font-size: {{ $fs - 3 }}pt; font-weight: bold; }

    .heading { margin-top: 9pt; color: {{ $p }}; font-weight: bold; font-size: {{ $fs + 1 }}pt; border-bottom: 0.8pt solid #e2e8f0; padding-bottom: 2pt; }
    .para { margin-top: 5pt; }
    .label { color: {{ $p }}; font-weight: bold; }

    .list { margin-top: 4pt; border-collapse: collapse; }
    .list td { padding: 1.5pt 0; vertical-align: top; }
    .dot { color: {{ $s }}; font-family: dejavusans; font-size: {{ $fs - 3 }}pt; padding-top: 3pt; }
    .num { background-color: {{ $p }}; color: #ffffff; font-weight: bold; font-size: {{ $fs - 3 }}pt; }

    .tbl { margin-top: 6pt; border-collapse: collapse; }
    .tbl th { background-color: {{ $p }}; color: #ffffff; font-weight: bold; padding: 4pt 6pt; border: 0.6pt solid {{ $p }}; font-size: {{ $fs - 1 }}pt; }
    .tbl td { padding: 3pt 6pt; border: 0.6pt solid #e2e8f0; vertical-align: top; font-size: {{ $fs - 1 }}pt; }
    .tbl tr.alt td { background-color: #f8fafc; }
    .tbl td.first { font-weight: bold; color: #1e293b; }

    .note { margin-top: 6pt; background-color: #fffbeb; border: 0.6pt solid #fde68a; border-{{ $near }}: 4pt solid {{ $s }}; border-radius: 4pt; padding: 5pt 9pt; page-break-inside: avoid; }
    .note-label { color: #92400e; font-weight: bold; }

    .flow { margin-top: 6pt; background-color: #f0f9ff; border: 0.6pt solid #bae6fd; border-radius: 4pt; padding: 6pt 9pt; page-break-inside: avoid; }
    .flow-label { color: {{ $p }}; font-weight: bold; }
    .arrow { color: {{ $s }}; font-family: dejavusans; font-weight: bold; }
    .step { font-weight: bold; color: #0f172a; }
</style>
</head>
<body>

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

<div dir="{{ $dir }}" style="text-align: {{ $near }};">
    {{-- السطر الوصفي بتاع الملف الأصلي (زي "Prepared by") ما بيتطبعش: المذكرة بتطلع بهويتك إنت --}}
    <div class="doc-title">{!! $fmt($title) !!}</div>
    <div class="doc-rule"></div>

    @php
        // العنوان (وحدة/درس/عنوان فرعي) ما يفضلش لوحده آخر الصفحة: يتربط باللي بعده
        // (لو اللي بعده جدول: العنوان بيدخل رأس الجدول تحت؛ لو قائمة طويلة: ما نربطش عشان البلوك ما يبقاش أطول من صفحة)
        $groups = [];
        $pending = [];
        foreach ($blocks as $b) {
            $pending[] = $b;
            $big = count($b['items'] ?? []) > 12;
            if (! in_array($b['type'], ['unit', 'lesson', 'heading'], true) || $big) {
                if ($big && count($pending) > 1) {
                    $last = array_pop($pending);
                    $groups[] = $pending;
                    $pending = [$last];
                }
                $groups[] = $pending;
                $pending = [];
            }
        }
        if ($pending) {
            $groups[] = $pending;
        }
    @endphp
    @foreach ($groups as $group)
    @php
        // عنوان وبعده جدول على طول: العنوان بيتحط في رأس الجدول نفسه (thead). كده الجدول يقدر يتقسم على صفحتين
        // ويبدأ تحت اللي قبله على طول، والعنوان عمره ما يفضل لوحده آخر الصفحة (mPDF ما بيفصلش الرأس عن أول صف)
        $last = end($group);
        $headed = count($group) > 1 && $last['type'] === 'table';
    @endphp
    @if ($headed)
        @php
            $rows = $last['rows'];
            $head = array_shift($rows);
            $n = count($head);
        @endphp
        {{-- المسافة فوق جوه رأس الجدول (مش margin) عشان mPDF يحسبها وهو بيقرر العنوان + أول صف يكفّوا في الصفحة ولا لأ --}}
        <table class="tbl" width="100%" dir="{{ $dir }}" style="margin-top: 0;">
            <thead>
                @foreach (array_slice($group, 0, -1) as $k => $h)
                    <tr><td colspan="{{ $n }}" style="border: none; padding: 0; height: {{ $k > 0 ? 6 : 9 }}pt; font-size: 1pt;">&nbsp;</td></tr>
                    @if ($h['type'] === 'unit')
                        <tr><td colspan="{{ $n }}" style="text-align: {{ $near }}; background-color: #f1f5f9; border: none; border-{{ $near }}: 5pt solid {{ $s }}; padding: 6pt 10pt;">
                            @if (filled($h['tag'] ?? null))<span class="unit-tag">{!! $fmt($h['tag']) !!}</span><br>@endif
                            <span class="unit-text">{!! $fmt($h['text'] ?? '') !!}</span>
                        </td></tr>
                    @elseif ($h['type'] === 'lesson')
                        {{-- خلية واحدة بعرض الجدول (جدول جوه رأس الجدول بيبوّظ تكرار الرأس في mPDF)، والشارة بعد العنوان --}}
                        <tr><td colspan="{{ $n }}" style="text-align: {{ $near }}; background-color: {{ $p }}; color: #ffffff; font-weight: bold; font-size: {{ $fs + 1 }}pt; padding: 5pt 9pt; border: none;">{!! $fmt($h['text'] ?? '') !!}@if (filled($h['tag'] ?? null))&nbsp;&nbsp;&nbsp;<span class="pill">&nbsp;&nbsp;{!! str_replace(' ', '&nbsp;', $fmt($h['tag'])) !!}&nbsp;&nbsp;</span>@endif</td></tr>
                    @else
                        <tr><td colspan="{{ $n }}" style="text-align: {{ $near }}; color: {{ $p }}; font-weight: bold; font-size: {{ $fs + 1 }}pt; border: none; border-bottom: 0.8pt solid #e2e8f0; padding: 0 0 2pt;">{!! $fmt($h['text'] ?? '') !!}</td></tr>
                    @endif
                @endforeach
                <tr><td colspan="{{ $n }}" style="border: none; padding: 0; height: 3pt; font-size: 1pt;">&nbsp;</td></tr>
                <tr>@foreach ($head as $c)<th style="text-align: {{ $near }};">{!! $cell($c) !!}</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach ($rows as $r => $row)
                    <tr class="{{ $r % 2 ? 'alt' : '' }}">
                        @foreach ($row as $c => $v)<td class="{{ $c === 0 && ! str_contains($v, '**') ? 'first' : '' }}" style="text-align: {{ $near }};">{!! $cell($v) !!}</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        @continue
    @endif
    @if (count($group) > 1)<div style="page-break-inside: avoid;">@endif
    @foreach ($group as $b)
        @switch($b['type'])
            @case('unit')
                <table class="unit" width="100%" dir="{{ $dir }}"><tr><td style="text-align: {{ $near }}; background-color: #f1f5f9; border-{{ $near }}: 5pt solid {{ $s }}; padding: 6pt 10pt;">
                    @if (filled($b['tag'] ?? null))<span class="unit-tag">{!! $fmt($b['tag']) !!}</span><br>@endif
                    <span class="unit-text">{!! $fmt($b['text'] ?? '') !!}</span>
                </td></tr></table>
                @break

            @case('lesson')
                {{-- الشارة بعد العنوان على طول، زي الدروس اللي فوق الجداول --}}
                <table class="lesson" width="100%" dir="{{ $dir }}"><tr>
                    <td style="text-align: {{ $near }};">{!! $fmt($b['text'] ?? '') !!}@if (filled($b['tag'] ?? null))&nbsp;&nbsp;&nbsp;<span class="pill">&nbsp;&nbsp;{!! str_replace(' ', '&nbsp;', $fmt($b['tag'])) !!}&nbsp;&nbsp;</span>@endif</td>
                </tr></table>
                @break

            @case('heading')
                <div class="heading" dir="{{ $dir }}">{!! $fmt($b['text'] ?? '') !!}</div>
                @break

            @case('cards')
                {{-- مراحل/بطاقات: صناديق جنب بعض (لحد 5 في الصف)، فوق كل واحد شارة بلونك الأساسي --}}
                @php
                    $cards = array_map(fn ($r) => array_pad(array_values($r), 3, ''), $b['rows'] ?? []);
                    $perRow = count($cards) <= 5 ? max(1, count($cards)) : (count($cards) % 4 === 0 ? 4 : 3);
                    $cw = floor(100 / $perRow);
                @endphp
                @if (filled($b['label'] ?? null))<div class="para" dir="{{ $dir }}"><span class="label">{!! $fmt($b['label']) !!}</span></div>@endif
                <table width="100%" dir="{{ $dir }}" style="border-collapse: separate; border-spacing: 4pt 4pt; margin-top: 3pt; page-break-inside: avoid;">
                    @foreach (array_chunk($cards, $perRow) as $line)
                        <tr>
                            @foreach ($line as [$ctag, $ctitle, $cdesc])
                                <td width="{{ $cw }}%" style="vertical-align: top; text-align: center; border: 0.8pt solid {{ $p }}; background-color: #f8fafc; padding: 4pt 4pt 5pt;">
                                    @if (filled($ctag))<span style="background-color: {{ $p }}; color: #ffffff; font-weight: bold; font-size: {{ $fs - 3 }}pt;">&nbsp;{!! str_replace(' ', '&nbsp;', $fmt($ctag)) !!}&nbsp;</span><br>@endif
                                    @if (filled($ctitle))<span style="color: {{ $p }}; font-weight: bold; font-size: {{ $fs - 1 }}pt;">{!! $fmt($ctitle) !!}</span><br>@endif
                                    @if (filled($cdesc))<span style="color: #334155; font-size: {{ $fs - 2.5 }}pt;">{!! $fmt($cdesc) !!}</span>@endif
                                </td>
                            @endforeach
                            @for ($k = count($line); $k < $perRow; $k++)<td width="{{ $cw }}%" style="border: none;"></td>@endfor
                        </tr>
                    @endforeach
                </table>
                @break

            @case('image')
                @php
                    // الصورة متقصوصة بعرض صفحة 2200px (≈ 10.5px لكل مم): نكبّرها شوية عن حجمها الأصلي من غير ما تعدّي 62مم طول
                    $imgPath = $note->imagePath($b);
                    [$pw, $ph] = @getimagesize($imgPath) ?: [1050, 525];
                    $scale = min(1.35, 62 / max(1, $ph / 10.5), 150 / max(1, $pw / 10.5));
                @endphp
                @if (count($group) === 1)
                    {{-- الصورة لوحدها: الـ renderer بيحطها وهو عارف المساحة الفاضية في الصفحة،
                         فلو مش مكفّية بتتصغّر تملا باقي الصفحة بدل ما تنزل اللي بعدها --}}
                    <!--FITIMG:{{ base64_encode(json_encode(['src' => $imgPath, 'w' => round($pw / 10.5 * $scale, 1), 'h' => round($ph / 10.5 * $scale, 1), 'caption' => filled($b['text'] ?? null) ? $fmt($b['text']) : null, 'dir' => $dir, 'fs' => $fs - 2])) }}-->
                @else
                <div style="text-align: center; margin-top: 6pt; page-break-inside: avoid;">
                    <img src="{{ $imgPath }}" width="{{ round($pw / 10.5 * $scale, 1) }}mm" height="{{ round($ph / 10.5 * $scale, 1) }}mm">
                    @if (filled($b['text'] ?? null))<div style="color: #64748b; font-size: {{ $fs - 2 }}pt; margin-top: 2pt;" dir="{{ $dir }}">{!! $fmt($b['text']) !!}</div>@endif
                </div>
                @endif
                @break

            @case('paragraph')
                <div class="para" dir="{{ $dir }}">@if (filled($b['label'] ?? null))<span class="label">{!! $fmt($b['label']) !!}:</span> @endif{!! $fmt($b['text'] ?? '') !!}</div>
                @break

            @case('bullets')
            @case('numbered')
                @if (filled($b['label'] ?? null) || filled($b['text'] ?? null))
                    <div class="para" dir="{{ $dir }}">@if (filled($b['label'] ?? null))<span class="label">{!! $fmt($b['label']) !!}:</span> @endif{!! $fmt($b['text'] ?? '') !!}</div>
                @endif
                <table class="list" width="100%" dir="{{ $dir }}">
                    @foreach ($b['items'] ?? [] as $n => $item)
                        <tr>
                            @if ($b['type'] === 'numbered')
                                <td width="7mm" style="text-align: {{ $near }}; padding-top: 2pt;"><span class="num">&nbsp;{{ $n + 1 }}&nbsp;</span></td>
                            @else
                                <td width="5mm" class="dot" style="text-align: center;">●</td>
                            @endif
                            <td style="text-align: {{ $near }};">{!! $fmt($item) !!}</td>
                        </tr>
                    @endforeach
                </table>
                @break

            @case('table')
                @php $rows = $b['rows']; $head = array_shift($rows); @endphp
                <table class="tbl" width="100%" dir="{{ $dir }}">
                    <thead><tr>@foreach ($head as $h)<th style="text-align: {{ $near }};">{!! $cell($h) !!}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($rows as $r => $row)
                            <tr class="{{ $r % 2 ? 'alt' : '' }}">
                                @foreach ($row as $c => $v)<td class="{{ $c === 0 && ! str_contains($v, '**') ? 'first' : '' }}" style="text-align: {{ $near }};">{!! $cell($v) !!}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @break

            @case('note')
                <div class="note" dir="{{ $dir }}">@if (filled($b['label'] ?? null))<span class="note-label">{!! $fmt($b['label']) !!}:</span> @endif{!! $fmt($b['text'] ?? '') !!}</div>
                @break

            @case('flow')
                <div class="flow" dir="{{ $dir }}">
                    @if (filled($b['label'] ?? null))<span class="flow-label">{!! $fmt($b['label']) !!}:</span> @endif
                    @if (! empty($b['items']))
                        {!! collect($b['items'])->map(fn ($i) => '<span class="step">'.$fmt($i).'</span>')->implode(' <span class="arrow">'.($rtl ? '←' : '→').'</span> ') !!}
                    @else
                        {!! $fmt($b['text'] ?? '') !!}
                    @endif
                </div>
                @break
        @endswitch
    @endforeach
    @if (count($group) > 1)</div>@endif
    @endforeach
</div>
</body>
</html>
