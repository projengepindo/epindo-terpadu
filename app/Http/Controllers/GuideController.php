<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GuideController extends Controller
{
    public function index(): View
    {
        $demoUsersByLevel = config('app.demo_mode')
            ? User::where('is_active', true)->orderBy('id')->get()->groupBy(fn (User $u) => $u->levelValue())
            : collect();

        return view('guide.index', [
            'demoUsersByLevel' => $demoUsersByLevel,
        ]);
    }

    /**
     * Laporan audit disimpan di luar `public/` dan hanya dikirim kepada pengguna yang sudah login.
     */
    public function auditReport(): BinaryFileResponse
    {
        return response()->download(
            base_path('docs/audit/EPINDO-Laporan-Audit.pdf'),
            'EPINDO-Laporan-Audit.pdf',
        );
    }
}
