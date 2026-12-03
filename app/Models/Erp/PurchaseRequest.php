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
    ];

    protected $casts = [
        'pr_date' => 'date',
    ];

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
