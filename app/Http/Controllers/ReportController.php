<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Models\RepairJob;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SupplierInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ReportController extends Controller
{
    public const REPORTS = [
        'sales'     => ['title' => 'Sales Report',         'desc' => 'Sales by date range and customer',  'tag' => 'Sales',       'dated' => true],
        'inventory' => ['title' => 'Inventory Report',     'desc' => 'Stock levels and movements',        'tag' => 'Inventory',   'dated' => true],
        'ar-aging'  => ['title' => 'AR Aging Report',      'desc' => 'Customer balance aging',            'tag' => 'Receivables', 'dated' => false],
        'ap-aging'  => ['title' => 'AP Aging Report',      'desc' => 'Supplier balance aging',            'tag' => 'Payables',    'dated' => false],
        'repairs'   => ['title' => 'Repair & Service Log', 'desc' => 'Job history and parts used',        'tag' => 'Repair',      'dated' => true],
        'low-stock' => ['title' => 'Low Stock Report',     'desc' => 'Items at or below reorder level',   'tag' => 'Inventory',   'dated' => false],
    ];

    public const BUCKETS = ['Current', '1–30 days', '31–60 days', '61–90 days', 'Over 90 days'];

    public function index(Request $request)
    {
        $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date|after_or_equal:from',
        ]);

        $from = Carbon::parse($request->input('from', now()->startOfMonth()))->startOfDay();
        $to   = Carbon::parse($request->input('to', now()))->endOfDay();
        $tab  = array_key_exists($request->input('tab'), self::REPORTS) ? $request->input('tab') : 'sales';

        // Summary across all modules for the selected period
        $salesInRange = Sale::whereBetween('sale_date', [$from->toDateString(), $to->toDateString()]);

        $overview = [
            'sales'       => (clone $salesInRange)->sum('total_amount'),
            'sales_count' => (clone $salesInRange)->count(),
            'collected'   => ReceivablePayment::whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])->sum('amount_paid'),
            'receivables' => Receivable::where('status', '!=', 'paid')->sum('balance'),
            'payables'    => SupplierInvoice::where('status', '!=', 'paid')->sum('balance'),
            'repairs'     => RepairJob::whereBetween('date_received', [$from->toDateString(), $to->toDateString()])->sum('total_amount'),
            'low_stock'   => Product::lowStock()->where('status', 'active')->count(),
        ];

        // Same-length period just before the selected one, for the "vs previous" figures
        $days  = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;
        $pFrom = $from->copy()->subDays($days);
        $pTo   = $from->copy()->subDay()->endOfDay();
        $previous = [
            'sales'     => Sale::whereBetween('sale_date', [$pFrom->toDateString(), $pTo->toDateString()])->sum('total_amount'),
            'collected' => ReceivablePayment::whereBetween('payment_date', [$pFrom->toDateString(), $pTo->toDateString()])->sum('amount_paid'),
            'repairs'   => RepairJob::whereBetween('date_received', [$pFrom->toDateString(), $pTo->toDateString()])->sum('total_amount'),
            'days'      => $days,
        ];
        $overview['overdue_count'] = Receivable::where('status', '!=', 'paid')->whereDate('due_date', '<', today())->count();

        return view('reports.index', [
            'previous' => $previous,
            'trend'    => $this->trend($from, $to),
            'reports'  => self::REPORTS,
            'tab'      => $tab,
            'meta'     => self::REPORTS[$tab],
            'from'     => $from,
            'to'       => $to,
            'overview' => $overview,
            // Every report needs at least one record for the chosen dates
            'noData'   => ! $this->rangeHasData($tab, $from, $to),
        ] + $this->{Str::camel($tab)}($from, $to));
    }

    public function show(Request $request, string $type)
    {
        abort_unless(array_key_exists($type, self::REPORTS), 404);

        $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date|after_or_equal:from',
        ]);

        $from = Carbon::parse($request->input('from', now()->startOfMonth()))->startOfDay();
        $to   = Carbon::parse($request->input('to', now()))->endOfDay();

        if (! $this->rangeHasData($type, $from, $to)) {
            return redirect()->route('reports.index', [
                'tab'  => $type,
                'from' => $from->toDateString(),
                'to'   => $to->toDateString(),
            ])->withErrors(['export' => 'Dates selected contain no data.']);
        }

        $data = [
            'type'        => $type,
            'meta'        => self::REPORTS[$type],
            'from'        => $from,
            'to'          => $to,
            'generatedBy' => $request->user()->name,
            'generatedAt' => now(),
            'isPdf'       => $request->boolean('pdf'),
        ] + $this->{Str::camel($type)}($from, $to);

        if ($data['isPdf']) {
            return Pdf::loadView('reports.document', $data)
                ->setPaper('a4', 'landscape')
                ->download("{$type}-report-" . now()->format('Y-m-d') . '.pdf');
        }

        return view('reports.document', $data);
    }

    // Every report needs at least one record for the chosen dates.
    // Dated reports look inside the range; aging and low-stock reports are
    // "as of" the To date, so they use records that already existed by then.
    private function rangeHasData(string $type, Carbon $from, Carbon $to): bool
    {
        $dates = [$from->toDateString(), $to->toDateString()];

        return match ($type) {
            'sales'     => Sale::whereBetween('sale_date', $dates)->exists(),
            'repairs'   => RepairJob::whereBetween('date_received', $dates)->exists(),
            'inventory' => InventoryMovement::whereBetween('movement_date', [$from, $to])->exists(),
            'ar-aging'  => Receivable::where('status', '!=', 'paid')->where('created_at', '<=', $to)->exists(),
            'ap-aging'  => SupplierInvoice::where('status', '!=', 'paid')->where('created_at', '<=', $to)->exists(),
            'low-stock' => Product::lowStock()->where('status', 'active')->where('created_at', '<=', $to)->exists(),
            default     => false,
        };
    }

    private function sales(Carbon $from, Carbon $to): array
    {
        $sales = Sale::with('customer', 'receivable')
            ->whereBetween('sale_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('sale_date')->orderBy('id')
            ->get();

        return [
            'rows'   => $sales,
            'totals' => [
                'count'       => $sales->count(),
                'amount'      => $sales->sum('total_amount'),
                'outstanding' => $sales->sum(fn ($s) => $s->receivable?->balance ?? 0),
            ],
            'byCustomer' => $sales->groupBy(fn ($s) => $s->customer->name)
                ->map(fn ($group) => [
                    'count'  => $group->count(),
                    'amount' => $group->sum('total_amount'),
                    // Used by the Reports page only (the printable report ignores these)
                    'unpaid' => $group->sum(fn ($s) => $s->receivable?->balance ?? 0),
                    'due'    => $group->filter(fn ($s) => $s->receivable && $s->receivable->status !== 'paid')
                        ->min(fn ($s) => $s->receivable->due_date),
                ])
                ->sortByDesc('amount'),
            'chart'      => $this->salesChart($from, $to, $sales),
            'byCategory' => $this->salesByCategory($from, $to),
        ];
    }

    /**
     * Sales per day (or per month for ranges longer than about 2 months),
     * with how much of those sales is already paid.
     */
    private function salesChart(Carbon $from, Carbon $to, $sales): array
    {
        $monthly = $from->diffInDays($to) > 62;
        $key     = fn (Carbon $d) => $monthly ? $d->format('Y-m') : $d->toDateString();

        $points = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $monthly ? $d->addMonthNoOverflow()->startOfMonth() : $d->addDay()) {
            $points[$key($d)] = [
                'label' => $monthly ? $d->format('M') : $d->format('j'),
                'long'  => $monthly ? $d->format('F Y') : $d->format('D, M j'),
                'sales' => 0.0, 'paid' => 0.0, 'count' => 0,
            ];
        }

        foreach ($sales as $sale) {
            $k = $key($sale->sale_date);
            if (! isset($points[$k])) {
                continue;
            }
            $points[$k]['sales'] += (float) $sale->total_amount;
            $points[$k]['paid']  += (float) $sale->total_amount - (float) ($sale->receivable?->balance ?? 0);
            $points[$k]['count']++;
        }

        $best = collect($points)->sortByDesc('sales')->first();

        return [
            'monthly' => $monthly,
            'points'  => array_values($points),
            'best'    => ($best['sales'] ?? 0) > 0 ? $best : null,
        ];
    }

    /** Product sales per category, plus repair & service fees, for the selected period. */
    private function salesByCategory(Carbon $from, Carbon $to): array
    {
        $items = SaleItem::with('product:id,category')
            ->whereHas('sale', fn ($q) => $q->whereBetween('sale_date', [$from->toDateString(), $to->toDateString()]))
            ->get(['id', 'product_id', 'quantity', 'subtotal']);

        $rows = $items->groupBy(fn ($i) => $i->product->category)
            ->map(fn ($g, $cat) => [
                'name'   => Product::CATEGORIES[$cat] ?? ucfirst((string) $cat),
                'units'  => (int) $g->sum('quantity'),
                'amount' => (float) $g->sum('subtotal'),
            ])->values();

        $repairs = RepairJob::whereBetween('date_received', [$from->toDateString(), $to->toDateString()]);
        $repairTotal = (float) (clone $repairs)->sum('total_amount');
        if ($repairTotal > 0) {
            $rows->push(['name' => 'Repair & Service', 'units' => (int) (clone $repairs)->sum('units'), 'amount' => $repairTotal]);
        }

        return $rows->sortByDesc('amount')->values()->all();
    }

    /** Small trend lines for the summary cards: up to 12 points across the selected period. */
    private function trend(Carbon $from, Carbon $to): array
    {
        $days  = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;
        $n     = min(12, max(2, $days));
        $size  = $days / $n;
        $slot  = fn ($date) => max(0, min($n - 1, (int) floor($from->diffInDays(Carbon::parse($date)->startOfDay()) / $size)));
        $empty = array_fill(0, $n, 0.0);
        $range = [$from->toDateString(), $to->toDateString()];

        $series = ['sales' => $empty, 'collected' => $empty, 'repairs' => $empty];
        foreach (Sale::whereBetween('sale_date', $range)->get(['sale_date', 'total_amount']) as $r) {
            $series['sales'][$slot($r->sale_date)] += (float) $r->total_amount;
        }
        foreach (ReceivablePayment::whereBetween('payment_date', $range)->get(['payment_date', 'amount_paid']) as $r) {
            $series['collected'][$slot($r->payment_date)] += (float) $r->amount_paid;
        }
        foreach (RepairJob::whereBetween('date_received', $range)->get(['date_received', 'total_amount']) as $r) {
            $series['repairs'][$slot($r->date_received)] += (float) $r->total_amount;
        }

        return $series;
    }

    private function inventory(Carbon $from, Carbon $to): array
    {
        $products = Product::orderBy('name')->get();

        $moves = InventoryMovement::whereBetween('movement_date', [$from, $to])
            ->selectRaw("product_id,
                SUM(CASE WHEN movement_type = 'in' THEN quantity ELSE 0 END) AS qty_in,
                SUM(CASE WHEN movement_type = 'out' THEN quantity ELSE 0 END) AS qty_out,
                SUM(CASE WHEN movement_type = 'adjustment' THEN quantity ELSE 0 END) AS qty_adj")
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        return [
            'rows'   => $products,
            'moves'  => $moves,
            'totals' => [
                'count' => $products->count(),
                // Same rule as Inventory ?stock=low: active products at or below reorder level
                'low'   => $products->filter(fn ($p) => $p->status === 'active' && $p->isLowStock())->count(),
                'value' => $products->sum(fn ($p) => $p->stock_qty * $p->unit_cost),
            ],
        ];
    }

    private function arAging(Carbon $from, Carbon $to): array
    {
        $rows = Receivable::with('customer', 'sale', 'repairJob')
            ->where('status', '!=', 'paid')
            ->where('created_at', '<=', $to)
            ->orderBy('due_date')
            ->get()
            ->map(fn ($r) => $this->agingRow(
                $r->customer->name,
                $r->sale?->invoice_no ?? $r->repairJob?->job_no ?? '—',
                $r->due_date,
                $r->balance
            ));

        return ['rows' => $rows, 'buckets' => $this->bucketTotals($rows)];
    }

    private function apAging(Carbon $from, Carbon $to): array
    {
        $rows = SupplierInvoice::with('supplier')
            ->where('status', '!=', 'paid')
            ->where('created_at', '<=', $to)
            ->orderBy('due_date')
            ->get()
            ->map(fn ($i) => $this->agingRow($i->supplier->name, $i->invoice_no, $i->due_date, $i->balance));

        return ['rows' => $rows, 'buckets' => $this->bucketTotals($rows)];
    }

    private function repairs(Carbon $from, Carbon $to): array
    {
        $jobs = RepairJob::with('customer', 'assessor', 'technician', 'serialUnits', 'parts.product')
            ->whereBetween('date_received', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date_received')->orderBy('id')
            ->get();

        return [
            'rows'   => $jobs,
            'totals' => [
                'count'   => $jobs->count(),
                'service' => $jobs->sum('service_fee'),
                'parts'   => $jobs->sum('parts_cost'),
                'total'   => $jobs->sum('total_amount'),
                // Service timeframe summary
                'overdue'  => $jobs->filter(fn ($j) => $j->isOverdue())->count(),
                'finished' => $jobs->filter(fn ($j) => $j->completed_at)->count(),
                'late'     => $jobs->filter(fn ($j) => $j->scheduleStatus() === 'finished_late')->count(),
                'avg_hours' => ($done = $jobs->filter(fn ($j) => $j->completed_at && $j->received_at))->isNotEmpty()
                    ? round($done->avg(fn ($j) => $j->received_at->diffInMinutes($j->completed_at)) / 60, 1)
                    : null,
            ],
        ];
    }

    private function lowStock(Carbon $from, Carbon $to): array
    {
        $products = Product::lowStock()->where('status', 'active')->where('created_at', '<=', $to)->orderBy('stock_qty')->orderBy('name')->get();

        return ['rows' => $products, 'totals' => ['count' => $products->count()]];
    }

    private function agingRow(string $party, string $ref, Carbon $due, $balance): array
    {
        $days = (int) max(0, $due->copy()->startOfDay()->diffInDays(today(), false));

        return [
            'party'   => $party,
            'ref'     => $ref,
            'due'     => $due,
            'days'    => $days,
            'bucket'  => match (true) {
                $days === 0 => 'Current',
                $days <= 30 => '1–30 days',
                $days <= 60 => '31–60 days',
                $days <= 90 => '61–90 days',
                default     => 'Over 90 days',
            },
            'balance' => (float) $balance,
        ];
    }

    private function bucketTotals($rows): array
    {
        return collect(self::BUCKETS)
            ->mapWithKeys(fn ($b) => [$b => $rows->where('bucket', $b)->sum('balance')])
            ->all();
    }
}