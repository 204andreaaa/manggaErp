<?php

namespace App\Services;

use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpPurchaseOrderItem;
use App\Models\Erp\RequestFormItem;
use Illuminate\Validation\ValidationException;

/**
 * The item lines of a PO as typed in the create / edit form.
 *
 * PPN is a percentage per line: tax = qty x unit cost x PPN% (rounded to the rupiah).
 * A line sent with only a nominal `tax` (older forms / API) keeps that nominal.
 * Lines are saved in place, so goods receipts and budget bookings that point to a
 * PO line keep pointing to it.
 */
class PurchaseOrderLines
{
    /**
     * Normalise the posted lines: drop qty 0 rows, compute tax and totals.
     *
     * @return array<int, array{index: int, request_form_item_id: int, qty: float, unit_cost: float, tax_percent: ?float, tax: float, total_cost: float, remarks: ?string}>
     */
    public static function normalise(array $items): array
    {
        $lines = [];
        foreach ($items as $i => $item) {
            $qty = (float) ($item['qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $cost = (float) ($item['unit_cost'] ?? 0);
            $percent = isset($item['tax_percent']) && $item['tax_percent'] !== '' ? (float) $item['tax_percent'] : null;
            $tax = $percent !== null ? round($qty * $cost * $percent / 100) : (float) ($item['tax'] ?? 0);
            $lines[] = [
                'index' => $i,
                'request_form_item_id' => (int) $item['request_form_item_id'],
                'qty' => $qty,
                'unit_cost' => $cost,
                'tax_percent' => $percent,
                'tax' => $tax,
                'total_cost' => $qty * $cost + $tax,
                'remarks' => $item['remarks'] ?? null,
            ];
        }

        return $lines;
    }

    /** Sum of the lines incl. tax. */
    public static function total(array $lines): float
    {
        return (float) array_sum(array_column($lines, 'total_cost'));
    }

    /**
     * A line already on a goods receipt cannot go under what was received, and cannot be
     * taken off the PO.
     */
    public static function checkAgainstReceipts(ErpPurchaseOrder $po, array $lines): void
    {
        $byRfItem = collect($lines)->keyBy('request_form_item_id');
        $errors = [];
        foreach ($po->items()->with('requestFormItem')->get() as $poItem) {
            $received = $poItem->net_received_qty;
            if ($received <= 0) {
                continue;
            }
            $name = $poItem->requestFormItem?->product_name ?? 'Barang';
            $line = $byRfItem->get((int) $poItem->request_form_item_id);
            if (!$line) {
                $errors['items'] = "{$name} sudah diterima (GR) ".self::qty($received).', jadi tidak bisa dihapus dari PO.';
                continue;
            }
            if ($line['qty'] + 0.00001 < $received) {
                $errors["items.{$line['index']}.qty"] = "Qty {$name} tidak boleh kurang dari yang sudah diterima (".self::qty($received).'). Kalau barangnya dikembalikan ke supplier, buat Retur dulu.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Write the lines to the PO: existing lines (same RF line) are updated, new ones
     * created, missing ones deleted. Returns what changed, for the revision log.
     *
     * @return array{added: array, removed: array, changed: array}
     */
    public static function save(ErpPurchaseOrder $po, array $lines): array
    {
        $existing = $po->items()->with('requestFormItem')->get()->keyBy(fn ($i) => (int) $i->request_form_item_id);
        $names = RequestFormItem::whereIn('id', array_column($lines, 'request_form_item_id'))->pluck('product_name', 'id');
        $diff = ['added' => [], 'removed' => [], 'changed' => []];
        $fields = ['qty', 'unit_cost', 'tax_percent', 'tax', 'remarks'];

        foreach ($lines as $line) {
            $values = collect($line)->only(['qty', 'unit_cost', 'tax_percent', 'tax', 'total_cost', 'remarks'])->all();
            $poItem = $existing->pull($line['request_form_item_id']);
            $name = $names[$line['request_form_item_id']] ?? ('#'.$line['request_form_item_id']);
            if (!$poItem) {
                $po->items()->create($values + ['request_form_item_id' => $line['request_form_item_id']]);
                $diff['added'][] = ['name' => $name, 'qty' => $line['qty'], 'unit_cost' => $line['unit_cost'], 'tax' => $line['tax']];
                continue;
            }
            $before = [];
            $after = [];
            foreach ($fields as $field) {
                $old = $poItem->{$field};
                $new = $line[$field];
                $same = is_numeric($old) || is_numeric($new) ? abs((float) $old - (float) $new) < 0.00001 && ($old === null) === ($new === null) : (string) $old === (string) $new;
                if (!$same) {
                    $before[$field] = $old === null ? null : (is_numeric($old) ? (float) $old : $old);
                    $after[$field] = $new;
                }
            }
            if ($after) {
                $poItem->update($values);
                $diff['changed'][] = ['name' => $name, 'before' => $before, 'after' => $after];
            }
        }

        foreach ($existing as $poItem) {
            $diff['removed'][] = ['name' => $poItem->requestFormItem?->product_name ?? '#'.$poItem->id, 'qty' => (float) $poItem->qty];
            $poItem->delete();
        }

        $subtotal = array_sum(array_map(fn ($l) => $l['qty'] * $l['unit_cost'], $lines));
        $tax = array_sum(array_column($lines, 'tax'));
        $po->update([
            'total_po_amount' => $subtotal,
            'tax' => $tax,
            'total_po_amount_with_tax' => $subtotal + $tax,
        ]);

        return $diff;
    }

    private static function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }
}
