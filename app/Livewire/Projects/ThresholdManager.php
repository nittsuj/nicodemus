<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Enums\MetricKey;
use App\Enums\ThresholdOperator;
use App\Livewire\Concerns\ShowsToasts;
use App\Models\Project;
use App\Models\Threshold;
use App\Services\Monitoring\MetricSeriesService;
use App\Support\Rbac;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Threshold')]
class ThresholdManager extends Component
{
    use ShowsToasts;

    /** How far back a rule's chart and its "over the limit" share look. */
    private const TREND_MINUTES = 1440;

    public ?string $activeProjectId = null;

    public string $key = 'connection_pool_used';

    public string $operator = 'gt';

    public float $value = 80.0;

    public bool $enabled = true;

    public ?string $editingId = null;

    public function mount(): void
    {
        $this->activeProjectId = session('active_project_id');
    }

    protected function rules(): array
    {
        return [
            'key' => ['required', Rule::in(MetricKey::values())],
            'operator' => ['required', 'in:gt,gte,lt,lte,eq,ne'],
            'value' => ['required', 'numeric'],
            'enabled' => ['boolean'],
        ];
    }

    public function save(): void
    {
        $this->authorize(Rbac::MANAGE_THRESHOLDS);

        $this->validate();

        if ($this->editingId !== null) {
            $threshold = Threshold::where('project_id', $this->activeProjectId)
                ->findOrFail($this->editingId);
            $threshold->update([
                'key' => $this->key,
                'operator' => $this->operator,
                'value' => $this->value,
                'enabled' => $this->enabled,
            ]);
        } else {
            Threshold::create([
                'project_id' => $this->activeProjectId,
                'key' => $this->key,
                'operator' => $this->operator,
                'value' => $this->value,
                'enabled' => $this->enabled,
            ]);
        }

        $this->toast($this->editingId ? 'Threshold diperbarui.' : 'Threshold ditambahkan.');
        $this->resetForm();
    }

    public function edit(string $id): void
    {
        $this->authorize(Rbac::MANAGE_THRESHOLDS);

        $threshold = Threshold::where('project_id', $this->activeProjectId)
            ->findOrFail($id);

        $this->editingId = $threshold->id;
        $this->key = $threshold->key;
        $this->operator = $threshold->operator->value;
        $this->value = (float) $threshold->value;
        $this->enabled = (bool) $threshold->enabled;
    }

    public function delete(string $id): void
    {
        $this->authorize(Rbac::MANAGE_THRESHOLDS);

        Threshold::where('project_id', $this->activeProjectId)
            ->findOrFail($id)
            ->delete();

        $this->toast('Threshold dihapus.');
    }

    public function toggle(string $id): void
    {
        $this->authorize(Rbac::MANAGE_THRESHOLDS);

        $threshold = Threshold::where('project_id', $this->activeProjectId)
            ->findOrFail($id);
        $threshold->update(['enabled' => ! $threshold->enabled]);

        $this->toast($threshold->enabled ? 'Threshold diaktifkan.' : 'Threshold dinonaktifkan.');
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->key = 'connection_pool_used';
        $this->operator = 'gt';
        $this->value = 80.0;
        $this->enabled = true;
        $this->resetValidation();
    }

    /**
     * Every rule with the last 24 hours of its metric: the latest value, whether
     * it breaches right now, and how much of the day was spent over the limit.
     *
     * @param  Collection<string, array<string, mixed>>  $series
     * @return Collection<int, array{threshold: Threshold, metric: MetricKey|null, trend: array<string, mixed>|null, breached: bool, over_pct: int}>
     */
    private function rulesWithTrend(Project $project, Collection $series): Collection
    {
        return $project->thresholds()->orderBy('key')->orderBy('value')->get()
            ->toBase()
            ->map(function (Threshold $threshold) use ($series): array {
                $trend = $series->get($threshold->key);

                // Asks the operator, not isBreachedBy(): a paused rule also shows how often it would fire.
                $over = $trend === null ? 0 : 100 * $trend['values']
                    ->filter(fn (float $value): bool => $threshold->operator->matches($value, $threshold->value))
                    ->count() / $trend['values']->count();

                return [
                    'threshold' => $threshold,
                    'metric' => MetricKey::tryFrom($threshold->key),
                    'trend' => $trend,
                    'breached' => $trend !== null && $threshold->isBreachedBy($trend['latest']),
                    // Rounded up, so a short spike never reads as "never".
                    'over_pct' => (int) ceil($over),
                ];
            });
    }

    public function render(MetricSeriesService $metrics): View
    {
        $project = Project::find($this->activeProjectId);
        $series = $project === null ? collect() : $metrics->series($project, self::TREND_MINUTES);
        $rules = $project === null ? collect() : $this->rulesWithTrend($project, $series);

        return view('livewire.projects.threshold-manager', [
            'hasProject' => $project !== null,
            'rules' => $rules,
            'breachedCount' => $rules->where('breached', true)->count(),
            'series' => $series,
            'operators' => ThresholdOperator::cases(),
            'metricKeys' => MetricKey::cases(),
        ]);
    }
}
