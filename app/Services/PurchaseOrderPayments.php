<?php

namespace App\Services;

use App\Models\Erp\ErpPaymentAdvice;
use App\Models\Erp\ErpPaymentAdviceDetail;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpSupplierCredit;
use Illuminate\Validation\ValidationException;

/**
 * Payment Advice termins of a PO and how they follow a PO revision.
 *
 * Termins that are paid (date_paid) or in approval (Submitted / Approved, unpaid) keep
 * their amount. The rest of the new PO total is spread over the termins nobody has
 * touched yet (Draft / Rejected), in proportion to their current amounts. With no such
 * termin left, a "Penyesuaian" termin is added for the difference.
 */
class PurchaseOrderPayments
{
    /** The PO has goods receipts or termins that are past Draft (in approval, approved, paid). */
    public static function hasActivity(ErpPurchaseOrder $po): bool
    {
        if ($po->goodsReceipts()->exists()) {
            return true;
        }

        return ErpPaymentAdviceDetail::whereIn('erp_payment_advice_id', $po->paymentAdvices()->select('id'))
            ->where(fn ($q) => $q->whereNotNull('date_paid')->orWhereIn('approval_status', ['Submitted', 'Approved']))
            ->exists();
    }

    /** What was actually paid out on the PO (paid termins of all its payment advices). */
    public static function paid(ErpPurchaseOrder $po): float
    {
        return (float) ErpPaymentAdviceDetail::whereIn('erp_payment_advice_id', $po->paymentAdvices()->select('id'))
            ->whereNotNull('date_paid')
            ->where('approval_status', '!=', 'Cancelled')
            ->sum('payment_amount_with_tax');
    }

    /**
     * Re-spread the PO total over its termins after an edit. Throws when the new total is
     * below what is already paid or in approval.
     */
    public static function sync(ErpPurchaseOrder $po, string $label): void
    {
        $pa = $po->paymentAdvices()->where('status', '!=', 'Cancelled')->orderBy('id')->first();
        if (!$pa) {
            return;
        }
        $total = (float) $po->total_po_amount_with_tax;
        $termins = $pa->details()->where('approval_status', '!=', 'Cancelled')->orderBy('id')->get();

        // Termins of other payment advices of this PO (made by hand) also count as fixed.
        $otherFixed = (float) ErpPaymentAdviceDetail::whereIn('erp_payment_advice_id', $po->paymentAdvices()->where('id', '!=', $pa->id)->where('status', '!=', 'Cancelled')->select('id'))
            ->where('approval_status', '!=', 'Cancelled')
            ->where(fn ($q) => $q->whereNotNull('date_paid')->orWhereIn('approval_status', ['Submitted', 'Approved']))
            ->sum('payment_amount_with_tax');

        $isFixed = fn ($t) => $t->date_paid !== null || in_array($t->approval_status, ['Submitted', 'Approved'], true);
        $fixed = $termins->filter($isFixed);
        $flexible = $termins->reject($isFixed);
        $paid = self::paid($po);
        $fixedSum = (float) $fixed->sum('payment_amount_with_tax') + $otherFixed;
        $money = fn (float $v) => 'Rp '.number_format($v, 0, ',', '.');

        if ($total + 0.5 < $fixedSum && $fixedSum - $paid > 0.5) {
            // a termin in approval cannot be shrunk: finish or reject it first
            throw ValidationException::withMessages(['items' => 'Total PO baru ('.$money($total).') lebih kecil dari termin yang sudah dibayar / sedang diproses ('.$money($fixedSum).'). Selesaikan atau tolak dulu termin yang sedang diproses.']);
        }

        // Paid more than the PO now costs: the rest becomes Saldo Supplier, open termins drop to nothing.
        self::reconcileCredit($po, max(0, round($paid - $total, 2)), $label);

        $rest = max(0, round($total - $fixedSum, 2));
        if ($total + 0.5 < $fixedSum) {
            foreach ($flexible as $termin) {
                $termin->update(['payment_amount' => 0, 'payment_amount_with_tax' => 0, 'approval_status' => 'Cancelled', 'remark' => trim(($termin->remark ?? '')." | Dibatalkan: PO {$label} sudah lebih bayar")]);
            }
        } elseif ($flexible->isEmpty()) {
            if ($rest > 0.5) {
                $pa->details()->create([
                    'supplier_detail_no' => 'SID-'.date('Y-m-d').'-'.mt_rand(10000, 99999),
                    'erp_purchase_order_id' => $po->id,
                    'created_date_sid' => now(),
                    'payment_amount' => $rest,
                    'payment_amount_with_tax' => $rest,
                    'payment_method' => 'Bank Transfer',
                    'payment_type' => "Penyesuaian {$label}",
                    'remark' => "Selisih revisi PO {$label}",
                    'days_invoice_overdue' => '< 30',
                    'days_overdue' => 1,
                    'approval_status' => 'Draft',
                ]);
            }
        } else {
            $weights = $flexible->map(fn ($t) => max(0, (float) $t->payment_amount_with_tax));
            $weightSum = (float) $weights->sum();
            $left = $rest;
            $last = $flexible->keys()->last();
            foreach ($flexible as $key => $termin) {
                $share = $key === $last
                    ? $left
                    : round($weightSum > 0 ? $rest * $weights[$key] / $weightSum : $rest / $flexible->count(), 2);
                $left = round($left - $share, 2);
                $termin->update(['payment_amount' => $share, 'payment_amount_with_tax' => $share]);
            }
        }

        $pa->update(['total_invoice_amount' => $total, 'total_invoice_amount_with_tax' => $total]);
        self::recalculate($pa->fresh(), true);
    }

    /**
     * Keep the Saldo Supplier of this PO equal to what was paid above the PO total.
     * More over-payment adds a credit; less (the PO went up again) takes it back from
     * credit that is still open. Credit already refunded / offset cannot be taken back.
     */
    public static function reconcileCredit(ErpPurchaseOrder $po, float $needed, string $label): void
    {
        $credits = ErpSupplierCredit::where('erp_purchase_order_id', $po->id)->orderByDesc('id')->get();
        $diff = round($needed - (float) $credits->sum('amount'), 2);
        $money = fn (float $v) => 'Rp '.number_format($v, 0, ',', '.');

        if ($diff > 0.5) {
            ErpSupplierCredit::create([
                'supplier_id' => $po->supplier_id,
                'erp_purchase_order_id' => $po->id,
                'source' => "Lebih bayar PO {$po->po_no} ({$label})",
                'amount' => $diff,
                'remaining' => $diff,
                'status' => 'Open',
                'created_by_id' => auth()->id(),
            ]);

            return;
        }
        if ($diff >= -0.5) {
            return;
        }

        $takeBack = -$diff;
        if ($takeBack > (float) $credits->sum('remaining') + 0.5) {
            throw ValidationException::withMessages(['items' => 'Saldo Supplier dari PO ini sudah di-refund / dipakai '.$money((float) $credits->sum('amount') - (float) $credits->sum('remaining')).', jadi total PO tidak bisa dinaikkan sebesar itu.']);
        }
        foreach ($credits as $credit) {
            if ($takeBack <= 0.005) {
                break;
            }
            $take = min($takeBack, (float) $credit->remaining);
            if ($take <= 0) {
                continue;
            }
            $amount = round((float) $credit->amount - $take, 2);
            $remaining = round((float) $credit->remaining - $take, 2);
            $credit->update(['amount' => $amount, 'remaining' => $remaining, 'status' => $remaining <= 0.005 ? 'Closed' : 'Open']);
            $takeBack = round($takeBack - $take, 2);
        }
    }

    /**
     * PA header totals from its termins, and the PO's paid / balance figures.
     * With $reopen the PO's payment_closed also goes back to false when the PA is no longer settled.
     */
    public static function recalculate(ErpPaymentAdvice $paymentAdvice, bool $reopen = false): void
    {
        $activeTermins = $paymentAdvice->details()
            ->whereNotIn('approval_status', ['Draft', 'Rejected', 'Cancelled']);
        $sum = (clone $activeTermins)->sum('payment_amount_with_tax');
        $total = $paymentAdvice->total_invoice_amount_with_tax;
        $outstanding = max(0, $total - $sum);
        // Lunas = termin menutup seluruh invoice DAN semuanya sudah dibayar (bukan sekadar Approved)
        $hasUnpaid = (clone $activeTermins)->whereNull('date_paid')->exists();
        $isClosed = ($total > 0 && $outstanding <= 0 && !$hasUnpaid);

        $paymentAdvice->update([
            'sum_payment_amount' => $sum,
            'sum_payment_amount_with_tax' => $sum,
            'outstanding' => $outstanding,
            'payment_closed' => $isClosed,
            'status' => $isClosed ? 'Completed' : ($paymentAdvice->approval_status === 'Approved' ? 'Approved' : ($reopen && $paymentAdvice->status === 'Completed' ? 'Approved' : $paymentAdvice->status)),
        ]);

        // The PO shows what was actually paid out on it (paid termins of all its payment
        // advices) and what is still to pay.
        if ($po = $paymentAdvice->purchaseOrder) {
            $paid = self::paid($po);
            $po->update([
                'amount_paid' => $paid,
                'balance_amount' => max(0, (float) $po->total_po_amount_with_tax - $paid),
            ]);
            if ($reopen && !$isClosed && $po->payment_closed) {
                $po->update(['payment_closed' => false]);
                if ($po->status === 'Completed') {
                    $po->update(['status' => 'Approved']);
                }
            }
        }

        if ($isClosed && $paymentAdvice->purchaseOrder) {
            $paymentAdvice->purchaseOrder->update(['payment_closed' => true]);
            // Completed bila barang juga sudah diterima semua (urutan bebas)
            $paymentAdvice->purchaseOrder->markCompletedIfDone();
        }
    }
}
