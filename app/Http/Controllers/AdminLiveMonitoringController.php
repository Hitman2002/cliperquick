<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminLiveMonitoringController extends Controller
{
    public function index(): View
    {
        $sections = OperatorWorkspaceController::sections();

        return view('admin-live-monitoring', [
            'section' => 'admin-live-monitoring',
            'sections' => $sections,
            'current' => $sections['admin-live-monitoring'],
            'events' => Event::query()
                ->orderByDesc('kickoff_at')
                ->get(['id', 'competition', 'home_team', 'away_team', 'status', 'kickoff_at', 'stream_url', 'stream_id']),
            'managers' => User::query()
                ->where('role', 'live_manager')
                ->with('liveMonitoringEvents:id,home_team,away_team')
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'manager_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'live_manager')],
            'event_ids' => ['required', 'array', 'size:4'],
            'event_ids.*' => ['required', 'integer', 'distinct', Rule::exists('events', 'id')],
        ]);

        $manager = User::query()->findOrFail($data['manager_id']);
        $assignments = [];
        foreach ($data['event_ids'] as $index => $eventId) {
            $assignments[(int) $eventId] = ['slot' => $index + 1];
        }

        DB::transaction(function () use ($manager, $assignments): void {
            $manager->liveMonitoringEvents()->detach();
            $manager->liveMonitoringEvents()->attach($assignments);
        });

        return redirect()->route('admin.live-monitoring.index')
            ->with('status', 'Četiri eventa su dodeljena nalogu '.$manager->name.'.');
    }
}
