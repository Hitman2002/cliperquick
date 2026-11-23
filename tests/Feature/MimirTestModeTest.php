<?php

namespace Tests\Feature;

use App\ClipType;
use App\Jobs\SendMimirTestHighlights;
use App\Models\MimirStream;
use App\Models\User;
use App\Services\MimirTestMode;
use App\Services\MimirTestVideo;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

class MimirTestModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        $this->withToken(config('services.mimir.api_key'));
    }

    public function test_settings_show_disabled_mode_and_operator_can_enable_it(): void
    {
        config(['services.mimir.processed_url' => 'https://mimir.example.test/processed']);
        $operator = User::factory()->create(['role' => 'operator']);
        $this->actingAs($operator)->get('/operator/settings')->assertOk()
            ->assertSee('Uključi test režim')->assertSee('Settings');

        $this->patch('/operator/settings/mimir-test-mode', ['enabled' => '1'])
            ->assertRedirect('/operator/settings')->assertSessionHas('status', 'Mimir test režim je uključen.');

        $this->assertDatabaseHas('mimir_test_settings', ['id' => 1, 'enabled' => true]);
        $this->get('/operator/settings')->assertOk()->assertSee('Isključi test režim');
    }

    public function test_operator_can_disable_mode_even_when_api_url_is_missing(): void
    {
        app(MimirTestMode::class)->setEnabled(true);
        config(['services.mimir.processed_url' => null]);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->patch('/operator/settings/mimir-test-mode', ['enabled' => '0'])
            ->assertRedirect('/operator/settings');

        $this->assertDatabaseHas('mimir_test_settings', ['id' => 1, 'enabled' => false]);
    }

    public function test_guest_cannot_change_global_mode(): void
    {
        $this->patchJson('/operator/settings/mimir-test-mode', ['enabled' => true])->assertUnauthorized();

        $this->assertDatabaseHas('mimir_test_settings', ['id' => 1, 'enabled' => false]);
    }

    public function test_non_operator_cannot_change_global_mode(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patchJson('/operator/settings/mimir-test-mode', ['enabled' => true])->assertForbidden();

        $this->assertDatabaseHas('mimir_test_settings', ['id' => 1, 'enabled' => false]);
    }

    public function test_invalid_toggle_returns_422_without_changing_mode(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->patchJson('/operator/settings/mimir-test-mode', ['enabled' => 'yes'])
            ->assertUnprocessable()->assertJsonValidationErrors('enabled');

        $this->assertDatabaseHas('mimir_test_settings', ['id' => 1, 'enabled' => false]);
    }

    public function test_missing_api_url_prevents_enabling_mode_with_422(): void
    {
        config(['services.mimir.processed_url' => null]);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->patchJson('/operator/settings/mimir-test-mode', ['enabled' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('enabled');

        $this->assertDatabaseHas('mimir_test_settings', ['id' => 1, 'enabled' => false]);
    }

    public function test_disabled_mode_accepts_mp4_without_queuing_test_events(): void
    {
        Queue::fake([SendMimirTestHighlights::class]);

        $this->postJson('/api/mimir_stream', ['ID' => 42, 'URL' => 'https://video.example.test/match.mp4', 'Segments' => []])
            ->assertAccepted()->assertJsonPath('ID', 42);

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('mimir_streams', ['mimir_id' => '42', 'test_status' => null]);
    }

    public function test_repeated_mp4_callback_queues_one_job_and_preserves_original_video(): void
    {
        app(MimirTestMode::class)->setEnabled(true);
        Queue::fake([SendMimirTestHighlights::class]);
        $url = 'https://video.example.test/match.MP4?token=test';

        $this->postJson('/api/mimir_stream', ['ID' => 'mimir-42', 'URL' => $url, 'Segments' => []])->assertAccepted();
        $this->postJson('/api/mimir_stream', ['ID' => 'mimir-42', 'URL' => 'https://video.example.test/new.mp4', 'Segments' => []])->assertAccepted();

        $recording = MimirStream::query()->where('mimir_id', 'mimir-42')->sole();
        Queue::assertPushed(SendMimirTestHighlights::class, 1);
        Queue::assertPushedOn('mimir-test', SendMimirTestHighlights::class, fn ($job): bool => $job->recordingId === $recording->id);
        $this->assertSame($url, $recording->test_source_url);
    }

    public function test_non_mp4_callback_does_not_queue_test_events(): void
    {
        app(MimirTestMode::class)->setEnabled(true);
        Queue::fake([SendMimirTestHighlights::class]);

        $this->postJson('/api/mimir_stream', ['ID' => 'hls-42', 'URL' => 'https://video.example.test/live.m3u8', 'Segments' => []])->assertAccepted();

        Queue::assertNothingPushed();
    }

    public function test_measured_video_sends_twenty_distinct_non_overlapping_events_with_original_id_in_milliseconds(): void
    {
        $recording = $this->queuedRecording();
        Process::fake(['*' => Process::result(output: '{"format":{"duration":"60.1239"},"streams":[{"codec_type":"video"}]}')]);
        Http::fake(['https://mimir.example.test/processed' => Http::response(['ok' => true])]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        Http::assertSentCount(20);
        $recording->refresh();
        $this->assertSame(60123, $recording->test_duration_ms);
        $this->assertSame('completed', $recording->test_status);
        $types = collect($recording->test_highlights)->pluck('payload.hl_type')->all();
        $this->assertCount(20, array_unique($types));
        $previousEnd = 0;
        foreach ($recording->test_highlights as $highlight) {
            $payload = $highlight['payload'];
            $this->assertContains(ClipType::from($payload['hl_type']), ClipType::forMimirTest());
            $this->assertSame(['id', 'start', 'end', 'hl_name', 'hl_type'], array_keys($payload));
            $this->assertSame('original-mimir-id', $payload['id']);
            $this->assertGreaterThan($previousEnd, $payload['start']);
            $this->assertGreaterThan($payload['start'], $payload['end']);
            $this->assertLessThanOrEqual(60123, $payload['end']);
            $this->assertStringStartsWith('TEST ', $payload['hl_name']);
            $this->assertTrue($highlight['sent']);
            Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
                && $request->url() === 'https://mimir.example.test/processed' && $request->data() === $payload);
            $previousEnd = $payload['end'];
        }
        Process::assertRan(fn ($process): bool => $process->command[0] === 'ffprobe'
            && end($process->command) === $recording->test_source_url);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        Http::assertSentCount(20);

        $operator = User::factory()->create(['role' => 'operator']);
        $this->actingAs($operator)->get('/operator/settings')->assertOk()->assertSee('Poslato 20/20');
    }

    #[DataProvider('videoDurations')]
    public function test_random_intervals_fit_even_short_videos(int $duration): void
    {
        $video = new MimirTestVideo(new Randomizer(new Mt19937(42)));

        $highlights = $video->highlights('short-video', $duration);

        $this->assertCount(20, $highlights);
        $previousEnd = 0;
        foreach ($highlights as $highlight) {
            $this->assertGreaterThan($previousEnd, $highlight['payload']['start']);
            $this->assertGreaterThan($highlight['payload']['start'], $highlight['payload']['end']);
            $this->assertLessThanOrEqual($duration, $highlight['payload']['end']);
            $previousEnd = $highlight['payload']['end'];
        }
    }

    public static function videoDurations(): array
    {
        return ['minimum' => [60], 'subsecond' => [999], 'short' => [59001], 'full match' => [5_400_000]];
    }

    public function test_ten_second_video_has_randomized_lengths_and_positions(): void
    {
        $firstVideo = new MimirTestVideo(new Randomizer(new Mt19937(42)));
        $secondVideo = new MimirTestVideo(new Randomizer(new Mt19937(43)));

        $firstHighlights = $firstVideo->highlights('short-video', 10000);
        $secondHighlights = $secondVideo->highlights('short-video', 10000);

        $lengths = static fn (array $highlight): int => $highlight['payload']['end'] - $highlight['payload']['start'];
        $this->assertNotSame(array_map($lengths, $firstHighlights), array_map($lengths, $secondHighlights));
        $this->assertNotSame(array_column(array_column($firstHighlights, 'payload'), 'start'), array_column(array_column($secondHighlights, 'payload'), 'start'));
    }

    #[DataProvider('invalidVideos')]
    public function test_unmeasurable_or_non_video_source_sends_nothing(string $output): void
    {
        $recording = $this->queuedRecording();
        Process::fake(['*' => Process::result(output: $output)]);
        Http::fake(['https://mimir.example.test/processed' => Http::response()]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        $this->assertSame('failed', $recording->fresh()->test_status);
        $this->assertNull($recording->fresh()->test_highlights);
        Http::assertNothingSent();
    }

    public static function invalidVideos(): array
    {
        return [
            'invalid JSON' => ['invalid'],
            'no duration' => ['{"streams":[{"codec_type":"video"}]}'],
            'too short' => ['{"format":{"duration":"0.05"},"streams":[{"codec_type":"video"}]}'],
            'audio only' => ['{"format":{"duration":"60"},"streams":[{"codec_type":"audio"}]}'],
        ];
    }

    public function test_unapproved_domain_fails_without_probing_or_sending(): void
    {
        $recording = $this->queuedRecording();
        $recording->forceFill(['test_source_url' => 'https://internal.example.test/secret.mp4'])->save();
        Process::fake();
        Http::fake(['https://mimir.example.test/processed' => Http::response()]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        $this->assertSame('failed', $recording->fresh()->test_status);
        Process::assertNothingRan();
        Http::assertNothingSent();
    }

    public function test_additional_mimir_production_bucket_is_measured_and_sent(): void
    {
        $allowedHosts = config('services.mimir.mp4_hosts');
        $recording = $this->queuedRecording();
        config(['services.mimir.mp4_hosts' => $allowedHosts]);
        $recording->forceFill(['test_source_url' => 'https://mb10-mimir-prods-generated-media.s3.eu-west-1.amazonaws.com/match.mp4'])->save();
        Process::fake(['*' => Process::result(output: '{"format":{"duration":"60"},"streams":[{"codec_type":"video"}]}')]);
        Http::fake(['https://mimir.example.test/processed' => Http::response(['ok' => true])]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        $this->assertSame('completed', $recording->fresh()->test_status);
        $this->assertSame(60000, $recording->fresh()->test_duration_ms);
        Http::assertSentCount(20);
    }

    public function test_failed_probe_sends_nothing_and_records_error(): void
    {
        $recording = $this->queuedRecording();
        Process::fake(['*' => Process::result(errorOutput: 'Unavailable', exitCode: 1)]);
        Http::fake(['https://mimir.example.test/processed' => Http::response()]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        $this->assertSame('failed', $recording->fresh()->test_status);
        $this->assertNotNull($recording->fresh()->test_error);
        Http::assertNothingSent();
    }

    public function test_connection_failure_is_recorded_without_automatic_resending(): void
    {
        $recording = $this->queuedRecording();
        Process::fake(['*' => Process::result(output: '{"format":{"duration":"60"},"streams":[{"codec_type":"video"}]}')]);
        Http::fake(['https://mimir.example.test/processed' => Http::failedConnection()]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        $this->assertSame('failed', $recording->fresh()->test_status);
        $this->assertSame(0, count(array_filter($recording->fresh()->test_highlights, fn (array $highlight): bool => $highlight['sent'])));
        $this->assertCount(20, $recording->fresh()->test_highlights);
        $this->assertSame('Slanje nije potvrđeno; nema automatskog ponavljanja.', $recording->fresh()->test_highlights[0]['error']);
    }

    public function test_disabled_mode_cancels_queued_job_without_probing_or_sending(): void
    {
        $recording = $this->queuedRecording();
        app(MimirTestMode::class)->setEnabled(false);
        Process::fake();
        Http::fake(['https://mimir.example.test/processed' => Http::response()]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        $this->assertSame('cancelled', $recording->fresh()->test_status);
        Process::assertNothingRan();
        Http::assertNothingSent();
    }

    public function test_disabling_after_first_send_stops_remaining_events(): void
    {
        $recording = $this->queuedRecording();
        Process::fake(['*' => Process::result(output: '{"format":{"duration":"60"},"streams":[{"codec_type":"video"}]}')]);
        Http::fake(['https://mimir.example.test/processed' => function (): PromiseInterface {
            app(MimirTestMode::class)->setEnabled(false);

            return Http::response(['ok' => true]);
        }]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        Http::assertSentCount(1);
        $this->assertSame('cancelled', $recording->fresh()->test_status);
        $this->assertSame(1, count(array_filter($recording->fresh()->test_highlights, fn (array $highlight): bool => $highlight['sent'])));
        $this->assertCount(20, $recording->fresh()->test_highlights);
    }

    public function test_api_failure_is_recorded_other_events_are_attempted_and_replayed_job_sends_nothing(): void
    {
        $recording = $this->queuedRecording();
        Process::fake(['*' => Process::result(output: '{"format":{"duration":"60"},"streams":[{"codec_type":"video"}]}')]);
        $attempt = 0;
        Http::fake(['https://mimir.example.test/processed' => function () use (&$attempt) {
            $attempt++;

            return Http::response(['ok' => $attempt > 1], $attempt === 1 ? 500 : 200);
        }]);

        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);
        app()->call([new SendMimirTestHighlights($recording->id), 'handle']);

        Http::assertSentCount(20);
        $this->assertSame('failed', $recording->fresh()->test_status);
        $this->assertSame(19, count(array_filter($recording->fresh()->test_highlights, fn (array $highlight): bool => $highlight['sent'])));
        $this->assertSame('API je vratio HTTP 500.', $recording->fresh()->test_highlights[0]['error']);
    }

    private function queuedRecording(): MimirStream
    {
        config([
            'services.mimir.mp4_hosts' => ['video.example.test'],
            'services.mimir.processed_url' => 'https://mimir.example.test/processed',
        ]);
        app(MimirTestMode::class)->setEnabled(true);
        $this->instance(MimirTestVideo::class, new MimirTestVideo(new Randomizer(new Mt19937(42))));

        $recording = MimirStream::query()->create(['mimir_id' => 'original-mimir-id', 'url' => 'https://video.example.test/match.mp4']);
        $recording->forceFill(['test_status' => 'queued', 'test_source_url' => $recording->url])->save();

        return $recording;
    }
}
