<?php

declare(strict_types=1);

namespace App\Enums;

enum ChatRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case System = 'system';
    case Tool = 'tool';

    public function label(): string
    {
        return match ($this) {
            self::User => 'Kamu',
            self::Assistant => 'Agen',
            self::System => 'Sistem',
            self::Tool => 'Hasil alat',
        };
    }
}
