<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestForm extends Model
{
    use \App\Models\Erp\Concerns\HasApprovalRounds;

    protected $connection = 'tenant';
    use SoftDeletes;

    protected $fillable = [
        'expense_type_id',
        'created_by_id',
        'rf_no',
        'record_type',
        'project_code',
        'department_id',
        'department_name',
        'requestor',
        'owner',
        'priority',
        'rf_type',
        'rf_internal_do',
        'remark',
        'long_remark',
        'recommend_supplier',
        'rf_date',
        'status',
        'total_amount',
        'template_name',
        'rf_for',
        'is_project',
        'work_item_id',
    ];

    protected $casts = [
        'rf_internal_do' => 'boolean',
        'rf_date' => 'date',
        'total_amount' => 'integer',
        'is_project' => 'boolean',
    ];

    /** Name of the master expense type (jenis biaya). */
    public function getExpenseTypeNameAttribute(): ?string
    {
        return \App\Models\ExpenseType::nameOf($this->expense_type_id);
    }

    public function workItem()
    {
        return $this->belongsTo(ErpWorkItem::class, 'work_item_id');
    }

    /** Non-project RFs only; departments live in the master database. */
    public function department()
    {
        return $this->belongsTo(\App\Models\Department::class, 'department_id');
    }

    public function items()
    {
        return $this->hasMany(RequestFormItem::class);
    }

    public function purchaseRequests()
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    /** PRs still in force (a PR cancelled by an RF revision is history only). */
    public function activePurchaseRequests()
    {
        return $this->purchaseRequests()->active();
    }

    public function revisions()
    {
        return $this->hasMany(RequestFormRevision::class)->orderBy('revision_no');
    }

    /** The revision opened by the last unlock, until the RF is approved again. */
    public function openRevision(): ?RequestFormRevision
    {
        return $this->hasMany(RequestFormRevision::class)->where('status', 'Open')->latest('id')->first();
    }

    /**
     * One RF has one PR. A second PR is only made for what a revision added after that PR:
     * the RF was approved again after the last PR in force and some qty is not on a PR yet.
     */
    public function needsPr(): bool
    {
        if ($this->status !== 'Approved') {
            return false;
        }
        $lastPr = $this->activePurchaseRequests()->latest('id')->first();
        if (! $lastPr) {
            return true;
        }
        $revisedAfter = $this->hasMany(RequestFormRevision::class)->where('status', 'Approved')
            ->where('approved_at', '>=', $lastPr->created_at)->exists();

        return $revisedAfter && $this->items()->where('status', '!=', 'Cancelled')->get()
            ->contains(fn (RequestFormItem $i) => (float) $i->qty - $i->prQty() > 0.00001);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(ErpPurchaseOrder::class, 'request_form_id');
    }

    /** Only the person who made the RF (or an admin) edits and submits it. */
    public function isManageableBy(?\App\Models\User $user): bool
    {
        return $user !== null
            && ((int) $this->created_by_id === (int) $user->id || $user->hasRole(['admin', 'superadmin']));
    }

    /**
     * Why this RF may not be deleted (null = it may). Once a PO exists the RF is part of
     * the purchase record, so every PO has to be cancelled first; cancelling is what
     * returns its booked budget and is itself refused after goods receipt or payment.
     */
    public function deleteBlockReason(): ?string
    {
        $active = $this->purchaseOrders()->where('status', '!=', 'Cancelled')->pluck('po_no');

        return $active->isEmpty() ? null
            : 'RF tidak dapat dihapus karena sudah ada PO ('.$active->join(', ').'). Cancel PO-nya terlebih dahulu.';
    }

    public function approvals()
    {
        return $this->hasMany(ErpApproval::class);
    }

    public function notesAttachments()
    {
        return $this->morphMany(ErpNoteAttachment::class, 'notable');
    }

    public function getRecordTypeLabelAttribute(): string
    {
        return $this->record_type === 'project' ? 'Project Based' : 'Non Project Based';
    }
}
