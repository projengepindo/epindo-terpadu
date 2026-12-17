<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Department;
use App\Models\MeetingActionItem;
use App\Models\MeetingAudit;
use App\Models\MeetingNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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
        $attendeeNames = collect($ma->attendees ?? [])
            ->pluck('name')
            ->filter()
            ->implode(', ');

        foreach ($deptIds as $deptId) {
            MeetingNotification::create([
                'meeting_audit_id' => $ma->id,
                'department_id' => (int) $deptId,
                'notif_type' => 'schedule',
                'title' => "[{$typeLabel}] {$ma->title}",
                'message' => "Kode {$ma->code} · Tgl {$dateStr}"
                    .($ma->start_time ? " {$ma->start_time}" : '')
                    .($ma->location ? " · {$ma->location}" : '')
                    .($ma->auditor_or_leader ? " · Pimpinan: {$ma->auditor_or_leader}" : '')
                    .($attendeeNames !== '' ? " · Peserta: {$attendeeNames}" : ''),
            ]);
        }
    }

    /**
     * Daftar meeting & audit yang akan dimulai dalam <= 60 menit dari waktu sekarang.
     */
    public function upcomingWithinOneHour(?Carbon $now = null): Collection
    {
        $ref = ($now ?? now())->copy();
        $todayStr = $ref->toDateString();

        return MeetingAudit::with(['creator'])
            ->whereDate('meeting_date', $todayStr)
            ->whereNotNull('start_time')
            ->where('status', '!=', 'closed')
            ->orderBy('start_time')
            ->get()
            ->filter(function (MeetingAudit $ma) use ($ref) {
                $timeStr = trim((string) $ma->start_time);
                if ($timeStr === '') {
                    return false;
                }
                try {
                    $startAt = Carbon::parse($ma->meeting_date->format('Y-m-d').' '.$timeStr, $ref->getTimezone());
                } catch (\Throwable) {
                    return false;
                }
                $diffMinutes = $ref->diffInMinutes($startAt, false);

                return $diffMinutes >= -10 && $diffMinutes <= 60;
            })
            ->map(function (MeetingAudit $ma) use ($ref) {
                $startAt = Carbon::parse($ma->meeting_date->format('Y-m-d').' '.trim((string) $ma->start_time), $ref->getTimezone());
                $ma->setAttribute('minutes_until_start', max(0, (int) $ref->diffInMinutes($startAt, false)));

                return $ma;
            })
            ->values();
    }

    /**
     * Buat notifikasi otomatis 1 jam sebelum meeting / audit beserta daftar nama pesertanya.
     */
    public function syncUpcomingOneHourNotifications(?Carbon $now = null): void
    {
        $ref = ($now ?? now())->copy();
        $upcoming = $this->upcomingWithinOneHour($ref);

        foreach ($upcoming as $ma) {
            $alreadyNotified = MeetingNotification::where('meeting_audit_id', $ma->id)
                ->where('notif_type', 'upcoming_1h')
                ->exists();

            if ($alreadyNotified) {
                continue;
            }

            $attendeeNames = collect($ma->attendees ?? [])
                ->pluck('name')
                ->filter()
                ->values()
                ->all();
            $attendeeText = $attendeeNames !== [] ? implode(', ', $attendeeNames) : '-';

            $deptIds = collect($ma->department_ids ?? [])
                ->merge(collect($ma->attendees ?? [])->pluck('department_id'))
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $title = "Pengingat 1 Jam Sebelum {$ma->typeLabel()}: {$ma->title}";
            $message = "Jam {$ma->start_time}"
                .($ma->location ? " · Lokasi: {$ma->location}" : '')
                .($ma->auditor_or_leader ? " · Pemimpin: {$ma->auditor_or_leader}" : '')
                ." · Peserta: {$attendeeText}";

            if ($deptIds->isEmpty()) {
                MeetingNotification::create([
                    'meeting_audit_id' => $ma->id,
                    'user_id' => $ma->created_by,
                    'notif_type' => 'upcoming_1h',
                    'title' => $title,
                    'message' => $message,
                ]);
            } else {
                foreach ($deptIds as $deptId) {
                    MeetingNotification::create([
                        'meeting_audit_id' => $ma->id,
                        'department_id' => $deptId,
                        'notif_type' => 'upcoming_1h',
                        'title' => $title,
                        'message' => $message,
                    ]);
                }
            }
        }
    }

    /**
     * Daftar karyawan aktif dikelompokkan per department_id (HRD epindo_master + fallback users aktif).
     *
     * @return array<int, array<int, array{name: string, jabatan: string, user_id: ?int, department_id: int, department_code: string}>>
     */
    public function activeEmployeesByDepartment(Collection $departments): array
    {
        $byDeptId = [];
        $seenByDept = [];
        $deptByCode = [];
        $deptCodeById = [];

        foreach ($departments as $d) {
            $byDeptId[$d->id] = [];
            $seenByDept[$d->id] = [];
            $code = strtoupper(trim((string) $d->code));
            $deptByCode[$code] = $d->id;
            $deptCodeById[$d->id] = $code;
        }

        $activeUsers = User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'department_id', 'job_title', 'role_title']);
        foreach ($activeUsers as $u) {
            if (! $u->department_id || ! isset($byDeptId[$u->department_id])) {
                continue;
            }
            $name = trim((string) $u->name);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            $seenByDept[$u->department_id][$key] = true;
            $byDeptId[$u->department_id][] = [
                'name' => $name,
                'jabatan' => trim((string) ($u->job_title ?: $u->role_title ?: 'Karyawan')),
                'user_id' => $u->id,
                'department_id' => $u->department_id,
                'department_code' => $deptCodeById[$u->department_id] ?? '',
            ];
        }

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $rows = DB::connection('epindo_master')
                    ->table('karyawan_all')
                    ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                    ->orderBy('nama')
                    ->get(['nama', 'jabatan', 'divisi', 'sub_departemen', 'lane']);

                foreach ($rows as $emp) {
                    $name = trim((string) ($emp->nama ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $code = $this->resolveKaryawanDeptCode(
                        (string) ($emp->divisi ?? ''),
                        (string) ($emp->sub_departemen ?? ''),
                        (string) ($emp->lane ?? '')
                    );
                    if (! $code || ! isset($deptByCode[$code])) {
                        continue;
                    }
                    $dId = $deptByCode[$code];
                    $key = mb_strtolower($name);
                    if (isset($seenByDept[$dId][$key])) {
                        continue;
                    }
                    $seenByDept[$dId][$key] = true;
                    $byDeptId[$dId][] = [
                        'name' => $name,
                        'jabatan' => trim((string) ($emp->jabatan ?? 'Karyawan')),
                        'user_id' => null,
                        'department_id' => $dId,
                        'department_code' => $code,
                    ];
                }
            } catch (\Throwable) {
                // Fallback ke daftar users aktif lokal
            }
        }

        foreach ($byDeptId as $dId => $list) {
            usort($list, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $byDeptId[$dId] = $list;
        }

        return $byDeptId;
    }

    private function resolveKaryawanDeptCode(string $divisi, string $subDept, string $lane): ?string
    {
        $div = strtoupper(trim($divisi));
        $sub = strtoupper(trim($subDept));
        $ln = strtoupper(trim($lane));

        if (str_contains($sub, 'IT') || $ln === 'IT') {
            return 'IT';
        }
        if (in_array($ln, ['PZ6', 'PZIR', 'PN1', 'PBR', 'PEN'], true)) {
            return $ln;
        }
        if ($ln === 'PHC' || $ln === 'PHC1') {
            return 'PHC';
        }
        if (str_contains($ln, 'MARKETING')) {
            return 'MKT';
        }
        if (str_contains($ln, 'CSO') || str_contains($sub, 'CSO')) {
            return 'CSO';
        }
        if (str_contains($ln, 'PURCHAS')) {
            return 'PUR';
        }
        if (in_array($ln, ['ACCOUNTING', 'FINANCE', 'FAKTUR'], true)) {
            return 'FIN';
        }
        if (str_contains($ln, 'SHE') || str_contains($ln, 'SAFETY') || str_contains($ln, 'K3')) {
            return 'SHE';
        }
        if ($div === 'MAINTENANCE' || str_contains($ln, 'MTC') || str_contains($ln, 'MAINTENANCE')) {
            return 'MNT';
        }
        if (str_contains($ln, 'ENGINEER') || str_contains($ln, 'UTILITY') || str_contains($sub, 'UTILITY')) {
            return 'ENG';
        }
        if (str_contains($ln, 'INCOMING') || str_contains($ln, 'DELIVERY') || str_contains($ln, 'WAREHOUSE') || str_contains($ln, 'FG') || str_contains($sub, 'WAREHOUSE')) {
            return 'IFD';
        }
        if (in_array($ln, ['QA', 'QC', 'LAB', 'INSPEKSI'], true) || str_contains($div, 'QA')) {
            return 'QA';
        }
        if ($div === 'HCM' || in_array($ln, ['HRD', 'GA', 'PAYROLL'], true)) {
            return 'HRD';
        }

        return null;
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

        $this->syncUpcomingOneHourNotifications($ref);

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
