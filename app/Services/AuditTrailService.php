<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\RepairOrder;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class AuditTrailService
{
    public function record(string $action, ?RepairOrder $order = null, array $metadata = [], ?User $actor = null): AuditLog
    {
        $user = $actor ?? Auth::user();
        $label = $user
            ? sprintf('%s (Lv.%d)', $user->name, $user->levelValue())
            : 'System';

        return AuditLog::create([
            'user_id' => $user?->id,
            'user_label' => $label,
            'repair_order_id' => $order?->id,
            'action' => $action,
            'ip_address' => request()?->ip(),
            'metadata' => empty($metadata) ? null : $metadata,
            'created_at' => now(),
        ]);
    }
}
