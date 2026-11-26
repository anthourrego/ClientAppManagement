<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlsrv') {
            throw new RuntimeException('La tabla Segur requiere SQL Server.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TABLE dbo.Segur (
                id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
                usuario varchar(15) NOT NULL UNIQUE,
                clave varchar(max) NOT NULL,
                estado char(1) NOT NULL DEFAULT 'A',
                name varchar(255) NOT NULL,
                ultimo_login datetime NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('La tabla Segur no se elimina automáticamente para proteger los usuarios.');
    }
};
