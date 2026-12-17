<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminLiveMonitoringController extends Controller
{
    public function index(): View
    {
        $sections = OperatorWorkspaceController::sections();

        $managers = User::query()
            ->where('role', 'live_manager')
            ->with('liveMonitoringEvents:id,home_team,away_team')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
        $assignedTo = $managers->flatMap(fn (User $manager) => $manager->liveMonitoringEvents->mapWithKeys(
            fn (Event $event) => [$event->id => $manager->name]
        ));
        $assignedManagerIds = $managers->flatMap(fn (User $manager) => $manager->liveMonitoringEvents->mapWithKeys(
            fn (Event $event) => [$event->id => $manager->id]
        ));

        return view('admin-live-monitoring', [
            'section' => 'admin-live-monitoring',
            'sections' => $sections,
            'current' => $sections['admin-live-monitoring'],
            'events' => Event::query()
                ->orderByDesc('kickoff_at')
                ->get([
                    'id', 'sport', 'competition', 'competition_logo_url',
                    'home_team', 'away_team', 'home_club_logo_url', 'away_club_logo_url',
                    'home_score', 'away_score', 'home_penalties', 'away_penalties', 'went_to_extra_time',
                    'status', 'kickoff_at', 'venue_image_path', 'stream_url', 'stream_id',
                ]),
            'managers' => $managers,
            'assignedTo' => $assignedTo,
            'assignedManagerIds' => $assignedManagerIds,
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
            DB::table('users')->where('role', 'live_manager')->orderBy('id')->lockForUpdate()->get(['id']);
            $selectedEvents = Event::query()->with('stream:id,url')->whereKey(array_keys($assignments))->lockForUpdate()->get();
            $selectedKeys = [];

            foreach ($selectedEvents as $event) {
                $keys = $this->sourceKeys($event);

                if (array_intersect($keys, $selectedKeys)) {
                    throw ValidationException::withMessages(['event_ids' => 'Izabrani eventi koriste isti video izvor. Izaberite četiri različita streama.']);
                }

                $selectedKeys = array_merge($selectedKeys, $keys);
            }

            $assignedEvents = Event::query()->with('stream:id,url')
                ->whereKey(DB::table('live_monitor_assignments')->pluck('event_id'))
                ->get();
            $conflictingIds = $assignedEvents->filter(
                fn (Event $event): bool => (bool) array_intersect($this->sourceKeys($event), $selectedKeys)
            )->pluck('id')->all();

            DB::table('live_monitor_assignments')->whereIn('event_id', $conflictingIds)->delete();
            $manager->liveMonitoringEvents()->detach();
            $manager->liveMonitoringEvents()->attach($assignments);
        });

        return redirect()->route('admin.live-monitoring.index')
            ->with('status', 'Četiri eventa su dodeljena nalogu '.$manager->name.'.');
    }

    /** @return list<string> */
    private function sourceKeys(Event $event): array
    {
        $keys = ['event:'.$event->id];

        if ($event->stream_id !== null) {
            $keys[] = 'stream:'.$event->stream_id;
        }

        $url = $event->stream_url ?: $event->stream?->url;
        if ($url) {
            $keys[] = 'url:'.trim($url);
        }

        return $keys;
    }
}
