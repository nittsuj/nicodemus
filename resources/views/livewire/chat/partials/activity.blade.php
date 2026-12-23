<ol class="activity">
    @foreach ($steps as $step)
        <li class="{{ $step['state'] }}">
            @if ($step['state'] === 'active')
                <span class="activity-spin" aria-hidden="true"></span>
            @else
                <svg class="od-icon" aria-hidden="true"><use href="#i-{{ $step['state'] === 'failed' ? 'x' : 'check' }}" /></svg>
            @endif
            <span>
                {{ $step['label'] }}{{ $step['state'] === 'active' ? '…' : '' }}
                @if ($step['kind'] === 'tool' && $step['detail'] !== '')
                    <span class="literal muted">{{ $step['detail'] }}</span>
                @endif
                @if ($step['state'] === 'failed')
                    <span class="tone-breach">gagal</span>
                @endif
                @if ($step['state'] === 'active')
                    {{-- Counted on by activityTimer in the chat page: no events arrive while the model is silent. --}}
                    <span class="activity-time" data-step="{{ $step['number'] }}" data-ms="{{ $step['ms'] }}" aria-hidden="true"></span>
                @else
                    <span class="activity-time">{{ \App\Services\Ai\ReplyActivity::duration($step['ms']) }}</span>
                @endif
            </span>
            {{-- The reasoning itself, only while it is happening. Model text: always escaped. --}}
            @if ($step['kind'] === 'think' && $step['state'] === 'active' && trim($step['detail']) !== '')
                <p class="activity-thought" aria-hidden="true">{{ trim($step['detail']) }}</p>
            @endif
        </li>
    @endforeach
</ol>
