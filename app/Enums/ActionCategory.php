<?php

declare(strict_types=1);

namespace App\Enums;

enum ActionCategory: string
{
    case Maintenance = 'maintenance';
    case Ddl = 'ddl';
    case Dml = 'dml';

    public function label(): string
    {
        return match ($this) {
            self::Maintenance => 'Perawatan tabel',
            self::Ddl => 'Perubahan struktur',
            self::Dml => 'Perubahan data',
        };
    }

    /**
     * What approving a command of this kind can do to the target database.
     */
    public function effect(): string
    {
        return match ($this) {
            self::Maintenance => 'Tabel bisa terkunci selama perintah berjalan.',
            self::Ddl => 'Bisa mengubah atau menghapus tabel beserta isinya.',
            self::Dml => 'Bisa mengubah atau menghapus isi tabel, atau hak akses.',
        };
    }
}
