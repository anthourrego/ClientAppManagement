<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlsrv') {
            throw new RuntimeException('La eliminación de EdadDecimal requiere SQL Server.');
        }

        DB::unprepared("IF OBJECT_ID(N'dbo.EdadDecimal', N'FN') IS NOT NULL DROP FUNCTION dbo.EdadDecimal");
    }

    public function down(): void
    {
        throw new RuntimeException('La eliminación de EdadDecimal no se revierte automáticamente.');
    }
};
