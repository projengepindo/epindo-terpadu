<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah.',
            ]);
        }

        if (! $request->user()->is_active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'Akun Anda dinonaktifkan. Hubungi administrator.',
            ]);
        }

        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();

        app(AuditTrailService::class)->record('Login ke sistem EPINDO ERP & KPI');

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        app(AuditTrailService::class)->record('Logout dari sistem EPINDO ERP & KPI');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function demoSwitch(Request $request, AuditTrailService $audit): RedirectResponse
    {
        abort_unless(config('app.demo_mode'), 403, 'Demo switcher dinonaktifkan pada mode produksi.');

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'redirect_to' => ['nullable', 'string'],
        ]);

        $target = User::where('is_active', true)->findOrFail($validated['user_id']);
        Auth::login($target);
        $request->session()->regenerate();

        $audit->record("Berpindah akun demo ke {$target->name} (".($target->role?->label() ?? '-').')', null, [], $target);

        $redirect = $validated['redirect_to'] ?? null;

        if ($redirect && str_starts_with($redirect, '/')) {
            return redirect($redirect)->with('success', "Login demo sebagai {$target->name}.");
        }

        return back()->with('success', "Login demo sebagai {$target->name}.");
    }

    public function setSimulationDate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdminIso() || config('app.demo_mode'), 403, 'Hanya Admin ISO yang dapat mengubah tanggal simulasi.');

        $validated = $request->validate([
            'sim_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (empty($validated['sim_date'])) {
            session()->forget('system_sim_date');

            return back()->with('success', 'Tanggal sistem dikembalikan ke tanggal server real-time.');
        }

        session(['system_sim_date' => $validated['sim_date']]);

        return back()->with('success', 'Tanggal Simulasi SLA diubah ke '.date('d-m-Y', strtotime($validated['sim_date'])).'.');
    }
}
