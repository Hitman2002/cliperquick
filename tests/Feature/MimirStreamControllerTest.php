<?php

namespace Tests\Feature;

use App\Models\MimirStream;
use App\Services\MimirSegmentDownloader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class MimirStreamControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        $this->withToken(config('services.mimir.api_key'));
    }

    public function test_authenticated_endpoint_logs_payload_and_returns_202(): void
    {
        $payload = [
            'ID' => 42,
            'URL' => 'https://example.com/recording.mp4',
            'Segments' => [
                ['segmentid' => 'segmentid1', 'urlsegment' => 'https://example.com/segment1.mp4'],
            ],
            'metadata' => ['note' => 'Ceo JSON, uključujući dodatna polja.'],
        ];
        $body = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $response = $this->call('POST', '/api/mimir_stream', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.config('services.mimir.api_key'),
        ], $body);

        $response->assertStatus(202)->assertJsonPath('received', true)->assertJsonPath('ID', 42);
        Log::shouldHaveReceived('channel')->twice()->with('mimir_stream');
        Log::shouldHaveReceived('info')->with('mimir_stream.received', ['body' => $body, 'ip' => '127.0.0.1'])->once();
        Log::shouldHaveReceived('info')->with('mimir_stream.accepted', [
            'id' => '42', 'http_status' => 202, 'segment_count' => 0,
        ])->once();
        $this->assertDatabaseHas('mimir_streams', ['mimir_id' => '42', 'url' => $payload['URL']]);
    }

    public function test_full_json_is_written_to_its_own_log_when_general_logging_requires_warnings(): void
    {
        $logBase = tempnam(sys_get_temp_dir(), 'mimir-json-');
        config([
            'logging.channels.single.level' => 'warning',
            'logging.channels.mimir_stream.path' => $logBase.'.log',
        ]);
        $body = "{\n  \"URL\": null,\n  \"Segments\": [],\n  \"metadata\": {\"note\": \"Ceo JSON\", \"nested\": [1, true, null]}\n}";

        try {
            $response = $this->call('POST', '/api/mimir_stream', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.config('services.mimir.api_key'),
            ], $body);

            $response->assertStatus(422)->assertJsonValidationErrors('ID');
            $logFiles = glob($logBase.'-*.log');
            $this->assertSame(1, count($logFiles));
            $record = trim(File::get($logFiles[0]));
            $this->assertStringNotContainsString("\n", $record);
            $context = json_decode(explode('mimir_stream.received ', $record, 2)[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($body, $context['body']);
        } finally {
            Log::channel('mimir_stream')->getLogger()->close();
            Log::forgetChannel('mimir_stream');
            File::delete([$logBase, ...glob($logBase.'-*.log')]);
        }
    }

    public function test_missing_url_returns_422(): void
    {
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $response = $this->postJson('/api/mimir_stream', ['ID' => 'match-1', 'Segments' => []]);

        $response->assertStatus(422)->assertJsonValidationErrors('URL');
    }

    public function test_null_url_is_accepted(): void
    {
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $response = $this->postJson('/api/mimir_stream', [
            'ID' => 'match-2',
            'URL' => null,
            'event_start' => '',
            'Segments' => [],
        ]);

        $response->assertStatus(202)->assertJsonPath('received', true)->assertJsonPath('ID', 'match-2');
        $this->assertNull(MimirStream::query()->where('mimir_id', 'match-2')->firstOrFail()->url);
        $this->assertNull(MimirStream::query()->where('mimir_id', 'match-2')->firstOrFail()->event_start);
    }

    public function test_event_start_must_be_a_utc_timestamp(): void
    {
        $this->postJson('/api/mimir_stream', [
            'ID' => 'bad-utc', 'URL' => null, 'Segments' => [],
            'event_start' => '2026-11-03T15:30:00.000+01:00',
        ])->assertStatus(422)->assertJsonValidationErrors('event_start');

        $this->assertDatabaseMissing('mimir_streams', ['mimir_id' => 'bad-utc']);
    }

    public function test_event_start_accepts_utc_seconds_and_normalizes_milliseconds(): void
    {
        $this->postJson('/api/mimir_stream', [
            'ID' => 'utc-seconds', 'URL' => null, 'Segments' => [],
            'event_start' => '2026-11-05T07:07:33Z',
        ])->assertAccepted();

        $this->assertSame(
            '2026-11-05T07:07:33.000Z',
            MimirStream::query()->where('mimir_id', 'utc-seconds')->value('event_start'),
        );
    }

    public function test_malformed_json_is_logged_and_returns_400(): void
    {
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $response = $this->call('POST', '/api/mimir_stream', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.config('services.mimir.api_key'),
        ], '{"ID":');

        $response->assertStatus(400)->assertJsonPath('message', 'Neispravan JSON.');
        Log::shouldHaveReceived('warning')->once()->with('mimir_stream.invalid_json', ['body' => '{"ID":']);
    }

    public function test_ts_batches_extend_one_playlist_and_ignore_repeated_segments(): void
    {
        $recordingId = 'test-ts-batches';
        $directory = public_path('live-preview/mimir-'.substr(hash('sha256', $recordingId), 0, 24));
        $this->mock(MimirSegmentDownloader::class, function ($mock): void {
            $mock->shouldReceive('downloadMany')->twice()->andReturnUsing(function (array $requests): array {
                $timings = [];
                foreach ($requests as $request) {
                    File::put($request['path'], 'test transport stream bytes');
                    $timings[$request['id']] = ['duration' => 2.0, 'start_time' => 1.4 + $request['id'] * 2];
                }

                return $timings;
            });
            $mock->shouldReceive('probe')->times(3)->andReturnUsing(function (string $path): array {
                preg_match('/segment_(\d+)\.ts$/', $path, $matches);

                return ['duration' => 2.0, 'start_time' => 1.46 + (int) $matches[1] * 2];
            });
        });
        $segment = fn (int $id): array => ['id' => $id, 'url' => "https://highlights-arena-nippy.b-cdn.net/test/{$id}.ts"];

        try {
            $first = $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => '', 'status' => 'in_progress',
                'Segments' => [$segment(0), $segment(1)],
            ])->assertAccepted()->assertJsonPath('added', 2)->assertJsonPath('total', 2);
            $this->assertNull(MimirStream::query()->where('mimir_id', $recordingId)->firstOrFail()->url);
            $this->assertSame($first->json('playlist_url'), MimirStream::query()->where('mimir_id', $recordingId)->value('playlist_url'));
            $this->assertStringContainsString('segment_000000.ts', File::get($directory.'/index.m3u8'));
            $this->assertStringNotContainsString('#EXT-X-ENDLIST', File::get($directory.'/index.m3u8'));

            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => '', 'status' => 'in_progress',
                'Segments' => [$segment(1), $segment(2)],
            ])->assertAccepted()->assertJsonPath('added', 1)->assertJsonPath('total', 3);
            $manifest = File::get($directory.'/index.m3u8');
            $this->assertSame(3, substr_count($manifest, '#EXTINF:'));
            $this->assertStringContainsString('#EXT-X-PROGRAM-DATE-TIME:', $manifest);
            $this->assertStringContainsString('segment_000002.ts', $manifest);

            $metadataPath = $directory.'/segments.json';
            $metadata = json_decode(File::get($metadataPath), true);
            $this->assertStringContainsString('segment_000000.ts?v='.$metadata['revision'], $manifest);
            $this->assertStringContainsString('segment_000002.ts?v='.$metadata['revision'], $manifest);
            foreach ($metadata['segments'] as &$storedSegment) {
                unset($storedSegment['pts_source']);
            }
            unset($storedSegment);
            File::put($metadataPath, json_encode($metadata));

            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => '', 'status' => 'completed',
                'event_start' => '2026-11-03T14:30:00.000Z', 'Segments' => [],
            ])->assertAccepted()->assertJsonPath('added', 0)->assertJsonPath('total', 3);
            $finished = File::get($directory.'/index.m3u8');
            $this->assertStringContainsString('#EXT-X-ENDLIST', $finished);
            $this->assertStringContainsString('#EXT-X-PROGRAM-DATE-TIME:2026-11-03T14:30:00.000Z', $finished);
            $this->assertStringContainsString('#EXT-X-PROGRAM-DATE-TIME:2026-11-03T14:30:04.000Z', $finished);
            $this->assertSame('2026-11-03T14:30:00.000Z', MimirStream::query()->where('mimir_id', $recordingId)->value('event_start'));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_batch_above_60_segments_is_accepted_in_bounded_downloads(): void
    {
        $recordingId = 'test-ts-above-60';
        $directory = public_path('live-preview/mimir-'.substr(hash('sha256', $recordingId), 0, 24));
        $this->mock(MimirSegmentDownloader::class, function ($mock): void {
            $mock->shouldReceive('downloadMany')->times(4)->andReturnUsing(function (array $requests): array {
                $this->assertCount(20, $requests);
                $timings = [];
                foreach ($requests as $request) {
                    File::put($request['path'], 'test transport stream bytes');
                    $timings[$request['id']] = ['duration' => 2.0, 'start_time' => 1.4 + $request['id'] * 2];
                }

                return $timings;
            });
        });
        $segment = fn (int $id): array => ['id' => $id, 'url' => "https://highlights-arena-nippy.b-cdn.net/test/{$id}.ts"];

        try {
            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => null, 'status' => 'in_progress',
                'Segments' => array_map($segment, range(0, 79)),
            ])->assertAccepted()->assertJsonPath('added', 80)->assertJsonPath('total', 80);

            $this->assertSame(80, substr_count(File::get($directory.'/index.m3u8'), '#EXTINF:'));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_gap_in_next_ts_batch_does_not_change_playlist(): void
    {
        $recordingId = 'test-ts-gap';
        $directory = public_path('live-preview/mimir-'.substr(hash('sha256', $recordingId), 0, 24));
        $this->mock(MimirSegmentDownloader::class, function ($mock): void {
            $mock->shouldReceive('downloadMany')->once()->andReturnUsing(function (array $requests): array {
                File::put($requests[0]['path'], 'test transport stream bytes');

                return [0 => ['duration' => 2.0, 'start_time' => 1.4]];
            });
        });

        try {
            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => null,
                'Segments' => [['id' => 0, 'url' => 'https://highlights-arena-nippy.b-cdn.net/test/0.ts']],
            ])->assertAccepted();
            $before = File::get($directory.'/index.m3u8');

            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => null,
                'Segments' => [['id' => 2, 'url' => 'https://highlights-arena-nippy.b-cdn.net/test/2.ts']],
            ])->assertStatus(422)->assertJsonPath('message', 'Nedostaje segment između prethodnog i novog paketa.');
            $this->assertSame($before, File::get($directory.'/index.m3u8'));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_event_start_received_before_ts_is_used_as_utc_anchor(): void
    {
        $recordingId = 'test-ts-utc-first';
        $directory = public_path('live-preview/mimir-'.substr(hash('sha256', $recordingId), 0, 24));
        $this->mock(MimirSegmentDownloader::class, function ($mock): void {
            $mock->shouldReceive('downloadMany')->once()->andReturnUsing(function (array $requests): array {
                File::put($requests[0]['path'], 'test transport stream bytes');

                return [0 => ['duration' => 2.0, 'start_time' => 1.46]];
            });
        });

        try {
            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => '', 'event_start' => '2026-11-03T14:30:00.125Z', 'Segments' => [],
            ])->assertAccepted();
            $this->postJson('/api/mimir_stream', [
                'ID' => $recordingId, 'URL' => '', 'Segments' => [
                    ['id' => 0, 'url' => 'https://highlights-arena-nippy.b-cdn.net/test/0.ts'],
                ],
            ])->assertAccepted()->assertJsonPath('added', 1);

            $this->assertStringContainsString(
                '#EXT-X-PROGRAM-DATE-TIME:2026-11-03T14:30:00.125Z',
                File::get($directory.'/index.m3u8'),
            );
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_repeated_utc_anchor_keeps_existing_timeline_and_conflicting_anchor_is_rejected(): void
    {
        $recordingId = 'test-ts-repeated-utc';
        $directory = public_path('live-preview/mimir-'.substr(hash('sha256', $recordingId), 0, 24));
        $this->mock(MimirSegmentDownloader::class, function ($mock): void {
            $mock->shouldReceive('downloadMany')->twice()->andReturnUsing(function (array $requests): array {
                $timings = [];
                foreach ($requests as $request) {
                    File::put($request['path'], 'test transport stream bytes');
                    $timings[$request['id']] = ['duration' => 2.0, 'start_time' => 1.46 + $request['id'] * 2];
                }

                return $timings;
            });
        });
        $segment = fn (int $id): array => ['id' => $id, 'url' => "https://highlights-arena-nippy.b-cdn.net/test/{$id}.ts"];
        $payload = [
            'ID' => $recordingId, 'URL' => '', 'event_start' => '2026-11-03T14:30:00.125Z',
            'status' => 'in_progress', 'Segments' => [$segment(0)],
        ];

        try {
            $this->postJson('/api/mimir_stream', $payload)->assertAccepted()->assertJsonPath('added', 1);
            $original = File::get($directory.'/index.m3u8');
            $this->postJson('/api/mimir_stream', $payload)->assertAccepted()->assertJsonPath('added', 0);
            $this->assertSame($original, File::get($directory.'/index.m3u8'));

            $payload['Segments'] = [$segment(1)];
            $this->postJson('/api/mimir_stream', $payload)->assertAccepted()->assertJsonPath('total', 2);
            $manifest = File::get($directory.'/index.m3u8');
            $this->assertStringContainsString('#EXT-X-PROGRAM-DATE-TIME:2026-11-03T14:30:00.125Z', $manifest);
            $this->assertStringContainsString('#EXT-X-PROGRAM-DATE-TIME:2026-11-03T14:30:02.125Z', $manifest);

            $payload['event_start'] = '2026-11-03T14:31:00.125Z';
            $payload['Segments'] = [$segment(2)];
            $this->postJson('/api/mimir_stream', $payload)->assertStatus(409);
            $this->assertSame($manifest, File::get($directory.'/index.m3u8'));
            $this->assertSame('2026-11-03T14:30:00.125Z', MimirStream::query()->where('mimir_id', $recordingId)->value('event_start'));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
