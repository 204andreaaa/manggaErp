<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseRequest extends Model
{
    protected $connection = 'tenant';
    use SoftDeletes;

    protected $table = 'erp_purchase_requests';

    protected $fillable = [
        'expense_type_id',
        'pr_no',
        'request_form_id',
        'requestor',
        'pr_date',
        'status',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'pr_date' => 'date',
        'cancelled_at' => 'datetime',
    ];

    /** PRs still in force: a PR cancelled when its RF was revised stays as history only. */
    public function scopeActive($query)
    {
        return $query->where('status', '!=', 'Cancelled');
    }

    /** Name of the master expense type (jenis biaya). */
    public function getExpenseTypeNameAttribute(): ?string
    {
        return \App\Models\ExpenseType::nameOf($this->expense_type_id);
    }

    public function requestForm()
    {
        return $this->belongsTo(RequestForm::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }
}
