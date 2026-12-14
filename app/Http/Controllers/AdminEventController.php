<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminEventController extends Controller
{
    public function index(): View
    {
        $sections = OperatorWorkspaceController::sections();

        return view('admin', [
            'section' => 'admin-events',
            'sections' => $sections,
            'current' => $sections['admin-events'],
            'events' => Event::query()
                ->withCount(['streamcutHighlights as streamcut_ready_count' => fn ($query) => $query->where('state', 'final'),
                    'streamcutHighlights as streamcut_missing_count' => fn ($query) => $query->where('state', 'needs_media')])
                ->latest('kickoff_at')->paginate(20),
        ]);
    }

    public function updateStream(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'stream_url' => ['nullable', 'url', 'max:2048', 'regex:/^https?:\/\//i'],
        ]);

        $event->update(['stream_url' => $data['stream_url'] ?? null]);

        return back()->with('status', 'HLS izvor događaja je sačuvan.');
    }

    public function updateStreamcut(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'streamcut_sport_event_id' => ['nullable', 'string', 'max:255', 'unique:events,streamcut_sport_event_id,'.$event->id],
        ]);

        $event->update(['streamcut_sport_event_id' => $data['streamcut_sport_event_id'] ?: null]);

        return back()->with('status', 'Streamcut ID događaja je sačuvan.');
    }

    public function updateFineCut(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'fine_cut_before_seconds' => ['required', 'integer', 'between:0,120'],
            'fine_cut_after_seconds' => ['required', 'integer', 'between:0,120'],
        ]);

        $event->update($data);

        return back()->with('status', 'Dodatni materijal za fini rez je podešen.');
    }
}
