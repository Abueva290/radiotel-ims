@extends('layouts.admin')

@section('title', 'Reports')

@section('content')
@php
    $input  = 'rounded-lg border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500';
    $peso   = fn ($v) => '₱' . number_format((float) $v, 2);
    $range  = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
@endphp

{{-- Report tables reuse the same partials as the printable PDF, styled for the screen --}}
<style>
    .report-view { font-variant-numeric: tabular-nums; }
    .report-view table.cards { width: 100%; border-collapse: separate; border-spacing: 12px 0; margin: 0 -12px 8px; }
    .report-view table.cards td { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; width: 25%; vertical-align: top; }
    .report-view .cards .label { font-size: .75rem; color: #64748b; }
    .report-view .cards .value { font-size: 1.2rem; font-weight: 600; margin-top: 4px; color: #1e293b; }
    .report-view h3 { font-size: .9rem; font-weight: 600; color: #334155; margin: 22px 0 8px; }
    .report-view table.data { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .report-view table.data th { text-align: left; font-weight: 500; font-size: .75rem; color: #64748b; background: #f8fafc; padding: 10px 12px; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
    .report-view table.data td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
    .report-view table.data tfoot td { font-weight: 600; border-top: 1px solid #cbd5e1; border-bottom: 0; }
    .report-view .r, .report-view table.data th.r { text-align: right; }
    .report-view .c, .report-view table.data th.c { text-align: center; }
    .report-view .tag { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .75rem; font-weight: 500; white-space: nowrap; }
    .report-view .t-red   { background: #fef2f2; color: #b91c1c; }
    .report-view .t-amber { background: #fffbeb; color: #b45309; }
    .report-view .t-green { background: #ecfdf5; color: #047857; }
    .report-view .t-gray  { background: #f1f5f9; color: #475569; }
    .report-view .empty { text-align: center; color: #94a3b8; padding: 28px; }
    .report-view .muted { color: #94a3b8; }
    /* Clickable report cards (screen only; the PDF keeps plain cards) */
    .report-view table.cards td.is-link { padding: 0; transition: border-color .15s, box-shadow .15s, background-color .15s; }
    .report-view table.cards td.is-link:hover { background: #fff; border-color: #94a3b8; box-shadow: 0 4px 12px rgb(15 23 42 / .08); }
    .report-view .card-link { display: block; padding: 12px 14px; border-radius: 10px; color: inherit; text-decoration: none; }
    .report-view .card-link:focus-visible { outline: 2px solid #64748b; outline-offset: 2px; }
    .report-view .card-arrow { float: right; color: #cbd5e1; transition: color .15s, transform .15s; }
    .report-view td.is-link:hover .card-arrow, .report-view .card-link:focus-visible .card-arrow { color: #334155; transform: translateX(2px); }
    .report-view .t-blue  { background: #eff6ff; color: #1d4ed8; }
    .report-view .t-purple { background: #faf5ff; color: #7e22ce; }
    .report-view .t-orange { background: #fff7ed; color: #c2410c; }
    .report-view .t-teal  { background: #f0fdfa; color: #0f766e; }
    .report-view .t-dark  { background: #334155; color: #fff; }
</style>

@php
    // Change vs the same-length period just before: [text, is-good]
    $delta = function ($now, $before, bool $higherIsBetter = true) {
        if ($before <= 0) return $now > 0 ? ['New', true] : null;
        $pct = ($now - $before) / $before * 100;
        return [($pct >= 0 ? '↗ +' : '↘ ') . number_format($pct, 0) . '%', ($pct >= 0) === $higherIsBetter];
    };
    // Small trend line (SVG) for a summary card
    $spark = function (array $v, string $color) {
        $n = count($v); if ($n < 2) return '';
        $max = max($v); $min = min($v); $w = 90; $h = 34;
        $X = fn ($i) => 3 + ($w - 8) * $i / ($n - 1);
        $Y = fn ($x) => $h - 4 - (($x - $min) / (($max - $min) ?: 1)) * ($h - 10);
        $pts = implode(' ', array_map(fn ($x, $i) => round($X($i), 1) . ',' . round($Y($x), 1), $v, array_keys($v)));
        return '<svg width="' . $w . '" height="' . $h . '" aria-hidden="true"><polyline points="' . $pts . '" fill="none" stroke="' . $color . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/><circle cx="' . round($X($n - 1), 1) . '" cy="' . round($Y($v[$n - 1]), 1) . '" r="3.5" fill="' . $color . '"/></svg>';
    };
    $vs = 'vs previous ' . $previous['days'] . ' ' . str('day')->plural($previous['days']);
    $kpis = [
        // [label, icon, value, delta, trend, trend color, link]
        ['Total sales',        'receipt',      $peso($overview['sales']),       $delta($overview['sales'], $previous['sales']),         $trend['sales'],     '#059669', route('reports.index', ['tab' => 'sales'] + $range)],
        ['Payments collected', 'cash',         $peso($overview['collected']),   $delta($overview['collected'], $previous['collected']), $trend['collected'], '#059669', route('receivables.index')],
        ['Still unpaid',       'alert-circle', $peso($overview['receivables']), null,                                                   null,                '',        route('reports.index', ['tab' => 'ar-aging'] + $range)],
        ['Repairs billed',     'tool',         $peso($overview['repairs']),     $delta($overview['repairs'], $previous['repairs']),     $trend['repairs'],   '#059669', route('reports.index', ['tab' => 'repairs'] + $range)],
    ];
@endphp

{{-- Title, date range, print and export --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <h1 class="text-2xl font-semibold">Reports</h1>

    <div class="flex flex-wrap items-center gap-2" x-data="{ open: false, blocked: {{ $errors->has('export') ? 'true' : 'false' }} }">
        {{-- Date range: opens the From / To picker --}}
        <div class="relative" @click.outside="open = false">
            <button type="button" @click="open = !open"
                    class="flex items-center gap-2 px-4 py-2 rounded-lg bg-white border border-slate-200 text-sm shadow-sm hover:bg-slate-50">
                <i class="ti ti-calendar text-slate-500"></i>
                <span class="font-semibold">{{ $from->format('M d') }} – {{ $to->format('M d, Y') }}</span>
                <span class="hidden sm:inline text-slate-400">{{ $vs }}</span>
                <i class="ti ti-chevron-down text-slate-400"></i>
            </button>
            <form method="GET" x-show="open" x-transition style="display: none"
                  class="absolute right-0 z-20 mt-2 w-72 bg-white rounded-xl border border-slate-200 shadow-lg p-4 space-y-3">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div>
                    <label class="block text-xs text-slate-500 mb-1">From</label>
                    <input type="date" name="from" value="{{ $range['from'] }}" class="{{ $input }} w-full">
                </div>
                <div>
                    <label class="block text-xs text-slate-500 mb-1">To</label>
                    <input type="date" name="to" value="{{ $range['to'] }}" class="{{ $input }} w-full">
                </div>
                <div class="flex flex-wrap gap-1.5 text-xs">
                    <a href="{{ route('reports.index', ['tab' => $tab, 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) }}" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-slate-200">This month</a>
                    <a href="{{ route('reports.index', ['tab' => $tab, 'from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString()]) }}" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-slate-200">Last month</a>
                    <a href="{{ route('reports.index', ['tab' => $tab, 'from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()]) }}" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-slate-200">This year</a>
                </div>
                <button class="w-full px-4 py-2 rounded-lg bg-slate-800 text-white text-sm hover:bg-slate-900">Generate report</button>
            </form>
        </div>

        @if ($noData)
            <button type="button" @click="blocked = true" aria-disabled="true"
                    class="px-4 py-2 rounded-lg bg-slate-100 border border-slate-200 text-sm text-slate-400 cursor-not-allowed"><i class="ti ti-printer"></i> Print</button>
            <button type="button" @click="blocked = true" aria-disabled="true"
                    class="px-4 py-2 rounded-lg bg-slate-100 border border-slate-200 text-sm text-slate-400 cursor-not-allowed"><i class="ti ti-download"></i> Export PDF</button>
        @else
            <a href="{{ route('reports.show', ['type' => $tab] + $range) }}" target="_blank"
               class="px-4 py-2 rounded-lg bg-white border border-slate-200 text-sm shadow-sm hover:bg-slate-50"><i class="ti ti-printer"></i> Print</a>
            <a href="{{ route('reports.show', ['type' => $tab, 'pdf' => 1] + $range) }}"
               class="px-4 py-2 rounded-lg bg-slate-800 text-white text-sm hover:bg-slate-900"><i class="ti ti-download"></i> Export PDF</a>
        @endif
        <p x-show="blocked" style="display:none" role="alert" class="basis-full text-right text-sm text-red-700">Dates selected contain no data.</p>
    </div>
</div>

{{-- One tab per report --}}
<div class="inline-flex flex-wrap gap-1 p-1 mb-5 rounded-xl bg-slate-200/70">
    @foreach ($reports as $key => $report)
        <a href="{{ route('reports.index', ['tab' => $key] + $range) }}"
           class="px-4 py-1.5 rounded-lg text-sm {{ $tab === $key ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
            {{ str_replace([' Report', ' Log'], '', $report['title']) }}
        </a>
    @endforeach
</div>

{{-- Summary cards: value, change vs the previous period, and a small trend line --}}
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-5">
    @foreach ($kpis as [$label, $icon, $value, $change, $line, $color, $link])
        <a href="{{ $link }}" class="block bg-white rounded-xl border border-slate-200 p-4 hover:border-slate-400 hover:shadow-md transition"
           aria-label="{{ $label }}: {{ $value }}">
            <div class="flex items-center gap-2.5 text-sm text-slate-600">
                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center"><i class="ti ti-{{ $icon }}"></i></span>
                {{ $label }}
            </div>
            <div class="flex items-center justify-between gap-2 mt-3 mb-2">
                <span class="text-2xl font-semibold tabular-nums">{{ $value }}</span>
                @if ($line && array_sum($line) > 0) {!! $spark($line, $color) !!} @endif
            </div>
            <div class="flex items-center gap-2 text-xs text-slate-400">
                @if ($label === 'Still unpaid')
                    <span class="font-semibold rounded-md px-1.5 py-0.5 {{ $overview['overdue_count'] ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700' }}">{{ $overview['overdue_count'] }} overdue</span> as of today
                @elseif ($change)
                    <span class="font-semibold rounded-md px-1.5 py-0.5 {{ $change[1] ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">{{ $change[0] }}</span> {{ $vs }}
                @else
                    No sales in either period
                @endif
            </div>
        </a>
    @endforeach
</div>

@if ($noData)
    <div class="mb-5 flex items-start gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm text-slate-600" role="status">
        <i class="ti ti-info-circle text-lg text-slate-400"></i>
        <p>No records for the <span class="font-medium">{{ $meta['title'] }}</span>
            from {{ $from->format('M d, Y') }} to {{ $to->format('M d, Y') }}. Choose another date range or another report.</p>
    </div>
@endif

{{-- The selected report --}}
@if (! $noData && $tab === 'sales')
    @include('reports.partials.sales-screen')
@elseif (! $noData)
<div class="bg-white rounded-xl border border-slate-200 p-6">
    <div class="flex items-baseline justify-between gap-4 mb-4">
        <div>
            <h2 class="text-lg font-semibold">{{ $meta['title'] }}</h2>
            <p class="text-sm text-slate-500">{{ $meta['desc'] }}</p>
        </div>
        <p class="text-sm text-slate-500 whitespace-nowrap">
            {{ $meta['dated'] ? $from->format('M d, Y') . ' to ' . $to->format('M d, Y') : 'As of ' . $to->format('M d, Y') }}
        </p>
    </div>

    <div class="report-view overflow-x-auto">
        @include('reports.partials.' . $tab, ['cardLinks' => true])
    </div>
</div>
@endif
@endsection