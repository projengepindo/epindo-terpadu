<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\MeetingActionItem;
use App\Models\MeetingAudit;
use App\Models\MeetingNotification;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\MeetingNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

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
        return view('meetings.create', [
            'types' => MeetingAudit::TYPES,
            'departments' => Department::with('division')->orderBy('division_id')->orderBy('name')->get(),
            'users' => User::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:meeting,iso_9001,iso_14001,audit_customer'],
            'title' => ['required', 'string', 'max:200'],
            'meeting_date' => ['required', 'date'],
            'start_time' => ['nullable', 'string', 'max:10'],
            'end_time' => ['nullable', 'string', 'max:10'],
            'location' => ['nullable', 'string', 'max:120'],
            'auditor_or_leader' => ['nullable', 'string', 'max:120'],
            'agenda' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'exists:departments,id'],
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
            'iso_9001' => 'AUD9001',
            'iso_14001' => 'AUD14001',
            'audit_customer' => 'AUDCUST',
            default => 'MOM',
        };
        $year = date('Y', strtotime($validated['meeting_date']));
        $seq = MeetingAudit::where('code', 'like', "{$prefix}-{$year}-%")->count() + 1;
        $code = sprintf('%s-%s-%03d', $prefix, $year, $seq);

        $ma = DB::transaction(function () use ($validated, $code, $request) {
            $ma = MeetingAudit::create([
                'code' => $code,
                'type' => $validated['type'],
                'title' => $validated['title'],
                'meeting_date' => $validated['meeting_date'],
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'location' => $validated['location'] ?? null,
                'auditor_or_leader' => $validated['auditor_or_leader'] ?? null,
                'agenda' => $validated['agenda'] ?? null,
                'summary' => $validated['summary'] ?? null,
                'department_ids' => array_map('intval', $validated['department_ids'] ?? []),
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

        return view('meetings.show', [
            'ma' => $meetingAudit,
            'departments' => Department::orderBy('name')->get(),
            'users' => User::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeActionItem(Request $request, MeetingAudit $meetingAudit): RedirectResponse
    {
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

    public function updateActionItem(Request $request, MeetingActionItem $actionItem): RedirectResponse
    {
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

        return back();
    }
}
