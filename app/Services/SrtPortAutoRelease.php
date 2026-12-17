<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Stream;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SrtPortAutoRelease
{
    private const SIGNAL_QUIET_SECONDS = 15 * 60;

    public function __construct(
        private readonly SrtPortMonitor $monitor,
        private readonly SrtDvrManager $dvr,
    ) {}

    /** @return array{recordings_stopped: int, ports_released: int, recording_ports: array<int, int>, released_ports: array<int, int>} */
    public function run(bool $dryRun = false): array
    {
        $feeds = $this->monitor->statuses();
        $streams = Stream::query()->where('protocol', 'srt')->get(['id', 'name', 'protocol', 'url', 'updated_at'])
            ->keyBy(fn (Stream $stream): ?string => $stream->srtPath());
        $events = Event::query()
            ->whereIn('streamcut_stream_id', $streams->pluck('id'))
            ->where('kickoff_at', '>=', now()->subDays(2))
            ->orderByDesc('kickoff_at')->orderByDesc('id')
            ->get(['id', 'streamcut_stream_id', 'streamcut_start_job_id', 'streamcut_started_at', 'kickoff_at'])
            ->unique('streamcut_stream_id')->keyBy('streamcut_stream_id');
        $jobs = DB::table('streamcut_jobs')->whereIn('id', $events->pluck('streamcut_start_job_id')->filter())
            ->get(['id', 'event_id', 'status'])->keyBy('id');
        $recordingsStopped = 0;
        $portsReleased = 0;
        $recordingPorts = [];
        $releasedPorts = [];

        foreach ($feeds as $feed) {
            $port = (int) ($feed['port'] ?? 0);
            if (! isset(SrtPortMonitor::FEEDS[$port]) || ! $this->quiet($feed)) {
                continue;
            }

            $stream = $streams->get(SrtPortMonitor::FEEDS[$port]['path']);
            $event = $stream ? $events->get($stream->id) : null;
            $job = $event ? $jobs->get($event->streamcut_start_job_id) : null;
            if (! $stream || ! $event || ! $event->streamcut_started_at
                || $stream->updated_at?->greaterThan($event->streamcut_started_at)
                || ! $job || (int) $job->event_id !== $event->id || $job->status !== 'done'
                || Cache::get($this->releaseKey($port)) === $job->id) {
                continue;
            }

            $overview = $feed['dvr'] ?? [];
            $activeSession = $overview['active_session'] ?? null;
            try {
                if (is_array($activeSession)) {
                    if (($activeSession['title'] ?? null) !== $stream->name || ($activeSession['seconds'] ?? 0) <= 0) {
                        continue;
                    }

                    if (! $dryRun) {
                        $this->dvr->stop($port);
                        Log::info('srt_port.auto_recording_stopped', ['port' => $port, 'event_id' => $event->id]);
                    }
                    $recordingsStopped++;
                    $recordingPorts[] = $port;

                    continue;
                }

                $archive = collect($overview['archives'] ?? [])->first(function (array $archive) use ($stream, $event): bool {
                    $startedAt = isset($archive['started_at']) ? strtotime((string) $archive['started_at']) : false;

                    return ($archive['title'] ?? null) === $stream->name
                        && ! empty($archive['stopped_at'])
                        && ($archive['seconds'] ?? 0) > 0
                        && $startedAt !== false
                        && $startedAt >= $event->kickoff_at->copy()->subHours(6)->getTimestamp()
                        && strtotime((string) $archive['stopped_at']) >= $event->streamcut_started_at->getTimestamp()
                        && (($archive['destination'] ?? 'local') !== 'storage_box' || ($archive['sync_state'] ?? null) === 'complete');
                });
                if ($archive === null) {
                    continue;
                }

                $freshFeed = collect($this->monitor->statuses())->firstWhere('port', $port);
                if (! is_array($freshFeed) || ! $this->quiet($freshFeed)) {
                    continue;
                }

                if (! $dryRun) {
                    $this->monitor->switchMode($port, 'closed');
                    Cache::forever($this->releaseKey($port), $job->id);
                    Log::info('srt_port.auto_released', ['port' => $port, 'event_id' => $event->id, 'job_id' => $job->id]);
                }
                $portsReleased++;
                $releasedPorts[] = $port;
            } catch (RuntimeException $exception) {
                Log::warning('srt_port.auto_release_failed', ['port' => $port, 'event_id' => $event->id, 'reason' => $exception->getMessage()]);
            }
        }

        return [
            'recordings_stopped' => $recordingsStopped,
            'ports_released' => $portsReleased,
            'recording_ports' => $recordingPorts,
            'released_ports' => $releasedPorts,
        ];
    }

    /** @param array<string, mixed> $feed */
    private function quiet(array $feed): bool
    {
        return in_array($feed['mode'] ?? null, ['streamid', 'plain'], true)
            && ($feed['receiving'] ?? null) === false
            && is_int($feed['last_preview_epoch'] ?? null)
            && $feed['last_preview_epoch'] <= CarbonImmutable::now('UTC')->getTimestamp() - self::SIGNAL_QUIET_SECONDS;
    }

    private function releaseKey(int $port): string
    {
        return 'srt-port-auto-released-'.$port;
    }
}
