<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\RestockRequest;
use App\Models\StockTransaction;
use App\Models\StockTransactionDetail;
use App\Services\StockTransactionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class StockTransactionController extends Controller
{
    public function __construct(
        protected StockTransactionService $stockTransactionService
    ) {}

    /**
     * Menampilkan riwayat transaksi mutasi stok.
     */
    public function index(Request $request): Response
    {
        $type = $request->input('type'); // inbound, outbound, or null (all)
        $search = $request->input('search');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = StockTransaction::query()
            ->with(['creator:id,name', 'details.product:id,sku,name,unit,unit_price'])
            ->withCount('details');

        if ($type && in_array($type, ['inbound', 'outbound'])) {
            $query->where('type', $type);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('transaction_date', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ]);
        } elseif ($startDate) {
            $query->where('transaction_date', '>=', Carbon::parse($startDate)->startOfDay());
        } elseif ($endDate) {
            $query->where('transaction_date', '<=', Carbon::parse($endDate)->endOfDay());
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('party_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('details.product', function ($pq) use ($search) {
                        $pq->where('sku', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        $transactions = $query->orderBy('transaction_date', 'desc')
            ->paginate(15)
            ->withQueryString();

        $baseStatsQuery = StockTransaction::query();
        if ($startDate && $endDate) {
            $baseStatsQuery->whereBetween('transaction_date', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ]);
        } elseif ($startDate) {
            $baseStatsQuery->where('transaction_date', '>=', Carbon::parse($startDate)->startOfDay());
        } elseif ($endDate) {
            $baseStatsQuery->where('transaction_date', '<=', Carbon::parse($endDate)->endOfDay());
        }

        if ($search) {
            $baseStatsQuery->where(function ($q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('party_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('details.product', function ($pq) use ($search) {
                        $pq->where('sku', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        $isDateFiltered = !empty($startDate) || !empty($endDate);

        if ($isDateFiltered) {
            $inboundQty = StockTransactionDetail::whereHas('transaction', function ($q) use ($startDate, $endDate, $search) {
                $q->where('type', 'inbound');
                if ($startDate && $endDate) {
                    $q->whereBetween('transaction_date', [
                        Carbon::parse($startDate)->startOfDay(),
                        Carbon::parse($endDate)->endOfDay(),
                    ]);
                } elseif ($startDate) {
                    $q->where('transaction_date', '>=', Carbon::parse($startDate)->startOfDay());
                } elseif ($endDate) {
                    $q->where('transaction_date', '<=', Carbon::parse($endDate)->endOfDay());
                }
                if ($search) {
                    $q->where(function ($sq) use ($search) {
                        $sq->where('reference_no', 'like', "%{$search}%")
                            ->orWhere('party_name', 'like', "%{$search}%");
                    });
                }
            })->sum('quantity');

            $outboundQty = StockTransactionDetail::whereHas('transaction', function ($q) use ($startDate, $endDate, $search) {
                $q->where('type', 'outbound');
                if ($startDate && $endDate) {
                    $q->whereBetween('transaction_date', [
                        Carbon::parse($startDate)->startOfDay(),
                        Carbon::parse($endDate)->endOfDay(),
                    ]);
                } elseif ($startDate) {
                    $q->where('transaction_date', '>=', Carbon::parse($startDate)->startOfDay());
                } elseif ($endDate) {
                    $q->where('transaction_date', '<=', Carbon::parse($endDate)->endOfDay());
                }
                if ($search) {
                    $q->where(function ($sq) use ($search) {
                        $sq->where('reference_no', 'like', "%{$search}%")
                            ->orWhere('party_name', 'like', "%{$search}%");
                    });
                }
            })->sum('quantity');
        } else {
            $todayStart = Carbon::today()->startOfDay();
            $todayEnd = Carbon::today()->endOfDay();

            $inboundQty = StockTransactionDetail::whereHas('transaction', function ($q) use ($todayStart, $todayEnd) {
                $q->where('type', 'inbound')->whereBetween('transaction_date', [$todayStart, $todayEnd]);
            })->sum('quantity');

            $outboundQty = StockTransactionDetail::whereHas('transaction', function ($q) use ($todayStart, $todayEnd) {
                $q->where('type', 'outbound')->whereBetween('transaction_date', [$todayStart, $todayEnd]);
            })->sum('quantity');
        }

        $stats = [
            'total_inbound' => (clone $baseStatsQuery)->where('type', 'inbound')->count(),
            'total_outbound' => (clone $baseStatsQuery)->where('type', 'outbound')->count(),
            'today_inbound_qty' => (int) $inboundQty,
            'today_outbound_qty' => (int) $outboundQty,
            'is_date_filtered' => $isDateFiltered,
            'is_filtered' => $isDateFiltered || !empty($search) || !empty($type),
        ];

        return Inertia::render('Transactions/Index', [
            'transactions' => $transactions,
            'filters' => [
                'type' => $type ?? '',
                'search' => $search ?? '',
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
            ],
            'stats' => $stats,
            'can_create' => Auth::user()?->hasAnyRole(['staf-gudang', 'manajer-operasional']) || Auth::user()?->can('transactions.create'),
        ]);
    }

    /**
     * Menampilkan form pencatatan barang masuk (Inbound).
     */
    public function inboundCreate(Request $request): Response
    {
        $products = Product::query()
            ->with('category:id,name')
            ->select('id', 'category_id', 'sku', 'name', 'unit', 'unit_price', 'current_stock', 'minimum_stock')
            ->orderBy('name')
            ->get();

        $generatedRef = $this->stockTransactionService->generateReferenceNumber('inbound');

        // Ambil daftar pengadaan restock yang sudah disetujui (Approved) & BELUM direalisasikan ke Inbound
        $approvedRestocks = RestockRequest::with([
            'details.product:id,sku,name,unit,unit_price,current_stock',
            'requester:id,name',
            'reviewer:id,name',
        ])
            ->approved()
            ->unfulfilled()
            ->latest()
            ->get()
            ->map(function ($req) {
                return [
                    'id' => $req->id,
                    'request_no' => $req->request_no,
                    'created_at' => $req->created_at->format('d M Y, H:i'),
                    'total_estimated_cost' => (float) $req->total_estimated_cost,
                    'review_notes' => $req->review_notes,
                    'requester_name' => $req->requester?->name,
                    'items' => $req->details->map(function ($d) use ($req) {
                        return [
                            'product_id' => $d->product_id,
                            'quantity' => (int) ($d->approved_quantity ?? $d->requested_quantity),
                            'unit_price' => (float) ($d->estimated_unit_price ?? $d->product?->unit_price ?? 0),
                            'notes' => $d->notes ?? "Pengadaan: {$req->request_no}",
                            'sku' => $d->product?->sku ?? '',
                            'name' => $d->product?->name ?? '',
                            'unit' => $d->product?->unit ?? 'pcs',
                            'current_stock' => (int) ($d->product?->current_stock ?? 0),
                        ];
                    }),
                ];
            });

        $preselectedRestockId = $request->query('restock_id');
        $preselectedFulfilled = false;
        if ($preselectedRestockId && ! $approvedRestocks->contains('id', $preselectedRestockId)) {
            $preselectedFulfilled = RestockRequest::where('id', $preselectedRestockId)
                ->approved()
                ->where(function ($q) {
                    $q->whereNotNull('fulfilled_at')->orWhereHas('inboundTransaction');
                })
                ->exists();
        }

        return Inertia::render('Transactions/InboundCreate', [
            'products' => $products,
            'categories' => Category::select('id', 'name')->orderBy('name')->get(),
            'generatedRef' => $generatedRef,
            'approvedRestocks' => $approvedRestocks,
            'preselectedRestockId' => $preselectedFulfilled ? null : $preselectedRestockId,
            'preselectedFulfilled' => $preselectedFulfilled,
        ]);
    }

    /**
     * Menyimpan data transaksi barang masuk (Inbound) secara atomik.
     */
    public function inboundStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reference_no' => ['required', 'string', 'max:100'],
            'transaction_date' => ['required', 'date'],
            'party_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
            'restock_request_id' => ['nullable', 'uuid', 'exists:restock_requests,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Minimal pilih 1 item barang yang akan dicatat.',
            'items.*.quantity.min' => 'Jumlah barang masuk minimal 1.',
        ]);

        $this->stockTransactionService->createInbound($validated, Auth::user(), [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('transactions.index')->with('success', 'Transaksi barang masuk berhasil dicatat dan stok telah diperbarui.');
    }

    /**
     * Menampilkan form pengeluaran barang keluar (Outbound).
     */
    public function outboundCreate(): Response
    {
        $products = Product::query()
            ->with('category:id,name')
            ->select('id', 'category_id', 'sku', 'name', 'unit', 'unit_price', 'current_stock', 'minimum_stock')
            ->orderBy('name')
            ->get();

        $generatedRef = $this->stockTransactionService->generateReferenceNumber('outbound');

        return Inertia::render('Transactions/OutboundCreate', [
            'products' => $products,
            'categories' => Category::select('id', 'name')->orderBy('name')->get(),
            'generatedRef' => $generatedRef,
        ]);
    }

    /**
     * Menyimpan data pengeluaran barang keluar (Outbound) dengan validasi stok riil & locking.
     */
    public function outboundStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reference_no' => ['required', 'string', 'max:100'],
            'transaction_date' => ['required', 'date'],
            'party_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Minimal pilih 1 item barang yang akan dikeluarkan.',
            'items.*.quantity.min' => 'Jumlah barang keluar minimal 1.',
        ]);

        $this->stockTransactionService->createOutbound($validated, Auth::user(), [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('transactions.index')->with('success', 'Transaksi pengeluaran barang berhasil disimpan dan stok telah dikurangi.');
    }

    /**
     * Mengunduh bukti transaksi dalam format PDF.
     */
    public function receiptPdf(StockTransaction $transaction)
    {
        $transaction->load(['details.product.category', 'creator']);

        $pdf = Pdf::loadView('receipts.transaction', compact('transaction'))
            ->setPaper('a4', 'portrait');

        $prefix = $transaction->type === 'outbound' ? 'Surat-Jalan-' : 'Bukti-Penerimaan-';
        $filename = $prefix.$transaction->reference_no.'.pdf';

        return $pdf->stream($filename);
    }

    /**
     * Mengunduh beberapa bukti transaksi sekaligus (Batch / Multi-Page PDF).
     */
    public function batchReceiptPdf(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'uuid', 'exists:stock_transactions,id'],
        ], [
            'ids.required' => 'Pilih minimal satu transaksi untuk dicetak.',
            'ids.min' => 'Pilih minimal satu transaksi untuk dicetak.',
        ]);

        $transactions = StockTransaction::with(['details.product.category', 'creator'])
            ->whereIn('id', $validated['ids'])
            ->orderBy('transaction_date', 'desc')
            ->get();

        if ($transactions->isEmpty()) {
            abort(404, 'Tidak ada transaksi yang ditemukan.');
        }

        $pdf = Pdf::loadView('receipts.batch', compact('transactions'))
            ->setPaper('a4', 'portrait');

        $filename = 'Bukti-Mutasi-Batch-'.now()->format('YmdHis').'.pdf';

        return $pdf->stream($filename);
    }
}
