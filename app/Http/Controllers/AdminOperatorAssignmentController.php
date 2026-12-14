<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminOperatorAssignmentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'operator_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['operator', 'stream_operator']))],
            'event_ids' => ['required', 'array', 'min:1', 'max:100'],
            'event_ids.*' => ['required', 'integer', 'distinct', Rule::exists('events', 'id')],
        ]);

        $eventIds = array_map('intval', $data['event_ids']);
        $operatorId = (int) $data['operator_id'];

        DB::transaction(function () use ($eventIds, $operatorId): void {
            Event::query()->whereKey($eventIds)->lockForUpdate()->get(['id']);
            DB::table('event_user')->whereIn('event_id', $eventIds)->delete();
            User::query()->whereIn('allowed_event_id', $eventIds)->update(['allowed_event_id' => null]);
            DB::table('event_user')->insert(array_map(
                fn (int $eventId): array => ['user_id' => $operatorId, 'event_id' => $eventId],
                $eventIds,
            ));
        });

        return back()->with('status', 'Izabrani eventi su dodeljeni operatoru.')->with('assignment_saved', true);
    }
}
