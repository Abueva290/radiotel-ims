{{--
    Sales tab on the Reports page (screen only). The printable report and PDF still use partials/sales.blade.php.
    Needs: $rows, $totals, $byCustomer, $chart, $byCategory, $peso, $from, $to
--}}
@php
    use App\Support\Badge;

    $points   = $chart['points'];
    $n        = max(1, count($points));
    $maxSales = max(1, max(array_column($points, 'sales') ?: [0]));

    // Round the top of the axis to a clean number (₱10K, ₱20K, ₱50K ...)
    $raw  = $maxSales / 4;
    $pow  = 10 ** floor(log10(max($raw, 1)));
    $step = (($raw / $pow) <= 1 ? 1 : (($raw / $pow) <= 2 ? 2 : (($raw / $pow) <= 5 ? 5 : 10))) * $pow;
    $top  = $step * ceil($maxSales / $step);
    $short = fn ($v) => $v >= 1000 ? '₱' . rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'K' : '₱' . number_format($v);

    // Chart geometry (viewBox units; the SVG scales to the card width)
    $W = 760; $H = 300; $padL = 52; $padT = 30; $padB = 28;
    $plotH = $H - $padT - $padB;
    $slot  = ($W - $padL) / $n;
    $bw    = min(24, $slot * 0.6);
    $y     = fn ($v) => $padT + $plotH - ($v / $top) * $plotH;
    $showEvery = $n > 31 ? 2 : 1;

    $collected   = $totals['amount'] - $totals['outstanding'];
    $collectPct  = $totals['amount'] > 0 ? round($collected / $totals['amount'] * 100) : 0;
    $catTotal    = array_sum(array_column($byCategory, 'amount'));
    $catMax      = max(1, max(array_column($byCategory, 'amount') ?: [0]));
    $topCat      = $byCategory[0] ?? null;

    // Overdue customers (all receivables, as of today) and stock, for the insights list
    $late30 = \App\Models\Receivable::where('status', '!=', 'paid')->whereDate('due_date', '<', today()->subDays(30));
    $late30Count  = (clone $late30)->distinct('customer_id')->count('customer_id');
    $late30Amount = (clone $late30)->sum('balance');
    $lowCount  = \App\Models\Product::lowStock()->where('status', 'active')->count();
    $soldOut   = \App\Models\Product::where('status', 'active')->where('stock_qty', '<=', 0)->count();

    $dueChip = function ($due) {
        if (! $due) return ['Paid', 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        $days = (int) today()->diffInDays($due->copy()->startOfDay(), false);
        if ($days >= 0) return [$days === 0 ? 'Due today' : "Due in {$days} " . str('day')->plural($days), 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        $late = abs($days);
        return ["{$late} " . str('day')->plural($late) . ' late', $late > 30 ? 'bg-red-50 text-red-700 border-red-200' : 'bg-amber-50 text-amber-700 border-amber-200'];
    };
@endphp

<div class="grid grid-cols-1 xl:grid-cols-5 gap-4">
    {{-- Sales and collections --}}
    <div class="xl:col-span-3 bg-white rounded-xl border border-slate-200 p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-semibold">Sales and collections</h2>
                <p class="text-xs text-slate-500">
                    {{ $chart['monthly'] ? 'Charge invoices per month' : 'Charge invoices per day' }}, and how much of them is already paid ·
                    {{ $from->format('M d') }} – {{ $to->format('M d, Y') }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap gap-x-10 gap-y-3 mt-4">
            <div><p class="text-2xl font-semibold tabular-nums">{{ $peso($totals['amount']) }}</p><p class="text-xs text-slate-500">Total sales</p></div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ $peso($collected) }}</p><p class="text-xs text-slate-500">Collected ({{ $collectPct }}%)</p></div>
            <div>
                <p class="text-2xl font-semibold">{{ $chart['best'] ? $chart['best']['long'] : '—' }}</p>
                <p class="text-xs text-slate-500">{{ $chart['monthly'] ? 'Best month' : 'Best day' }}</p>
            </div>
        </div>

        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="w-full h-auto mt-3" role="img"
             aria-label="Sales per {{ $chart['monthly'] ? 'month' : 'day' }}. Total {{ $peso($totals['amount']) }}, collected {{ $peso($collected) }}.">
            @for ($t = 0; $t <= $top; $t += $step)
                <line x1="{{ $padL }}" x2="{{ $W }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="#f1f5f9" stroke-width="1"/>
                <text x="{{ $padL - 8 }}" y="{{ $y($t) + 4 }}" font-size="12" fill="#94a3b8" text-anchor="end">{{ $t ? $short($t) : '0' }}</text>
            @endfor

            @foreach ($points as $i => $p)
                @php
                    $x  = $padL + $slot * $i + ($slot - $bw) / 2;
                    $base = $padT + $plotH;
                    $isBest = $chart['best'] && $p['sales'] == $chart['best']['sales'] && $p['long'] === $chart['best']['long'];
                @endphp
                <g>
                    <title>{{ $p['long'] }}: {{ $peso($p['sales']) }} from {{ $p['count'] }} {{ str('sale')->plural($p['count']) }} · {{ $peso($p['paid']) }} paid</title>
                    {{-- Wider invisible target so hovering is easy --}}
                    <rect x="{{ $padL + $slot * $i }}" y="{{ $padT }}" width="{{ $slot }}" height="{{ $plotH }}" fill="transparent"/>
                    @if ($p['sales'] > 0)
                        @php $ys = $y($p['sales']); $r = min(4, $base - $ys); @endphp
                        <path d="M{{ $x }},{{ $base }} V{{ $ys + $r }} Q{{ $x }},{{ $ys }} {{ $x + $r }},{{ $ys }} H{{ $x + $bw - $r }} Q{{ $x + $bw }},{{ $ys }} {{ $x + $bw }},{{ $ys + $r }} V{{ $base }} Z" fill="#cbd5e1"/>
                        @if ($p['paid'] > 0)
                            @php $yp = $y(min($p['paid'], $p['sales'])); @endphp
                            <rect x="{{ $x }}" y="{{ $yp }}" width="{{ $bw }}" height="{{ $base - $yp }}" fill="#059669" @if ($p['paid'] >= $p['sales']) rx="3" @endif/>
                            @if ($p['paid'] < $p['sales'])
                                <line x1="{{ $x }}" x2="{{ $x + $bw }}" y1="{{ $yp }}" y2="{{ $yp }}" stroke="#fff" stroke-width="2"/>
                            @endif
                        @endif
                        @if ($isBest)
                            <rect x="{{ $x + $bw / 2 - 44 }}" y="{{ $ys - 26 }}" width="88" height="20" rx="6" fill="#1e293b"/>
                            <text x="{{ $x + $bw / 2 }}" y="{{ $ys - 12 }}" font-size="12" font-weight="700" fill="#fff" text-anchor="middle">{{ $short($p['sales']) }}</text>
                        @endif
                    @endif
                    @if ($i % $showEvery === 0)
                        <text x="{{ $x + $bw / 2 }}" y="{{ $H - 8 }}" font-size="12" fill="#94a3b8" text-anchor="middle">{{ $p['label'] }}</text>
                    @endif
                </g>
            @endforeach
            <line x1="{{ $padL }}" x2="{{ $W }}" y1="{{ $padT + $plotH }}" y2="{{ $padT + $plotH }}" stroke="#e2e8f0"/>
        </svg>

        <div class="flex justify-center gap-5 text-xs text-slate-500 mt-1">
            <span class="flex items-center gap-1.5"><i class="inline-block w-2.5 h-2.5 rounded-sm bg-slate-300"></i>Sales (not yet paid)</span>
            <span class="flex items-center gap-1.5"><i class="inline-block w-2.5 h-2.5 rounded-sm bg-emerald-600"></i>Paid</span>
            <span class="text-slate-400">· Point at a bar for details</span>
        </div>
    </div>

    {{-- Sales by category + quick insights --}}
    <div class="xl:col-span-2 bg-white rounded-xl border border-slate-200 p-5 sm:p-6">
        <h2 class="font-semibold">Sales by category</h2>
        <p class="text-xs text-slate-500">Where the money came from (products and repair fees)</p>

        <div class="mt-3 space-y-3">
            @forelse ($byCategory as $c)
                <div class="grid grid-cols-[minmax(0,8rem)_1fr_7.5rem] items-center gap-3 text-sm"
                     title="{{ $c['name'] }}: {{ $peso($c['amount']) }} · {{ $c['units'] }} {{ str('unit')->plural($c['units']) }}">
                    <span class="truncate">{{ $c['name'] }}</span>
                    <span class="h-2.5 rounded-full bg-slate-100 overflow-hidden">
                        <span class="block h-full rounded-full bg-emerald-600" style="width: {{ max(2, $c['amount'] / $catMax * 100) }}%"></span>
                    </span>
                    <span class="font-semibold tabular-nums text-right">{{ $peso($c['amount']) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-400">No sales in this period.</p>
            @endforelse
        </div>

        <h3 class="font-semibold text-sm mt-6 mb-1">Quick insights</h3>
        <div class="divide-y divide-slate-100 text-sm">
            @if ($topCat && $catTotal > 0)
                <div class="flex gap-3 py-3">
                    <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0"><i class="ti ti-trending-up"></i></span>
                    <div><p class="font-medium">{{ $topCat['name'] }} {{ str_ends_with($topCat['name'], 's') ? 'are' : 'is' }} {{ round($topCat['amount'] / $catTotal * 100) }}% of sales</p>
                        <p class="text-xs text-slate-500">{{ $topCat['units'] }} {{ str('unit')->plural($topCat['units']) }} · {{ $peso($topCat['amount']) }}</p></div>
                </div>
            @endif
            <a href="{{ route('reports.index', ['tab' => 'ar-aging', 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="flex gap-3 py-3 hover:bg-slate-50 rounded-lg">
                <span class="w-8 h-8 rounded-lg {{ $late30Count ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700' }} flex items-center justify-center shrink-0"><i class="ti {{ $late30Count ? 'ti-alert-circle' : 'ti-check' }}"></i></span>
                <div><p class="font-medium">{{ $late30Count ? $late30Count . ' ' . str('customer')->plural($late30Count) . ' ' . ($late30Count === 1 ? 'is' : 'are') . ' 30+ days late' : 'No customer is 30+ days late' }}</p>
                    <p class="text-xs text-slate-500">{{ $late30Count ? $peso($late30Amount) . ' · see AR Aging' : 'Receivables are on time' }}</p></div>
            </a>
            <a href="{{ route('reports.index', ['tab' => 'low-stock', 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="flex gap-3 py-3 hover:bg-slate-50 rounded-lg">
                <span class="w-8 h-8 rounded-lg {{ $lowCount ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700' }} flex items-center justify-center shrink-0"><i class="ti {{ $lowCount ? 'ti-package' : 'ti-check' }}"></i></span>
                <div><p class="font-medium">{{ $lowCount ? $lowCount . ' ' . str('product')->plural($lowCount) . ' low on stock' : 'Stock levels are okay' }}</p>
                    <p class="text-xs text-slate-500">{{ $lowCount ? $soldOut . ' sold out · see Low Stock' : 'Nothing at or below its reorder level' }}</p></div>
            </a>
        </div>
    </div>
</div>

{{-- Sales by customer --}}
<div class="bg-white rounded-xl border border-slate-200 p-5 sm:p-6 mt-4">
    <h2 class="font-semibold">Sales by customer</h2>
    <p class="text-xs text-slate-500 mb-3">Most sales first · status shows the oldest unpaid charge invoice</p>
    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[720px]">
            <thead class="text-xs text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="py-2.5 pr-3 text-left font-medium">Customer</th>
                    <th class="py-2.5 px-3 text-right font-medium">Transactions</th>
                    <th class="py-2.5 px-3 text-right font-medium">Total sales</th>
                    <th class="py-2.5 px-3 text-left font-medium w-1/4">Share of sales</th>
                    <th class="py-2.5 px-3 text-right font-medium">Unpaid</th>
                    <th class="py-2.5 pl-3 text-left font-medium">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($byCustomer as $name => $c)
                    @php [$chipText, $chipClass] = $dueChip($c['due'] ?? null); $share = $totals['amount'] > 0 ? $c['amount'] / $totals['amount'] * 100 : 0; @endphp
                    <tr class="border-b border-slate-50">
                        <td class="py-3 pr-3">{{ $name }}</td>
                        <td class="py-3 px-3 text-right tabular-nums">{{ $c['count'] }}</td>
                        <td class="py-3 px-3 text-right tabular-nums">{{ $peso($c['amount']) }}</td>
                        <td class="py-3 px-3" title="{{ number_format($share, 1) }}% of sales">
                            <span class="block h-2.5 rounded-full bg-slate-100 overflow-hidden"><span class="block h-full rounded-full bg-emerald-600" style="width: {{ max(2, $share) }}%"></span></span>
                        </td>
                        <td class="py-3 px-3 text-right tabular-nums">{{ $peso($c['unpaid'] ?? 0) }}</td>
                        <td class="py-3 pl-3"><span class="inline-block text-xs font-semibold rounded-full px-2.5 py-0.5 border {{ $chipClass }}">{{ $chipText }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- Sales transactions (same table as the printable report) --}}
<div class="bg-white rounded-xl border border-slate-200 p-5 sm:p-6 mt-4">
    <h2 class="font-semibold">Sales transactions</h2>
    <p class="text-xs text-slate-500 mb-3">{{ $totals['count'] }} charge {{ str('invoice')->plural($totals['count']) }} in this period</p>
    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[720px]">
            <thead class="text-xs text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="py-2.5 pr-3 text-left font-medium">Invoice No.</th><th class="py-2.5 px-3 text-left font-medium">DR No.</th>
                    <th class="py-2.5 px-3 text-left font-medium">Date</th><th class="py-2.5 px-3 text-left font-medium">Customer</th>
                    <th class="py-2.5 px-3 text-right font-medium">Amount</th><th class="py-2.5 px-3 text-right font-medium">Balance</th>
                    <th class="py-2.5 pl-3 text-center font-medium">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $sale)
                    <tr class="border-b border-slate-50">
                        <td class="py-3 pr-3"><a href="{{ route('sales.show', $sale) }}" class="hover:underline">{{ $sale->invoice_no }}</a></td>
                        <td class="py-3 px-3">{{ $sale->dr_no }}</td>
                        <td class="py-3 px-3 whitespace-nowrap">{{ $sale->sale_date->format('M d, Y') }}</td>
                        <td class="py-3 px-3">{{ $sale->customer->name }}</td>
                        <td class="py-3 px-3 text-right tabular-nums">{{ $peso($sale->total_amount) }}</td>
                        <td class="py-3 px-3 text-right tabular-nums">{{ $peso($sale->receivable?->balance ?? 0) }}</td>
                        <td class="py-3 pl-3 text-center"><x-badge type="payment" :value="Badge::paymentStatus($sale->status, $sale->receivable?->due_date)" /></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="font-semibold border-t border-slate-300">
                    <td colspan="4" class="py-3 pr-3">Total</td>
                    <td class="py-3 px-3 text-right tabular-nums">{{ $peso($totals['amount']) }}</td>
                    <td class="py-3 px-3 text-right tabular-nums">{{ $peso($totals['outstanding']) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>