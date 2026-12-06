<?php

namespace App\Services;

use App\Models\Erp\AdvanceRequest;
use App\Models\Erp\ErpApprovalConfig;
use App\Models\Erp\ErpCustomer;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpSubProject;
use App\Models\Erp\ErpWorkItem;
use App\Models\Erp\ExpenseDeclaration;
use App\Models\Erp\RequestForm;
use App\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who each approval step of a document goes to. A normal step goes to its
 * configured user (or old role). A "KAM Customer" step goes to the KAM of the
 * document's customer (code project -> customer), to the admin role when that
 * customer has no KAM, and is left out for documents without a project
 * (non project RF / PO).
 */
class ApprovalAssignee
{
    /**
     * The configured steps with their approver filled in for this document: a KAM
     * step gets the customer's KAM (or the admin role), and is dropped for a
     * document without a project. The configs themselves are not changed.
     */
    public static function apply(Collection $configs, Model $document): Collection
    {
        return $configs->map(function (ErpApprovalConfig $config) use ($document) {
            if (!$config->use_customer_kam) {
                return $config;
            }
            if (!self::isProject($document)) {
                return null;
            }
            $kam = self::customerOf($document)?->kam_user_id;
            $step = clone $config;
            $step->user_id = $kam ?: null;
            $step->role_id = $kam ? null : self::adminRoleId();

            return $step;
        })->filter()->values();
    }

    public static function isProject(Model $document): bool
    {
        return match (true) {
            $document instanceof RequestForm => $document->record_type === 'project',
            $document instanceof ErpPurchaseOrder => $document->requestForm?->record_type === 'project',
            $document instanceof AdvanceRequest, $document instanceof ExpenseDeclaration => (bool) $document->work_id,
            default => false,
        };
    }

    /** The customer of the document's code project, if it has one. */
    public static function customerOf(Model $document): ?ErpCustomer
    {
        $subProject = match (true) {
            $document instanceof RequestForm => self::subProjectOfRf($document),
            $document instanceof ErpPurchaseOrder => $document->requestForm ? self::subProjectOfRf($document->requestForm) : null,
            $document instanceof AdvanceRequest, $document instanceof ExpenseDeclaration => ErpWorkItem::find($document->work_id)?->subProject,
            default => null,
        };

        return $subProject?->customer;
    }

    /** The RF header names the code project; older RFs fall back to the WID of a line. */
    private static function subProjectOfRf(RequestForm $rf): ?ErpSubProject
    {
        if ($rf->project_code && ($sub = ErpSubProject::where('sub_project_code', $rf->project_code)->first())) {
            return $sub;
        }
        $wid = $rf->work_item_id ? ErpWorkItem::find($rf->work_item_id) : null;
        if (!$wid && ($code = $rf->items()->whereNotNull('wid')->value('wid'))) {
            $wid = ErpWorkItem::where('wid_code', $code)->first();
        }

        return $wid?->subProject;
    }

    private static function adminRoleId(): ?int
    {
        return Role::where('slug', 'admin')->value('id');
    }
}
