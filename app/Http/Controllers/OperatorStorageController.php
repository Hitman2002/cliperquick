<?php

namespace App\Http\Controllers;

use App\ClipStatus;
use App\ClipType;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperatorStorageController extends Controller
{
    public function show(Request $request, Event $event): View
    {
        abort_unless($event->clips()->where('status', ClipStatus::Approved)->mainReplayOrManual()->exists(), 404);

        $filters = [
            'search' => $request->string('search')->trim()->value() ?: null,
            'type' => $request->string('type')->trim()->value() ?: null,
            'team' => $request->string('team')->trim()->value() ?: null,
            'rating' => $request->integer('rating') ?: null,
        ];

        $clips = $event->clips()
            ->where('status', ClipStatus::Approved)
            ->mainReplayOrManual()
            ->with(['event', 'streamcutHighlight'])
            ->search($filters['search'])
            ->ofType($filters['type'])
            ->forTeam($filters['team'])
            ->minRating($filters['rating'])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $sections = OperatorWorkspaceController::sections();

        return view('operator.storage.show', [
            'event' => $event,
            'clips' => $clips,
            'filters' => $filters,
            'types' => ClipType::cases(),
            'sections' => $sections,
            'section' => 'storage-box',
            'current' => $sections['storage-box'],
        ]);
    }
}
