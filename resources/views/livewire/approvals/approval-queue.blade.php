<x-slot:subtitle>
    {{ $this->activeProjectId === null ? 'Pilih project di sidebar' : 'Perintah yang diusulkan agen. Tidak ada yang dijalankan sebelum kamu setujui.' }}
</x-slot:subtitle>

<div>
<div class="od-stack" style="gap:28px"
     x-data="{
        confirm: null,
        ask(kind, el) { this.confirm = { kind, id: el.dataset.id, command: el.dataset.command, project: el.dataset.project, effect: el.dataset.effect } },
        run() { const c = this.confirm; this.confirm = null; c.kind === 'approve' ? $wire.approve(c.id) : $wire.deny(c.id) },
     }"
     x-on:keydown.escape.window="confirm = null">

    {{-- Confirms a decision with the exact command and target in view, in
         place of the browser's confirm(): running SQL cannot be undone. --}}
    <template x-if="confirm">
        <div class="overlay" x-on:click.self="confirm = null">
            <div class="card dialog od-stack" role="alertdialog" aria-modal="true"
                 aria-labelledby="decisionTitle" aria-describedby="decisionText" x-trap.noscroll="confirm">
                <h2 id="decisionTitle" class="dialog-title"
                    x-text="confirm.kind === 'approve' ? 'Jalankan perintah ini?' : 'Tolak usulan ini?'"></h2>
                <p id="decisionText" class="muted small" style="margin:0">
                    <span x-show="confirm.kind === 'approve'">Perintah langsung dijalankan di <strong x-text="confirm.project" style="color:var(--adbm-text)"></strong> dan tidak bisa dibatalkan. <span x-text="confirm.effect"></span></span>
                    <span x-show="confirm.kind === 'deny'">Perintah tidak dijalankan. Agen diberi tahu bahwa kamu menolaknya.</span>
                </p>
                <pre class="code" x-text="confirm.command"></pre>
                <div class="od-row" style="gap:8px;justify-content:flex-end">
                    <button type="button" class="btn ghost" x-on:click="confirm = null">Batal</button>
                    <button type="button" class="btn" :class="confirm.kind === 'approve' ? 'primary' : 'danger'" x-on:click="run()"
                            x-text="confirm.kind === 'approve' ? 'Jalankan di ' + confirm.project : 'Tolak usulan'"></button>
                </div>
            </div>
        </div>
    </template>

    @if ($activeProjectId === null)
        <div class="card">
            <x-empty icon="db" title="Belum ada project dipilih">Pilih project di sidebar untuk melihat usulan dan riwayat keputusannya.</x-empty>
        </div>
    @else
        <section class="od-stack" style="gap:12px">
            <div class="od-row" style="gap:10px">
                <h2 class="card-title">Menunggu persetujuan</h2>
                @if ($actions->isNotEmpty())
                    <span class="badge warn">{{ $actions->count() }} usulan</span>
                @endif
            </div>

            @forelse ($actions as $action)
                @php
                    [$icon, $tone] = match ($action->category) {
                        \App\Enums\ActionCategory::Maintenance => ['tool', 'info'],
                        \App\Enums\ActionCategory::Ddl => ['grid', 'warn'],
                        \App\Enums\ActionCategory::Dml => ['edit', 'warn'],
                    };
                    $target = $action->project?->name ?? 'database target';
                @endphp

                <article class="card proposal" wire:key="proposal-{{ $action->id }}">
                    <header class="proposal-head">
                        <span class="stat-icon {{ $tone }}"><svg class="od-icon"><use href="#i-{{ $icon }}" /></svg></span>
                        <div class="od-stack" style="gap:2px">
                            <h3 class="card-title">{{ $action->category->label() }}</h3>
                            <span class="muted small">{{ $action->category->effect() }}</span>
                        </div>
                    </header>

                    <pre class="code language-sql">{{ $action->command }}</pre>

                    <footer class="proposal-foot">
                        <dl class="facts">
                            <div>
                                <dt>Target</dt>
                                <dd>{{ $target }} ({{ $action->engine->label() }})</dd>
                            </div>
                            <div>
                                <dt>Diajukan</dt>
                                <dd title="{{ $action->proposed_at }}">{{ $action->proposed_at->diffForHumans() }}</dd>
                            </div>
                            <div>
                                <dt>Kedaluwarsa</dt>
                                <dd title="{{ $action->expiresAt() }}" @class(['tone-warn' => $action->expiresAt()->lte(now()->addHours(3))])>
                                    {{ $action->expiresAt()->diffForHumans() }}
                                </dd>
                            </div>
                            {{-- History only opens your own chats, so the link is left out for someone else's. --}}
                            @if ($action->chatSession !== null && $action->chatSession->user_id === auth()->id())
                                <div>
                                    <dt>Asal</dt>
                                    <dd><a href="{{ route('chat.history.show', $action->chatSession) }}">{{ $action->chatSession->title ?? 'Chat tanpa judul' }}</a></dd>
                                </div>
                            @endif
                        </dl>

                        <div class="od-row" style="gap:8px"
                             data-id="{{ $action->id }}"
                             data-command="{{ $action->command }}"
                             data-effect="{{ $action->category->effect() }}"
                             data-project="{{ $target }}">
                            @can('approve-actions')
                                <span class="muted small" role="status" wire:loading wire:target="approve('{{ $action->id }}')">Menjalankan…</span>

                                <button type="button" class="btn danger" x-on:click="ask('deny', $el.parentElement)"
                                        wire:loading.attr="disabled" wire:target="approve,deny">
                                    <svg class="od-icon"><use href="#i-x" /></svg>
                                    Tolak
                                </button>

                                <button type="button" class="btn primary" x-on:click="ask('approve', $el.parentElement)"
                                        wire:loading.attr="disabled" wire:target="approve,deny">
                                    <svg class="od-icon"><use href="#i-check" /></svg>
                                    Setujui
                                </button>
                            @else
                                <span class="muted small">Menunggu persetujuan admin</span>
                            @endcan
                        </div>
                    </footer>
                </article>
            @empty
                <div class="card">
                    <x-empty icon="shield" title="Tidak ada yang perlu diputuskan">
                        Saat agen di chat mengusulkan perubahan, perintahnya menunggu di sini.
                        <x-slot:action>
                            <a class="btn" href="{{ route('chat') }}">
                                <svg class="od-icon"><use href="#i-chat" /></svg>
                                Buka chat
                            </a>
                        </x-slot:action>
                    </x-empty>
                </div>
            @endforelse
        </section>

        <section class="od-stack" style="gap:12px">
            <div class="od-row" style="gap:10px;align-items:baseline">
                <h2 class="card-title">Riwayat keputusan</h2>
                @if ($history->isNotEmpty())
                    <span class="muted small">{{ $history->count() }} terakhir</span>
                @endif
            </div>

            <div class="card">
                @if ($history->isEmpty())
                    <x-empty icon="clock">Belum ada keputusan yang tercatat.</x-empty>
                @else
                    <div class="table-wrap">
                        <table class="table decisions">
                            <thead>
                                <tr>
                                    <th>Keputusan</th>
                                    <th>Perintah dan hasil</th>
                                    <th>Oleh</th>
                                    <th>Waktu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($history as $log)
                                    <tr wire:key="decision-{{ $log->id }}">
                                        <td><span class="badge {{ $log->decision->tone() }}">{{ $log->decision->label() }}</span></td>
                                        <td class="decision-command">
                                            <span class="literal">{{ $log->command }}</span>
                                            @if ($log->error)
                                                <span class="small tone-breach">{{ \Illuminate\Support\Str::limit($log->error, 200) }}</span>
                                            @elseif ($log->result)
                                                <span class="small muted">{{ \Illuminate\Support\Str::limit($log->result, 200) }}</span>
                                            @endif
                                        </td>
                                        {{-- "user" is the column's default, from before the name was recorded. --}}
                                        <td class="small">{{ $log->actor === 'user' ? 'Tidak tercatat' : $log->actor }}</td>
                                        <td class="muted small" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    @endif
</div>
</div>
