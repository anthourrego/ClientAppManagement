<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreatePanelUser extends Command
{
    protected $signature = 'panel:create-user';

    protected $description = 'Crear un usuario administrador del panel';

    public function handle(): int
    {
        $usuario = $this->ask('Usuario');
        $name = $this->ask('Nombre');
        $clave = $this->secret('Contraseña (mínimo 12 caracteres)');
        $confirmacion = $this->secret('Confirmar contraseña');

        $validator = Validator::make(
            compact('usuario', 'name', 'clave', 'confirmacion'),
            [
                'usuario' => ['required', 'string', 'min:3', 'max:15', 'regex:/\A[A-Za-z0-9_.-]+\z/D', 'unique:users,username'],
                'name' => ['required', 'string', 'min:2', 'max:255'],
                'clave' => ['required', 'string', 'min:12', 'max:72', 'same:confirmacion'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->username = $usuario;
        $user->name = $name;
        $user->password = password_hash($clave, PASSWORD_DEFAULT);
        $user->is_actived = true;
        $user->save();
        $this->info('Usuario administrador creado.');

        return self::SUCCESS;
    }
}
