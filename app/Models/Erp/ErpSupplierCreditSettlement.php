<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One way a supplier credit was closed: a refund from the supplier, or an offset against a termin. */
class ErpSupplierCreditSettlement extends Model
{
    protected $connection = 'tenant';
    protected $table = 'erp_supplier_credit_settlements';

    protected $fillable = ['erp_supplier_credit_id', 'type', 'amount', 'date', 'erp_payment_advice_detail_id', 'reference', 'proof', 'note', 'user_id'];

    protected $casts = ['amount' => 'float', 'date' => 'date'];

    public function credit()
    {
        return $this->belongsTo(ErpSupplierCredit::class, 'erp_supplier_credit_id');
    }

    public function termin()
    {
        return $this->belongsTo(ErpPaymentAdviceDetail::class, 'erp_payment_advice_detail_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
