<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;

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
}
