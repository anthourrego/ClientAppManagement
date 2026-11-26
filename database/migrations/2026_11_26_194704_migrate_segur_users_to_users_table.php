<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            if (DB::table('users')->exists()) {
                throw new RuntimeException('La tabla users debe estar vacía antes de migrar las cuentas de Segur.');
            }

            if (DB::connection()->getDriverName() === 'sqlsrv') {
                DB::unprepared(<<<'SQL'
                    SET IDENTITY_INSERT users ON;
                    BEGIN TRY
                        INSERT INTO users (id, usuario, clave, estado, name, ultimo_login, created_at, updated_at)
                        SELECT id, usuario, clave, estado, name, ultimo_login, created_at, updated_at FROM Segur;
                    END TRY
                    BEGIN CATCH
                        SET IDENTITY_INSERT users OFF;
                        THROW;
                    END CATCH;
                    SET IDENTITY_INSERT users OFF;
                SQL);

                return;
            }

            DB::table('users')->insertUsing(
                ['id', 'usuario', 'clave', 'estado', 'name', 'ultimo_login', 'created_at', 'updated_at'],
                DB::table('Segur')->select('id', 'usuario', 'clave', 'estado', 'name', 'ultimo_login', 'created_at', 'updated_at'),
            );
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La migración de usuarios no se revierte automáticamente para proteger los datos.');
    }
};
