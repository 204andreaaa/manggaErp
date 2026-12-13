<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One reopening of an RF (unlock) after it went to approval: Rev 1, Rev 2, ...
 * `before` is the RF as it was when unlocked, `after` what was submitted again;
 * `changes` the difference (lines added / removed / changed, total).
 */
class RequestFormRevision extends Model
{
    protected $connection = 'tenant';
    protected $table = 'request_form_revisions';

    protected $fillable = [
        'request_form_id', 'revision_no', 'status', 'reason', 'opened_by_id', 'status_before',
        'before', 'after', 'changes', 'approved_at',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'changes' => 'array',
        'approved_at' => 'datetime',
    ];

    public function requestForm()
    {
        return $this->belongsTo(RequestForm::class);
    }

    public function openedBy()
    {
        return $this->belongsTo(User::class, 'opened_by_id');
    }

    /** The RF lines and total as they are now (what a revision compares). */
    public static function snapshot(RequestForm $rf): array
    {
        return [
            'total' => (float) $rf->items()->sum('original_total_cost'),
            'items' => $rf->items()->orderBy('id')->get()->map(fn (RequestFormItem $i) => [
                'id' => $i->id,
                'name' => $i->product_name,
                'qty' => (float) $i->qty,
                'unit_cost' => (float) $i->unit_cost,
                'total' => (float) $i->original_total_cost,
                'status' => $i->status,
            ])->all(),
        ];
    }

    /** Lines added / removed / changed (qty, price, status) between two snapshots. */
    public static function diff(array $before, array $after): array
    {
        $old = collect($before['items'] ?? [])->keyBy('id');
        $new = collect($after['items'] ?? [])->keyBy('id');
        $changes = ['added' => [], 'removed' => [], 'changed' => [],
            'total_before' => (float) ($before['total'] ?? 0), 'total_after' => (float) ($after['total'] ?? 0)];

        foreach ($new as $id => $line) {
            if (! $old->has($id)) {
                $changes['added'][] = ['name' => $line['name'], 'qty' => $line['qty'], 'unit_cost' => $line['unit_cost']];
                continue;
            }
            $was = $old[$id];
            $diff = [];
            foreach (['qty', 'unit_cost', 'status', 'name'] as $field) {
                if (($was[$field] ?? null) != ($line[$field] ?? null)) {
                    $diff[$field] = ['before' => $was[$field] ?? null, 'after' => $line[$field] ?? null];
                }
            }
            if ($diff) {
                $changes['changed'][] = ['name' => $line['name'], 'fields' => $diff];
            }
        }
        foreach ($old as $id => $line) {
            if (! $new->has($id)) {
                $changes['removed'][] = ['name' => $line['name'], 'qty' => $line['qty']];
            }
        }

        return $changes;
    }
}
