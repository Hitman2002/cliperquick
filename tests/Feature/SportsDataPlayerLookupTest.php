<?php

namespace Tests\Feature;

use App\Services\SportsDataClient;
use App\Sport;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SportsDataPlayerLookupTest extends TestCase
{
    public function test_basketball_player_uses_display_name_from_matching_club(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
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

        $displayName = app(SportsDataClient::class)->playerDisplayName(Sport::Basketball, null, 'Crvena zvezda', 'Patrick Baldwin');

        $this->assertSame('Baldwin Jr. P.', $displayName);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/sports/BC/clubs/CZV/players')
            && $request['q'] === 'Patrick Baldwin');
    }

    public function test_football_player_search_reorders_the_incoming_name(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::preventStrayRequests();
        Http::fake([
            '*/clubs/9012' => Http::response(['data' => ['id' => 9012, 'sport_id' => 1, 'abbreviation' => 'LIV']]),
            '*/sports/SC/clubs/LIV/players*' => Http::response(['data' => [
                ['first_name' => 'Alexander', 'last_name' => 'Isak', 'display_name' => 'Isak A.'],
            ]]),
        ]);

        $displayName = app(SportsDataClient::class)->playerDisplayName(Sport::Football, 9012, 'Liverpool FC', 'Isak, Alexander');

        $this->assertSame('Isak A.', $displayName);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/sports/SC/clubs/LIV/players')
            && $request['q'] === 'Alexander Isak');
    }

    public function test_ambiguous_player_search_keeps_the_incoming_name(): void
    {
        config(['services.sportsdata.key' => 'test-key', 'services.sportsdata.account' => 'test-account']);
        Http::preventStrayRequests();
        Http::fake([
            '*/clubs/9012' => Http::response(['data' => ['id' => 9012, 'sport_id' => 1, 'abbreviation' => 'LIV']]),
            '*/sports/SC/clubs/LIV/players*' => Http::response(['data' => [
                ['first_name' => 'Alexander', 'last_name' => 'Isak', 'display_name' => 'Isak A.'],
                ['first_name' => 'Alexander', 'last_name' => 'Isak', 'display_name' => 'Isak Jr. A.'],
            ]]),
        ]);

        $displayName = app(SportsDataClient::class)->playerDisplayName(Sport::Football, 9012, 'Liverpool FC', 'Isak, Alexander');

        $this->assertNull($displayName);
        Http::assertSentCount(2);
    }
}
