<?php

declare(strict_types=1);

namespace App\Enums;

enum ToolExecutionStatus: string
{
    case Success = 'success';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Success => 'Sukses',
            self::Error => 'Gagal',
        };
    }
}
