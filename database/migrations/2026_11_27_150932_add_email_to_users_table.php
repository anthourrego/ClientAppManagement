<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La migración del correo de usuarios no se revierte automáticamente para proteger los datos.');
    }
};
