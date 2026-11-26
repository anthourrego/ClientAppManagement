<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDOException;

class CheckDeploymentReadiness extends Command
{
    protected $signature = 'panel:check-deployment';

    protected $description = 'Validar requisitos de configuración antes del despliegue';

    public function handle(): int
    {
        $failures = 0;

        $this->reportCheck(
            'PHP 8.3 hasta 8.x',
            PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 90000,
            'Seleccione una versión de PHP compatible con ^8.3 en WampServer.',
            $failures,
        );

        foreach (['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pcre', 'pdo', 'session', 'tokenizer', 'xml'] as $extension) {
            $this->reportCheck(
                "Extensión PHP {$extension}",
                extension_loaded($extension),
                "Habilite {$extension} en la versión de PHP utilizada por WampServer.",
                $failures,
            );
        }

        $this->reportCheck(
            'Entorno de producción',
            app()->environment('production'),
            'Configure APP_ENV=production.',
            $failures,
        );
        $this->reportCheck(
            'Modo de depuración desactivado',
            config('app.debug') === false,
            'Configure APP_DEBUG=false.',
            $failures,
        );
        $this->reportCheck(
            'Clave de aplicación configurada',
            is_string(config('app.key')) && trim(config('app.key')) !== '',
            'Configure APP_KEY; no regenere una clave de una instalación existente.',
            $failures,
        );
        $this->reportCheck(
            'URL HTTPS válida',
            $this->hasHttpsAppUrl(),
            'Configure APP_URL con la URL HTTPS definitiva del panel.',
            $failures,
        );
        $this->reportCheck(
            'Recursos frontend compilados',
            is_file(public_path('build/manifest.json')),
            'Compile los recursos con npm run build.',
            $failures,
        );

        foreach ([
            'storage' => storage_path(),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ] as $directory => $path) {
            $this->reportCheck(
                "Directorio {$directory} escribible por PHP CLI",
                is_dir($path) && is_writable($path),
                "Conceda permisos de escritura al usuario del servicio web sobre {$directory}.",
                $failures,
            );
        }

        $connectionName = (string) config('database.default');
        $connection = config("database.connections.{$connectionName}");
        $driver = is_array($connection) ? ($connection['driver'] ?? null) : null;
        $databaseExtension = match ($driver) {
            'sqlsrv' => 'pdo_sqlsrv',
            'mysql', 'mariadb' => 'pdo_mysql',
            'pgsql' => 'pdo_pgsql',
            'sqlite' => 'pdo_sqlite',
            default => null,
        };

        $this->reportCheck(
            'Controlador de base de datos configurado',
            $databaseExtension !== null,
            'Configure un controlador compatible: SQL Server, MySQL, MariaDB, PostgreSQL o SQLite.',
            $failures,
        );

        if ($databaseExtension !== null) {
            $extensionLoaded = extension_loaded($databaseExtension);
            $this->reportCheck(
                "Extensión de base de datos {$databaseExtension}",
                $extensionLoaded,
                "Habilite {$databaseExtension} en la versión de PHP usada por consola y Apache.",
                $failures,
            );

            if ($extensionLoaded) {
                try {
                    DB::connection($connectionName)->select('select 1');
                    $this->reportCheck(
                        'Conexión de base de datos',
                        true,
                        '',
                        $failures,
                    );
                } catch (PDOException $exception) {
                    $this->reportCheck(
                        'Conexión de base de datos',
                        false,
                        'Falló la consulta de solo lectura ('.get_class($exception).'). Revise controlador, credenciales, servidor y conectividad; no se muestran datos de conexión.',
                        $failures,
                    );
                }
            }
        }

        $this->newLine();
        $this->line('Esta revisión no ejecuta migraciones ni modifica la base de datos.');
        $this->comment('La revisión usa PHP CLI; confirme también la versión/extensiones de PHP de Apache, DocumentRoot en public, mod_rewrite y permisos de escritura del servicio WampServer.');

        if ($failures > 0) {
            $this->error("Preflight no aprobado: {$failures} comprobación(es) requieren atención.");

            return self::FAILURE;
        }

        $this->info('Preflight aprobado para las comprobaciones ejecutables desde PHP CLI.');

        return self::SUCCESS;
    }

    private function hasHttpsAppUrl(): bool
    {
        $appUrl = config('app.url');

        return is_string($appUrl)
            && filter_var($appUrl, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($appUrl, PHP_URL_SCHEME)) === 'https';
    }

    private function reportCheck(string $label, bool $passed, string $failureMessage, int &$failures): void
    {
        if ($passed) {
            $this->info("OK: {$label}");

            return;
        }

        $this->error("FALLO: {$label}. {$failureMessage}");
        $failures++;
    }
}
