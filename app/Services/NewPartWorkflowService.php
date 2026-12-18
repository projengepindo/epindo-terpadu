<?php

namespace App\Services;

use App\Models\MarketingNewPart;
use App\Models\User;
use App\Policies\NewPartPolicy;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class NewPartWorkflowService
{
    public function __construct(
        private readonly NewPartEngineeringService $engService,
        private readonly NewPartPolicy $policy,
    ) {}

    public function isCustomerApprovedOrPromoted(MarketingNewPart $newPart): bool
    {
        return $newPart->approval_customer === 'approved' || $newPart->stage === 'promoted_regular';
    }

    public function isCancelled(MarketingNewPart $newPart): bool
    {
        return $newPart->stage === 'cancelled';
    }

    public function nextNewPartCode(string $dateStr): string
    {
        $prefix = 'NP-'.date('ym', strtotime($dateStr)).'-';
        $maxSeq = 0;
        foreach (MarketingNewPart::where('code', 'like', $prefix.'%')->pluck('code') as $existingCode) {
            if (preg_match('/-(\d+)$/', (string) $existingCode, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        return $prefix.str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
    }

    public function negotiationStoragePath(int $newPartId): string
    {
        return storage_path("app/new-part-negotiation/np-{$newPartId}.json");
    }

    /** @return array<string, mixed> */
    public function loadNegotiationPayload(MarketingNewPart $newPart): array
    {
        $path = $this->negotiationStoragePath($newPart->id);
        if (is_file($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $hargaAwal = (float) ($newPart->harga_hitung ?: 0);
        $hargaDeal = (float) ($newPart->harga_approved ?: $hargaAwal);

        return [
            'saved' => false,
            'revision' => '00',
            'no_surat' => $newPart->no_penawaran ? "{$newPart->no_penawaran}-NEG" : 'NEG/MKT-EP/'.date('Y').'/'.str_pad((string) $newPart->id, 3, '0', STR_PAD_LEFT),
            'tgl_negosiasi' => $newPart->tgl_approval_customer?->toDateString() ?? now()->toDateString(),
            'pic_customer' => '-',
            'harga_awal' => $hargaAwal,
            'harga_request_customer' => null,
            'harga_deal_terakhir' => $hargaDeal,
            'est_order_bln' => 0,
            'catatan_negosiasi' => '',
            'syarat_ketentuan' => implode("\n", [
                '1. Harga deal terakhir merupakan harga final hasil negosiasi bersama dan belum termasuk PPN 11%.',
                '2. Pembayaran: 30 hari setelah invoice diterima.',
                '3. Toleransi NG proses plating = 1% dari total material masuk.',
                '4. Harga berlaku 1 (satu) tahun dan mengikuti tahun Mass Production.',
                '5. Penawaran hasil negosiasi ini berlaku setelah ditandatangani Kepala Divisi Marketing dan Kepala Divisi Produksi.',
            ]),
            'signatures' => [
                'staff_marketing' => ['name' => null, 'signed_at' => null],
                'ka_div_marketing' => ['signed' => false, 'name' => null, 'role' => null, 'signature_image' => null, 'signature_hash' => null, 'signed_at' => null, 'notes' => null],
                'ka_div_produksi' => ['signed' => false, 'name' => null, 'role' => null, 'signature_image' => null, 'signature_hash' => null, 'signed_at' => null, 'notes' => null],
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    public function saveNegotiationPayload(MarketingNewPart $newPart, array $payload): void
    {
        $path = $this->negotiationStoragePath($newPart->id);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** @return array{saved:bool, harga_deal:?float, mkt_signed:bool, prod_signed:bool, fully_signed:bool, revision:string} */
    public function getNegotiationSummary(MarketingNewPart $newPart): array
    {
        $path = $this->negotiationStoragePath($newPart->id);
        if (! is_file($path)) {
            return ['saved' => false, 'harga_deal' => null, 'mkt_signed' => false, 'prod_signed' => false, 'fully_signed' => false, 'revision' => '00'];
        }
        $d = json_decode((string) @file_get_contents($path), true) ?: [];
        $mkt = ! empty($d['signatures']['ka_div_marketing']['signed']);
        $prod = ! empty($d['signatures']['ka_div_produksi']['signed']);

        return [
            'saved' => ! empty($d['saved']),
            'harga_deal' => isset($d['harga_deal_terakhir']) ? (float) $d['harga_deal_terakhir'] : null,
            'mkt_signed' => $mkt,
            'prod_signed' => $prod,
            'fully_signed' => $mkt && $prod,
            'revision' => (string) ($d['revision'] ?? '00'),
        ];
    }

    /**
     * Notifikasi handoff lintas departemen untuk lonceng topbar (Marketing ↔ Engineering ↔ QA/QC).
     *
     * @return array<int, array{code:string, title:string, message:string, url:string, severity:string}>
     */
    public function pendingActionAlerts(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $activeParts = MarketingNewPart::query()
            ->whereNotIn('stage', ['promoted_regular', 'cancelled'])
            ->latest('id')
            ->limit(25)
            ->get();

        if ($activeParts->isEmpty()) {
            return [];
        }

        $canCbd = $this->policy->viewCbdAndPrice($user);
        $canEng = $this->policy->editEngineering($user) || $this->policy->approveKaEngineering($user);
        $canQc = $this->policy->signQualitySupervisor($user);
        $canMkt = $this->policy->editMarketing($user);
        $today = Carbon::today();
        $items = [];

        foreach ($activeParts as $np) {
            $eSum = $this->engService->getSummary($np);
            $cbdMeta = is_array($eSum['cbd_meta'] ?? null) ? $eSum['cbd_meta'] : [];
            $jigReq = is_array($eSum['jig_request'] ?? null) ? $eSum['jig_request'] : [];

            // 1. Marketing: Menunggu hitung harga CBD
            if (($canCbd || $canMkt) && ($np->stage === 'received_drawing' || ! $np->harga_hitung || (float) $np->harga_hitung <= 0)) {
                $items[] = [
                    'code' => $np->code,
                    'title' => "CBD Menunggu: {$np->part_name}",
                    'message' => "{$np->customer_name} ({$np->standar_line}) belum dihitung harga di CBD.",
                    'url' => route('cbd.index', ['new_part' => $np->id]),
                    'severity' => 'amber',
                ];
            }

            // 2. Engineering: Permintaan Jig OPEN / Overdue
            if ($canEng && (($cbdMeta['jig_need'] ?? '') === 'Perlu') && (($jigReq['status'] ?? 'draft') !== 'closed')) {
                $targetStr = $jigReq['target_date'] ?? null;
                $isOverdue = $targetStr ? Carbon::parse($targetStr)->lt($today) : false;
                $items[] = [
                    'code' => $np->code,
                    'title' => ($isOverdue ? 'Jig Overdue: ' : 'Permintaan Jig: ').$np->part_name,
                    'message' => 'Status Jig: '.strtoupper((string) ($jigReq['status'] ?? 'DRAFT')).($targetStr ? ' · Target '.Carbon::parse($targetStr)->format('d/m/Y') : ''),
                    'url' => route('marketing-cso.new-parts.jig-request', $np),
                    'severity' => $isOverdue ? 'rose' : 'amber',
                ];
            }

            // 3. QA/QC: Trial sudah disimpan tapi belum TTD Digital SPV Quality
            if ($canQc && $eSum['has_trial'] && ! $eSum['quality_signed']) {
                $items[] = [
                    'code' => $np->code,
                    'title' => "Menunggu TTD SPV QC: {$np->part_name}",
                    'message' => "Form Trial Report ({$np->standar_line}) menunggu TTD Digital Quality Check.",
                    'url' => route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'trial']),
                    'severity' => 'indigo',
                ];
            }

            // 4. Ka.Eng: Quality Check sudah OK tapi belum Approval Ka.Eng
            if ($this->policy->approveKaEngineering($user) && $eSum['quality_signed'] && ! $eSum['fully_approved']) {
                $items[] = [
                    'code' => $np->code,
                    'title' => "Menunggu Approval Ka.Eng: {$np->part_name}",
                    'message' => 'Trial Report & QCPC menunggu approval Kepala Engineering.',
                    'url' => route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'trial']),
                    'severity' => 'indigo',
                ];
            }

            if (count($items) >= 8) {
                break;
            }
        }

        return $items;
    }

    /**
     * Ringkasan KPI SLA, Lead-Time, dan Monitoring Jig (Budget vs Aktual) untuk Dashboard Manajemen New Part.
     *
     * @param  Collection<int, MarketingNewPart>  $allParts
     * @param  array<int, array<string, mixed>>  $engineeringSummaries
     * @return array<string, int|float>
     */
    public function dashboardMetrics($allParts, array $engineeringSummaries): array
    {
        $today = Carbon::today();
        $total = $allParts->count();
        $active = 0;
        $waitingCbd = 0;
        $waitingTrialQc = 0;
        $readyPromote = 0;
        $promoted = 0;
        $cancelled = 0;

        $leadDaysList = [];
        $jigNeeded = 0;
        $jigOpen = 0;
        $jigOverdue = 0;
        $jigClosed = 0;
        $jigBudgetTotal = 0.0;
        $jigActualTotal = 0.0;

        foreach ($allParts as $np) {
            $eSum = $engineeringSummaries[$np->id] ?? [];
            $cbdMeta = is_array($eSum['cbd_meta'] ?? null) ? $eSum['cbd_meta'] : [];
            $jigReq = is_array($eSum['jig_request'] ?? null) ? $eSum['jig_request'] : [];

            if ($np->stage === 'promoted_regular') {
                $promoted++;
            } elseif ($np->stage === 'cancelled') {
                $cancelled++;
            } else {
                $active++;
                if ($np->stage === 'received_drawing' || ! $np->harga_hitung || (float) $np->harga_hitung <= 0) {
                    $waitingCbd++;
                } elseif (empty($eSum['fully_approved']) || empty($eSum['quality_signed'])) {
                    $waitingTrialQc++;
                } elseif ($np->hasil_trial_engineering === 'ok' && $np->approval_customer === 'approved') {
                    $readyPromote++;
                }
            }

            if ($np->tgl_terima_gambar && $np->stage !== 'cancelled') {
                $endDate = $np->promoted_at ? Carbon::parse($np->promoted_at)->startOfDay() : $today;
                $leadDaysList[] = max(0, Carbon::parse($np->tgl_terima_gambar)->startOfDay()->diffInDays($endDate));
            }

            if (($cbdMeta['jig_need'] ?? '') === 'Perlu' || ! empty($jigReq)) {
                $jigNeeded++;
                $st = $jigReq['status'] ?? 'draft';
                if ($st === 'closed') {
                    $jigClosed++;
                } else {
                    $jigOpen++;
                    if (! empty($jigReq['target_date']) && Carbon::parse($jigReq['target_date'])->lt($today)) {
                        $jigOverdue++;
                    }
                }
                $jigBudgetTotal += (float) ($jigReq['budget_rp'] ?? 0);
                $jigActualTotal += (float) ($jigReq['actual_cost_rp'] ?? 0);
            }
        }

        $avgLeadDays = count($leadDaysList) > 0
            ? round(array_sum($leadDaysList) / count($leadDaysList), 1)
            : 0.0;

        return [
            'total' => $total,
            'active' => $active,
            'waiting_cbd' => $waitingCbd,
            'waiting_trial_qc' => $waitingTrialQc,
            'ready_promote' => $readyPromote,
            'promoted' => $promoted,
            'cancelled' => $cancelled,
            'avg_lead_days' => $avgLeadDays,
            'jig_needed' => $jigNeeded,
            'jig_open' => $jigOpen,
            'jig_overdue' => $jigOverdue,
            'jig_closed' => $jigClosed,
            'jig_budget_total' => $jigBudgetTotal,
            'jig_actual_total' => $jigActualTotal,
            'jig_variance' => $jigBudgetTotal - $jigActualTotal,
        ];
    }
}
