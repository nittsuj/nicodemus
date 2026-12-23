<section class="od-stack" style="gap:8px;min-height:0" aria-label="Log eksekusi tool">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <span class="label" style="display:flex;align-items:center;gap:6px">
            <svg class="od-icon" style="width:13px;height:13px"><use href="#i-tool" /></svg>
            Log tool
        </span>
        <span class="muted small" wire:loading wire:target="refreshLogs">memuat…</span>
    </div>

    <ul class="tool-log">
        @forelse ($this->logs as $log)
            @php($ok = $log->status === \App\Enums\ToolExecutionStatus::Success)
            <li wire:key="tool-log-{{ $log->id }}">
                <details>
                    <summary>
                        <span class="literal od-truncate">{{ $log->tool_name }}</span>
                        <span class="badge {{ $ok ? 'ok' : 'breach' }}">{{ $log->status->label() }}</span>
                        <svg class="od-icon chev" aria-hidden="true"><use href="#i-chev" /></svg>
                    </summary>
                    <span class="muted small">
                        {{ $log->created_at?->format('H:i:s') }} · {{ $log->duration_ms ?? '–' }} ms · IP {{ $log->ip_address ?? '–' }}
                    </span>
                    @if (! empty($log->arguments))
                        <span class="label">Parameter</span>
                        <pre class="code">{{ json_encode($log->arguments, JSON_UNESCAPED_SLASHES) }}</pre>
                    @endif
                    @if (! $ok && $log->error)
                        <span class="small tone-breach">{{ \Illuminate\Support\Str::limit($log->error, 160) }}</span>
                    @elseif ($log->result)
                        <span class="label">Hasil</span>
                        <pre class="code">{{ \Illuminate\Support\Str::limit($log->result, 2000) }}</pre>
                    @endif
                </details>
            </li>
        @empty
            <li class="muted small">Belum ada tool yang dijalankan di chat ini.</li>
        @endforelse
    </ul>
</section>
