<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('users')->select('estado')->lockForUpdate()->get() as $user) {
                if (! in_array($user->estado, ['A', 'I'], true)) {
                    throw new RuntimeException('La tabla users contiene estados distintos de A e I; revíselos antes de migrar.');
                }
            }

            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_actived')->default(true);
            });

            DB::table('users')->where('estado', 'I')->update(['is_actived' => false]);

            Schema::table('users', function (Blueprint $table): void {
                $table->renameColumn('usuario', 'username');
                $table->renameColumn('clave', 'password');
                $table->renameColumn('ultimo_login', 'last_login_at');
                $table->dropColumn('estado');
            });
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La migración de columnas de usuarios no se revierte automáticamente.');
    }
};
