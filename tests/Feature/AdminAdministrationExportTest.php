<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAdministrationExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_downloads_account_pdf_and_operator_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);

        $response = $this->actingAs($admin)->get(route('admin.administration.export'));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));

        $this->actingAs($operator)->get(route('admin.administration.export'))->assertForbidden();
    }
}
