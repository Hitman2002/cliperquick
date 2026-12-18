<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StreamcutKickoffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.streamcut.engine_base_url' => 'https://engine.example.test',
            'services.streamcut.engine_token' => 'test-token',
        ]);
        Http::preventStrayRequests();
    }

    public function test_operator_sends_each_half_kickoff_once_with_stream_seconds(): void
    {
        Http::fake(['https://engine.example.test/jobs/*/kickoff' => Http::response('', 204)]);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['streamcut_start_job_id' => '0123456789abcdef']);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->post(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'sec' => 905.64,
        ])->assertRedirect()->assertSessionHas('status');

        Http::assertSent(fn ($request) => $request->url() === 'https://engine.example.test/jobs/0123456789abcdef/kickoff'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request->data() === ['period' => 1, 'sec' => 905.64]);
        $this->assertSame('905.640', $event->fresh()->streamcut_kickoff_1_sec);

        $this->post(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'sec' => 905.64,
        ])->assertSessionHasErrors(['period']);
        Http::assertSentCount(1);

        $this->post(route('operator.events.streamcut-kickoff', $event), [
            'period' => 2,
            'sec' => 4666.76,
        ])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('4666.760', $event->fresh()->streamcut_kickoff_2_sec);
        Http::assertSentCount(2);
    }

    public function test_operator_sends_the_current_hls_frame_as_utc_time(): void
    {
        Http::fake(['https://engine.example.test/jobs/*/kickoff' => Http::response('', 204)]);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['streamcut_start_job_id' => '0123456789abcdef']);
        $operator->assignedEvents()->attach($event);
        $this->actingAs($operator)->postJson(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'frame_utc' => '2026-11-01T21:05:00.000Z',
        ])->assertOk()->assertJsonPath('period', 1)->assertJsonPath('utc', '2026-11-01T21:05:00.000Z');

        Http::assertSent(fn ($request) => $request->data() === ['period' => 1, 'utc' => '2026-11-01T21:05:00.000Z']);
        $this->assertSame('2026-11-01T21:05:00.000Z', $event->fresh()->streamcut_kickoff_1_utc);

        $this->postJson(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'frame_utc' => '2026-11-01T21:05:00.000Z',
        ])->assertUnprocessable()->assertJsonValidationErrors(['period']);
        Http::assertSentCount(1);

        $this->postJson(route('operator.events.streamcut-kickoff', $event), [
            'period' => 2,
            'frame_utc' => '2026-11-01T22:05:00.000Z',
        ])->assertOk()->assertJsonPath('utc', '2026-11-01T22:05:00.000Z');
        $this->assertSame('2026-11-01T22:05:00.000Z', $event->fresh()->streamcut_kickoff_2_utc);
        Http::assertSentCount(2);
    }

    public function test_second_half_cannot_be_sent_before_first_half(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create(['streamcut_start_job_id' => '0123456789abcdef']);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->postJson(route('operator.events.streamcut-kickoff', $event), [
            'period' => 2,
            'sec' => 3300,
        ])->assertUnprocessable()->assertJsonValidationErrors(['period']);
        Http::assertNothingSent();
    }

    public function test_event_page_offers_the_next_half_in_the_timeline(): void
    {
        Http::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create([
            'stream_url' => 'https://video.example.test/live.m3u8',
            'streamcut_start_job_id' => '0123456789abcdef',
        ]);
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('ZERO')
            ->assertSee('data-period="1"', false);

        $event->update(['streamcut_kickoff_1_sec' => 300.125]);
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Pošalji kickoff drugog poluvremena')
            ->assertSee('data-period="2"', false);

        $event->update(['streamcut_kickoff_1_sec' => null, 'streamcut_kickoff_1_utc' => '2026-11-01T21:05:00.000Z']);
        $this->get(route('operator.events.show', $event))
            ->assertOk()
            ->assertSee('Pošalji kickoff drugog poluvremena')
            ->assertSee('data-period="2"', false);
    }

    public function test_kickoff_is_not_sent_without_a_started_job_or_when_api_fails(): void
    {
        Http::fake(['https://engine.example.test/jobs/*/kickoff' => Http::response(['error' => 'unavailable'], 503)]);
        $operator = User::factory()->create(['role' => 'operator']);
        $event = Event::factory()->create();
        $operator->assignedEvents()->attach($event);

        $this->actingAs($operator)->post(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'sec' => 905.64,
        ])->assertSessionHasErrors(['period']);
        Http::assertNothingSent();

        $event->update(['streamcut_start_job_id' => '0123456789abcdef']);
        $this->post(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'sec' => 905.64,
        ])->assertSessionHasErrors(['period']);
        $this->assertNull($event->fresh()->streamcut_kickoff_1_sec);
    }

    public function test_admin_cannot_send_a_kickoff(): void
    {
        Http::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::factory()->create(['streamcut_start_job_id' => '0123456789abcdef']);

        $this->actingAs($admin)->post(route('operator.events.streamcut-kickoff', $event), [
            'period' => 1,
            'sec' => 905.64,
        ])->assertForbidden();

        Http::assertNothingSent();
    }
}
