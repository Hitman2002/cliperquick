<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Jobs\SendMimirApprovedClip;
use App\Models\Clip;
use App\Models\Event;
use App\Models\MimirStream;
use App\Services\MimirApprovalLogger;
use App\Services\MimirProcessedSender;
use App\Sport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class MimirProcessedSenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_outgoing_payload_and_success_status_are_recorded(): void
    {
        config(['services.mimir.processed_url' => 'https://mimir.example.test/processed']);
        $logFile = tempnam(sys_get_temp_dir(), 'send_mimir_');
        config(['logging.channels.send_mimir.path' => $logFile]);
        Log::forgetChannel('send_mimir');
        Http::preventStrayRequests();
        Http::fake(['https://mimir.example.test/processed' => Http::response(['ok' => true])]);
        $payload = ['id' => 'mimir-123', 'start' => 1000, 'end' => 2500, 'hl_name' => 'TEST offside', 'hl_type' => 'offside'];

        try {
            app(MimirProcessedSender::class)->sendPayload($payload);

            $lines = array_map(fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), array_filter(explode("\n", trim(file_get_contents($logFile)))));
            $this->assertCount(2, $lines);
            $this->assertSame('mimir.send_attempt', $lines[0]['event']);
            $this->assertSame($payload, $lines[0]['payload']);
            $this->assertSame('mimir.send_confirmed', $lines[1]['event']);
            $this->assertSame($lines[0]['attempt_id'], $lines[1]['attempt_id']);
            $this->assertSame(200, $lines[1]['http_status']);
            Http::assertSentCount(1);
        } finally {
            Log::forgetChannel('send_mimir');
            @unlink($logFile);
        }
    }

    public function test_outgoing_api_error_is_recorded_with_status_without_credentials(): void
    {
        config(['services.mimir.processed_url' => 'https://mimir.example.test/processed']);
        $logFile = tempnam(sys_get_temp_dir(), 'send_mimir_');
        config(['logging.channels.send_mimir.path' => $logFile]);
        Log::forgetChannel('send_mimir');
        Http::preventStrayRequests();
        Http::fake(['https://mimir.example.test/processed' => Http::response(['error' => 'rejected'], 422)]);
        $payload = ['id' => 'mimir-123', 'start' => 1000, 'end' => 2500, 'hl_name' => 'TEST offside', 'hl_type' => 'offside'];

        try {
            try {
                app(MimirProcessedSender::class)->sendPayload($payload);
                $this->fail('API error was not propagated.');
            } catch (RequestException) {
                $lines = array_map(fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), array_filter(explode("\n", trim(file_get_contents($logFile)))));
                $this->assertCount(2, $lines);
                $this->assertSame('mimir.send_attempt', $lines[0]['event']);
                $this->assertSame($payload, $lines[0]['payload']);
                $this->assertSame('mimir.send_failed', $lines[1]['event']);
                $this->assertSame($lines[0]['attempt_id'], $lines[1]['attempt_id']);
                $this->assertSame(422, $lines[1]['http_status']);
                $this->assertArrayNotHasKey('authorization', $lines[1]);
            }
            Http::assertSentCount(1);
        } finally {
            Log::forgetChannel('send_mimir');
            @unlink($logFile);
        }
    }

    public function test_approved_clip_is_sent_to_mimir_with_cut_points(): void
    {
        config(['services.mimir.processed_url' => 'https://mimir_dev.reelquick.video/video/processed']);
        $sourceUrl = 'https://video.example.test/match.mp4';
        $event = Event::factory()->create(['stream_url' => $sourceUrl]);
        MimirStream::query()->create(['mimir_id' => 'recording-123', 'url' => $sourceUrl]);
        $clip = Clip::factory()->create([
            'event_id' => $event->id,
            'type' => ClipType::ScoreChange,
            'status' => ClipStatus::Approved,
            'player_name' => 'Test Player',
            'source_video_url' => $sourceUrl,
            'video_path' => 'approved-clips/'.$event->id.'/test.mp4',
            'cut_in_seconds' => 12,
            'cut_out_seconds' => 20,
            'duration_seconds' => 8,
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://mimir_dev.reelquick.video/video/processed' => Http::response(['ok' => true])]);

        $this->artisan('mimir:send-clip', ['clip' => $clip->id])->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://mimir_dev.reelquick.video/video/processed'
            && $request->data() === [
                'id' => 'recording-123',
                'start' => 12000,
                'end' => 20000,
                'hl_name' => 'Test Player',
                'hl_type' => 'score_change',
            ]);
    }

    public function test_mimir_payload_uses_lowercase_types(): void
    {
        $event = Event::factory()->create();

        foreach ([
            [ClipType::Kickoff, 'kickoff'],
            [ClipType::Goal, 'goal'],
            [ClipType::Penalty, 'penalty'],
            [ClipType::Foul, 'foul'],
            [ClipType::BigChance, 'big_chance'],
            [ClipType::Chance, 'chance'],
            [ClipType::Card, 'card'],
            [ClipType::Save, 'save'],
            [ClipType::DisallowedGoal, 'disallowed_goal'],
            [ClipType::ShotOffTarget, 'shot_off_target'],
            [ClipType::ShotBlocked, 'shot_blocked'],
            [ClipType::Var, 'var'],
            [ClipType::RedCard, 'red_card'],
        ] as [$type, $expected]) {
            $clip = Clip::factory()->for($event)->make([
                'type' => $type,
                'cut_in_seconds' => 12,
                'cut_out_seconds' => 20,
            ]);

            $payload = app(MimirApprovalLogger::class)->payload($clip, 'recording-123');

            $this->assertSame($expected, $payload['hl_type']);
        }
    }

    public function test_all_sport_radar_football_types_are_selectable_and_sent_verbatim(): void
    {
        $event = Event::factory()->create(['sport' => Sport::Football]);

        foreach ([
            'score_change', 'penalty_awarded', 'penalty_kick', 'penalty_missed', 'penalty_shootout',
            'red_card', 'yellow_red_card', 'possible_goal', 'shot_on_target', 'shot_saved',
            'save', 'goal_prevented_by', 'shot_off_target', 'video_assistant_referee',
            'video_assistant_referee_over', 'possible_decision_to_var', 'decision_to_var',
            'decision_to_var_over', 'canceled_decision_to_var', 'yellow_card', 'foul',
            'offside', 'corner_kick', 'free_kick', 'substitution', 'injury', 'injury_return',
            'player_back_from_injury', 'cross', 'dribble', 'tackle', 'interception', 'pass',
            'throw_in', 'goal_kick', 'match_started', 'period_start', 'break_start',
            'injury_time_shown', 'period_score', 'water_break_start', 'water_break_end',
            'match_ended',
        ] as $expectedType) {
            $type = ClipType::from($expectedType);
            $clip = Clip::factory()->for($event)->make([
                'type' => $type,
                'cut_in_seconds' => 12,
                'cut_out_seconds' => 20,
            ]);

            $this->assertContains($type, ClipType::forSport(Sport::Football));
            $this->assertSame($expectedType, app(MimirApprovalLogger::class)->payload($clip, 'recording-123')['hl_type']);
            $this->assertNotSame('', $clip->typeBadgeClasses());
        }
    }

    public function test_dry_run_does_not_send_clip_to_mimir(): void
    {
        config(['services.mimir.processed_url' => 'https://mimir.example.test/processed']);
        $sourceUrl = 'https://video.example.test/match.mp4';
        $event = Event::factory()->create(['stream_url' => $sourceUrl]);
        MimirStream::query()->create(['mimir_id' => 'recording-123', 'url' => $sourceUrl]);
        $clip = Clip::factory()->create([
            'event_id' => $event->id,
            'status' => ClipStatus::Approved,
            'source_video_url' => $sourceUrl,
            'video_path' => 'approved-clips/'.$event->id.'/test.mp4',
            'cut_in_seconds' => 12,
            'cut_out_seconds' => 20,
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://mimir.example.test/processed' => Http::response(['ok' => true])]);

        $this->artisan('mimir:send-clip', ['clip' => $clip->id, '--dry-run' => true])->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_queued_approved_clip_is_sent_to_mimir(): void
    {
        config([
            'services.mimir.processed_url' => 'https://mimir.example.test/processed',
            'services.mimir.verify_ssl' => true,
        ]);
        $sourceUrl = 'https://video.example.test/live/index.m3u8';
        $event = Event::factory()->create(['stream_url' => $sourceUrl]);
        MimirStream::query()->create(['mimir_id' => 'recording-queued', 'playlist_url' => $sourceUrl]);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Approved,
            'source_video_url' => $sourceUrl,
            'video_path' => 'approved-clips/'.$event->id.'/test.mp4',
            'cut_in_seconds' => 5,
            'cut_out_seconds' => 8,
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://mimir.example.test/processed' => Http::response(['ok' => true])]);

        app()->call([new SendMimirApprovedClip($clip->id, [
            'id' => 'recording-queued',
            'start' => 5000,
            'end' => 8000,
            'hl_name' => 'Test',
            'hl_type' => 'goal',
        ]), 'handle']);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://mimir.example.test/processed'
            && $request->data()['id'] === 'recording-queued'
            && $request->data()['start'] === 5000
            && $request->data()['end'] === 8000
            && $request->data()['hl_type'] === 'goal');
    }
}
