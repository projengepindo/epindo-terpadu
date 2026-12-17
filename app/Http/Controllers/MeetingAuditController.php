<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\MeetingActionItem;
use App\Models\MeetingAudit;
use App\Models\MeetingNotification;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\MeetingNotificationService;
use App\Services\MomFileImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MeetingAuditController extends Controller
{
    public function __construct(
        private readonly MeetingNotificationService $notifService,
        private readonly AuditTrailService $audit,
    ) {}

    public function index(Request $request): View
    {
        $type = $request->query('type', '');
        $status = $request->query('status', '');
        $q = trim((string) $request->query('q', ''));

        $this->notifService->syncDueDateNotifications();

        $items = MeetingAudit::with(['actionItems.department', 'creator'])
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%{$q}%")
                    ->orWhere('title', 'like', "%{$q}%")
                    ->orWhere('auditor_or_leader', 'like', "%{$q}%");
            }))
            ->orderByDesc('meeting_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $openActions = MeetingActionItem::where('status', '!=', 'closed')->get();
        $stats = [
            'total' => MeetingAudit::count(),
            'open_actions' => $openActions->count(),
            'due_soon' => $openActions->filter(fn ($a) => $a->isDueSoon())->count(),
            'overdue' => $openActions->filter(fn ($a) => $a->isOverdue())->count(),
            'closed_actions' => MeetingActionItem::where('status', 'closed')->count(),
        ];

        return view('meetings.index', [
            'items' => $items,
            'stats' => $stats,
            'types' => MeetingAudit::TYPES,
            'selectedType' => $type,
            'selectedStatus' => $status,
            'search' => $q,
            'unreadNotifs' => $this->notifService->unreadForUser($request->user()),
        ]);
    }

    public function create(): View
    {
        $departments = Department::with('division')->orderBy('division_id')->orderBy('name')->get();
        $users = User::where('is_active', true)->orderBy('name')->get();

        $erpCustomers = [];
        try {
            $erpCustomers = DB::connection('epindo_master')
                ->table('mstcustomer')
                ->select('cus_code', 'cus_name')
                ->where('flag_active', 1)
                ->orderBy('cus_name')
                ->get()
                ->map(fn ($c) => [
                    'code' => trim((string) ($c->cus_code ?? '')),
                    'name' => trim((string) ($c->cus_name ?? '')),
                ])
                ->filter(fn ($c) => $c['name'] !== '')
                ->values()
                ->all();
        } catch (\Throwable) {
            $erpCustomers = [];
        }

        return view('meetings.create', [
            'types' => MeetingAudit::TYPES,
            'departments' => $departments,
            'users' => $users,
            'peopleByDept' => $this->buildDepartmentPeople($departments, $users),
            'erpCustomers' => $erpCustomers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:meeting,meeting_customer,iso_9001,iso_14001,audit_customer'],
            'title' => ['required', 'string', 'max:200'],
            'meeting_date' => ['required', 'date'],
            'start_time' => ['nullable', 'string', 'max:10'],
            'end_time' => ['nullable', 'string', 'max:10'],
            'location' => ['nullable', 'string', 'max:120'],
            'auditor_or_leader' => ['nullable', 'string', 'max:120'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'agenda' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'notes_for_epindo' => ['nullable', 'string'],
            'notes_for_customer' => ['nullable', 'string'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'exists:departments,id'],
            'attendees' => ['nullable', 'array'],
            'attendees.*.department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'attendees.*.name' => ['required_with:attendees.*', 'string', 'max:150'],
            'attendees.*.jabatan' => ['nullable', 'string', 'max:120'],
            'attendees.*.user_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_attendees' => ['nullable', 'array'],
            'customer_attendees.*.name' => ['nullable', 'string', 'max:150'],
            'customer_attendees.*.position' => ['nullable', 'string', 'max:120'],
            'discussion_sections' => ['nullable', 'array'],
            'discussion_sections.*.title' => ['nullable', 'string', 'max:250'],
            'discussion_sections.*.content' => ['nullable', 'string'],
            'discussion_sections.*.table_headers' => ['nullable', 'string'],
            'discussion_sections.*.table_rows' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*.topic_or_clause' => ['required_with:items.*.action_plan', 'nullable', 'string', 'max:200'],
            'items.*.category' => ['nullable', 'string', 'max:40'],
            'items.*.action_plan' => ['nullable', 'string'],
            'items.*.department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'items.*.pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'items.*.pic_name' => ['nullable', 'string', 'max:120'],
            'items.*.due_date' => ['nullable', 'date'],
        ]);

        $prefix = match ($validated['type']) {
            'meeting_customer' => 'MOMCUST',
            'iso_9001' => 'AUD9001',
            'iso_14001' => 'AUD14001',
            'audit_customer' => 'AUDCUST',
            default => 'MOM',
        };
        $year = date('Y', strtotime($validated['meeting_date']));
        $seq = MeetingAudit::where('code', 'like', "{$prefix}-{$year}-%")->count() + 1;
        $code = sprintf('%s-%s-%03d', $prefix, $year, $seq);

        $deptLookup = Department::all()->keyBy('id');
        $normalizedAttendees = [];
        $seenAtt = [];
        foreach ($validated['attendees'] ?? [] as $att) {
            $name = trim((string) ($att['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $deptId = ! empty($att['department_id']) ? (int) $att['department_id'] : null;
            $dept = $deptId ? $deptLookup->get($deptId) : null;
            $dedupKey = ($deptId ?? 0).'|'.mb_strtolower($name);
            if (isset($seenAtt[$dedupKey])) {
                continue;
            }
            $seenAtt[$dedupKey] = true;
            $normalizedAttendees[] = [
                'department_id' => $deptId,
                'department_code' => $dept?->code ?? '',
                'department_name' => $dept?->name ?? '',
                'name' => $name,
                'jabatan' => trim((string) ($att['jabatan'] ?? '')),
                'user_id' => ! empty($att['user_id']) ? (int) $att['user_id'] : null,
            ];
        }

        $mergedDeptIds = collect($validated['department_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->merge(collect($normalizedAttendees)->pluck('department_id')->filter())
            ->unique()
            ->values()
            ->all();

        $normalizedCustomerAttendees = [];
        foreach ($validated['customer_attendees'] ?? [] as $ca) {
            $cName = trim((string) ($ca['name'] ?? ''));
            if ($cName === '') {
                continue;
            }
            $normalizedCustomerAttendees[] = [
                'name' => $cName,
                'position' => trim((string) ($ca['position'] ?? '')),
            ];
        }

        $normalizedSections = [];
        foreach ($validated['discussion_sections'] ?? [] as $sec) {
            $sTitle = trim((string) ($sec['title'] ?? ''));
            $sContent = trim((string) ($sec['content'] ?? ''));
            $rawHeaders = trim((string) ($sec['table_headers'] ?? ''));
            $rawRows = trim((string) ($sec['table_rows'] ?? ''));

            $table = null;
            if ($rawHeaders !== '' || $rawRows !== '') {
                $headers = $rawHeaders !== ''
                    ? array_values(array_map('trim', explode('|', $rawHeaders)))
                    : [];
                $rows = [];
                if ($rawRows !== '') {
                    foreach (preg_split('/\r\n|\r|\n/', $rawRows) as $line) {
                        $line = trim($line);
                        if ($line === '') {
                            continue;
                        }
                        $rows[] = array_map('trim', explode('|', $line));
                    }
                }
                if (! empty($headers) || ! empty($rows)) {
                    $table = [
                        'headers' => $headers,
                        'rows' => $rows,
                    ];
                }
            }

            if ($sTitle === '' && $sContent === '' && $table === null) {
                continue;
            }

            $normalizedSections[] = [
                'title' => $sTitle,
                'content' => $sContent,
                'table' => $table,
            ];
        }

        $ma = DB::transaction(function () use ($validated, $code, $request, $mergedDeptIds, $normalizedAttendees, $normalizedCustomerAttendees, $normalizedSections) {
            $ma = MeetingAudit::create([
                'code' => $code,
                'type' => $validated['type'],
                'title' => $validated['title'],
                'meeting_date' => $validated['meeting_date'],
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'location' => $validated['location'] ?? null,
                'auditor_or_leader' => $validated['auditor_or_leader'] ?? null,
                'customer_name' => trim((string) ($validated['customer_name'] ?? '')) ?: null,
                'agenda' => $validated['agenda'] ?? null,
                'summary' => $validated['summary'] ?? null,
                'discussion_sections' => ! empty($normalizedSections) ? $normalizedSections : null,
                'notes_for_epindo' => trim((string) ($validated['notes_for_epindo'] ?? '')) ?: null,
                'notes_for_customer' => trim((string) ($validated['notes_for_customer'] ?? '')) ?: null,
                'department_ids' => $mergedDeptIds,
                'attendees' => $normalizedAttendees,
                'customer_attendees' => ! empty($normalizedCustomerAttendees) ? $normalizedCustomerAttendees : null,
                'status' => 'in_progress',
                'created_by' => $request->user()?->id,
            ]);

            $no = 1;
            foreach ($validated['items'] ?? [] as $row) {
                $topic = trim((string) ($row['topic_or_clause'] ?? ''));
                $plan = trim((string) ($row['action_plan'] ?? ''));
                if ($topic === '' && $plan === '') {
                    continue;
                }
                $picUser = ! empty($row['pic_user_id']) ? User::find($row['pic_user_id']) : null;
                MeetingActionItem::create([
                    'meeting_audit_id' => $ma->id,
                    'item_no' => $no++,
                    'topic_or_clause' => $topic ?: $plan,
                    'category' => $row['category'] ?: 'Tindak Lanjut',
                    'action_plan' => $plan ?: $topic,
                    'department_id' => $row['department_id'] ?: null,
                    'pic_user_id' => $picUser?->id,
                    'pic_name' => trim((string) ($row['pic_name'] ?? '')) ?: ($picUser?->name ?? 'PIC Bagian'),
                    'due_date' => $row['due_date'] ?: $validated['meeting_date'],
                    'status' => 'open',
                    'progress_pct' => 0,
                ]);
            }

            if ($ma->actionItems()->count() === 0) {
                $ma->update(['status' => 'scheduled']);
            }

            $this->notifService->notifyRelatedDepartments($ma);
            $this->notifService->syncDueDateNotifications();
            $this->audit->record("Membuat {$ma->typeLabel()} {$ma->code}: {$ma->title}");

            return $ma;
        });

        return redirect()
            ->route('meetings.show', $ma)
            ->with('success', "{$ma->typeLabel()} ({$ma->code}) berhasil disimpan dan notifikasi dikirim ke semua bagian terkait.");
    }

    public function show(MeetingAudit $meetingAudit): View
    {
        $meetingAudit->load(['actionItems.department', 'actionItems.picUser', 'actionItems.closedBy', 'creator']);
        $departments = Department::orderBy('name')->get();
        $users = User::where('is_active', true)->orderBy('name')->get();

        return view('meetings.show', [
            'ma' => $meetingAudit,
            'departments' => $departments,
            'users' => $users,
            'peopleByDept' => $this->buildDepartmentPeople($departments, $users),
        ]);
    }

    public function print(MeetingAudit $meetingAudit): View
    {
        $meetingAudit->load(['actionItems.department', 'actionItems.picUser', 'creator']);

        return view('meetings.print-mom', [
            'ma' => $meetingAudit,
        ]);
    }

    public function storeActionItem(Request $request, MeetingAudit $meetingAudit): RedirectResponse
    {
        abort_unless(
            $meetingAudit->canBeEditedBy($request->user()),
            403,
            'Dokumen Audit / Meeting sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengedit.'
        );

        $validated = $request->validate([
            'topic_or_clause' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:40'],
            'action_plan' => ['required', 'string'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'due_date' => ['required', 'date'],
        ]);

        $picUser = ! empty($validated['pic_user_id']) ? User::find($validated['pic_user_id']) : null;
        $nextNo = ($meetingAudit->actionItems()->max('item_no') ?? 0) + 1;

        $item = MeetingActionItem::create([
            'meeting_audit_id' => $meetingAudit->id,
            'item_no' => $nextNo,
            'topic_or_clause' => $validated['topic_or_clause'],
            'category' => $validated['category'],
            'action_plan' => $validated['action_plan'],
            'department_id' => $validated['department_id'] ?: null,
            'pic_user_id' => $picUser?->id,
            'pic_name' => trim((string) ($validated['pic_name'] ?? '')) ?: ($picUser?->name ?? 'PIC Bagian'),
            'due_date' => $validated['due_date'],
            'status' => 'open',
            'progress_pct' => 0,
        ]);

        if ($meetingAudit->status === 'closed' || $meetingAudit->status === 'scheduled') {
            $meetingAudit->update(['status' => 'in_progress']);
        }

        if ($item->department_id) {
            MeetingNotification::create([
                'meeting_audit_id' => $meetingAudit->id,
                'action_item_id' => $item->id,
                'department_id' => $item->department_id,
                'user_id' => $item->pic_user_id,
                'notif_type' => 'schedule',
                'title' => "Tindak Lanjut Baru: {$item->topic_or_clause}",
                'message' => "{$meetingAudit->code} · PIC: {$item->pic_name} · Due Date: {$item->due_date->format('d/m/Y')}",
            ]);
        }

        $this->notifService->syncDueDateNotifications();

        return back()->with('success', 'Item tindak lanjut berhasil ditambahkan & notifikasi dikirim.');
    }

    /**
     * Buat schedule Audit / Meeting secara manual oleh Staf QA (atau QA/Admin).
     */
    public function storeQaSchedule(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user && $user->is_active && $user->role !== \App\Enums\Role::Viewer,
            403,
            'Anda tidak memiliki izin membuat schedule Audit / Meeting.'
        );

        $validated = $request->validate([
            'type' => ['required', 'in:meeting,meeting_customer,iso_9001,iso_14001,audit_customer'],
            'title' => ['required', 'string', 'max:200'],
            'meeting_date' => ['required', 'date'],
            'start_time' => ['required', 'string', 'max:10'],
            'end_time' => ['nullable', 'string', 'max:10'],
            'location' => ['nullable', 'string', 'max:120'],
            'auditor_or_leader' => ['required', 'string', 'max:120'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'agenda' => ['nullable', 'string', 'max:2000'],
            'attendees' => ['required', 'array', 'min:1'],
            'attendees.*' => ['string', 'max:300'],
        ], [
            'auditor_or_leader.required' => 'Nama pemimpin audit / pimpinan meeting wajib dipilih.',
            'attendees.required' => 'Minimal pilih 1 peserta audit / meeting.',
        ]);

        $prefix = match ($validated['type']) {
            'meeting_customer' => 'MOMCUST',
            'iso_9001' => 'AUD9001',
            'iso_14001' => 'AUD14001',
            'audit_customer' => 'AUDCUST',
            default => 'MOM',
        };
        $year = date('Y', strtotime($validated['meeting_date']));
        $seq = MeetingAudit::where('code', 'like', "{$prefix}-{$year}-%")->count() + 1;
        $code = sprintf('%s-%s-%03d', $prefix, $year, $seq);

        $deptLookup = Department::all()->keyBy('id');
        $normalizedAttendees = [];
        $deptIds = [];
        $seen = [];

        foreach ($validated['attendees'] as $rawAtt) {
            // Format value: "deptId|name|jabatan|userId" atau plain name
            $parts = explode('|', (string) $rawAtt);
            if (count($parts) >= 2) {
                $dId = (int) $parts[0];
                $name = trim((string) ($parts[1] ?? ''));
                $jabatan = trim((string) ($parts[2] ?? ''));
                $uId = isset($parts[3]) && $parts[3] !== '' ? (int) $parts[3] : null;
            } else {
                $dId = 0;
                $name = trim((string) $rawAtt);
                $jabatan = '';
                $uId = null;
            }
            if ($name === '') {
                continue;
            }
            $key = $dId.'|'.mb_strtolower($name);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $dept = $dId > 0 ? $deptLookup->get($dId) : null;
            if ($dept) {
                $deptIds[] = $dept->id;
            }
            $normalizedAttendees[] = [
                'department_id' => $dept?->id,
                'department_code' => $dept?->code ?? '-',
                'department_name' => $dept?->name ?? '-',
                'name' => $name,
                'jabatan' => $jabatan,
                'user_id' => $uId,
            ];
        }

        $ma = MeetingAudit::create([
            'code' => $code,
            'type' => $validated['type'],
            'title' => trim($validated['title']),
            'meeting_date' => $validated['meeting_date'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'] ?? null,
            'location' => $validated['location'] ?? null,
            'auditor_or_leader' => trim($validated['auditor_or_leader']),
            'customer_name' => $validated['customer_name'] ?? null,
            'agenda' => $validated['agenda'] ?? null,
            'department_ids' => array_values(array_unique($deptIds)),
            'attendees' => $normalizedAttendees,
            'status' => 'scheduled',
            'approval_status' => 'draft',
            'is_locked' => false,
            'created_by' => $user->id,
        ]);

        $this->notifService->notifyRelatedDepartments($ma);
        $this->notifService->syncUpcomingOneHourNotifications();
        $this->audit->record("Staf QA membuat schedule {$ma->typeLabel()} {$ma->code}: {$ma->title} (".count($normalizedAttendees).' peserta)');

        return back()->with('success', "Schedule {$ma->typeLabel()} ({$ma->code}) berhasil dibuat dengan ".count($normalizedAttendees).' peserta dan menunggu pemeriksaan MR.');
    }

    /**
     * Pemeriksaan dokumen Audit / Meeting oleh MR (Management Representative).
     */
    public function mrCheck(Request $request, MeetingAudit $meetingAudit): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $this->canActAsMr($user),
            403,
            'Hanya MR (Management Representative / Kepala Divisi / Manajemen / Super Admin) yang berhak memeriksa dokumen ini.'
        );
        abort_unless(! $meetingAudit->isApprovedLocked() || $user->isSuperAdmin(), 403, 'Dokumen sudah di-approve dan terkunci.');

        $update = [
            'approval_status' => 'checked_mr',
        ];
        if (Schema::hasColumn('meetings_audits', 'checked_by')) {
            $update['checked_by'] = $user->id;
        }
        if (Schema::hasColumn('meetings_audits', 'checked_at')) {
            $update['checked_at'] = now();
        }

        $meetingAudit->update($update);
        $this->audit->record("MR memeriksa {$meetingAudit->typeLabel()} {$meetingAudit->code}");

        return back()->with('success', "Dokumen {$meetingAudit->code} telah diperiksa oleh MR ({$user->name}).");
    }

    public function approve(Request $request, MeetingAudit $meetingAudit): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $this->canActAsMr($user),
            403,
            'Hanya MR (Management Representative / Kepala Divisi / Manajemen / Super Admin) yang berhak menyetujui dokumen Audit / Meeting ini.'
        );

        $update = [
            'approval_status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'is_locked' => true,
            'status' => 'closed',
        ];
        if (Schema::hasColumn('meetings_audits', 'checked_by') && empty($meetingAudit->checked_by)) {
            $update['checked_by'] = $user->id;
            $update['checked_at'] = now();
        }

        $meetingAudit->update($update);

        $this->audit->record("MR menyetujui & mengunci {$meetingAudit->typeLabel()} {$meetingAudit->code}");

        return back()->with('success', "Dokumen {$meetingAudit->code} telah di-approve oleh MR dan terkunci.");
    }

    public function unlock(Request $request, MeetingAudit $meetingAudit): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berhak membuka kunci dokumen.');

        $meetingAudit->update([
            'approval_status' => 'draft',
            'is_locked' => false,
        ]);

        $this->audit->record("Membuka kunci dokumen {$meetingAudit->code} oleh Super Admin");

        return back()->with('success', "Kunci dokumen {$meetingAudit->code} dibuka oleh Super Admin.");
    }

    private function canActAsMr(?User $user): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }
        if (in_array($user->role, [\App\Enums\Role::SuperAdmin, \App\Enums\Role::Management, \App\Enums\Role::DivisionHead, \App\Enums\Role::DepartmentHead], true)) {
            return true;
        }
        $title = strtolower((string) ($user->job_title ?? '').' '.(string) ($user->role_title ?? ''));

        return str_contains($title, 'management representative') || preg_match('/\bmr\b/', $title) === 1;
    }

    public function updateActionItem(Request $request, MeetingActionItem $actionItem): RedirectResponse
    {
        $meetingAudit = $actionItem->meetingAudit;
        abort_unless(
            ! $meetingAudit || $meetingAudit->canBeEditedBy($request->user()),
            403,
            'Dokumen Audit / Meeting sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengedit.'
        );

        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,closed'],
            'progress_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
            'evidence' => ['nullable', 'file', 'max:5120'],
        ]);

        $path = $actionItem->evidence_path;
        if ($request->hasFile('evidence')) {
            $path = $request->file('evidence')->store('meeting-evidences', 'public');
        }

        $isClosing = $validated['status'] === 'closed';
        $actionItem->update([
            'status' => $validated['status'],
            'progress_pct' => $isClosing ? 100 : (int) $validated['progress_pct'],
            'closing_notes' => $validated['closing_notes'] ?? $actionItem->closing_notes,
            'evidence_path' => $path,
            'closed_at' => $isClosing ? now() : null,
            'closed_by' => $isClosing ? $request->user()?->id : null,
        ]);

        // Tandai notifikasi due-date item ini sebagai terbaca jika sudah closed
        if ($isClosing) {
            MeetingNotification::where('action_item_id', $actionItem->id)
                ->where('is_read', false)
                ->update(['is_read' => true, 'read_at' => now()]);
        }

        $ma = $actionItem->meetingAudit;
        if ($ma) {
            $allClosed = $ma->actionItems()->count() > 0 && $ma->actionItems()->where('status', '!=', 'closed')->count() === 0;
            $ma->update(['status' => $allClosed ? 'closed' : 'in_progress']);
        }

        $this->audit->record("Update tindak lanjut {$ma?->code} #{$actionItem->item_no} => {$validated['status']} ({$actionItem->progress_pct}%)");

        return back()->with('success', $isClosing ? "Aktivitas #{$actionItem->item_no} berhasil di-CLOSE." : "Progress aktivitas #{$actionItem->item_no} diperbarui.");
    }

    public function markNotificationRead(MeetingNotification $notification): RedirectResponse
    {
        $notification->update(['is_read' => true, 'read_at' => now()]);

        if ($notification->meeting_audit_id) {
            return redirect()->route('meetings.show', $notification->meeting_audit_id);
        }

        if ($notification->production_action_id) {
            $reportId = $notification->productionAction?->report_id;
            if ($reportId) {
                return redirect()->route('produksi.harian.pdf', $reportId);
            }
        }

        return back();
    }

    /**
     * Kumpulkan daftar orang (peserta attendance) per departemen dari gabungan
     * akun aktif lokal (`users`) dan karyawan aktif ERP (`epindo_master.karyawan_all`).
     *
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return array<int, array<int, array{name:string, jabatan:string, user_id:?int}>>
     */
    private function buildDepartmentPeople($departments, $users): array
    {
        $byDeptId = [];
        $seenByDept = [];
        $deptByCode = [];

        foreach ($departments as $d) {
            $byDeptId[$d->id] = [];
            $seenByDept[$d->id] = [];
            $deptByCode[strtoupper($d->code)] = $d->id;
        }

        foreach ($users as $u) {
            $dId = $u->department_id ? (int) $u->department_id : null;
            if (! $dId || ! isset($byDeptId[$dId])) {
                continue;
            }
            $name = trim((string) $u->name);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seenByDept[$dId][$key])) {
                continue;
            }
            $seenByDept[$dId][$key] = true;
            $byDeptId[$dId][] = [
                'name' => $name,
                'jabatan' => trim((string) ($u->job_title ?: ($u->role?->label() ?? ''))),
                'user_id' => (int) $u->id,
            ];
        }

        if ((bool) env('EPINDO_MASTER_ENABLED', true) && ! empty(config('database.connections.epindo_master.database'))) {
            try {
                $empRows = DB::connection('epindo_master')
                    ->table('karyawan_all')
                    ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                    ->orderBy('nama')
                    ->get(['nama', 'jabatan', 'divisi', 'sub_departemen', 'lane']);

                foreach ($empRows as $emp) {
                    $name = trim((string) ($emp->nama ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $code = $this->resolveKaryawanDepartmentCode(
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
                        'jabatan' => trim((string) ($emp->jabatan ?? '')),
                        'user_id' => null,
                    ];
                }
            } catch (\Throwable) {
                // Fallback otomatis ke daftar user lokal bila epindo_master tidak terjangkau
            }
        }

        foreach ($byDeptId as $dId => $list) {
            usort($list, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $byDeptId[$dId] = $list;
        }

        return $byDeptId;
    }

    private function resolveKaryawanDepartmentCode(string $divisi, string $subDept, string $lane): ?string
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
     * Tahap 1: Terima file lampiran MoM, ekstrak teks & susun draft untuk dikonfirmasi pembuat.
     */
    public function previewImportFile(Request $request, MomFileImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:meeting,meeting_customer,iso_9001,iso_14001,audit_customer'],
            'mom_file' => ['required', 'file', 'max:15360', 'mimes:pdf,docx,xlsx,xls,csv,txt,md,jpg,jpeg,png'],
        ], [
            'mom_file.required' => 'Pilih file Minute of Meeting terlebih dahulu.',
            'mom_file.mimes' => 'Format file harus PDF, DOCX, XLSX, XLS, CSV, TXT, atau gambar (JPG/PNG).',
            'mom_file.max' => 'Ukuran file maksimal 15 MB.',
        ]);

        $file = $request->file('mom_file');
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $tmpName = Str::uuid()->toString().'.'.$ext;
        $tmpRelPath = $file->storeAs('mom-attachments/tmp', $tmpName, 'local');
        $absPath = Storage::disk('local')->path($tmpRelPath);

        $extracted = $importer->extractDraft(
            $absPath,
            $originalName,
            $validated['type'],
            $request->user()?->name,
        );

        $request->session()->put('mom_file_import', [
            'tmp_path' => $tmpRelPath,
            'original_name' => $originalName,
            'size_kb' => round(($file->getSize() ?: 0) / 1024, 1),
            'extractor' => $extracted['extractor'],
            'warnings' => $extracted['warnings'],
            'raw_text' => Str::limit($extracted['raw_text'], 20000, "\n...(dipotong untuk preview)..."),
            'draft' => $extracted['draft'],
        ]);

        return redirect()->route('meetings.import-file.confirm-form');
    }

    /**
     * Tahap 2: Tampilkan halaman konfirmasi isi MoM oleh pembuat sebelum masuk ke database.
     */
    public function showImportConfirm(Request $request): View|RedirectResponse
    {
        $payload = $request->session()->get('mom_file_import');
        if (! is_array($payload) || empty($payload['tmp_path']) || ! Storage::disk('local')->exists($payload['tmp_path'])) {
            return redirect()
                ->route('meetings.index')
                ->with('error', 'Sesi upload file MoM sudah berakhir atau file tidak ditemukan. Silakan unggah ulang file MoM.');
        }

        $departments = Department::with('division')->orderBy('division_id')->orderBy('name')->get();
        $users = User::where('is_active', true)->orderBy('name')->get();

        return view('meetings.import-confirm', [
            'payload' => $payload,
            'draft' => $payload['draft'],
            'types' => MeetingAudit::TYPES,
            'departments' => $departments,
            'users' => $users,
        ]);
    }

    /**
     * Tahap 3: Setelah pembuat mengonfirmasi isi, simpan MoM + file lampiran ke dalam sistem.
     */
    public function confirmImportFile(Request $request): RedirectResponse
    {
        $payload = $request->session()->get('mom_file_import');
        if (! is_array($payload) || empty($payload['tmp_path']) || ! Storage::disk('local')->exists($payload['tmp_path'])) {
            return redirect()
                ->route('meetings.index')
                ->with('error', 'File lampiran MoM tidak ditemukan di sesi. Silakan unggah ulang.');
        }

        $validated = $request->validate([
            'creator_confirmed' => ['accepted'],
            'type' => ['required', 'in:meeting,meeting_customer,iso_9001,iso_14001,audit_customer'],
            'title' => ['required', 'string', 'max:200'],
            'meeting_date' => ['required', 'date'],
            'start_time' => ['nullable', 'string', 'max:10'],
            'end_time' => ['nullable', 'string', 'max:10'],
            'location' => ['nullable', 'string', 'max:120'],
            'auditor_or_leader' => ['nullable', 'string', 'max:120'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'agenda' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'exists:departments,id'],
            'attendees' => ['nullable', 'array'],
            'attendees.*.department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'attendees.*.name' => ['nullable', 'string', 'max:150'],
            'attendees.*.jabatan' => ['nullable', 'string', 'max:120'],
            'items' => ['nullable', 'array'],
            'items.*.topic_or_clause' => ['nullable', 'string', 'max:200'],
            'items.*.category' => ['nullable', 'string', 'max:40'],
            'items.*.action_plan' => ['nullable', 'string'],
            'items.*.department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'items.*.pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'items.*.pic_name' => ['nullable', 'string', 'max:120'],
            'items.*.due_date' => ['nullable', 'date'],
        ], [
            'creator_confirmed.accepted' => 'Centang kotak konfirmasi pembuat terlebih dahulu sebelum memasukkan MoM ke sistem.',
        ]);

        $prefix = match ($validated['type']) {
            'meeting_customer' => 'MOMCUST',
            'iso_9001' => 'AUD9001',
            'iso_14001' => 'AUD14001',
            'audit_customer' => 'AUDCUST',
            default => 'MOM',
        };
        $year = date('Y', strtotime($validated['meeting_date']));
        $seq = MeetingAudit::where('code', 'like', "{$prefix}-{$year}-%")->count() + 1;
        $code = sprintf('%s-%s-%03d', $prefix, $year, $seq);

        $ext = strtolower(pathinfo((string) $payload['original_name'], PATHINFO_EXTENSION) ?: 'bin');
        $finalPath = 'mom-attachments/'.$code.'_'.Str::random(8).'.'.$ext;
        Storage::disk('local')->move($payload['tmp_path'], $finalPath);

        $deptLookup = Department::all()->keyBy('id');
        $normalizedAttendees = [];
        $seenAtt = [];
        foreach ($validated['attendees'] ?? [] as $att) {
            $name = trim((string) ($att['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $deptId = ! empty($att['department_id']) ? (int) $att['department_id'] : null;
            $dept = $deptId ? $deptLookup->get($deptId) : null;
            $dedupKey = ($deptId ?? 0).'|'.mb_strtolower($name);
            if (isset($seenAtt[$dedupKey])) {
                continue;
            }
            $seenAtt[$dedupKey] = true;
            $normalizedAttendees[] = [
                'department_id' => $deptId,
                'department_code' => $dept?->code ?? '',
                'department_name' => $dept?->name ?? '',
                'name' => $name,
                'jabatan' => trim((string) ($att['jabatan'] ?? '')),
                'user_id' => null,
            ];
        }

        $mergedDeptIds = collect($validated['department_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->merge(collect($normalizedAttendees)->pluck('department_id')->filter())
            ->unique()
            ->values()
            ->all();

        $ma = DB::transaction(function () use ($validated, $code, $request, $mergedDeptIds, $normalizedAttendees, $finalPath, $payload) {
            $attrs = [
                'code' => $code,
                'type' => $validated['type'],
                'title' => $validated['title'],
                'meeting_date' => $validated['meeting_date'],
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'location' => $validated['location'] ?? null,
                'auditor_or_leader' => $validated['auditor_or_leader'] ?? null,
                'customer_name' => trim((string) ($validated['customer_name'] ?? '')) ?: null,
                'agenda' => $validated['agenda'] ?? null,
                'summary' => $validated['summary'] ?? null,
                'department_ids' => $mergedDeptIds,
                'attendees' => $normalizedAttendees,
                'status' => 'in_progress',
                'created_by' => $request->user()?->id,
            ];

            if (Schema::hasColumn('meetings_audits', 'attachment_path')) {
                $attrs['attachment_path'] = $finalPath;
                $attrs['attachment_original_name'] = (string) $payload['original_name'];
            }
            if (Schema::hasColumn('meetings_audits', 'confirmed_by_creator_at')) {
                $attrs['confirmed_by_creator_at'] = now();
            }

            $ma = MeetingAudit::create($attrs);

            $no = 1;
            foreach ($validated['items'] ?? [] as $row) {
                $topic = trim((string) ($row['topic_or_clause'] ?? ''));
                $plan = trim((string) ($row['action_plan'] ?? ''));
                if ($topic === '' && $plan === '') {
                    continue;
                }
                $picUser = ! empty($row['pic_user_id']) ? User::find($row['pic_user_id']) : null;
                MeetingActionItem::create([
                    'meeting_audit_id' => $ma->id,
                    'item_no' => $no++,
                    'topic_or_clause' => $topic ?: $plan,
                    'category' => ($row['category'] ?? '') ?: 'Tindak Lanjut',
                    'action_plan' => $plan ?: $topic,
                    'department_id' => ! empty($row['department_id']) ? (int) $row['department_id'] : null,
                    'pic_user_id' => $picUser?->id,
                    'pic_name' => trim((string) ($row['pic_name'] ?? '')) ?: ($picUser?->name ?? 'PIC Bagian'),
                    'due_date' => ! empty($row['due_date']) ? $row['due_date'] : $validated['meeting_date'],
                    'status' => 'open',
                    'progress_pct' => 0,
                ]);
            }

            if ($ma->actionItems()->count() === 0) {
                $ma->update(['status' => 'scheduled']);
            }

            $this->notifService->notifyRelatedDepartments($ma);
            $this->notifService->syncDueDateNotifications();
            $this->audit->record("Membuat {$ma->typeLabel()} {$ma->code} dari lampiran file ({$payload['original_name']}) setelah konfirmasi pembuat: {$ma->title}");

            return $ma;
        });

        $request->session()->forget('mom_file_import');

        return redirect()
            ->route('meetings.show', $ma)
            ->with('success', "{$ma->typeLabel()} ({$ma->code}) dari file \"{$payload['original_name']}\" telah dikonfirmasi pembuat dan berhasil masuk ke sistem.");
    }

    /**
     * Unduh / lihat file lampiran asli MoM.
     */
    public function downloadAttachment(MeetingAudit $meetingAudit): BinaryFileResponse
    {
        abort_if(empty($meetingAudit->attachment_path) || ! Storage::disk('local')->exists($meetingAudit->attachment_path), 404, 'File lampiran tidak ditemukan.');

        $downloadName = $meetingAudit->attachment_original_name ?: basename($meetingAudit->attachment_path);

        return response()->download(
            Storage::disk('local')->path($meetingAudit->attachment_path),
            $downloadName
        );
    }
}
