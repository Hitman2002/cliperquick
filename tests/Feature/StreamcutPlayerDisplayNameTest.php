<?php

namespace Tests\Feature;

use App\ClipStatus;
use App\Jobs\ResolveStreamcutPlayerDisplayName;
use App\Models\Clip;
use App\Models\Event;
use App\Services\ClipArchiveService;
use App\Services\SportsDataClient;
use App\Services\StreamcutCallbackService;
use App\Sport;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StreamcutPlayerDisplayNameTest extends TestCase
{
    use DatabaseMigrations;

    public function test_received_basketball_clip_uses_sportsdata_display_name(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Queue::fake([ResolveStreamcutPlayerDisplayName::class]);
        Http::preventStrayRequests();
        Http::fake([
            '*/search*' => Http::response(['data' => [
                ['type' => 'club', 'id' => 162, 'display_name' => 'FK Crvena Zvezda'],
                ['type' => 'club', 'id' => 946, 'display_name' => 'KK Crvena zvezda Belgrade'],
            ]]),
            '*/clubs/162' => Http::response(['data' => ['id' => 162, 'sport_id' => 1, 'name' => 'FK Crvena Zvezda', 'abbreviation' => 'CZV']]),
            '*/clubs/946' => Http::response(['data' => ['id' => 946, 'sport_id' => 2, 'name' => 'KK Crvena zvezda Belgrade', 'short_name' => 'Crvena zvezda', 'abbreviation' => 'CZV']]),
            '*/sports/BC/clubs/CZV/players*' => Http::response(['data' => [
                ['first_name' => 'Patrick', 'last_name' => 'Baldwin Jr.', 'display_name' => 'Baldwin Jr. P.'],
            ]]),
        ]);
        $event = Event::factory()->create([
            'sport' => Sport::Basketball,
            'home_team' => 'Crvena zvezda',
            'away_team' => 'Partizan',
        ]);
        $this->mock(ClipArchiveService::class)
            ->shouldReceive('archiveHlsInterval')->once()
            ->andReturn(['path' => 'approved-clips/'.$event->id.'/basketball/index.m3u8', 'cut_in' => 0, 'cut_out' => 22]);
        $highlight = [
            'id' => 'clip/main', 'groupId' => 'score-1', 'variant' => 'main',
            'inSec' => 120, 'outSec' => 142, 'score' => 1,
            'inUtc' => now()->subSeconds(22)->toIso8601String(),
            'outUtc' => now()->toIso8601String(),
            'moments' => [[
                'kind' => 'score_change', 'clock' => '12:34',
                'team' => ['side' => 'home'],
                'players' => [['name' => 'Patrick Baldwin']],
            ]],
        ];

        app(StreamcutCallbackService::class)->receive($event, [
            'jobId' => '0123456789abcdef',
            'seq' => 1,
            'event' => 'highlights.final',
            'sentAt' => now()->toIso8601String(),
            'highlights' => [$highlight],
        ], '8cd302ed-1b51-4490-a86a-dd041fa31b49');

        $clip = $event->clips()->sole();
        $this->assertSame('Patrick Baldwin', $clip->player_name);
        Queue::assertPushed(ResolveStreamcutPlayerDisplayName::class, fn (ResolveStreamcutPlayerDisplayName $job): bool => $job->clipId === $clip->id);

        (new ResolveStreamcutPlayerDisplayName($clip->id, 'Patrick Baldwin'))->handle(app(SportsDataClient::class));

        $clip->refresh();
        $this->assertSame('Baldwin Jr. P.', $clip->player_name);
        $this->assertSame('Baldwin Jr. P.', $clip->title());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/sports/BC/clubs/CZV/players'));
    }

    public function test_player_lookup_does_not_replace_an_operators_edit(): void
    {
        Http::preventStrayRequests();
        Http::fake([]);
        $event = Event::factory()->create(['sport' => Sport::Basketball, 'home_team' => 'Crvena zvezda']);
        $clip = Clip::factory()->for($event)->create([
            'status' => ClipStatus::Pending,
            'team_name' => 'Crvena zvezda',
            'player_name' => 'Ime koje je izmenio operater',
        ]);

        (new ResolveStreamcutPlayerDisplayName($clip->id, 'Patrick Baldwin'))->handle(app(SportsDataClient::class));

        $this->assertSame('Ime koje je izmenio operater', $clip->fresh()->player_name);
        Http::assertNothingSent();
    }
}
