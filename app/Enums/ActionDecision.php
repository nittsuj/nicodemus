<?php

declare(strict_types=1);

namespace App\Enums;

enum ActionDecision: string
{
    case Approved = 'approved';
    case Denied = 'denied';
    case Executed = 'executed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Disetujui',
            self::Denied => 'Ditolak',
            self::Executed => 'Dijalankan',
            self::Failed => 'Gagal',
        };
    }

    /**
     * Modifier of the .badge class for this decision.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Approved, self::Executed => 'ok',
            self::Denied => '',
            self::Failed => 'breach',
        };
    }
}
