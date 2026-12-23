<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\ReplyActivity;
use Prism\Prism\ValueObjects\ToolCall;
use Tests\TestCase;

class ReplyActivityTest extends TestCase
{
    public function test_reasoning_is_shown_only_while_the_model_is_thinking(): void
    {
        $activity = new ReplyActivity;
        $this->assertStringContainsString('Menghubungi model AI…', $activity->render());

        $activity->thinking('Cek tabel ');
        $activity->thinking('orders dulu');
        $this->assertStringContainsString('Cek tabel orders dulu', $activity->render());
        $this->assertStringNotContainsString('Menghubungi model AI', $activity->render());

        $activity->writing();
        $this->assertStringNotContainsString('Cek tabel orders dulu', $activity->render());
        $this->assertStringContainsString('Menulis jawaban…', $activity->render());
    }

    public function test_tools_of_one_step_run_side_by_side_and_report_their_own_result(): void
    {
        $activity = new ReplyActivity;
        $activity->toolStarted(new ToolCall('1', 'get_table_schema', ['table' => 'orders']));
        $activity->toolStarted(new ToolCall('2', 'some_new_tool', []));

        $html = $activity->render();
        $this->assertSame(2, substr_count($html, 'class="active"'));
        $this->assertStringContainsString('orders', $html);
        $this->assertStringContainsString('Menjalankan some_new_tool…', $html);

        $activity->toolFinished('1', true);
        $this->assertStringNotContainsString('Membaca hasilnya', $activity->render());

        $activity->toolFinished('2', false);
        $html = $activity->render();
        $this->assertStringContainsString('gagal', $html);
        $this->assertStringContainsString('Membaca hasilnya…', $html);
    }

    public function test_model_text_is_escaped(): void
    {
        $activity = new ReplyActivity;
        $activity->thinking('<script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $activity->render());
    }

    public function test_only_the_end_of_long_reasoning_is_shown(): void
    {
        $activity = new ReplyActivity;
        $activity->thinking('AWAL '.str_repeat('x', 1000).' AKHIR');

        $this->assertStringContainsString('AKHIR', $activity->render());
        $this->assertStringNotContainsString('AWAL', $activity->render());
    }

    public function test_each_finished_step_keeps_its_own_duration(): void
    {
        $this->freezeTime();
        $activity = new ReplyActivity;
        $activity->thinking('Cek dulu');
        $this->travel(8)->seconds();
        $this->assertStringContainsString('data-ms="8000"', $activity->render());

        // Both results arrive after 70 seconds; the first tool itself took 2.
        $activity->toolStarted(new ToolCall('1', 'list_tables', []));
        $activity->toolStarted(new ToolCall('2', 'get_slow_queries', []));
        $this->travel(70)->seconds();
        $activity->toolFinished('1', true, 2000);
        $activity->toolFinished('2', true);

        $text = preg_replace('/\s+/', ' ', strip_tags($activity->render()));
        $this->assertStringContainsString('Berpikir 8 dtk', $text);
        $this->assertStringContainsString('Melihat daftar tabel 2 dtk', $text);
        $this->assertStringContainsString('Mencari query paling lambat 1 mnt 10 dtk', $text);
        $this->assertSame('<1 dtk', ReplyActivity::duration(400));
    }
}
