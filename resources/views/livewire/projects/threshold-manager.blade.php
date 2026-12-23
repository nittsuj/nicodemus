<x-slot:subtitle>
    {{ $hasProject ? 'Batas yang memicu peringatan, khusus untuk project aktif' : 'Pilih project di sidebar' }}
</x-slot:subtitle>

<div class="od-stack" style="gap:28px">
    @if (! $hasProject)
        <div class="card">
            <x-empty icon="db" title="Belum ada project dipilih">Threshold berlaku per project. Pilih project di sidebar untuk melihat dan mengatur batasnya.</x-empty>
        </div>
    @else
        <section class="od-stack" style="gap:12px">
            <div class="od-row" style="gap:10px">
                <h2 class="card-title">Aturan</h2>
                @if ($breachedCount > 0)
                    <span class="badge breach">{{ $breachedCount }} lewat batas</span>
                @elseif ($rules->isNotEmpty())
                    <span class="muted small">{{ $rules->count() }} aturan</span>
                @endif
            </div>

            @forelse ($rules as $rule)
                @php
                    $threshold = $rule['threshold'];
                    $percent = $rule['metric']?->unit() === '%' ? '%' : '';
                    [$tone, $icon, $state] = match (true) {
                        ! $threshold->enabled => ['', 'pause', 'Nonaktif'],
                        $rule['trend'] === null => ['', 'info', 'Belum ada data'],
                        $rule['breached'] => ['breach', 'alert', 'Lewat batas'],
                        default => ['ok', 'check', 'Normal'],
                    };
                @endphp

                <article class="card rule {{ $rule['breached'] ? 'is-breach' : '' }}" wire:key="threshold-{{ $threshold->id }}">
                    @if ($editingId === $threshold->id)
                        <div class="rule-edit od-stack" style="gap:14px">
                            <h3 class="card-title">Ubah threshold</h3>
                            @include('livewire.projects.partials.threshold-form')
                        </div>
                    @else
                        <div class="rule-name">
                            <span class="stat-icon {{ $tone }}"><svg class="od-icon"><use href="#i-{{ $icon }}" /></svg></span>
                            <div class="od-stack" style="gap:2px">
                                <h3 class="card-title">{{ $rule['metric']?->displayName() ?? $threshold->key }}</h3>
                                <span class="muted small">Peringatkan jika {{ $threshold->operator->label() }} <strong>{{ \Illuminate\Support\Number::format($threshold->value, maxPrecision: 1) }}{{ $percent }}</strong></span>
                            </div>
                        </div>

                        <div class="rule-now">
                            @if ($rule['trend'] !== null)
                                <span class="metric sm">{{ number_format($rule['trend']['latest'], 1) }}{{ $percent }}</span>
                            @endif
                            <span class="badge {{ $tone }}">{{ $state }}</span>
                            @if ($rule['trend'] !== null)
                                <span class="muted small" title="{{ $rule['trend']['captured_at'] }}">{{ $rule['trend']['captured_at']->diffForHumans() }}</span>
                            @endif
                        </div>

                        <div class="rule-trend">
                            @if ($rule['trend'] !== null)
                                <div class="rule-chart" style="color:var(--adbm-{{ ! $threshold->enabled ? 'muted' : ($rule['breached'] ? 'danger' : 'accent') }})">
                                    <x-dashboard.metric-chart :values="$rule['trend']['values']" :limit="$threshold->value" />
                                </div>
                                <span class="muted small">
                                    @if ($rule['over_pct'] === 0)
                                        Selalu dalam batas 24 jam terakhir
                                    @else
                                        <strong>{{ $rule['over_pct'] }}%</strong> sampel 24 jam terakhir lewat batas
                                    @endif
                                </span>
                            @else
                                <span class="muted small">Tidak ada sampel dalam 24 jam terakhir.</span>
                            @endif
                        </div>

                        @can('manage-thresholds')
                            <div class="rule-actions">
                                <button type="button" class="btn sm ghost" wire:click="toggle('{{ $threshold->id }}')">
                                    <svg class="od-icon"><use href="#i-{{ $threshold->enabled ? 'pause' : 'play' }}" /></svg>
                                    {{ $threshold->enabled ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                                <button type="button" class="btn sm ghost" wire:click="edit('{{ $threshold->id }}')">
                                    <svg class="od-icon"><use href="#i-edit" /></svg>
                                    Ubah
                                </button>
                                <button type="button" class="btn sm danger" wire:click="delete('{{ $threshold->id }}')"
                                        wire:confirm="Hapus aturan ini? Metriknya tidak lagi memicu peringatan."
                                        aria-label="Hapus aturan {{ $rule['metric']?->displayName() ?? $threshold->key }}">
                                    <svg class="od-icon"><use href="#i-trash" /></svg>
                                </button>
                            </div>
                        @endcan
                    @endif
                </article>
            @empty
                <div class="card">
                    <x-empty icon="gauge" title="Belum ada aturan">
                        @can('manage-thresholds')
                            Tanpa aturan, tidak ada metrik yang memicu peringatan. Tambahkan yang pertama di bawah.
                        @else
                            Tanpa aturan, tidak ada metrik yang memicu peringatan. Minta admin menambahkannya.
                        @endcan
                    </x-empty>
                </div>
            @endforelse
        </section>

        @can('manage-thresholds')
            @if ($editingId === null)
                <section class="od-stack" style="gap:12px">
                    <h2 class="card-title">Tambah threshold</h2>
                    <div class="card">
                        @include('livewire.projects.partials.threshold-form')
                    </div>
                </section>
            @endif
        @endcan
    @endif
</div>
