<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ActionCategory;
use App\Enums\ActionDecision;
use App\Enums\ActionStatus;
use App\Livewire\Approvals\ApprovalQueue;
use App\Models\ActionLog;
use App\Models\ChatSession;
use App\Models\PendingAction;
use App\Models\Project;
use App\Models\User;
use App\Services\Database\MutationExecutor;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApprovalQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_approve_executes_and_logs(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        $action = PendingAction::factory()->create([
            'project_id' => $project->id,
            'engine' => $project->driver->value,
            'category' => ActionCategory::Maintenance,
            'command' => 'ANALYZE TABLE events',
            'status' => ActionStatus::Pending,
        ]);

        $mock = \Mockery::mock(MutationExecutor::class);
        $mock->shouldReceive('execute')->once()->andReturn(['success' => true, 'result' => 'Executed successfully.']);
        $this->app->instance(MutationExecutor::class, $mock);

        Livewire::test(ApprovalQueue::class)
            ->call('approve', $action->id)
            ->assertHasNoErrors()
            ->assertDispatched('approvals-changed');

        $this->assertSame(ActionStatus::Executed, $action->fresh()->status);
        $this->assertDatabaseHas('action_logs', [
            'pending_action_id' => $action->id,
            'decision' => 'executed',
            'actor' => auth()->user()->name,
        ]);
    }

    public function test_deny_logs_without_executing(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        $action = PendingAction::factory()->create([
            'project_id' => $project->id,
            'engine' => $project->driver->value,
            'category' => ActionCategory::Ddl,
            'command' => 'DROP TABLE events',
            'status' => ActionStatus::Pending,
        ]);

        Livewire::test(ApprovalQueue::class)
            ->call('deny', $action->id)
            ->assertHasNoErrors()
            ->assertDispatched('approvals-changed');

        $this->assertSame(ActionStatus::Denied, $action->fresh()->status);
        $this->assertDatabaseHas('action_logs', [
            'pending_action_id' => $action->id,
            'decision' => 'denied',
            'actor' => auth()->user()->name,
        ]);
    }

    public function test_only_lists_actions_for_the_active_project(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        $mine = PendingAction::factory()->create([
            'project_id' => $project->id,
            'status' => ActionStatus::Pending,
            'command' => 'ANALYZE TABLE mine',
        ]);
        $theirs = PendingAction::factory()->create([
            'project_id' => $other->id,
            'status' => ActionStatus::Pending,
            'command' => 'ANALYZE TABLE theirs',
        ]);

        Livewire::test(ApprovalQueue::class)
            ->assertSee('ANALYZE TABLE mine')
            ->assertDontSee('ANALYZE TABLE theirs')
            ->assertViewHas('actions', fn ($actions) => $actions->pluck('id')->all() === [$mine->id]);
    }

    public function test_cannot_decide_an_action_from_another_project(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        $theirs = PendingAction::factory()->create([
            'project_id' => $other->id,
            'status' => ActionStatus::Pending,
        ]);

        $this->expectException(ModelNotFoundException::class);
        Livewire::test(ApprovalQueue::class)->call('deny', $theirs->id);
    }

    public function test_decisions_are_written_back_to_the_originating_chat(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);
        $session = ChatSession::factory()->for($project)->create();

        $action = PendingAction::factory()->create([
            'project_id' => $project->id,
            'chat_session_id' => $session->id,
            'status' => ActionStatus::Pending,
            'command' => 'DROP TABLE events',
        ]);

        Livewire::test(ApprovalQueue::class)->call('deny', $action->id);

        $this->assertDatabaseHas('chat_messages', [
            'chat_session_id' => $session->id,
            'role' => 'tool',
        ]);
    }

    public function test_links_to_the_originating_chat_only_for_its_owner(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);
        $mine = ChatSession::factory()->for($project)->create(['user_id' => auth()->id(), 'title' => 'Chat saya']);
        $theirs = ChatSession::factory()->for($project)->create(['user_id' => User::factory()->create()->id, 'title' => 'Chat orang lain']);

        foreach ([$mine, $theirs] as $session) {
            PendingAction::factory()->create([
                'project_id' => $project->id,
                'chat_session_id' => $session->id,
                'status' => ActionStatus::Pending,
                'proposed_at' => now(),
            ]);
        }

        Livewire::test(ApprovalQueue::class)
            ->assertSee('Chat saya')
            ->assertSeeHtml(route('chat.history.show', $mine))
            ->assertDontSee('Chat orang lain')
            ->assertDontSeeHtml(route('chat.history.show', $theirs));
    }

    public function test_history_shows_who_decided_and_why_it_failed(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        ActionLog::factory()->create([
            'project_id' => $project->id,
            'decision' => ActionDecision::Failed,
            'command' => 'VACUUM FULL',
            'error' => 'permission denied for table',
            'actor' => 'Rina',
        ]);

        Livewire::test(ApprovalQueue::class)
            ->assertSeeInOrder(['Gagal', 'VACUUM FULL', 'permission denied for table', 'Rina']);
    }

    public function test_asks_for_a_project_when_none_is_active(): void
    {
        session()->forget('active_project_id');

        Livewire::test(ApprovalQueue::class)
            ->assertSee('Belum ada project dipilih')
            ->assertDontSee('Tidak ada yang perlu diputuskan');
    }

    public function test_stale_actions_expire_and_disappear_from_the_queue(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        $stale = PendingAction::factory()->create([
            'project_id' => $project->id,
            'status' => ActionStatus::Pending,
            'proposed_at' => now()->subHours(PendingAction::EXPIRES_AFTER_HOURS + 1),
        ]);

        Livewire::test(ApprovalQueue::class)
            ->assertDontSee($stale->id);

        $this->assertSame(ActionStatus::Expired, $stale->fresh()->status);
    }
}
