<?php

namespace Tests\Feature;

use App\Jobs\SendMimirTestHighlights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MimirApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('invalidAuthorizationHeaders')]
    public function test_missing_or_wrong_key_returns_401_without_processing(?string $authorization): void
    {
        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        Queue::fake([SendMimirTestHighlights::class]);
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();
        $headers = $authorization === null ? [] : ['Authorization' => $authorization];

        $response = $this->postJson('/api/mimir_stream', [
            'ID' => 'unauthorized-video', 'URL' => 'https://video.example.test/match.mp4', 'Segments' => [],
        ], $headers);

        $response->assertUnauthorized()->assertExactJson(['message' => 'Nevažeći API ključ.'])
            ->assertHeader('WWW-Authenticate', 'Bearer');
        $this->assertDatabaseCount('mimir_streams', 0);
        Queue::assertNothingPushed();
        Log::shouldNotHaveReceived('info');
    }

    /** @return array<string, array{?string}> */
    public static function invalidAuthorizationHeaders(): array
    {
        return [
            'missing' => [null],
            'empty bearer' => ['Bearer '],
            'wrong key' => ['Bearer '.str_repeat('w', 64)],
            'basic scheme' => ['Basic '.str_repeat('m', 64)],
        ];
    }

    public function test_key_in_query_or_json_does_not_replace_authorization_header(): void
    {
        $key = str_repeat('m', 64);
        config(['services.mimir.api_key' => $key]);
        Queue::fake([SendMimirTestHighlights::class]);

        $this->postJson('/api/mimir_stream?api_key='.$key, [
            'ID' => 'query-key-video', 'URL' => null, 'Segments' => [], 'api_key' => $key,
        ])->assertUnauthorized();

        $this->assertDatabaseCount('mimir_streams', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('unconfiguredKeys')]
    public function test_missing_or_weak_server_key_returns_503_without_processing(?string $key): void
    {
        config(['services.mimir.api_key' => $key]);

        $this->postJson('/api/mimir_stream', [
            'ID' => 'unconfigured-video', 'URL' => null, 'Segments' => [],
        ], ['Authorization' => 'Bearer '.($key ?? '')])
            ->assertServiceUnavailable()->assertExactJson(['message' => 'Mimir API nije podešen.']);

        $this->assertDatabaseCount('mimir_streams', 0);
    }

    /** @return array<string, array{?string}> */
    public static function unconfiguredKeys(): array
    {
        return ['missing' => [null], 'empty' => [''], 'too short' => ['short-key']];
    }

    public function test_valid_bearer_key_accepts_video_and_does_not_log_the_key(): void
    {
        $key = str_repeat('m', 64);
        config(['services.mimir.api_key' => $key]);
        $payload = ['ID' => 'authenticated-video', 'URL' => null, 'Segments' => []];
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $this->postJson('/api/mimir_stream', $payload, ['Authorization' => 'Bearer '.$key])
            ->assertAccepted()->assertJsonPath('ID', 'authenticated-video');

        $this->assertDatabaseHas('mimir_streams', ['mimir_id' => 'authenticated-video']);
        Log::shouldHaveReceived('info')->with('mimir_stream.received', [
            'body' => json_encode($payload, JSON_THROW_ON_ERROR), 'ip' => '127.0.0.1',
        ]);
        Log::shouldHaveReceived('info')->with('mimir_stream.accepted', [
            'id' => 'authenticated-video', 'http_status' => 202, 'segment_count' => 0,
        ]);
    }

    public function test_old_key_returns_401_after_rotation(): void
    {
        config(['services.mimir.api_key' => str_repeat('n', 64)]);

        $this->postJson('/api/mimir_stream', [
            'ID' => 'old-key-video', 'URL' => null, 'Segments' => [],
        ], ['Authorization' => 'Bearer '.str_repeat('m', 64)])->assertUnauthorized();

        $this->assertDatabaseCount('mimir_streams', 0);
    }

    public function test_wrong_key_is_rejected_before_json_validation(): void
    {
        config(['services.mimir.api_key' => str_repeat('m', 64)]);

        $this->call('POST', '/api/mimir_stream', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer wrong-key',
        ], '{malformed')->assertUnauthorized();

        $this->assertDatabaseCount('mimir_streams', 0);
    }

    public function test_rejection_diagnostics_record_only_metadata_without_the_key(): void
    {
        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $this->postJson('/api/mimir_stream', ['ID' => 'diagnostic-check'], [
            'Authorization' => 'Bearer '.str_repeat('a', 64),
        ])->assertUnauthorized();

        Log::shouldHaveReceived('warning')->once()->with('mimir_stream.unauthorized', [
            'ip' => '127.0.0.1',
            'authorization_present' => true,
            'authorization_length' => 71,
            'authorization_scheme' => 'bearer',
            'bearer_prefix_uses_space' => true,
            'bearer_token_length' => 64,
            'bearer_token_is_hex' => true,
            'key_matches_after_trim' => false,
            'key_matches_without_bearer' => false,
            'x_api_key_present' => false,
        ]);
    }

    public function test_basic_authorization_is_identified_without_logging_credentials(): void
    {
        config(['services.mimir.api_key' => str_repeat('m', 64)]);
        Log::spy()->shouldReceive('channel')->with('mimir_stream')->andReturnSelf();

        $this->postJson('/api/mimir_stream', ['ID' => 'basic-auth-check'], [
            'Authorization' => 'Basic c2VuZGVyOnBhc3N3b3Jk',
        ])->assertUnauthorized();

        Log::shouldHaveReceived('warning')->once()->with('mimir_stream.unauthorized', [
            'ip' => '127.0.0.1',
            'authorization_present' => true,
            'authorization_length' => 26,
            'authorization_scheme' => 'basic',
            'bearer_prefix_uses_space' => false,
            'bearer_token_length' => 0,
            'bearer_token_is_hex' => false,
            'key_matches_after_trim' => false,
            'key_matches_without_bearer' => false,
            'x_api_key_present' => false,
        ]);
    }
}
