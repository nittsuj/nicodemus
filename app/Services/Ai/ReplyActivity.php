<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Str;
use Prism\Prism\ValueObjects\ToolCall;

/**
 * What the agent is doing while one reply is being made: thinking, running a
 * tool, writing. Shown live in the chat and never saved, so the model's
 * reasoning is visible while it works but does not become part of the chat.
 */
final class ReplyActivity
{
    /** Only the end of the reasoning is shown; it can run to thousands of words. */
    private const THOUGHT_LENGTH = 400;

    private const TOOL_LABELS = [
        'list_tables' => 'Melihat daftar tabel',
        'get_table_schema' => 'Memeriksa struktur tabel',
        'get_slow_queries' => 'Mencari query paling lambat',
        'check_connection_pool' => 'Memeriksa connection pool',
        'analyze_table_bloat' => 'Mengukur ukuran dan bloat tabel',
        'get_metric_summary' => 'Membaca ringkasan metrik',
        'propose_mutation' => 'Mengajukan perubahan untuk disetujui',
        'read_log' => 'Membaca log aplikasi',
    ];

    /** @var list<array{number: int, kind: string, label: string, detail: string, state: string, id: ?string, started: int, ms: int}> */
    private array $steps = [];

    private int $opened = 0;

    public function __construct()
    {
        $this->open('wait', 'Menghubungi model AI');
    }

    public function thinking(string $delta): void
    {
        if (! $this->isLast('think')) {
            $this->open('think', 'Berpikir');
        }

        $last = array_key_last($this->steps);
        $this->steps[$last]['detail'] = mb_substr($this->steps[$last]['detail'].$delta, -self::THOUGHT_LENGTH);
    }

    public function toolStarted(ToolCall $call): void
    {
        // A table or file name says what is looked at; a bare number would not.
        $detail = collect($call->arguments())->filter(fn (mixed $value): bool => is_string($value))->implode(', ');

        // Calls of one step run together, so an earlier one is not finished yet.
        $this->open('tool', self::TOOL_LABELS[$call->name] ?? "Menjalankan {$call->name}", Str::limit(Str::squish($detail), 80), $call->id);
    }

    /**
     * @param  int|null  $durationMs  The tool's own time. Results arrive only once every
     *                                tool of a step is done, so the clock here would be too long.
     */
    public function toolFinished(string $id, bool $success, ?int $durationMs = null): void
    {
        foreach ($this->steps as $index => $step) {
            if ($step['kind'] === 'tool' && $step['id'] === $id) {
                $this->steps[$index] = ['state' => $success ? 'done' : 'failed', 'ms' => $durationMs ?? $this->elapsed($step)] + $step;
            }
        }

        if (! collect($this->steps)->contains('state', 'active')) {
            $this->open('wait', 'Membaca hasilnya');
        }
    }

    public function writing(): void
    {
        if (! $this->isLast('write')) {
            $this->open('write', 'Menulis jawaban');
        }
    }

    public function render(): string
    {
        $steps = array_map(
            fn (array $step): array => $step['state'] === 'active' ? ['ms' => $this->elapsed($step)] + $step : $step,
            $this->steps,
        );

        return view('livewire.chat.partials.activity', ['steps' => $steps])->render();
    }

    /** "8 dtk", "1 mnt 5 dtk". The running step is counted in the browser with the same wording. */
    public static function duration(int $ms): string
    {
        $seconds = intdiv($ms, 1000);

        return match (true) {
            $seconds < 1 => '<1 dtk',
            $seconds < 60 => "{$seconds} dtk",
            default => intdiv($seconds, 60).' mnt '.($seconds % 60).' dtk',
        };
    }

    /**
     * @param  array{started: int}  $step
     */
    private function elapsed(array $step): int
    {
        return max(0, now()->getTimestampMs() - $step['started']);
    }

    private function isLast(string $kind): bool
    {
        return ($this->steps[array_key_last($this->steps)]['kind'] ?? null) === $kind;
    }

    private function open(string $kind, string $label, string $detail = '', ?string $id = null): void
    {
        // Waiting is only worth showing while it lasts.
        $this->steps = array_values(array_filter($this->steps, fn (array $step): bool => $step['kind'] !== 'wait'));

        foreach ($this->steps as $index => $step) {
            if ($step['state'] === 'active' && ! ($kind === 'tool' && $step['kind'] === 'tool')) {
                $this->steps[$index] = ['state' => 'done', 'ms' => $this->elapsed($step)] + $step;
            }
        }

        $this->steps[] = [
            'number' => ++$this->opened,
            'kind' => $kind,
            'label' => $label,
            'detail' => $detail,
            'state' => 'active',
            'id' => $id,
            'started' => now()->getTimestampMs(),
            'ms' => 0,
        ];
    }
}
