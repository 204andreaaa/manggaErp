<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Erp\RequestForm;
use App\Models\Erp\ErpApproval;
use App\Models\Erp\ErpApprovalConfig;
use App\Helpers\NotificationHelper;

class ApprovalController extends Controller
{
    public function submit(RequestForm $requestForm)
    {
        abort_unless($requestForm->isManageableBy(auth()->user()), 403, 'Hanya pembuat RF atau admin yang dapat mengajukan Request Form ini.');

        if ($requestForm->items()->count() === 0) {
            return redirect()->back()->with('error', 'Request Form tidak bisa disubmit karena belum ada item (RF Line) yang ditambahkan.');
        }

        DB::beginTransaction();
        try {
            // Lock the RF row so two concurrent submits can't both pass the "already submitted" check.
            $requestForm = RequestForm::where('id', $requestForm->id)->lockForUpdate()->firstOrFail();

            // A rejected RF goes straight back to its owner: resubmitting starts a new
            // approval round from level 1. Earlier rounds are kept as history.
            $latestRound = $requestForm->latestApprovalRound();

            // An RF reopened by unlock (Draft with an open revision) is submitted again the same way.
            $revision = $requestForm->openRevision();
            $resubmittable = $requestForm->status === 'Rejected' || ($requestForm->status === 'Draft' && $revision);
            if ($latestRound > 0 && ! $resubmittable) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Request Form is already submitted for approval.');
            }

            $isProject = $requestForm->record_type === 'project' ? 1 : 0;
            $totalAmount = $requestForm->total_amount ?? 0;

            $configs = ErpApprovalConfig::where('record_type', 'request_form')
                ->where(function ($q) use ($isProject) {
                    $q->whereNull('is_project')->orWhere('is_project', $isProject);
                })
                ->where(function ($q) use ($totalAmount) {
                    $q->whereNull('min_amount')->orWhere('min_amount', '<=', $totalAmount);
                })
                ->where(function ($q) use ($totalAmount) {
                    $q->whereNull('max_amount')->orWhere('max_amount', '>=', $totalAmount);
                })
                ->orderBy('level')
                ->get();
            $configs = \App\Services\ApprovalAssignee::apply($configs, $requestForm);

            if ($configs->isEmpty()) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Approval flow is not configured for this record type.');
            }

            $isFirst = true;
            $firstApproverId = null;
            foreach ($configs as $config) {
                ErpApproval::create([
                    'request_form_id' => $requestForm->id,
                    'level' => $config->level,
                    'round' => $latestRound + 1,
                    'submitted_by_id' => auth()->id(),
                    'assigned_to_role_id' => $config->role_id,
                    'assigned_to_user_id' => $config->user_id,
                    'status' => $isFirst ? 'Pending' : 'Waiting',
                ]);
                if ($isFirst) {
                    $firstApproverId = $config->user_id;
                }
                $isFirst = false;
            }

            $requestForm->update(['status' => 'Submitted']);
            $this->recordRevision($requestForm, $revision);

            DB::commit();

            NotificationHelper::pushLive('request_form', $requestForm->id, $requestForm->status);

            if ($firstApproverId) {
                NotificationHelper::send(
                    $firstApproverId,
                    'rf_submitted',
                    'Request Form Menunggu Persetujuan',
                    "RF {$requestForm->rf_no} menunggu persetujuan Anda.",
                    route('erp.request-form.show', $requestForm),
                    'request_form',
                    $requestForm->id
                );
            }

            $warning = \App\Services\DepartmentBudget::warningFor($requestForm->fresh());

            return redirect()->back()->with('success', 'Request Form submitted for approval successfully.'
                .($warning ? ' Catatan: '.\App\Services\DepartmentBudget::message($warning) : ''));
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal submit Request Form: ' . $e->getMessage());
        }
    }

    public function approve(Request $request, ErpApproval $approval)
    {
        $request->validate([
            'comments' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // Re-fetch with a row lock so two concurrent approve/reject clicks on the
            // same step can't both succeed before either transaction commits.
            $approval = ErpApproval::where('id', $approval->id)->lockForUpdate()->firstOrFail();

            if ($approval->status !== 'Pending') {
                DB::rollBack();
                return redirect()->back()->with('error', 'Tahap approval ini sudah diproses sebelumnya.');
            }

            $user = auth()->user();
            $isSuperadmin = $user->hasRole('superadmin');
            $isDesignatedApprover = false;

            if ($approval->assigned_to_user_id) {
                $isDesignatedApprover = ($user->id == $approval->assigned_to_user_id);
            } elseif ($approval->assigned_to_role_id) {
                $isDesignatedApprover = DB::connection('master')
                    ->table('role_user')
                    ->where('user_id', $user->id)
                    ->where('role_id', $approval->assigned_to_role_id)
                    ->exists();
            }

            if (!$isSuperadmin && !$isDesignatedApprover) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menyetujui tahap ini.');
            }

            $requestForm = $approval->request_form_id
                ? RequestForm::where('id', $approval->request_form_id)->lockForUpdate()->first()
                : null;

            // Segregation of duties: the person who submitted the RF cannot also approve it.
            // Superadmin keeps its existing emergency-override privilege.
            if (!$isSuperadmin && $requestForm && $requestForm->created_by_id && $requestForm->created_by_id == $user->id) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Anda tidak dapat menyetujui Request Form yang Anda ajukan sendiri.');
            }

            $approval->update([
                'status' => 'Approved',
                'comments' => $request->input('comments'),
                'actual_approver_id' => $user->id,
                'approved_at' => now(),
                'is_override' => $isSuperadmin && !$isDesignatedApprover,
            ]);

            $notifyUserId = null;
            $notifyTitle = null;
            $notifyBody = null;

            if ($requestForm) {
                $nextApproval = $requestForm->currentApprovals()->where('status', 'Waiting')->orderBy('level')->lockForUpdate()->first();

                if ($nextApproval) {
                    $nextApproval->update(['status' => 'Pending']);
                    $notifyUserId = $nextApproval->assigned_to_user_id;
                    $notifyTitle = 'Request Form Menunggu Persetujuan';
                    $notifyBody = "RF {$requestForm->rf_no} menunggu persetujuan Anda.";
                } else {
                    $requestForm->update(['status' => 'Approved']);
                    // the reopened RF is approved again: its revision is closed (a PR for what it added can be made now)
                    if ($revision = $requestForm->openRevision()) {
                        $this->recordRevision($requestForm, $revision);
                        $revision->update(['status' => 'Approved', 'approved_at' => now()]);
                    }
                    $notifyUserId = $requestForm->created_by_id;
                    $notifyTitle = 'Request Form Disetujui';
                    $notifyBody = "RF {$requestForm->rf_no} telah disetujui sepenuhnya.";
                }
            }

            DB::commit();

            if ($requestForm) {
                NotificationHelper::pushLive('request_form', $requestForm->id, $requestForm->status);
                $this->markRfNotificationsRead($requestForm->id);
            }

            if ($notifyUserId) {
                NotificationHelper::send(
                    $notifyUserId,
                    'rf_approval_update',
                    $notifyTitle,
                    $notifyBody,
                    route('erp.request-form.show', $requestForm),
                    'request_form',
                    $requestForm->id
                );
            }

            return redirect()->back()->with('success', 'Approval berhasil disubmit.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memproses approval: ' . $e->getMessage());
        }
    }

    public function reject(Request $request, ErpApproval $approval)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $approval = ErpApproval::where('id', $approval->id)->lockForUpdate()->firstOrFail();

            if ($approval->status !== 'Pending') {
                DB::rollBack();
                return redirect()->back()->with('error', 'Tahap approval ini sudah diproses sebelumnya.');
            }

            $user = auth()->user();
            $isAuthorized = false;

            if ($user->hasRole('superadmin')) {
                $isAuthorized = true;
            } elseif ($approval->assigned_to_user_id) {
                if ($user->id == $approval->assigned_to_user_id) {
                    $isAuthorized = true;
                }
            } elseif ($approval->assigned_to_role_id) {
                $hasRole = DB::connection('master')
                    ->table('role_user')
                    ->where('user_id', $user->id)
                    ->where('role_id', $approval->assigned_to_role_id)
                    ->exists();
                if ($hasRole) {
                    $isAuthorized = true;
                }
            }

            if (!$isAuthorized) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menolak tahap ini.');
            }

            $approval->update([
                'status' => 'Rejected',
                'comments' => $request->input('reason'),
                'actual_approver_id' => $user->id,
                'approved_at' => now(),
            ]);

            $requestForm = $approval->request_form_id
                ? RequestForm::where('id', $approval->request_form_id)->lockForUpdate()->first()
                : null;

            // Cancel any subsequent waiting steps
            if ($requestForm) {
                $requestForm->approvals()->where('round', $approval->round)->where('status', 'Waiting')->update(['status' => 'Cancelled']);
                $requestForm->update(['status' => 'Rejected']);
            }

            DB::commit();

            if ($requestForm) {
                NotificationHelper::pushLive('request_form', $requestForm->id, $requestForm->status);
                $this->markRfNotificationsRead($requestForm->id);
            }

            if ($requestForm && $requestForm->created_by_id) {
                NotificationHelper::send(
                    $requestForm->created_by_id,
                    'rf_rejected',
                    'Request Form Ditolak',
                    "RF {$requestForm->rf_no} ditolak. Alasan: {$request->input('reason')}",
                    route('erp.request-form.show', $requestForm),
                    'request_form',
                    $requestForm->id
                );
            }

            return redirect()->back()->with('success', 'Request Form berhasil ditolak (Rejected).');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menolak Request Form: ' . $e->getMessage());
        }
    }

    /** What the reopened RF looks like now, compared with the RF when it was unlocked. */
    private function recordRevision(RequestForm $requestForm, ?\App\Models\Erp\RequestFormRevision $revision): void
    {
        if (! $revision) {
            return;
        }
        $after = \App\Models\Erp\RequestFormRevision::snapshot($requestForm);
        $revision->update(['after' => $after, 'changes' => \App\Models\Erp\RequestFormRevision::diff($revision->before ?? [], $after)]);
    }

    /**
     * After a step is approved / rejected: the person who acted has read everything about this
     * RF, and nobody still has an unread "waiting for your approval" for it (e.g. when the
     * superadmin acted for the assigned approver). Notifications sent after this call stay unread.
     */
    private function markRfNotificationsRead(int $requestFormId): void
    {
        \App\Models\Notification::where('reference_type', 'request_form')
            ->forCurrentProject()
            ->where('reference_id', $requestFormId)
            ->where('is_read', false)
            ->where(fn ($q) => $q->where('user_id', auth()->id())
                ->orWhere('title', 'Request Form Menunggu Persetujuan'))
            ->update(['is_read' => true, 'read_at' => now()]);
    }
}
