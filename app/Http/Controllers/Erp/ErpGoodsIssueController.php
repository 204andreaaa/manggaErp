<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpGoodsIssue;
use App\Models\Erp\ErpGoodsIssueItem;
use App\Models\Erp\ErpGoodsReturn;
use App\Models\Erp\ErpStock;
use App\Models\Erp\ErpWarehouse;
use App\Models\Erp\ErpWorkItem;
use App\Services\GoodsIssueStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Barang Keluar (warehouse -> WID at a location) and its Pengembalian.
 * Recorded documents do not move stock; verifying them does.
 */
class ErpGoodsIssueController extends Controller
{
    private function can(string $action): bool
    {
        return (bool) auth()->user()?->hasPermission('goods_issues.'.$action);
    }

    public function index(Request $request)
    {
        abort_unless($this->can('view'), 403);

        $issues = ErpGoodsIssue::with(['warehouse', 'workItem', 'items.product.uom'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('erp_warehouse_id', $request->warehouse_id))
            ->when($request->filled('work_item_id'), fn ($q) => $q->where('work_item_id', $request->work_item_id))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim($request->q).'%';
                $q->where(fn ($w) => $w->where('issue_no', 'like', $term)->orWhere('location', 'like', $term)->orWhere('receiver_name', 'like', $term));
            })
            ->latest('date')->latest('id')
            ->paginate(25)->withQueryString();

        return view('erp.goods_issues.index', [
            'issues' => $issues,
            'warehouses' => ErpWarehouse::orderBy('name')->get(),
            'workItems' => ErpWorkItem::orderBy('wid_code')->get(['id', 'wid_code', 'name']),
            'canCreate' => $this->can('create'),
        ]);
    }

    public function create()
    {
        abort_unless($this->can('create'), 403);

        // every stock row with something left to take, per warehouse
        $stocks = ErpStock::with(['erpProduct.uom', 'supplier'])
            ->where('qty_on_hand', '>', 0)
            ->whereHas('erpProduct', fn ($q) => $q->where('is_physical', true))
            ->get()
            ->map(function (ErpStock $s) {
                $available = GoodsIssueStock::available($s->erp_product_id, $s->erp_warehouse_id, $s->erp_supplier_id);

                return [
                    'warehouse_id' => $s->erp_warehouse_id,
                    'key' => $s->erp_product_id.':'.($s->erp_supplier_id ?? ''),
                    'label' => $s->erpProduct->product_code.' - '.$s->erpProduct->name.' | '.($s->supplier?->name ?? 'Tanpa supplier'),
                    'uom' => $s->erpProduct->uom?->uom_name ?? '',
                    'available' => $available,
                ];
            })
            ->filter(fn ($s) => $s['available'] > 0)
            ->sortBy('label')->values();

        return view('erp.goods_issues.create', [
            'warehouses' => ErpWarehouse::where('is_active', true)->orderBy('name')->get(),
            'workItems' => ErpWorkItem::with('subProject')->orderBy('wid_code')->get(),
            'stocks' => $stocks,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->can('create'), 403);

        $data = $request->validate([
            'date' => 'required|date',
            'erp_warehouse_id' => 'required|exists:tenant.erp_warehouses,id',
            'work_item_id' => 'required|exists:tenant.erp_work_items,id',
            'location' => 'required|string|max:200',
            'location_note' => 'nullable|string|max:2000',
            'receiver_name' => 'required|string|max:150',
            'remarks' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.stock_key' => ['required', 'regex:/^\d+:\d*$/'],
            'items.*.qty' => 'required|numeric|gt:0',
            'items.*.remark' => 'nullable|string|max:255',
        ], [
            'work_item_id.required' => 'Pilih WID tujuan barang.',
            'location.required' => 'Isi lokasi pemakaian barang.',
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.stock_key.required' => 'Pilih barang di setiap baris.',
            'items.*.qty.gt' => 'Qty harus lebih dari 0.',
        ]);

        $warehouseId = (int) $data['erp_warehouse_id'];
        $lines = collect($data['items'])->map(function ($line) {
            [$product, $supplier] = explode(':', $line['stock_key']);

            return ['product' => (int) $product, 'supplier' => $supplier === '' ? null : (int) $supplier, 'qty' => (float) $line['qty'], 'remark' => $line['remark'] ?? null];
        });

        $error = $this->shortage($lines, $warehouseId);
        if ($error) {
            return back()->withInput()->with('error', $error);
        }

        $issue = DB::connection('tenant')->transaction(function () use ($data, $lines, $warehouseId) {
            $issue = ErpGoodsIssue::create([
                'issue_no' => $this->nextNo(ErpGoodsIssue::class, 'issue_no', 'BK'),
                'date' => $data['date'],
                'erp_warehouse_id' => $warehouseId,
                'work_item_id' => $data['work_item_id'],
                'location' => $data['location'],
                'location_note' => $data['location_note'] ?? null,
                'receiver_name' => $data['receiver_name'],
                'remarks' => $data['remarks'] ?? null,
                'status' => 'Recorded',
                'created_by' => auth()->id(),
            ]);
            foreach ($lines as $line) {
                $issue->items()->create([
                    'erp_product_id' => $line['product'],
                    'erp_supplier_id' => $line['supplier'],
                    'qty' => $line['qty'],
                    'remark' => $line['remark'],
                ]);
            }

            return $issue;
        });

        return redirect()->route('erp.goods-issues.show', $issue)->with('success', "Barang Keluar {$issue->issue_no} tercatat (Recorded). Stok berkurang setelah diverifikasi.");
    }

    public function show(ErpGoodsIssue $goodsIssue)
    {
        abort_unless($this->can('view'), 403);

        $goodsIssue->load(['warehouse', 'workItem.subProject', 'creator', 'verifier', 'items.product.uom', 'items.supplier', 'returns.items', 'returns.creator', 'returns.verifier']);
        foreach ($goodsIssue->items as $item) {
            $item->returned_all = $item->returnedQty();
            $item->returned_received = $item->returnedQty(true);
        }

        return view('erp.goods_issues.show', [
            'issue' => $goodsIssue,
            'canCreate' => $this->can('create'),
            'canVerify' => $this->can('verify'),
            'canDelete' => $this->can('delete'),
        ]);
    }

    /** Verify: the goods really left the warehouse, stock goes down. */
    public function verify(ErpGoodsIssue $goodsIssue)
    {
        abort_unless($this->can('verify'), 403);
        if ($goodsIssue->status !== 'Recorded') {
            return back()->with('error', 'Barang Keluar ini sudah diverifikasi.');
        }

        $lines = $goodsIssue->items->map(fn ($i) => ['product' => $i->erp_product_id, 'supplier' => $i->erp_supplier_id, 'qty' => $i->qty]);

        try {
            DB::connection('tenant')->transaction(function () use ($goodsIssue, $lines) {
                foreach ($lines->groupBy(fn ($l) => $l['product'].':'.$l['supplier']) as $group) {
                    $first = $group->first();
                    $qty = $group->sum('qty');
                    $stock = GoodsIssueStock::row($first['product'], $goodsIssue->erp_warehouse_id, $first['supplier'])->lockForUpdate()->first();
                    if (!$stock || $stock->qty_on_hand < $qty) {
                        $name = \App\Models\Erp\ErpProduct::find($first['product'])?->name ?? 'Barang';
                        throw new \RuntimeException("Stok {$name} di gudang ini tinggal ".$this->qty($stock?->qty_on_hand ?? 0).", tidak cukup untuk ".$this->qty($qty).'.');
                    }
                    $stock->decrement('qty_on_hand', $qty);
                }
                $goodsIssue->update(['status' => 'Issued', 'verified_by' => auth()->id(), 'verified_at' => now()]);
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Barang Keluar {$goodsIssue->issue_no} diverifikasi. Stok gudang sudah dikurangi.");
    }

    public function destroy(ErpGoodsIssue $goodsIssue)
    {
        abort_unless($this->can('delete'), 403);
        if ($goodsIssue->status !== 'Recorded') {
            return back()->with('error', 'Barang Keluar yang sudah diverifikasi tidak bisa dihapus. Catat Pengembalian bila barangnya kembali.');
        }
        $no = $goodsIssue->issue_no;
        $goodsIssue->delete();

        return redirect()->route('erp.goods-issues.index')->with('success', "Barang Keluar {$no} dihapus.");
    }

    public function storeReturn(Request $request, ErpGoodsIssue $goodsIssue)
    {
        abort_unless($this->can('create'), 403);
        if (!$goodsIssue->isIssued()) {
            return back()->with('error', 'Pengembalian hanya bisa dari Barang Keluar yang sudah diverifikasi.');
        }

        $data = $request->validate([
            'date' => 'required|date',
            'returned_by' => 'required|string|max:150',
            'remarks' => 'nullable|string|max:2000',
            'items' => 'required|array',
            'items.*.issue_item_id' => 'required|integer',
            'items.*.qty' => 'nullable|numeric|min:0',
        ], ['returned_by.required' => 'Isi nama yang mengembalikan barang.']);

        $items = $goodsIssue->items()->with('product')->get()->keyBy('id');
        $lines = [];
        foreach ($data['items'] as $line) {
            $qty = (float) ($line['qty'] ?? 0);
            $item = $items->get((int) $line['issue_item_id']);
            if ($qty <= 0 || !$item) {
                continue;
            }
            $left = $item->qty - $item->returnedQty();
            if ($qty > $left + 1e-9) {
                return back()->withInput()->with('error', "Pengembalian {$item->product?->name} (".$this->qty($qty).') melebihi sisa yang bisa dikembalikan ('.$this->qty($left).').');
            }
            $lines[] = ['erp_goods_issue_item_id' => $item->id, 'qty' => $qty];
        }
        if (!$lines) {
            return back()->withInput()->with('error', 'Isi qty yang dikembalikan minimal di satu baris.');
        }

        $return = DB::connection('tenant')->transaction(function () use ($goodsIssue, $data, $lines) {
            $return = $goodsIssue->returns()->create([
                'return_no' => $this->nextNo(ErpGoodsReturn::class, 'return_no', 'PB'),
                'date' => $data['date'],
                'returned_by' => $data['returned_by'],
                'remarks' => $data['remarks'] ?? null,
                'status' => 'Recorded',
                'created_by' => auth()->id(),
            ]);
            $return->items()->createMany($lines);

            return $return;
        });

        return back()->with('success', "Pengembalian {$return->return_no} tercatat. Stok bertambah setelah diverifikasi.");
    }

    public function verifyReturn(ErpGoodsReturn $goodsReturn)
    {
        abort_unless($this->can('verify'), 403);
        if ($goodsReturn->status !== 'Recorded') {
            return back()->with('error', 'Pengembalian ini sudah diverifikasi.');
        }

        DB::connection('tenant')->transaction(function () use ($goodsReturn) {
            $warehouseId = $goodsReturn->goodsIssue->erp_warehouse_id;
            foreach ($goodsReturn->items()->with('issueItem')->get() as $line) {
                GoodsIssueStock::add($line->issueItem->erp_product_id, $warehouseId, $line->issueItem->erp_supplier_id, $line->qty);
            }
            $goodsReturn->update(['status' => 'Received', 'verified_by' => auth()->id(), 'verified_at' => now()]);
        });

        return back()->with('success', "Pengembalian {$goodsReturn->return_no} diverifikasi. Stok gudang sudah ditambah.");
    }

    public function destroyReturn(ErpGoodsReturn $goodsReturn)
    {
        abort_unless($this->can('delete'), 403);
        if ($goodsReturn->status !== 'Recorded') {
            return back()->with('error', 'Pengembalian yang sudah diverifikasi tidak bisa dihapus.');
        }
        $no = $goodsReturn->return_no;
        $goodsReturn->delete();

        return back()->with('success', "Pengembalian {$no} dihapus.");
    }

    /** First line that asks for more than the warehouse has left (minus other recorded issues). */
    private function shortage($lines, int $warehouseId): ?string
    {
        foreach ($lines->groupBy(fn ($l) => $l['product'].':'.$l['supplier']) as $group) {
            $first = $group->first();
            $qty = $group->sum('qty');
            $available = GoodsIssueStock::available($first['product'], $warehouseId, $first['supplier']);
            if ($qty > $available + 1e-9) {
                $name = \App\Models\Erp\ErpProduct::find($first['product'])?->name ?? 'Barang';

                return "Stok {$name} yang bisa dikeluarkan dari gudang ini tinggal ".$this->qty(max(0, $available)).', permintaan '.$this->qty($qty).'.';
            }
        }

        return null;
    }

    private function qty(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }

    private function nextNo(string $model, string $column, string $code): string
    {
        $prefix = $code.'-'.now()->format('Y-m').'-';
        $last = $model::where($column, 'like', $prefix.'%')->orderByDesc($column)->value($column);

        return $prefix.str_pad($last ? ((int) substr($last, -5)) + 1 : 1, 5, '0', STR_PAD_LEFT);
    }
}
