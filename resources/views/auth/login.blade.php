@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Masuk ke akun Anda</h1>
    <p class="mt-1 text-sm text-slate-500">Gunakan email perusahaan yang sudah terdaftar.</p>

    @if ($errors->any())
        <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                   class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" name="password" type="password" required
                   class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
            Ingat saya
        </label>

        <button type="submit"
                class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800">
            Masuk
        </button>
    </form>

    @unless (app()->isProduction())
        <div class="mt-8 rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Akun demo (password: <span class="font-mono">password</span>)</p>
            <ul class="mt-2 space-y-1 text-xs text-slate-600">
                <li><span class="font-mono">admin@kpi.test</span> — Super Admin</li>
                <li><span class="font-mono">direktur@kpi.test</span> — Manajemen (lihat semua)</li>
                <li><span class="font-mono">kadep.plating@kpi.test</span> — Kepala Departemen</li>
                <li><span class="font-mono">staff.plating@kpi.test</span> — Staf (input realisasi)</li>
            </ul>
        </div>
    @endunless
@endsection
