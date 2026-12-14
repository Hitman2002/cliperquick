<?php

namespace Database\Seeders;

use App\EventStatus;
use App\Models\Event;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LiveMonitoringDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $managers = [];
        foreach (range(1, 3) as $number) {
            $managers[] = User::query()->firstOrCreate(
                ['email' => "live.demo{$number}@kliper.test"],
                ['name' => fake()->name(), 'role' => 'live_manager', 'password' => 'Password123!'],
            );
        }

        $streamOwner = User::query()->where('email', 'live@admin.com')->first() ?? $managers[0];
        $sources = [
            ['name' => 'Demo 1 - Big Buck Bunny', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8'],
            ['name' => 'Demo 2 - Tears of Steel', 'url' => 'https://demo.unified-streaming.com/k8s/features/stable/video/tears-of-steel/tears-of-steel.mp4/.m3u8'],
            ['name' => 'Demo 3 - Angel One', 'url' => 'https://storage.googleapis.com/shaka-demo-assets/angel-one-hls/hls.m3u8'],
            ['name' => 'Demo 4 - HLS Test Pattern', 'url' => 'https://dodocast.com/assets/hls-streams/ts/master.m3u8'],
            ['name' => 'Demo 5 - ARTE China', 'url' => 'https://test-streams.mux.dev/test_001/stream.m3u8'],
            ['name' => 'Demo 6 - DK Turntable', 'url' => 'https://test-streams.mux.dev/pts_shift/master.m3u8'],
            ['name' => 'Demo 7 - Ad Insertion', 'url' => 'https://test-streams.mux.dev/dai-discontinuity-deltatre/manifest.m3u8'],
            ['name' => 'Demo 8 - Captions', 'url' => 'https://playertest.longtailvideo.com/adaptive/captions/playlist.m3u8'],
        ];

        $streams = [];
        foreach ($sources as $source) {
            $streams[] = Stream::query()->firstOrCreate(
                ['protocol' => 'hls', 'url' => $source['url']],
                ['user_id' => $streamOwner->id, 'name' => $source['name']],
            );
        }

        $matches = [
            ['Srbija', 'Španija'],
            ['Francuska', 'Nemačka'],
            ['Engleska', 'Italija'],
            ['Portugal', 'Holandija'],
            ['Brazil', 'Argentina'],
            ['Hrvatska', 'Belgija'],
            ['Maroko', 'Švajcarska'],
            ['Japan', 'Južna Koreja'],
        ];

        $events = [];
        foreach ($matches as $index => [$homeTeam, $awayTeam]) {
            $stream = $streams[$index];
            $event = Event::query()->firstOrCreate(
                ['competition' => 'LiveMonitoring Demo', 'home_team' => $homeTeam, 'away_team' => $awayTeam],
                [
                    'status' => EventStatus::Live,
                    'kickoff_at' => now()->subMinutes(($index + 1) * 5),
                    'stream_id' => $stream->id,
                    'stream_url' => $stream->url,
                ],
            );

            if ($index >= 4 && $event->stream_id === $streams[$index - 4]->id && $event->stream_url === $streams[$index - 4]->url) {
                $event->update(['stream_id' => $stream->id, 'stream_url' => $stream->url]);
            }

            $events[] = $event;
        }

        if (! DB::table('live_monitor_assignments')->exists()) {
            $assignments = [];
            foreach (array_slice($events, 0, 4) as $index => $event) {
                $assignments[$event->id] = ['slot' => $index + 1];
            }

            $managers[0]->liveMonitoringEvents()->sync($assignments);
        }
    }
}
