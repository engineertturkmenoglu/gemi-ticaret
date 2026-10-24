<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $pdfMeta['title'] }} · {{ $pdfMeta['reference'] }}</title>
    {{-- Printed documents: tables for layout (dompdf does not lay out flex or grid), DejaVu Sans for every glyph,
         the product's navy and blue, and nothing loaded from outside the document. --}}
    <style>
        @page { margin: 108px 40px 64px 40px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; color: #1e293b; line-height: 1.42; }
        h1, h2, h3, p { margin: 0; }

        .page-header { position: fixed; top: -84px; left: 0; right: 0; height: 70px; }
        .page-header table { width: 100%; border-collapse: collapse; }
        .brand-mark { width: 26px; height: 22px; padding-top: 4px; background: #2557e3; color: #fff; font-weight: bold; font-size: 11pt; text-align: center; line-height: 1; border-radius: 6px; }
        .brand-name { font-size: 8pt; color: #64748b; padding-left: 8px; }
        .brand-name strong { display: block; color: #10213f; font-size: 10pt; }
        .doc-title { text-align: right; }
        .doc-title strong { display: block; font-size: 13pt; color: #10213f; }
        .doc-title span { font-size: 8pt; color: #64748b; }
        .header-rule { height: 3px; margin-top: 8px; background: #2557e3; border-bottom: 1px solid #06b6d4; }

        .page-footer { position: fixed; bottom: -44px; left: 0; right: 0; height: 30px; border-top: 0.6px solid #cbd5e1; padding-top: 6px; padding-right: 150px; font-size: 6.6pt; color: #64748b; }

        .section { margin-top: 16px; page-break-inside: auto; }
        .section-title { font-size: 10.5pt; font-weight: bold; color: #10213f; padding: 0 0 4px 8px; border-left: 3px solid #2557e3; margin-bottom: 6px; }
        .section-note { font-size: 7.6pt; color: #64748b; margin: -2px 0 6px 11px; }
        .keep { page-break-inside: avoid; }

        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #eef2f7; color: #475569; font-size: 7.2pt; font-weight: bold; text-align: left; padding: 5px 6px; border-bottom: 1px solid #cbd5e1; }
        table.data th.num, table.data td.num { text-align: right; }
        table.data td { padding: 4.5px 6px; border-bottom: 0.6px solid #e2e8f0; vertical-align: top; }
        table.data tr.total td { font-weight: bold; border-top: 1px solid #94a3b8; border-bottom: none; background: #f8fafc; }
        table.data tr:nth-child(even) td { background: #fbfcfe; }
        .num { text-align: right; white-space: nowrap; }
        .muted { color: #64748b; }
        .small { font-size: 7.2pt; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 7.6pt; }

        table.facts { width: 100%; border-collapse: collapse; }
        table.facts td { padding: 3.5px 6px; vertical-align: top; border-bottom: 0.6px solid #eef2f7; }
        table.facts td.label { width: 32%; color: #64748b; }

        table.stats { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
        table.stats td { background: #f5f8ff; border: 0.6px solid #dce7fe; border-top: 2.5px solid #2557e3; padding: 7px 8px; vertical-align: top; }
        table.stats .label { font-size: 7.2pt; color: #64748b; font-weight: bold; }
        table.stats .value { font-size: 12pt; font-weight: bold; color: #10213f; margin-top: 2px; }
        table.stats .sub { font-size: 7pt; color: #64748b; }

        .badge { display: inline-block; padding: 1px 6px; border-radius: 8px; font-size: 6.8pt; font-weight: bold; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        .badge-ok { background: #ecfdf5; color: #047857; }
        .badge-warn { background: #fffbeb; color: #b45309; }
        .badge-bad { background: #fef2f2; color: #b91c1c; }
        .badge-info { background: #eef4ff; color: #1d45c2; }
        .badge-mute { background: #f1f5f9; color: #475569; }
        .pos { color: #047857; }
        .neg { color: #b91c1c; }
        .warn { color: #b45309; }

        .callout { margin-top: 6px; padding: 6px 8px; background: #fffbeb; border: 0.6px solid #fde68a; color: #92400e; font-size: 7.6pt; }
        .empty { color: #94a3b8; font-style: italic; padding: 4px 0; }
        .two-col { width: 100%; border-collapse: collapse; }
        .two-col > tbody > tr > td { width: 50%; vertical-align: top; }
        .two-col > tbody > tr > td:first-child { padding-right: 8px; }
        .two-col > tbody > tr > td:last-child { padding-left: 8px; }
    </style>
</head>
<body>
    <div class="page-header">
        <table>
            <tr>
                <td style="width: 32px;"><div class="brand-mark">C</div></td>
                <td class="brand-name"><strong>{{ $pdfMeta['company'] }}</strong>{{ __('ui.app_name') }}</td>
                <td class="doc-title"><strong>{{ $pdfMeta['title'] }}</strong><span>{{ $pdfMeta['reference'] }}</span></td>
            </tr>
        </table>
        <div class="header-rule"></div>
    </div>

    <div class="page-footer">
        {{ __('documents.pdf.footer', ['time' => $pdfMeta['generatedAt']->format('d.m.Y H:i'), 'zone' => $pdfMeta['zone']]) }}
    </div>

    @yield('content')
</body>
</html>
