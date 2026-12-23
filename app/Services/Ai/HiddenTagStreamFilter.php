<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Removes <think>...</think> reasoning blocks from a streamed token feed,
 * including tags that are split across chunk boundaries.
 */
final class HiddenTagStreamFilter
{
    private const OPEN_TAG = '<think>';

    private const CLOSE_TAG = '</think>';

    private string $buffer = '';

    private bool $insideTag = false;

    private string $hidden = '';

    public function push(string $chunk): string
    {
        $this->buffer .= $chunk;
        $visible = '';

        while (true) {
            if ($this->insideTag) {
                $end = strpos($this->buffer, self::CLOSE_TAG);

                if ($end === false) {
                    $safe = $this->withoutPartialTag($this->buffer, self::CLOSE_TAG);
                    $this->hidden .= $safe;
                    $this->buffer = substr($this->buffer, strlen($safe));

                    return $visible;
                }

                $this->hidden .= substr($this->buffer, 0, $end);
                $this->buffer = substr($this->buffer, $end + strlen(self::CLOSE_TAG));
                $this->insideTag = false;

                continue;
            }

            $start = strpos($this->buffer, self::OPEN_TAG);

            if ($start === false) {
                $safe = $this->withoutPartialTag($this->buffer, self::OPEN_TAG);
                $visible .= $safe;
                $this->buffer = substr($this->buffer, strlen($safe));

                return $visible;
            }

            $visible .= substr($this->buffer, 0, $start);
            $this->buffer = substr($this->buffer, $start + strlen(self::OPEN_TAG));
            $this->insideTag = true;
        }
    }

    /**
     * The reasoning removed since the last call, for showing what the model is
     * thinking about while it works.
     */
    public function takeHidden(): string
    {
        $hidden = $this->hidden;
        $this->hidden = '';

        return $hidden;
    }

    /**
     * Flush text held back for tag detection. An unterminated think block is
     * discarded rather than shown as model output.
     */
    public function flush(): string
    {
        if ($this->insideTag) {
            $this->buffer = '';
            $this->insideTag = false;

            return '';
        }

        $visible = $this->buffer;
        $this->buffer = '';

        return $visible;
    }

    /**
     * Hold back a suffix that could be the beginning of the tag.
     */
    private function withoutPartialTag(string $text, string $tag): string
    {
        $max = min(strlen($text), strlen($tag) - 1);

        for ($length = $max; $length > 0; $length--) {
            if (substr($text, -$length) === substr($tag, 0, $length)) {
                return substr($text, 0, strlen($text) - $length);
            }
        }

        return $text;
    }
}
