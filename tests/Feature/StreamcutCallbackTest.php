<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\ClipType;
use App\Exceptions\ClipArchiveException;
use App\Jobs\RecoverStreamcutHighlight;
use App\Models\Clip;
use App\Models\Event;
use App\Models\User;
use App\Services\ClipArchiveService;
use App\Services\StreamcutCallbackService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StreamcutCallbackTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-streamcut-secret-at-least-thirty-two-characters';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.streamcut.callback_secret' => self::SECRET]);
    }

    public function test_final_highlight_creates_one_pending_playable_clip_and_duplicate_is_ignored(): void
    {
        $event = Event::factory()->create([
            'home_team' => 'Ipswich Town', 'away_team' => 'Liverpool FC',
            'stream_url' => 'http://127.0.0.1:8000/live-preview/event/index.m3u8',
        ]);
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()
            ->andReturn(['path' => 'approved-clips/'.$event->id.'/streamcut/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);

        $payload = $this->payload('highlights.final', 5, [$this->highlight()]);
        $delivery = '8cd302ed-1b51-4490-a86a-dd041fa31b31';
        $this->deliver($event, $payload, $delivery)->assertStatus(202)->assertJsonPath('duplicate', false);
        $this->deliver($event, $payload, $delivery)->assertStatus(202)->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('clips', 1);
        $clip = $event->clips()->firstOrFail();
        $this->assertSame(ClipStatus::Pending, $clip->status);
        $this->assertSame(ClipType::Goal, $clip->type);
        $this->assertSame('Liverpool FC', $clip->team_name);
        $this->assertSame('Isak, Alexander', $clip->player_name);
        $this->assertSame("Isak, Alexander (LIV) 5'", $clip->highlightTitle());
        $this->assertSame('approved-clips/'.$event->id.'/streamcut/index.m3u8', $clip->video_path);
        $this->assertSame('sr:sport_event:72221244', $event->fresh()->streamcut_sport_event_id);
        $this->assertDatabaseCount('streamcut_deliveries', 1);
        $this->assertDatabaseCount('streamcut_callback_logs', 2);
        $this->assertDatabaseHas('streamcut_callback_logs', [
            'event_id' => $event->id,
            'delivery_id' => $delivery,
            'event_name' => 'highlights.final',
            'http_status' => 202,
        ]);

        $operator = User::factory()->create(['role' => 'operator']);
        Http::fake(['*' => Http::response(['data' => []])]);
        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertDontSee('Prijem od Streamcuta')
            ->assertDontSee('Primljeni highlighti čekaju video')
            ->assertDontSee($delivery);
    }

    public function test_incoming_clip_uses_synced_scoreboard_minute_without_seconds(): void
    {
        $highlight = $this->highlight();
        $event = Event::factory()->create([
            'home_team' => 'Ipswich Town',
            'away_team' => 'Liverpool FC',
            'scoreboard_sync_frame_utc' => CarbonImmutable::parse($highlight['inUtc'])->subSeconds(10),
            'scoreboard_sync_seconds' => 6070,
        ]);
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()
            ->andReturn(['path' => 'approved-clips/'.$event->id.'/scoreboard/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);

        $this->deliver($event, $this->payload('highlights.final', 1, [$highlight]), '8cd302ed-1b51-4490-a86a-dd041fa31b48')->assertStatus(202);

        $clip = $event->clips()->sole();
        $this->assertSame(101, $clip->minute);
        $this->assertSame("Isak, Alexander (LIV) 90+11'", $clip->highlightTitle());
    }

    public function test_manual_clip_title_uses_saved_scoreboard_minute_instead_of_video_position(): void
    {
        $event = Event::factory()->create(['home_team' => 'Liverpool FC']);
        $clip = Clip::factory()->for($event)->create([
            'type' => ClipType::Goal,
            'team_name' => 'Liverpool FC',
            'player_name' => 'Example Player',
            'minute' => 42,
            'cut_in_seconds' => 2400,
        ]);

        $this->assertSame("Example Player (LIV) 42'", $clip->highlightTitle());
    }

    public function test_callback_without_sportradar_id_is_accepted_for_manual_event(): void
    {
        $event = Event::factory()->create(['streamcut_sport_event_id' => null]);
        $payload = $this->payload('highlights.final', 1, [$this->highlight()]);
        $payload['match'] = ['mode' => 'live'];
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()
            ->andReturn(['path' => 'approved-clips/'.$event->id.'/manual/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);

        $this->deliver($event, $payload, '8cd302ed-1b51-4490-a86a-dd041fa31b47')->assertStatus(202);

        $this->assertDatabaseCount('clips', 1);
        $this->assertNull($event->fresh()->streamcut_sport_event_id);
    }

    public function test_out_of_order_update_cannot_revive_a_removed_highlight(): void
    {
        $event = Event::factory()->create();
        $highlight = $this->highlight(false);
        $this->deliver($event, $this->payload('highlights.replaced', 9, [], ['clip/main']), '8cd302ed-1b51-4490-a86a-dd041fa31b32')->assertStatus(202);
        $this->deliver($event, $this->payload('highlights.final', 8, [$highlight]), '8cd302ed-1b51-4490-a86a-dd041fa31b33')->assertStatus(202);

        $this->assertDatabaseCount('clips', 0);
        $this->assertDatabaseHas('streamcut_highlights', ['external_id' => 'clip/main', 'seq' => 9, 'state' => 'removed']);
    }

    public function test_final_without_utc_is_kept_for_recovery_but_does_not_create_unplayable_clip(): void
    {
        $event = Event::factory()->create();
        $this->deliver($event, $this->payload('highlights.final', 5, [$this->highlight(false)]), '8cd302ed-1b51-4490-a86a-dd041fa31b34')->assertStatus(202);

        $this->assertDatabaseCount('clips', 0);
        $this->assertDatabaseHas('streamcut_highlights', ['external_id' => 'clip/main', 'state' => 'needs_media']);
    }

    public function test_callback_rejects_timestamps_without_explicit_utc_offset(): void
    {
        $event = Event::factory()->create();
        $payload = $this->payload('highlights.final', 5, [$this->highlight()]);
        $payload['highlights'][0]['inUtc'] = '2026-11-01T17:53:19';
        $this->deliver($event, $payload, '8cd302ed-1b51-4490-a86a-dd041fa31b43')->assertStatus(422);

        $payload = $this->payload('highlights.final', 6, [$this->highlight()]);
        $payload['highlights'][0]['outUtc'] = '2026-11-01T18:53:31+01:00';
        $this->deliver($event, $payload, '8cd302ed-1b51-4490-a86a-dd041fa31b44')->assertStatus(422);

        $payload = $this->payload('job.stage', 7);
        $payload['sentAt'] = '2026-11-01T18:53:31+01:00';
        $payload['stage'] = 'live';
        $this->deliver($event, $payload, '8cd302ed-1b51-4490-a86a-dd041fa31b45')->assertStatus(422);

        $this->assertDatabaseCount('clips', 0);
        $this->assertDatabaseCount('streamcut_deliveries', 0);
    }

    public function test_final_highlight_is_archived_after_hls_catches_up(): void
    {
        Queue::fake();
        $event = Event::factory()->create();
        $attempts = 0;
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->twice()
            ->andReturnUsing(function () use (&$attempts, $event): array {
                if (++$attempts === 1) {
                    throw new ClipArchiveException('Dodatni snimak posle klipa još nije dostupan.');
                }

                return ['path' => 'approved-clips/'.$event->id.'/recovered/index.m3u8', 'cut_in' => 0, 'cut_out' => 22];
            });

        $this->deliver($event, $this->payload('highlights.final', 1, [$this->highlight()]), '8cd302ed-1b51-4490-a86a-dd041fa31b41')->assertStatus(202);
        $this->assertDatabaseCount('clips', 0);
        $this->assertDatabaseHas('streamcut_highlights', ['external_id' => 'clip/main', 'state' => 'needs_media']);

        $queuedJob = null;
        Queue::assertPushed(RecoverStreamcutHighlight::class, function (RecoverStreamcutHighlight $job) use (&$queuedJob): bool {
            $queuedJob = $job;

            return true;
        });
        $this->assertNotNull($queuedJob);
        $queuedJob->handle(app(StreamcutCallbackService::class));

        $this->assertDatabaseHas('streamcut_highlights', ['external_id' => 'clip/main', 'state' => 'final']);
        $this->assertDatabaseCount('clips', 1);
        $this->assertSame('approved-clips/'.$event->id.'/recovered/index.m3u8', $event->clips()->firstOrFail()->video_path);
    }

    public function test_callback_team_name_is_used_when_event_sides_are_reversed(): void
    {
        $event = Event::factory()->create(['home_team' => 'Liverpool', 'away_team' => 'Ipswich']);
        $highlight = $this->highlight();
        $highlight['moments'][0]['team'] = ['side' => 'home', 'name' => 'Ipswich Town'];
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()
            ->andReturn(['path' => 'approved-clips/'.$event->id.'/team/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);

        $this->deliver($event, $this->payload('highlights.final', 1, [$highlight]), '8cd302ed-1b51-4490-a86a-dd041fa31b42')->assertStatus(202);

        $this->assertSame('Ipswich Town', $event->clips()->firstOrFail()->team_name);
    }

    public function test_main_and_replay_appear_in_operator_views_while_short_stays_hidden(): void
    {
        $event = Event::factory()->create();
        $main = $this->highlight();
        $short = $this->highlight();
        $short['id'] = 'clip/short';
        $short['variant'] = 'short';
        $replay = $this->highlight();
        $replay['id'] = 'clip/replay';
        $replay['variant'] = 'replay';
        $replay['inUtc'] = now()->subSeconds(15)->toIso8601String();
        $replay['outUtc'] = now()->addSeconds(7)->toIso8601String();
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->times(3)
            ->andReturn(
                ['path' => 'approved-clips/'.$event->id.'/main/index.m3u8', 'cut_in' => 0, 'cut_out' => 22],
                ['path' => 'approved-clips/'.$event->id.'/short/index.m3u8', 'cut_in' => 0, 'cut_out' => 22],
                ['path' => 'approved-clips/'.$event->id.'/replay/index.m3u8', 'cut_in' => 0, 'cut_out' => 22],
            );

        $this->deliver($event, $this->payload('highlights.final', 1, [$main, $short, $replay]), '8cd302ed-1b51-4490-a86a-dd041fa31b46')->assertStatus(202);

        $mainClip = $event->clips()->whereHas('streamcutHighlight', fn ($query) => $query->where('variant', 'main'))->firstOrFail();
        $shortClip = $event->clips()->whereHas('streamcutHighlight', fn ($query) => $query->where('variant', 'short'))->firstOrFail();
        $replayClip = $event->clips()->whereHas('streamcutHighlight', fn ($query) => $query->where('variant', 'replay'))->firstOrFail();
        $this->assertTrue($replayClip->is_replay);
        $this->assertSame('approved-clips/'.$event->id.'/replay/index.m3u8', $replayClip->video_path);
        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignedEvents()->attach($event);
        Http::fake(['*' => Http::response(['data' => []])]);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'clipers-combo']))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->total() === 2
                && $clips->contains('id', $mainClip->id) && $clips->contains('id', $replayClip->id));
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertViewHas('timelineClips', fn ($clips) => $clips->count() === 2
                && $clips->contains('id', $mainClip->id) && $clips->contains('id', $replayClip->id));

        $mainClip->update(['status' => ClipStatus::Approved]);
        $shortClip->update(['status' => ClipStatus::Approved]);
        $replayClip->update(['status' => ClipStatus::Approved]);
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertViewHas('approvedClips', fn ($clips) => $clips->count() === 2
                && $clips->contains('id', $mainClip->id) && $clips->contains('id', $replayClip->id));
        $this->get(route('operator.workspace', ['section' => 'storage-box']))
            ->assertOk()
            ->assertViewHas('events', fn ($events) => $events->first()->approved_clips_count === 2);
        $this->get(route('operator.storage.show', $event))
            ->assertOk()
            ->assertViewHas('clips', fn ($clips) => $clips->total() === 2
                && $clips->contains('id', $mainClip->id) && $clips->contains('id', $replayClip->id));
    }

    public function test_signature_and_event_binding_are_enforced(): void
    {
        $event = Event::factory()->create(['streamcut_sport_event_id' => 'another-event']);
        $payload = $this->payload('highlights.provisional', 1, [$this->highlight(false)]);
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->call('POST', route('api.events.streamcut', $event), [], [], [], [
            'HTTP_X_STREAMCUT_EVENT' => 'highlights.provisional',
            'HTTP_X_STREAMCUT_DELIVERY' => '8cd302ed-1b51-4490-a86a-dd041fa31b35',
            'HTTP_X_STREAMCUT_TIMESTAMP' => (string) time(),
            'HTTP_X_STREAMCUT_SIGNATURE' => 'sha256='.str_repeat('0', 64),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(401);
        $this->assertDatabaseCount('streamcut_callback_logs', 0);

        $this->deliver($event, $payload, '8cd302ed-1b51-4490-a86a-dd041fa31b35')->assertStatus(409);
        $this->assertDatabaseCount('streamcut_deliveries', 0);
        $this->assertDatabaseHas('streamcut_callback_logs', [
            'event_id' => $event->id,
            'http_status' => 409,
        ]);
    }

    public function test_signed_invalid_json_is_visible_in_callback_log(): void
    {
        $event = Event::factory()->create();
        $body = '{invalid json';
        $timestamp = (string) time();

        $this->call('POST', route('api.events.streamcut', $event), [], [], [], [
            'HTTP_X_STREAMCUT_EVENT' => 'highlights.final',
            'HTTP_X_STREAMCUT_DELIVERY' => '8cd302ed-1b51-4490-a86a-dd041fa31b40',
            'HTTP_X_STREAMCUT_TIMESTAMP' => $timestamp,
            'HTTP_X_STREAMCUT_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(400);

        $this->assertDatabaseHas('streamcut_callback_logs', [
            'event_id' => $event->id,
            'payload' => $body,
            'http_status' => 400,
        ]);
    }

    public function test_done_snapshot_preserves_an_approved_clip_without_archiving_again(): void
    {
        $event = Event::factory()->create();
        $highlight = $this->highlight();
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()->andReturn(['path' => 'approved-clips/'.$event->id.'/final/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);

        $this->deliver($event, $this->payload('highlights.final', 5, [$highlight]), '8cd302ed-1b51-4490-a86a-dd041fa31b36')->assertStatus(202);
        $clip = $event->clips()->firstOrFail();
        $clip->update(['status' => ClipStatus::Approved]);

        $done = $this->payload('job.done', 8, [$highlight]);
        $done['stage'] = 'live';
        $done['status'] = 'done';
        $this->deliver($event, $done, '8cd302ed-1b51-4490-a86a-dd041fa31b37')->assertStatus(202);

        $this->assertSame(ClipStatus::Approved, $clip->fresh()->status);
        $this->assertDatabaseCount('clips', 1);
    }

    public function test_replay_waits_for_main_context_and_then_inherits_its_metadata(): void
    {
        $event = Event::factory()->create(['away_team' => 'Liverpool FC']);
        $replay = $this->highlight();
        $replay['id'] = 'clip/replay-1';
        $replay['variant'] = 'replay';
        unset($replay['moments']);

        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->twice()->andReturn(['path' => 'approved-clips/'.$event->id.'/video/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);
        $this->deliver($event, $this->payload('highlights.final', 6, [$replay]), '8cd302ed-1b51-4490-a86a-dd041fa31b38')->assertStatus(202);
        $this->assertDatabaseHas('streamcut_highlights', ['external_id' => 'clip/replay-1', 'state' => 'awaiting_context']);
        $this->assertDatabaseCount('clips', 0);

        $this->deliver($event, $this->payload('highlights.final', 5, [$this->highlight()]), '8cd302ed-1b51-4490-a86a-dd041fa31b39')->assertStatus(202);
        $this->assertDatabaseCount('clips', 2);
        $replayClip = $event->clips()->where('is_replay', true)->firstOrFail();
        $this->assertSame('Isak, Alexander', $replayClip->player_name);
        $this->assertSame('Liverpool FC', $replayClip->team_name);
    }

    /** @param array<int, array<string, mixed>> $highlights
     * @param  array<int, string>  $removed
     * @return array<string, mixed>
     */
    private function payload(string $name, int $seq, array $highlights = [], array $removed = []): array
    {
        return [
            'event' => $name, 'jobId' => '6d9e693cc1c14dfb', 'seq' => $seq,
            'sentAt' => now()->toIso8601String(),
            'match' => ['sportEventId' => 'sr:sport_event:72221244'],
            'highlights' => $highlights, 'removed' => $removed,
        ];
    }

    /** @return array<string, mixed> */
    private function highlight(bool $withUtc = true): array
    {
        $highlight = [
            'id' => 'clip/main', 'groupId' => 'goal-1', 'variant' => 'main',
            'inSec' => 1250.68, 'outSec' => 1272.68, 'score' => 1,
            'moments' => [[
                'kind' => 'goal', 'clock' => '5:59', 'final' => true,
                'team' => ['side' => 'away'],
                'players' => [['name' => 'Isak, Alexander']],
                'scoreAfter' => ['home' => 0, 'away' => 1],
            ]],
        ];
        if ($withUtc) {
            $highlight['inUtc'] = now()->subSeconds(22)->toIso8601String();
            $highlight['outUtc'] = now()->toIso8601String();
        }

        return $highlight;
    }

    /** @param array<string, mixed> $payload */
    private function deliver(Event $event, array $payload, string $delivery): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();

        return $this->call('POST', route('api.events.streamcut', $event), [], [], [], [
            'HTTP_X_STREAMCUT_EVENT' => $payload['event'],
            'HTTP_X_STREAMCUT_DELIVERY' => $delivery,
            'HTTP_X_STREAMCUT_TIMESTAMP' => $timestamp,
            'HTTP_X_STREAMCUT_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }
}
