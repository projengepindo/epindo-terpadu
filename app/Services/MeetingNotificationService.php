<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\MeetingActionItem;
use App\Models\MeetingAudit;
use App\Models\MeetingNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class MeetingNotificationService
{
    /**
     * Kirim notifikasi jadwal/risalah meeting atau audit ke seluruh bagian terkait.
     */
    public function notifyRelatedDepartments(MeetingAudit $ma): void
    {
        $deptIds = collect($ma->department_ids ?? [])
            ->merge($ma->actionItems()->whereNotNull('department_id')->pluck('department_id'))
            ->filter()
            ->unique()
            ->values();

        if ($deptIds->isEmpty()) {
            return;
        }

        $typeLabel = $ma->typeLabel();
        $dateStr = $ma->meeting_date->format('d/m/Y');

        foreach ($deptIds as $deptId) {
            MeetingNotification::create([
                'meeting_audit_id' => $ma->id,
                'department_id' => (int) $deptId,
                'notif_type' => 'schedule',
                'title' => "[{$typeLabel}] {$ma->title}",
                'message' => "Kode {$ma->code} · Tgl {$dateStr}"
                    .($ma->location ? " · {$ma->location}" : '')
                    .'. Mohon periksa risalah & tindak lanjut bagian Anda.',
            ]);
        }
    }

    /**
     * Sinkronkan notifikasi due date (H-3 & Overdue) untuk aktivitas yang belum ditutup.
     */
    public function syncDueDateNotifications(?Carbon $ref = null): void
    {
        $today = ($ref ?? now())->copy()->startOfDay();
        $soonLimit = $today->copy()->addDays(3);

        $items = MeetingActionItem::with('meetingAudit')
            ->where('status', '!=', 'closed')
            ->whereDate('due_date', '<=', $soonLimit->toDateString())
            ->get();

        foreach ($items as $item) {
            $isOverdue = $item->due_date->lt($today);
            $notifType = $isOverdue ? 'overdue' : 'due_soon';

            $alreadyToday = MeetingNotification::where('action_item_id', $item->id)
                ->where('notif_type', $notifType)
                ->whereDate('created_at', $today->toDateString())
                ->exists();

            if ($alreadyToday) {
                continue;
            }

            $ma = $item->meetingAudit;
            $dueStr = $item->due_date->format('d/m/Y');
            $prefix = $isOverdue ? 'OVERDUE' : 'Jatuh Tempo (H-3)';

            MeetingNotification::create([
                'meeting_audit_id' => $item->meeting_audit_id,
                'action_item_id' => $item->id,
                'department_id' => $item->department_id,
                'user_id' => $item->pic_user_id,
                'notif_type' => $notifType,
                'title' => "{$prefix}: {$item->topic_or_clause}",
                'message' => "{$ma?->code} · PIC: {$item->pic_name} · Due Date: {$dueStr}",
            ]);
        }
    }

    /**
     * Ambil notifikasi meeting/audit & due date yang belum dibaca untuk user login.
     */
    public function unreadForUser(?User $user, ?Carbon $ref = null): Collection
    {
        if (! $user) {
            return collect();
        }

        // Batasi sinkronisasi notifikasi due date maksimal sekali tiap 5 menit per hari
        // agar tidak menjalankan query N+1 dan INSERT di setiap halaman GET.
        $todayKey = 'meeting_notifs.synced.'.($ref ?? now())->toDateString();
        if (app()->runningUnitTests() || Cache::add($todayKey, true, 300)) {
            $this->syncDueDateNotifications($ref);
        }

        $isCompanyWide = in_array($user->role, [Role::SuperAdmin, Role::Management], true) || $user->levelValue() >= 4;

        return MeetingNotification::with(['meetingAudit', 'department'])
            ->where('is_read', false)
            ->when(! $isCompanyWide, function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('user_id', $user->id);
                    if ($user->department_id) {
                        $sub->orWhere('department_id', $user->department_id);
                    }
                    if ($user->role === Role::DivisionHead && $user->division_id) {
                        $sub->orWhereHas('department', fn ($d) => $d->where('division_id', $user->division_id));
                    }
                });
            })
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();
    }
}
