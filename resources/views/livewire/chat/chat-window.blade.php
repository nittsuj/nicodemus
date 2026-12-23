<x-slot:subtitle>
    @if ($this->project)
        Agen hanya membaca {{ $this->project->name }}. Perubahan masuk ke antrean persetujuan.
    @else
        Agen membaca database dan mengusulkan perbaikan.
    @endif
</x-slot:subtitle>

<x-slot:actions>
    <a class="btn sm" href="{{ route('chat.history') }}">
        <svg class="od-icon"><use href="#i-clock" /></svg>
        Riwayat
    </a>
</x-slot:actions>


<div class="chat-hub" x-data="{ showCode: true }" :class="{ 'has-code': showCode && {{ count($this->codeBlocks) > 0 ? 'true' : 'false' }} }">
<aside class="card chat-sessions">
    {{-- Its own component: it talks to this one only through session-selected and message-sent. --}}
    <livewire:chat.session-list :active-session-id="$chatSessionId" key="chat-session-list" />
    {{-- Tools log: refreshes on message-sent, follows the open chat. --}}
    <livewire:chat.tool-log-panel :active-session-id="$chatSessionId" key="chat-tool-log-panel" />
</aside>

<div class="card" style="padding:0;overflow:hidden;min-height:0;display:flex;flex-direction:column" x-data="{ pending: '' }">
    @if ($this->project === null)
        {{-- "Choose a database first": opens on load and again when Kirim is pressed without a project. --}}
        <div x-data="{ open: true }"
             x-show="open"
             x-on:choose-project.window="open = true"
             x-on:keydown.escape.window="open = false"
             style="position:fixed;inset:0;z-index:60;display:grid;place-items:center;padding:16px;background:rgb(0 0 0 / 0.45)">
            <div class="card od-stack" role="dialog" aria-modal="true" aria-labelledby="chooseProjectTitle"
                 x-on:click.outside="open = false"
                 style="gap:14px;width:min(440px,100%);padding:22px;box-shadow:var(--adbm-shadow-pop)">
                <div class="od-stack" style="gap:4px">
                    <h2 id="chooseProjectTitle" style="font-family:var(--font-display);font-size:20px;font-weight:600;letter-spacing:-0.02em;margin:0">Database mana yang mau ditanyakan?</h2>
                    <p class="muted small" style="margin:0">Satu chat bekerja pada satu database.</p>
                </div>

                @if ($this->projects->isEmpty())
                    <p class="small" style="margin:0">Belum ada project. Tambahkan koneksi database terlebih dahulu.</p>
                    <flux:modal.trigger name="create-project-modal">
                        <button type="button" class="btn primary" x-on:click="open = false">
                            <svg class="od-icon"><use href="#i-plus" /></svg>
                            Tambah koneksi database
                        </button>
                    </flux:modal.trigger>
                @else
                    <ul class="od-stack" style="gap:8px;list-style:none;margin:0;padding:0">
                        @foreach ($this->projects as $project)
                            <li>
                                <a href="{{ route('switch-project', ['project' => $project->id, 'to' => 'chat']) }}"
                                   class="od-row pick"
                                   style="gap:10px;justify-content:space-between">
                                    <span class="od-row" style="gap:10px;min-width:0">
                                        <svg class="od-icon"><use href="#i-db" /></svg>
                                        <span class="od-truncate">{{ $project->name }}</span>
                                    </span>
                                    <span class="badge">{{ $project->driver->label() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <button type="button" class="btn ghost sm" style="align-self:flex-end" x-on:click="open = false">Nanti saja</button>
            </div>
        </div>
    @endif

    {{-- Opens at the newest message and follows a streaming reply, unless the reader scrolled up. --}}
    <div class="chat-log" aria-live="polite"
         x-data="{ follow: true }"
         x-init="$el.scrollTop = $el.scrollHeight;
                 const watcher = new MutationObserver(() => { if (follow) $el.scrollTop = $el.scrollHeight });
                 watcher.observe($el, { childList: true, subtree: true, characterData: true })"
         x-on:scroll="follow = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 80">
        @forelse ($messages as $message)
            @if ($message['role'] === 'tool')
                <div class="msg-note">
                    @if ($outcome = $message['decision'] ?? null)
                        @php($decision = \App\Enums\ActionDecision::from($outcome['decision']))
                        <div class="od-row" style="gap:8px;flex-wrap:wrap">
                            <span class="badge {{ $decision->tone() }}">{{ $decision->label() }}</span>
                            <span class="muted small">Keputusan atas usulan agen</span>
                        </div>
                        <code class="literal">{{ $outcome['command'] }}</code>
                        @if ($outcome['error'])
                            <span class="small tone-breach">{{ \Illuminate\Support\Str::limit($outcome['error'], 200) }}</span>
                        @endif
                    @else
                        <details>
                            <summary>
                                <svg class="od-icon"><use href="#i-tool" /></svg>
                                Hasil alat <span class="literal">{{ $message['tool'] ?? '' }}</span>
                                <svg class="od-icon chev" aria-hidden="true"><use href="#i-chev" /></svg>
                            </summary>
                            <pre class="code">{{ json_validate($message['content']) ? json_encode(json_decode($message['content']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $message['content'] }}</pre>
                        </details>
                    @endif
                </div>
            @elseif ($message['role'] === 'assistant')
                <div class="msg">
                    {{-- Model output is Markdown. Raw HTML in it is escaped and unsafe
                         links are dropped, so a reply cannot inject markup or scripts. --}}
                    <div class="md">{!! \App\Livewire\Chat\ChatWindow::renderMarkdown($message['content']) !!}</div>
                    @if (! empty($message['tools']))
                        <span class="msg-tools" title="Alat yang dipakai agen untuk jawaban ini">
                            <svg class="od-icon"><use href="#i-tool" /></svg>
                            <span>Alat: {{ implode(', ', $message['tools']) }}</span>
                        </span>
                        @if (in_array('propose_mutation', $message['tools'], true))
                            <a class="btn sm" style="align-self:flex-start" href="{{ route('approvals') }}">
                                <svg class="od-icon"><use href="#i-shield" /></svg>
                                Tinjau di Persetujuan
                            </a>
                        @endif
                    @endif
                    @isset($message['ms'])
                        <span class="msg-tools">Dijawab dalam {{ \App\Services\Ai\ReplyActivity::duration($message['ms']) }}</span>
                    @endisset
                </div>
            @else
                <div class="msg user">{{ $message['content'] }}</div>
            @endif
        @empty
            <div class="chat-start" wire:loading.remove wire:target="send">
                <x-empty icon="chat" title="Tanya apa saja tentang databasemu">
                    Agen memeriksa database lebih dulu, lalu menjawab dari hasilnya.
                    @if ($this->project)
                        <x-slot:action>
                            {{-- Fills the composer only; the user still reads it and presses Kirim. --}}
                            <ul class="chat-examples">
                                @foreach (\App\Livewire\Chat\ChatWindow::EXAMPLES as $example)
                                    <li>
                                        <button type="button" class="pick"
                                                x-on:click="$wire.input = @js($example); document.getElementById('chat-input').focus()">{{ $example }}</button>
                                    </li>
                                @endforeach
                            </ul>
                        </x-slot:action>
                    @endif
                </x-empty>
            </div>
        @endforelse

        {{-- Shown from the moment Kirim is pressed: wire:stream needs this element
             in the DOM before the request starts, or the streamed tokens have
             nowhere to land and the reply only appears when the request ends. --}}
        <div wire:loading.flex wire:target="send" class="od-stack" style="gap:12px">
            {{-- The user's own message, echoed while the server works on the reply. --}}
            <div class="msg user" x-show="pending !== ''" x-text="pending"></div>

            {{-- Live steps: thinking, tools, writing. See App\Services\Ai\ReplyActivity. --}}
            <div wire:stream="activity"
                 x-on:submit.window="starts = {}"
                 x-data="{
                    starts: {}, timer: null, watcher: null,
                    init() {
                        this.timer = setInterval(() => this.tick(), 250);
                        // Every streamed update replaces the list; fill the time in before it is painted.
                        this.watcher = new MutationObserver(() => this.tick());
                        this.watcher.observe(this.$el, { childList: true });
                    },
                    destroy() { clearInterval(this.timer); this.watcher.disconnect() },
                    tick() {
                        if (this.$root.offsetParent === null) return;
                        this.$root.querySelectorAll('[data-step]').forEach((el) => {
                            const start = this.starts[el.dataset.step] ??= Date.now() - Number(el.dataset.ms);
                            const s = Math.floor((Date.now() - start) / 1000);
                            el.textContent = s < 1 ? '' : s < 60 ? s + ' dtk' : Math.floor(s / 60) + ' mnt ' + (s % 60) + ' dtk';
                        });
                    },
                 }">{!! (new \App\Services\Ai\ReplyActivity)->render() !!}</div>

            <div class="msg">
                <div class="md" wire:stream="assistantContent">{!! \App\Livewire\Chat\ChatWindow::renderMarkdown($assistantContent) !!}</div>
            </div>
        </div>

        @if ($errorMessage !== null)
            <div class="alert" role="alert">
                <svg class="od-icon" style="color:var(--adbm-danger)"><use href="#i-alert" /></svg>
                <span>{{ $errorMessage }}</span>
            </div>
        @endif
    </div>

    <form wire:submit="send" x-on:submit="pending = ($wire.input || '').trim(); $nextTick(() => { $el.querySelector('input').value = '' })" class="od-row" style="gap:10px;border-top:1px solid var(--adbm-border);padding:12px 14px">
        <input type="text" id="chat-input" wire:model="input"
               class="input"
               placeholder="Tanya tentang database…"
               aria-label="Pesan"
               @disabled($isSending)>

        <button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="send" @disabled($isSending)>
            <span wire:loading.remove wire:target="send" class="od-row" style="gap:7px">
                <svg class="od-icon"><use href="#i-send" /></svg>
                Kirim
            </span>
            <span wire:loading wire:target="send">Memproses…</span>
        </button>
    </form>

    @if ($this->providerWithoutKey !== null)
        <p class="chat-notice small" role="status">
            <svg class="od-icon"><use href="#i-alert" /></svg>
            <span>
                Agen belum bisa menjawab: API key {{ $this->providerWithoutKey }} belum diisi.
                @can('manage-ai-settings')
                    <a href="{{ route('settings.ai') }}">Isi API key</a>
                @else
                    Minta admin mengisinya di Pengaturan AI.
                @endcan
            </span>
        </p>
    @endif

    @if (count($this->aiOptions) > 0)
        <div class="od-row" style="gap:8px;padding:0 14px 12px;margin-top:-4px">
            <label class="label" for="chat-ai-model" style="flex:none">Model AI</label>
            <select id="chat-ai-model" class="input" style="max-width:340px;padding-top:4px;padding-bottom:4px;font-size:13px"
                    wire:model.live="aiSettingId"
                    wire:loading.attr="disabled" wire:target="send">
                @foreach ($this->aiOptions as $option)
                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                @endforeach
            </select>
            @can('manage-ai-settings')
                <a href="{{ route('settings.ai') }}" class="muted small" style="flex:none">Kelola provider</a>
            @endcan
        </div>
    @endif
</div>

@if (count($this->codeBlocks) > 0)
    {{-- Code from the latest reply, highlighted by resources/js/highlight.js. The
         key changes with every new reply, so the tabs start over at the first block. --}}
    <aside class="card chat-code" x-show="showCode" aria-label="Kode dari jawaban terakhir"
           wire:key="code-panel-{{ count($messages) }}"
           x-data="{ tab: 0, copied: false }">
        <div class="od-row" style="gap:8px;justify-content:space-between;padding:10px 12px;border-bottom:1px solid var(--adbm-border)">
            <span class="od-row" style="gap:8px;font-weight:600;font-size:13.5px">
                <svg class="od-icon"><use href="#i-tool" /></svg>
                Kode
            </span>
            <button type="button" class="btn ghost sm" x-on:click="showCode = false" aria-label="Tutup panel kode">
                <svg class="od-icon"><use href="#i-x" /></svg>
            </button>
        </div>

        @if (count($this->codeBlocks) > 1)
            <div class="od-cluster" role="tablist" style="gap:6px;padding:8px 12px 0">
                @foreach ($this->codeBlocks as $index => $block)
                    <button type="button" role="tab" class="btn sm"
                            :class="tab === {{ $index }} ? 'primary' : 'ghost'"
                            :aria-selected="tab === {{ $index }}"
                            x-on:click="tab = {{ $index }}; copied = false">
                        <span class="literal">{{ $block['language'] }}</span> {{ $index + 1 }}
                    </button>
                @endforeach
            </div>
        @endif

        @foreach ($this->codeBlocks as $index => $block)
            @php($previewable = $block['language'] === 'html')
            <div class="od-stack md" style="gap:8px;padding:10px 12px;min-height:0;flex:1 1 auto" x-show="tab === {{ $index }}" role="tabpanel"
                 x-data="{ view: 'code' }">
                <div class="od-row" style="gap:6px;justify-content:space-between">
                    <span class="badge">{{ $block['language'] }}</span>
                    <span class="od-row" style="gap:6px">
                        @if ($previewable)
                            <button type="button" class="btn sm" :class="view === 'code' ? 'primary' : 'ghost'" x-on:click="view = 'code'">Kode</button>
                            <button type="button" class="btn sm" :class="view === 'preview' ? 'primary' : 'ghost'" x-on:click="view = 'preview'">Pratinjau</button>
                        @endif
                        <button type="button" class="btn ghost sm"
                                x-on:click="navigator.clipboard.writeText($refs.code{{ $index }}.textContent).then(() => { copied = true; setTimeout(() => copied = false, 1500) })">
                            <span x-text="copied ? 'Disalin' : 'Salin'">Salin</span>
                        </button>
                    </span>
                </div>
                <pre x-show="view === 'code'" style="margin:0;flex:1 1 auto;overflow:auto"><code x-ref="code{{ $index }}" class="language-{{ $block['language'] }}">{{ $block['code'] }}</code></pre>
                @if ($previewable)
                    {{-- An empty sandbox: no scripts, forms, popups, or access to this
                         app's origin, so AI-written HTML can only be looked at. --}}
                    <iframe x-show="view === 'preview'" x-cloak sandbox="" referrerpolicy="no-referrer" loading="lazy"
                            title="Pratinjau HTML" srcdoc="{{ $block['code'] }}"
                            style="flex:1 1 auto;width:100%;min-height:16rem;border:1px solid var(--adbm-border);border-radius:var(--adbm-radius-sm);background:#fff"></iframe>
                @endif
            </div>
        @endforeach
    </aside>
@endif

@if (count($this->codeBlocks) > 0)
    <button type="button" class="btn sm chat-code-reopen" x-show="!showCode" x-on:click="showCode = true">
        <svg class="od-icon"><use href="#i-tool" /></svg>
        Tampilkan kode
    </button>
@endif
</div>
