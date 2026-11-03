<?php

namespace Tests\Feature;

use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorStreamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_add_and_preview_an_hls_stream(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->post(route('operator.streams.store'), [
            'name' => 'Ipswich – Liverpool',
            'protocol' => 'hls',
            'url' => 'http://127.0.0.1:8000/live-preview/ips-liv/index.m3u8',
        ])->assertRedirect(route('operator.workspace', ['section' => 'streams']))
            ->assertSessionHas('status', 'Stream je dodat.');

        $stream = Stream::query()->sole();
        $this->assertSame($operator->id, $stream->user_id);
        $this->assertSame('hls', $stream->protocol);

        $this->get(route('operator.workspace', ['section' => 'streams']))
            ->assertOk()
            ->assertSee('Ipswich – Liverpool')
            ->assertSee('Pregledaj stream')
            ->assertSee('data-hls-url="'.$stream->url.'"', false);
    }

    public function test_streams_are_visible_only_to_the_operator_who_added_them(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        Stream::query()->create(['user_id' => $owner->id, 'name' => 'Privatni prenos', 'protocol' => 'rtsp', 'url' => 'rtsp://example.test/live']);

        $this->actingAs($other)->get(route('operator.workspace', ['section' => 'streams']))
            ->assertOk()
            ->assertDontSee('Privatni prenos');
    }

    public function test_srt_stream_uses_the_local_hls_conversion_for_preview(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $stream = Stream::query()->create([
            'user_id' => $operator->id,
            'name' => 'SRT prenos',
            'protocol' => 'srt',
            'url' => 'srt://136.243.38.221:8890?streamid=publish:ips-liv-2',
        ]);

        $this->actingAs($operator)->get(route('operator.workspace', ['section' => 'streams']))
            ->assertOk()
            ->assertSee('SRT prenos')
            ->assertSee('Pregledaj stream')
            ->assertSee('data-hls-url="'.$stream->localHlsPreviewUrl('ips-liv-2').'"', false);
    }

    public function test_read_mode_srt_stream_resolves_the_same_media_path(): void
    {
        $stream = Stream::query()->create([
            'user_id' => User::factory()->create(['role' => 'operator'])->id,
            'name' => 'Test1',
            'protocol' => 'srt',
            'url' => 'srt://136.243.38.221:8890?streamid=read:ips-liv-2',
        ]);

        $this->assertSame('ips-liv-2', $stream->srtPath());
    }

    public function test_operator_can_register_a_source_that_needs_hls_conversion_for_browser_preview(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->post(route('operator.streams.store'), [
            'name' => 'RTSP izvor',
            'protocol' => 'rtsp',
            'url' => 'rtsp://example.test/live',
        ])->assertRedirect(route('operator.workspace', ['section' => 'streams']));

        $this->assertSame('rtsp', Stream::query()->sole()->protocol);
        $this->get(route('operator.workspace', ['section' => 'streams']))
            ->assertOk()
            ->assertSee('RTSP izvor')
            ->assertSee('Za pregled u pregledaču potreban je HLS izvor.');
    }

    public function test_stream_url_must_match_the_selected_protocol(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->post(route('operator.streams.store'), [
            'name' => 'Neispravan izvor',
            'protocol' => 'hls',
            'url' => 'rtsp://example.test/live',
        ])->assertSessionHasErrors(['url']);

        $this->assertDatabaseCount('streams', 0);
    }

    public function test_admin_cannot_add_an_operator_stream(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('operator.streams.store'), [
            'name' => 'Nedozvoljeno',
            'protocol' => 'hls',
            'url' => 'https://example.test/live.m3u8',
        ])->assertForbidden();

        $this->assertDatabaseCount('streams', 0);
    }
}
