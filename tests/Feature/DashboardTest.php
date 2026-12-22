<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\WorkflowError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/leads')->assertRedirect('/login');
    }

    public function test_staff_can_sign_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/leads');
        $this->assertAuthenticatedAs($user);
    }

    public function test_messages_are_escaped(): void
    {
        $this->submitLead(['message' => '<script>alert(1)</script> looking for an apartment to rent']);

        $this->actingAs(User::factory()->create())
            ->get(route('leads.show', $this->onlyLead()))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_workflow_errors_reach_the_dashboard_and_digest(): void
    {
        $this->withToken('test-token')
            ->postJson('/api/workflow-errors', ['workflow' => 'Send reply', 'node' => 'Email', 'message' => 'SMTP refused'])
            ->assertNoContent();

        $this->assertSame(1, WorkflowError::count());
        $this->actingAs(User::factory()->create())->get('/leads')->assertSee('SMTP refused');
        $this->withToken('test-token')->getJson('/api/digest')->assertJsonPath('workflow_errors', 1);
    }

    public function test_the_list_and_digest_put_urgent_leads_first(): void
    {
        $this->submitLead(['name' => 'Hot Lead']);
        $this->submitLead(['name' => 'Urgent Lead', 'email' => 'b@example.com', 'phone' => null, 'message' => 'I smell gas in my apartment'], 'key-2');

        $this->actingAs(User::factory()->create())->get('/leads')
            ->assertOk()
            ->assertSeeInOrder(['Urgent Lead', 'Hot Lead']);
        $this->withToken('test-token')->getJson('/api/digest')->assertJsonPath('needs_attention.0.name', 'Urgent Lead');
    }

    public function test_long_lists_are_paged(): void
    {
        Lead::factory()->count(26)->create();

        $this->actingAs(User::factory()->create())->get('/leads?view=all')->assertOk()->assertSee('Page 1 of 2');
    }

    public function test_the_digest_lists_leads_that_need_attention(): void
    {
        $this->submitLead(['message' => 'I smell gas in my apartment']);

        config(['app.url' => 'https://leads.example.com']);

        $this->withToken('test-token')->getJson('http://app:8000/api/digest')
            ->assertOk()
            ->assertJsonPath('needs_attention.0.url', 'https://leads.example.com/leads/'.$this->onlyLead()->id)
            ->assertJsonPath('metrics.leads', 1)
            ->assertJsonPath('needs_attention.0.priority', 'urgent');
    }
}
