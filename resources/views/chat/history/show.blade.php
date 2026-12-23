<x-layouts.app>
    <x-slot:title>Riwayat chat</x-slot:title>
    <x-slot:heading>Riwayat chat</x-slot:heading>
    <x-slot:subtitle>{{ $session->messages->count() }} pesan tentang {{ $session->project->name }}</x-slot:subtitle>

    <x-slot:actions>
        <a class="btn sm ghost" href="{{ route('chat.history') }}">Semua percakapan</a>
    </x-slot:actions>

    <section class="od-stack" style="gap:12px">
        @forelse ($session->messages as $message)
            <article class="card od-stack" style="gap:8px">
                <div class="od-row" style="gap:8px">
                    <span class="badge {{ $message->role->value === 'user' ? 'info' : '' }}">{{ $message->role->label() }}</span>
                    <span class="muted small">{{ $message->created_at->format('Y-m-d H:i:s') }}</span>
                </div>

                @if ($message->role->value === 'assistant')
                    @if (trim((string) $message->content) === '')
                        <p class="muted small">Hanya memanggil alat, tanpa teks.</p>
                    @else
                        {{-- Same escaping as the chat: raw HTML in model output is not rendered. --}}
                        <div class="md">{!! \App\Livewire\Chat\ChatWindow::renderMarkdown($message->content) !!}</div>
                    @endif
                @else
                    <p style="white-space:pre-wrap;margin:0">{{ $message->content }}</p>
                @endif

                @if ($message->toolExecutionLogs->isNotEmpty())
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Agen</th>
                                    <th>Alat</th>
                                    <th>Status</th>
                                    <th>Durasi</th>
                                    <th>Detail</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($message->toolExecutionLogs as $log)
                                    <tr>
                                        <td>{{ $log->loggable?->name ?? 'Tidak diketahui' }}</td>
                                        <td class="literal">{{ $log->tool_name }}</td>
                                        <td>
                                            <span class="badge {{ $log->status->value === 'success' ? 'ok' : 'breach' }}">{{ $log->status->label() }}</span>
                                        </td>
                                        <td style="font-variant-numeric:tabular-nums">{{ $log->duration_ms !== null ? $log->duration_ms.' ms' : 'n/a' }}</td>
                                        <td>
                                            <details>
                                                <summary class="small">Argumen &amp; hasil</summary>
                                                <pre class="code" style="white-space:pre-wrap;overflow-wrap:anywhere;max-width:520px;margin-top:6px">{{ json_encode($log->arguments, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                                <pre class="code" style="white-space:pre-wrap;overflow-wrap:anywhere;max-width:520px;margin-top:6px">{{ $log->error ?? $log->result }}</pre>
                                            </details>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </article>
        @empty
            <div class="card"><x-empty icon="chat">Percakapan ini belum berisi pesan.</x-empty></div>
        @endforelse
    </section>
</x-layouts.app>
