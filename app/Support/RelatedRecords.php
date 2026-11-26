<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class RelatedRecords
{
    public static function delete(Closure $operation): void
    {
        try {
            $operation();
        } catch (QueryException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if ($code === 547 || ($exception->getConnectionName() === 'sqlite' && $code === 19)) {
                throw ValidationException::withMessages(['eliminar' => 'No se puede eliminar porque existen registros relacionados.']);
            }
            throw $exception;
        }
    }
}
