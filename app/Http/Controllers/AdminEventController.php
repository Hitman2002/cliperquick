<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\MimirStream;
use App\Models\Stream;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminEventController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('admin.events.create');
    }

    public function create(): View
    {
        $sections = OperatorWorkspaceController::sections();

        return view('admin-event-create', [
            'section' => 'admin-event-create',
            'sections' => $sections,
            'current' => $sections['admin-event-create'],
            'eventStreams' => Stream::query()->orderBy('name')->get(['id', 'name', 'protocol', 'url']),
            'receivedMp4s' => MimirStream::query()->whereNotNull('url')->where('url', 'like', '%.mp4%')->latest('id')->limit(30)->get(['mimir_id', 'url']),
            'receivedHls' => MimirStream::query()->whereNotNull('playlist_url')->latest('id')->limit(30)->get(['mimir_id', 'playlist_url']),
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
