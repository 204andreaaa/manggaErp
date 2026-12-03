<?php

namespace App\Services;

use App\Models\Erp\AnnualBudgetPlan;
use App\Models\Erp\BudgetPlanDetail;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpPurchaseOrderItem;
use App\Models\Erp\ErpWorkItem;
use App\Models\ExpenseType;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Budget of a PO made from a Project RF. Each PO line draws from one Budget Plan
 * Detail: the WID + area / work type / subtype of its RF line find the Annual Plan,
 * the PO date picks the month, and the RF's expense type picks the detail.
 *
 * A PO books its details from the moment it is Submitted, Approved turns the booking
 * into actual spend, and Draft / Rejected / Cancelled hold nothing, so rejecting,
 * cancelling or unlocking a PO gives the budget back by itself. Non Project RFs do
 * not touch the project budget (department budget comes later).
 */
class PurchaseOrderBudget
{
    /** PO statuses that hold no budget. */
    public const FREE = ['Draft', 'Rejected', 'Cancelled'];

    /** PO status that books budget while waiting for approval. */
    public const BOOKED = 'Submitted';

    public static function applies(ErpPurchaseOrder $po): bool
    {
        return $po->requestForm?->record_type === 'project';
    }

    public static function lineAmount(ErpPurchaseOrderItem $item): float
    {
        return (float) ($item->total_cost ?: ((float) $item->qty * (float) $item->unit_cost + (float) $item->tax));
    }

    /**
     * Resolve every line now (what submitting would book).
     *
     * @return array{applies: bool, errors: string[], details: array<int, int>, groups: array<int, array{detail: BudgetPlanDetail, amount: float, remaining: float, after: float}>}
     */
    public static function plan(ErpPurchaseOrder $po, bool $lock = false): array
    {
        $po->loadMissing(['requestForm', 'items.requestFormItem']);
        $result = ['applies' => self::applies($po), 'errors' => [], 'details' => [], 'groups' => []];
        if (!$result['applies']) {
            return $result;
        }

        $typeId = $po->requestForm->expense_type_id;
        if (!$typeId) {
            $result['errors'][] = "RF {$po->requestForm->rf_no} belum punya Jenis Biaya. Edit RF-nya dan pilih satu Jenis Biaya.";

            return $result;
        }
        if (!$po->date) {
            $result['errors'][] = 'Tanggal PO belum diisi.';

            return $result;
        }

        $amounts = [];
        foreach ($po->items as $item) {
            try {
                $detail = self::resolveLine($item, $typeId, $po->date->toDateString());
            } catch (ValidationException $e) {
                $result['errors'][] = self::lineLabel($item).': '.collect($e->errors())->flatten()->first();
                continue;
            }
            $result['details'][$item->id] = $detail->id;
            $amounts[$detail->id] = ($amounts[$detail->id] ?? 0) + self::lineAmount($item);
        }

        $result['groups'] = self::groups($amounts, $po->id, $lock);

        return $result;
    }

    /**
     * For the PO page: a PO that holds no budget shows what submitting would book,
     * a submitted / approved one shows the details it booked.
     */
    public static function summary(ErpPurchaseOrder $po): array
    {
        if (in_array($po->status, self::FREE, true) || !self::applies($po)) {
            return self::plan($po);
        }

        $po->loadMissing('items');
        $amounts = [];
        foreach ($po->items as $item) {
            if ($item->budget_plan_detail_id) {
                $amounts[$item->budget_plan_detail_id] = ($amounts[$item->budget_plan_detail_id] ?? 0) + self::lineAmount($item);
            }
        }

        return ['applies' => true, 'errors' => [], 'details' => [], 'groups' => self::groups($amounts, $po->id, false)];
    }

    /** Why the PO cannot be submitted (null = it fits). */
    public static function submitError(array $plan): ?string
    {
        if ($plan['errors']) {
            return 'Budget PO belum bisa dicek. '.implode(' ', $plan['errors']);
        }
        $short = collect($plan['groups'])->filter(fn ($g) => $g['after'] < -0.005);

        return $short->isEmpty() ? null : $short->map(fn ($g) => self::shortMessage($g))->implode(' ');
    }

    /** Store the detail of each line and refresh the details' numbers. */
    public static function book(ErpPurchaseOrder $po, array $plan): void
    {
        foreach ($po->items as $item) {
            $item->forceFill(['budget_plan_detail_id' => $plan['details'][$item->id] ?? null])->save();
        }
        self::recalculate($po);
    }

    /**
     * Last approval: the PO already holds its booking, check the details it booked
     * still have room for it (a plan can be lowered while the PO waits).
     */
    public static function approveError(ErpPurchaseOrder $po): ?string
    {
        if (!self::applies($po)) {
            return null;
        }
        $amounts = [];
        foreach ($po->items()->get() as $item) {
            if ($item->budget_plan_detail_id) {
                $amounts[$item->budget_plan_detail_id] = ($amounts[$item->budget_plan_detail_id] ?? 0) + self::lineAmount($item);
            }
        }
        $short = collect(self::groups($amounts, $po->id, true))->filter(fn ($g) => $g['after'] < -0.005);

        return $short->isEmpty() ? null : $short->map(fn ($g) => self::shortMessage($g))->implode(' ');
    }

    /** Refresh every detail the PO's lines point to (after any status change). */
    public static function recalculate(ErpPurchaseOrder $po): void
    {
        $ids = ErpPurchaseOrderItem::where('purchase_order_id', $po->id)
            ->whereNotNull('budget_plan_detail_id')->distinct()->pluck('budget_plan_detail_id');
        foreach ($ids as $id) {
            if (BudgetPlanDetail::withTrashed()->whereKey($id)->exists()) {
                BudgetRollupService::recalculateDetail((int) $id);
            }
        }
    }

    /** Booked (Submitted) + approved PO lines on a detail. */
    public static function heldOn(int $detailId, ?int $exceptPurchaseOrderId = null): float
    {
        return (float) ErpPurchaseOrderItem::where('budget_plan_detail_id', $detailId)
            ->when($exceptPurchaseOrderId, fn ($q) => $q->where('purchase_order_id', '!=', $exceptPurchaseOrderId))
            ->whereHas('purchaseOrder', fn ($q) => $q->whereNotIn('status', self::FREE))
            ->sum('total_cost');
    }

    /** Approved (and later) PO lines on a detail: the actual spend. */
    public static function actualOn(int $detailId): float
    {
        return (float) ErpPurchaseOrderItem::where('budget_plan_detail_id', $detailId)
            ->whereHas('purchaseOrder', fn ($q) => $q->whereNotIn('status', [...self::FREE, self::BOOKED]))
            ->sum('total_cost');
    }

    /**
     * The Annual Plan of an RF line: its area / work type / subtype when filled in, or
     * else the WID's only Annual Plan that year (older RF lines have no area).
     */
    private static function resolveLine(ErpPurchaseOrderItem $item, int $typeId, string $date): BudgetPlanDetail
    {
        $rfItem = $item->requestFormItem;
        $work = $rfItem?->wid ? ErpWorkItem::where('wid_code', $rfItem->wid)->first() : null;
        if (!$work) {
            throw ValidationException::withMessages(['wid' => 'WID "'.($rfItem?->wid ?: '-').'" tidak ditemukan.']);
        }

        $area = $rfItem->area;
        $workType = $rfItem->work_type;
        $subtype = $rfItem->work_subtype;
        if (!$area || !$workType) {
            $year = Carbon::parse($date)->year;
            $plans = AnnualBudgetPlan::where('work_item_id', $work->id)->where('year', $year)->get();
            if ($plans->count() !== 1) {
                throw ValidationException::withMessages(['area' => $plans->isEmpty()
                    ? "WID {$work->wid_code} belum punya Annual Budget Plan tahun {$year}."
                    : "Area / Jenis Pekerjaan belum diisi di line RF, padahal WID {$work->wid_code} punya {$plans->count()} Annual Budget Plan tahun {$year}."]);
            }
            [$area, $workType, $subtype] = [$plans[0]->area, $plans[0]->work_type, $plans[0]->work_subtype];
        }

        $monthly = BudgetDetailResolver::monthlyFor($work->id, $area, $workType, $subtype, $date);

        return BudgetDetailResolver::detailFor($monthly, $typeId);
    }

    private static function groups(array $amounts, int $poId, bool $lock): array
    {
        $groups = [];
        foreach ($amounts as $detailId => $amount) {
            $query = BudgetPlanDetail::whereKey($detailId);
            $detail = $lock ? $query->lockForUpdate()->first() : $query->first();
            if (!$detail) {
                continue;
            }
            $remaining = BudgetRollupService::detailRemaining($detail, null, null, $poId);
            $groups[$detailId] = [
                'detail' => $detail,
                'amount' => (float) $amount,
                'remaining' => $remaining,
                'after' => $remaining - (float) $amount,
            ];
        }

        return $groups;
    }

    private static function shortMessage(array $g): string
    {
        return "Budget {$g['detail']->expense_type} ({$g['detail']->code}) tidak cukup: sisa Rp ".BudgetGuard::money($g['remaining'])
            .', PO ini Rp '.BudgetGuard::money($g['amount']).'.';
    }

    private static function lineLabel(ErpPurchaseOrderItem $item): string
    {
        $rfItem = $item->requestFormItem;

        return 'Line '.($rfItem?->rf_detail_no ?: $rfItem?->product_name ?: '#'.$item->id);
    }

    /** Expense type name for messages. */
    public static function typeName(ErpPurchaseOrder $po): ?string
    {
        return ExpenseType::nameOf($po->requestForm?->expense_type_id);
    }
}
