<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\DigitalSignature;
use App\Services\DigitalSignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DigitalSignatureController extends Controller
{
    public function __construct(
        private readonly DigitalSignatureService $sigService,
    ) {}

    public function index(Request $request): View
    {
        $module = $request->query('module', '');
        $q = trim((string) $request->query('q', ''));

        $signatures = DigitalSignature::with('user')
            ->when($module !== '', fn ($query) => $query->where('document_type', $module))
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                $sub->where('document_label', 'like', "%{$q}%")
                    ->orWhere('signer_name', 'like', "%{$q}%")
                    ->orWhere('signature_hash', 'like', "%{$q}%");
            }))
            ->orderByDesc('signed_at')
            ->paginate(25)
            ->withQueryString();

        return view('signatures.index', [
            'signatures' => $signatures,
            'modules' => DigitalSignatureService::MODULE_LABELS,
            'selectedModule' => $module,
            'search' => $q,
            'user' => $request->user(),
        ]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'signature_image' => ['required', 'string', 'starts_with:data:image/png;base64,'],
        ]);

        $request->user()->forceFill([
            'default_signature_image' => $validated['signature_image'],
        ])->save();

        return back()->with('success', 'Tanda tangan digital profil Anda berhasil disimpan dan siap dipakai di semua modul.');
    }

    public function sign(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:50'],
            'document_id' => ['required', 'string', 'max:100'],
            'document_label' => ['required', 'string', 'max:200'],
            'slot_key' => ['required', 'string', 'max:40'],
            'slot_label' => ['required', 'string', 'max:80'],
            'signature_image' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:500'],
            'save_as_default' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        abort_unless($user && $user->is_active && ! $user->hasRole(Role::Viewer->value), 403, 'Anda tidak memiliki izin menandatangani dokumen.');

        $slotKey = strtolower(trim($validated['slot_key']));
        if (in_array($slotKey, ['diketahui', 'disetujui'], true)) {
            $canSignExecutive = $user->hasAnyRole([Role::SuperAdmin->value, Role::Management->value, Role::DivisionHead->value])
                || $user->levelValue() >= 3;
            abort_unless($canSignExecutive, 403, 'Hanya Manajemen / Kepala Divisi / Admin yang berhak menandatangani kolom '.$validated['slot_label'].'.');
        } elseif ($slotKey === 'diperiksa') {
            $canSignReviewer = ($user->hasPermissionTo('kpi.approve') ?? false) || $user->levelValue() >= 2;
            abort_unless($canSignReviewer, 403, 'Hanya Supervisor / Kepala Departemen / Manajemen yang berhak menandatangani kolom '.$validated['slot_label'].'.');
        }

        $img = $validated['signature_image'] ?? null;
        if ($img && ! str_starts_with($img, 'data:image/png;base64,')) {
            $img = null;
        }

        $sig = $this->sigService->sign(
            user: $user,
            docType: $validated['document_type'],
            docId: $validated['document_id'],
            docLabel: $validated['document_label'],
            slotKey: $validated['slot_key'],
            slotLabel: $validated['slot_label'],
            signatureImage: $img,
            notes: $validated['notes'] ?? null,
            ip: $request->ip(),
            ua: $request->userAgent(),
            saveAsDefault: (bool) ($validated['save_as_default'] ?? false)
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'signature' => [
                    'id' => $sig->id,
                    'slot_key' => $sig->slot_key,
                    'signer_name' => $sig->signer_name,
                    'signer_title' => $sig->signer_title,
                    'short_hash' => $sig->shortHash(),
                    'signed_at' => $sig->signed_at->format('d/m/Y H:i'),
                    'verify_url' => route('signatures.verify', $sig->signature_hash),
                ],
            ]);
        }

        return back()->with('success', "Dokumen berhasil ditandatangani secara digital ({$sig->slot_label} — #{$sig->shortHash()}).");
    }

    public function revoke(Request $request, DigitalSignature $signature): RedirectResponse
    {
        $user = $request->user();
        $canRevoke = $user && ($user->id === $signature->user_id || $user->hasRole(Role::SuperAdmin->value) || $user->levelValue() >= 4);
        abort_unless($canRevoke, 403, 'Anda tidak berhak mencabut tanda tangan ini.');

        $this->sigService->revoke($signature, $user);

        return back()->with('success', "Tanda tangan #{$signature->shortHash()} telah dicabut.");
    }

    public function verify(Request $request, ?string $hash = null): View
    {
        $lookup = trim((string) ($hash ?: $request->query('hash', '')));
        $signature = $lookup !== '' ? $this->sigService->verify($lookup) : null;

        return view('signatures.verify', [
            'hash' => $lookup,
            'signature' => $signature,
            'isValid' => $signature ? $signature->isValid() : false,
            'modules' => DigitalSignatureService::MODULE_LABELS,
        ]);
    }
}
