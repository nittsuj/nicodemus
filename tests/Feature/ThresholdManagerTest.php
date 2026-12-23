<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Projects\ThresholdManager;
use App\Models\MetricSample;
use App\Models\Project;
use App\Models\Threshold;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ThresholdManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_lists_only_active_project_thresholds(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();

        Threshold::factory()->for($project)->create(['key' => 'connection_pool_used']);
        Threshold::factory()->for($other)->create(['key' => 'slow_queries_per_min']);

        session(['active_project_id' => $project->id]);

        $otherThreshold = Threshold::factory()->for($other)->create(['key' => 'slow_queries_per_min']);

        Livewire::test(ThresholdManager::class)
            ->assertSee('connection_pool_used')
            ->assertDontSee($otherThreshold->id);
    }

    public function test_create_threshold(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        Livewire::test(ThresholdManager::class)
            ->set('key', 'slow_queries_per_min')
            ->set('operator', 'gt')
            ->set('value', 5)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('thresholds', [
            'project_id' => $project->id,
            'key' => 'slow_queries_per_min',
        ]);
    }

    public function test_accepts_metrics_from_the_extended_key_set(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        Livewire::test(ThresholdManager::class)
            ->set('key', 'buffer_hit_ratio')
            ->set('operator', 'lt')
            ->set('value', 90)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('thresholds', [
            'project_id' => $project->id,
            'key' => 'buffer_hit_ratio',
        ]);
    }

    public function test_rejects_unknown_metric_keys(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);

        Livewire::test(ThresholdManager::class)
            ->set('key', 'made_up_metric')
            ->call('save')
            ->assertHasErrors(['key']);
    }

    public function test_update_threshold(): void
    {
        $project = Project::factory()->create();
        $threshold = Threshold::factory()->for($project)->create(['value' => 80]);

        session(['active_project_id' => $project->id]);

        Livewire::test(ThresholdManager::class)
            ->call('edit', $threshold->id)
            ->set('value', 90)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(90.0, (float) $threshold->fresh()->value);
    }

    public function test_delete_threshold(): void
    {
        $project = Project::factory()->create();
        $threshold = Threshold::factory()->for($project)->create();

        session(['active_project_id' => $project->id]);

        Livewire::test(ThresholdManager::class)
            ->call('delete', $threshold->id);

        $this->assertDatabaseMissing('thresholds', ['id' => $threshold->id]);
    }

    public function test_toggle_enabled(): void
    {
        $project = Project::factory()->create();
        $threshold = Threshold::factory()->for($project)->create(['enabled' => true]);

        session(['active_project_id' => $project->id]);

        Livewire::test(ThresholdManager::class)
            ->call('toggle', $threshold->id);

        $this->assertFalse((bool) $threshold->fresh()->enabled);
    }

    public function test_cannot_mutate_other_project_threshold(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $threshold = Threshold::factory()->for($other)->create();

        session(['active_project_id' => $project->id]);

        $this->expectException(ModelNotFoundException::class);
        Livewire::test(ThresholdManager::class)->call('delete', $threshold->id);
    }

    public function test_shows_how_each_rule_stands_against_the_last_day(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);
        Threshold::factory()->for($project)->create(['key' => 'connection_pool_used', 'operator' => 'gt', 'value' => 80, 'enabled' => true]);
        Threshold::factory()->for($project)->create(['key' => 'connection_pool_used', 'operator' => 'gt', 'value' => 95, 'enabled' => true]);
        Threshold::factory()->for($project)->create(['key' => 'locks', 'operator' => 'gt', 'value' => 5, 'enabled' => true]);

        foreach ([40, 50, 60, 90] as $i => $value) {
            MetricSample::factory()->for($project)->create([
                'key' => 'connection_pool_used',
                'value' => $value,
                'captured_at' => now()->subMinutes(40 - $i * 10),
            ]);
        }

        Livewire::test(ThresholdManager::class)
            ->assertSee('1 lewat batas')
            ->assertSeeHtmlInOrder([
                'lebih dari <strong>80%</strong>', '90.0%', 'Lewat batas', '<strong>25%</strong> sampel 24 jam terakhir lewat batas',
                'lebih dari <strong>95%</strong>', '90.0%', 'Normal', 'Selalu dalam batas 24 jam terakhir',
                'Lock', 'Belum ada data',
            ])
            ->assertSeeHtml('24 jam terakhir: <strong>40.0</strong> sampai <strong>90.0</strong>, sekarang <strong>90.0</strong>.');
    }

    public function test_a_paused_rule_is_not_reported_as_breached(): void
    {
        $project = Project::factory()->create();
        session(['active_project_id' => $project->id]);
        Threshold::factory()->for($project)->create(['key' => 'connection_pool_used', 'operator' => 'gt', 'value' => 80, 'enabled' => false]);
        MetricSample::factory()->for($project)->create(['key' => 'connection_pool_used', 'value' => 90, 'captured_at' => now()]);

        Livewire::test(ThresholdManager::class)
            ->assertSee('Nonaktif')
            ->assertDontSee('1 lewat batas')
            ->assertSeeHtml('<strong>100%</strong> sampel 24 jam terakhir lewat batas');
    }

    public function test_without_a_project_the_page_asks_for_one_instead_of_offering_the_form(): void
    {
        Livewire::test(ThresholdManager::class)
            ->assertSee('Belum ada project dipilih')
            ->assertDontSee('Tambah threshold');
    }
}
