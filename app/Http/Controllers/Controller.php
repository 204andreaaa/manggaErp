<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * True when the logged-in user takes part in a document without holding its
     * ".view" permission: one of `$userIds` (owner, requester, ...) or the user /
     * one of their roles is assigned an approval step in `$approvals`.
     */
    protected function isInvolvedIn(array $approvals, ?int ...$userIds): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        if (in_array((int) $user->id, array_map('intval', array_filter($userIds)), true)) {
            return true;
        }
        $roleIds = $user->roles()->pluck('roles.id')->all() ?: [0];
        foreach ($approvals as $relation) {
            /** @var Relation $relation */
            if ($relation->where(fn ($q) => $q->where('assigned_to_user_id', $user->id)
                ->orWhere('actual_approver_id', $user->id)
                ->orWhereIn('assigned_to_role_id', $roleIds))->exists()) {
                return true;
            }
        }

        return false;
    }

    /** True when the logged-in user is the PO / GR verifier named in Approval Config (`po_verification` / `gr_verification`). */
    protected function isConfiguredVerifier(string $recordType): bool
    {
        $user = auth()->user();
        $config = \App\Models\Erp\ErpApprovalConfig::where('record_type', $recordType)->first();
        if (!$user || !$config) {
            return false;
        }

        return ($config->user_id && (int) $config->user_id === (int) $user->id)
            || ($config->role_id && $config->role && $user->hasRole($config->role->slug));
    }
}
