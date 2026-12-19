<?php

namespace App\Http\Middleware;

use App\Models\Clip;
use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOperatorEventAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $routeName = $request->route()?->getName();

        if ($user?->role === 'live_manager') {
            abort_unless(in_array($routeName, [
                'operator.live-monitoring.clips',
                'operator.live-monitoring.channels',
                'operator.live-monitoring.channels.status',
            ], true)
                || ($routeName === 'operator.workspace'
                    && in_array($request->route('section'), ['live-monitoring', 'profile'], true)), 404);

            return $next($request);
        }

        abort_if($routeName === 'operator.events.store' && $user?->role !== 'admin', 404);

        if ($user?->role === 'admin') {
            return $next($request);
        }

        $allowedEventIds = $user?->allowedEventIds() ?? [];

        if (! $user?->hasEventRestriction()) {
            return $next($request);
        }

        abort_if(in_array($request->route()?->getName(), [
            'operator.settings.mimir-test-mode.update',
        ], true), 404);

        $event = $request->route('event');
        if ($event !== null) {
            abort_unless(in_array((int) ($event instanceof Event ? $event->getKey() : $event), $allowedEventIds, true), 404);
        }

        $clip = $request->route('clip');
        if ($clip !== null) {
            $clipBelongsToEvent = $clip instanceof Clip
                ? in_array($clip->event_id, $allowedEventIds, true)
                : Clip::query()->whereKey($clip)->whereIn('event_id', $allowedEventIds)->exists();

            abort_unless($clipBelongsToEvent, 404);
        }

        return $next($request);
    }
}
