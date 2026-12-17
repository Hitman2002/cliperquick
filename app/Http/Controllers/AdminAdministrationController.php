<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAdministrationController extends Controller
{
    public function index(): View
    {
        $sections = OperatorWorkspaceController::sections();
        $activeSince = now()->subMinutes(config('session.lifetime'))->timestamp;
        $activeUserIds = DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', $activeSince)
            ->distinct()
            ->pluck('user_id')
            ->all();

        return view('admin-administration', [
            'section' => 'administration',
            'sections' => $sections,
            'current' => $sections['administration'],
            'users' => User::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'role']),
            'activeUserIds' => $activeUserIds,
        ]);
    }
}
