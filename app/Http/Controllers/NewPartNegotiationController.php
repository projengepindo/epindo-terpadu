<?php

namespace App\Http\Controllers;

use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Policies\NewPartPolicy;
use App\Services\AuditLogger;
use App\Services\NewPartWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NewPartNegotiationController extends Controller
{
    public function __construct(
        private readonly NewPartWorkflowService $workflow,
        private readonly NewPartPolicy $policy,
    ) {}

    public function show(Request $request, MarketingNewPart $newPart): View
    {
        $user = $request->user();
        abort_unless(
            $user && $this->policy->viewCbdAndPrice($user),
            403,
            'Akses ditolak: Hanya Staff Marketing, Kepala Divisi Marketing, Kepala Divisi Engineering, Kepala Divisi Produksi, atau Super Admin yang dapat melihat harga & negosiasi part.'
        );

        $neg = $this->workflow->loadNegotiationPayload($newPart);

        return view('marketing-cso.negotiation-quotation', [
            'newPart' => $newPart,
            'neg' => $neg,
            'canEditStaffMkt' => $this->policy->editMarketing($user),
            'canSignKaDivMarketing' => $this->policy->signKaDivMarketing($user),
            'canSignKaDivProduksi' => $this->policy->signKaDivProduksi($user),
            'canUnlockNegotiation' => $this->policy->unlockApproved($user),
            'defaultSignatureImage' => $user->default_signature_image,
        ]);
    }

    public function save(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->policy->viewCbdAndPrice($user), 403, 'Akses ditolak: Tidak memiliki hak akses harga & negosiasi part.');
        if (! $this->policy->editMarketing($user)) {
            return back()->with('error', 'Akses ditolak: Form penawaran hasil negosiasi hanya dapat dibuat/diedit oleh Staff/Divisi Marketing atau Super Admin.');
        }

        $neg = $this->workflow->loadNegotiationPayload($newPart);
        $bothSigned = ! empty($neg['signatures']['ka_div_marketing']['signed']) && ! empty($neg['signatures']['ka_div_produksi']['signed']);
        if ($bothSigned) {
            return back()->with('error', "Form Penawaran Hasil Negosiasi {$newPart->code} sudah ditandatangani kedua Kepala Divisi dan terkunci. Gunakan tombol Buka Kunci (Revisi) jika perlu revisi.");
        }

        $validated = $request->validate([
            'no_surat' => ['required', 'string', 'max:100'],
            'tgl_negosiasi' => ['required', 'date'],
            'pic_customer' => ['nullable', 'string', 'max:120'],
            'harga_awal' => ['required', 'numeric', 'min:0'],
            'harga_request_customer' => ['nullable', 'numeric', 'min:0'],
            'harga_deal_terakhir' => ['required', 'numeric', 'min:1'],
            'est_order_bln' => ['nullable', 'integer', 'min:0'],
            'catatan_negosiasi' => ['nullable', 'string', 'max:1000'],
            'syarat_ketentuan' => ['nullable', 'string', 'max:2000'],
        ]);

        $neg['saved'] = true;
        $neg['no_surat'] = $validated['no_surat'];
        $neg['tgl_negosiasi'] = $validated['tgl_negosiasi'];
        $neg['pic_customer'] = $validated['pic_customer'] ?? '-';
        $neg['harga_awal'] = (float) $validated['harga_awal'];
        $neg['harga_request_customer'] = isset($validated['harga_request_customer']) && $validated['harga_request_customer'] !== '' ? (float) $validated['harga_request_customer'] : null;
        $neg['harga_deal_terakhir'] = (float) $validated['harga_deal_terakhir'];
        $neg['est_order_bln'] = (int) ($validated['est_order_bln'] ?? 0);
        $neg['catatan_negosiasi'] = $validated['catatan_negosiasi'] ?? '';
        $neg['syarat_ketentuan'] = $validated['syarat_ketentuan'] ?? $neg['syarat_ketentuan'];
        $neg['signatures']['staff_marketing'] = [
            'name' => $user->name,
            'signed_at' => now()->format('d/m/Y H:i').' WIB',
        ];

        $this->workflow->saveNegotiationPayload($newPart, $neg);

        $newPart->update([
            'harga_approved' => round((float) $validated['harga_deal_terakhir'], 2),
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newPart->stage,
            'pic_name' => $user->name,
            'notes' => "Form Penawaran Hasil Negosiasi ({$validated['no_surat']}) dibuat oleh Staff Marketing — Harga Deal Terakhir: Rp ".number_format((float) $validated['harga_deal_terakhir'], 0, ',', '.'),
        ]);

        return redirect()->route('marketing-cso.new-parts.negotiation', $newPart)
            ->with('success', "Form Penawaran Hasil Negosiasi {$newPart->code} berhasil disimpan (Harga Deal Terakhir: Rp ".number_format((float) $validated['harga_deal_terakhir'], 0, ',', '.').').');
    }

    public function sign(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $validated = $request->validate([
            'slot' => ['required', 'in:ka_div_marketing,ka_div_produksi'],
            'signature_image' => ['required', 'string', 'starts_with:data:image/png;base64,'],
            'sign_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $slot = $validated['slot'];
        if ($slot === 'ka_div_marketing' && (! $user || ! $this->policy->signKaDivMarketing($user))) {
            return back()->with('error', 'Akses ditolak: Hanya Kepala Divisi Marketing / Super Admin yang dapat menandatangani kolom ini.');
        }
        if ($slot === 'ka_div_produksi' && (! $user || ! $this->policy->signKaDivProduksi($user))) {
            return back()->with('error', 'Akses ditolak: Hanya Kepala Divisi Produksi / Super Admin yang dapat menandatangani kolom ini.');
        }

        $neg = $this->workflow->loadNegotiationPayload($newPart);
        if (! empty($neg['signatures'][$slot]['signed'])) {
            return back()->with('error', 'Kolom tanda tangan ini sudah ditandatangani dan terkunci.');
        }

        $signedAt = now()->format('d/m/Y H:i').' WIB';
        $sigHash = substr(hash('sha256', "neg|{$newPart->id}|{$slot}|{$user->id}|{$neg['harga_deal_terakhir']}|{$signedAt}"), 0, 16);

        $neg['saved'] = true;
        $neg['signatures'][$slot] = [
            'signed' => true,
            'name' => $user->name,
            'role' => is_object($user->role) ? $user->role->value : (string) $user->role,
            'signature_image' => $validated['signature_image'],
            'signature_hash' => $sigHash,
            'signed_at' => $signedAt,
            'notes' => $validated['sign_notes'] ?? null,
        ];

        $this->workflow->saveNegotiationPayload($newPart, $neg);

        $slotLabel = $slot === 'ka_div_marketing' ? 'Kepala Divisi Marketing' : 'Kepala Divisi Produksi';
        $bothSigned = ! empty($neg['signatures']['ka_div_marketing']['signed']) && ! empty($neg['signatures']['ka_div_produksi']['signed']);

        if ($bothSigned) {
            $newPart->update([
                'harga_approved' => round((float) $neg['harga_deal_terakhir'], 2),
                'approval_customer' => $newPart->approval_customer === 'rejected' ? 'rejected' : 'approved',
                'tgl_approval_customer' => $neg['tgl_negosiasi'] ?? now()->toDateString(),
                'stage' => $newPart->stage === 'promoted_regular' ? 'promoted_regular' : 'customer_approval',
            ]);
        }

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $bothSigned ? 'customer_approval' : $newPart->stage,
            'pic_name' => $user->name,
            'notes' => "Form Penawaran Negosiasi ditandatangani digital oleh {$slotLabel} ({$user->name}) — Harga Deal: Rp ".number_format((float) $neg['harga_deal_terakhir'], 0, ',', '.')." [Hash: {$sigHash}]",
        ]);

        AuditLogger::log('sign', $newPart, "TTD Digital {$slotLabel} Form Negosiasi {$newPart->code}");

        return redirect()->route('marketing-cso.new-parts.negotiation', $newPart)
            ->with('success', $bothSigned
                ? "Form Penawaran Hasil Negosiasi {$newPart->code} telah ditandatangani lengkap oleh Kepala Divisi Marketing & Kepala Divisi Produksi. Harga Deal Terakhir resmi disahkan & terkunci."
                : "Tanda tangan digital {$slotLabel} ({$user->name}) berhasil disimpan.");
    }

    /** Buka Kunci (Revisi) Form Penawaran Hasil Negosiasi — khusus Super Admin / Ka.Div */
    public function unlock(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $this->policy->unlockApproved($user)) {
            return back()->with('error', 'Akses ditolak: Hanya Super Admin / Kepala Divisi yang dapat membuka kunci revisi Negosiasi.');
        }

        if ($newPart->stage === 'promoted_regular') {
            return back()->with('error', "Part {$newPart->code} sudah dipromosikan ke Master Part Regular sehingga tidak dapat dibuka kuncinya.");
        }

        $neg = $this->workflow->loadNegotiationPayload($newPart);
        $curRev = (int) preg_replace('/[^0-9]/', '', (string) ($neg['revision'] ?? '0'));
        $nextRev = str_pad((string) ($curRev + 1), 2, '0', STR_PAD_LEFT);
        $neg['revision'] = $nextRev;
        $neg['signatures']['ka_div_marketing']['signed'] = false;
        $neg['signatures']['ka_div_produksi']['signed'] = false;

        $this->workflow->saveNegotiationPayload($newPart, $neg);

        if ($newPart->approval_customer === 'approved') {
            $newPart->update(['approval_customer' => null]);
        }

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newPart->stage,
            'pic_name' => $user->name,
            'notes' => "Form Penawaran Hasil Negosiasi dibuka kunci untuk Revisi {$nextRev} oleh {$user->name}",
        ]);

        AuditLogger::log('unlock', $newPart, "Unlock Form Negosiasi {$newPart->code} untuk Revisi {$nextRev} ({$user->name})");

        return redirect()->route('marketing-cso.new-parts.negotiation', $newPart)
            ->with('success', "Kunci Form Penawaran Hasil Negosiasi {$newPart->code} dibuka untuk Revisi {$nextRev}. Silakan revisi harga dan lakukan tanda tangan ulang.");
    }
}
