{{-- One form for both jobs: adding a rule below the list, editing one inside its own card. --}}
<form wire:submit="save" class="od-stack" style="gap:14px" wire:key="threshold-form-{{ $editingId ?? 'new' }}"
      @if ($editingId) x-data x-init="$nextTick(() => $el.querySelector('#th-value').focus())" @endif>
    <div class="threshold-fields">
        <div class="field">
            <label class="label" for="th-key">Metrik</label>
            <select id="th-key" class="input" wire:model.live="key">
                @foreach ($metricKeys as $metricKey)
                    <option value="{{ $metricKey->value }}">{{ $metricKey->displayName() }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label class="label" for="th-operator">Peringatkan jika</label>
            <select id="th-operator" class="input" wire:model="operator">
                @foreach ($operators as $operator)
                    <option value="{{ $operator->value }}">{{ $operator->label() }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label class="label" for="th-value">Nilai</label>
            <input id="th-value" class="input" type="number" step="0.1" wire:model="value" aria-describedby="th-hint" required>
        </div>
    </div>

    @foreach ($errors->all() as $error)
        <p class="small tone-breach" role="alert" style="margin:0">{{ $error }}</p>
    @endforeach

    <div class="threshold-form-foot">
        {{-- The recent range of the chosen metric, so the limit is not picked blind. --}}
        <p id="th-hint" class="muted small" style="margin:0">
            @if ($hint = $series->get($key))
                24 jam terakhir: <strong>{{ number_format($hint['min'], 1) }}</strong> sampai <strong>{{ number_format($hint['max'], 1) }}</strong>, sekarang <strong>{{ number_format($hint['latest'], 1) }}</strong>.
            @else
                Metrik ini belum punya data dalam 24 jam terakhir. Aturannya baru bekerja setelah ada sampel.
            @endif
        </p>

        <div class="od-row" style="gap:8px">
            @if ($editingId)
                <button type="button" class="btn ghost" wire:click="resetForm">Batal</button>
            @endif

            <button type="submit" class="btn primary" wire:loading.attr="disabled" wire:target="save">
                {{ $editingId ? 'Simpan perubahan' : 'Tambah threshold' }}
            </button>
        </div>
    </div>
</form>
