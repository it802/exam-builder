{{--
    جدول السؤال (أعاد Gemini بناءه). يُستخدم في الموقع وفي الـ PDF.
    $table, $rtl, $pdf (اختياري), $editable (اختياري: خانات لتعديل النصوص، name=table_text[r][c]), $color (اختياري)
--}}
@php
    $pdf = $pdf ?? false;
    $editable = $editable ?? false;
    $color = $color ?? '#1e3a8a';
    $border = $pdf ? '0.8pt solid #222' : '1.5px solid #1f2937';
    $pad = $pdf ? '5pt 6pt' : '8px 10px';
    $emptyHeight = $pdf ? '11mm' : '44px';
    // خلفية العناوين: درجة فاتحة جداً (8%) من اللون الأساسي
    $hex = ltrim($color, '#');
    $hex = strlen($hex) === 3 ? preg_replace('/(.)/', '$1$1', $hex) : str_pad(substr($hex, 0, 6), 6, '0');
    $tint = '#'.implode('', array_map(fn ($i) => sprintf('%02x', (int) round(255 - (255 - hexdec(substr($hex, $i, 2))) * 0.08)), [0, 2, 4]));
@endphp
<table dir="{{ $rtl ? 'rtl' : 'ltr' }}" @if ($pdf) width="100%" @endif
       style="border-collapse: collapse; width: 100%; {{ $pdf ? 'margin: 4pt 0 2pt;' : '' }} font-size: {{ $pdf ? '11pt' : '15px' }};">
    @foreach ($table['rows'] as $r => $row)
        <tr>
            @foreach ($row as $c => $cell)
                @php
                    $isEmpty = $cell['text'] === '';
                    $style = "border: {$border}; padding: {$pad}; text-align: center; vertical-align: middle;";
                    if ($cell['header']) {
                        $style .= " background-color: {$tint}; font-weight: bold; color: {$color};";
                    }
                    if ($isEmpty && ! $cell['header']) {
                        $style .= " height: {$emptyHeight};";
                    }
                @endphp
                <td @if ($cell['colspan'] > 1) colspan="{{ $cell['colspan'] }}" @endif
                    @if ($cell['rowspan'] > 1) rowspan="{{ $cell['rowspan'] }}" @endif
                    style="{{ $style }}">@if ($editable)<input name="table_text[{{ $r }}][{{ $c }}]" value="{{ $cell['text'] }}" placeholder="{{ $cell['header'] ? 'عنوان' : 'فارغة' }}" style="width: 100%; min-width: 60px; border: 0; background: transparent; text-align: center; font: inherit; color: inherit; outline: none;">@else{{ $cell['text'] }}@endif</td>
            @endforeach
        </tr>
    @endforeach
</table>
