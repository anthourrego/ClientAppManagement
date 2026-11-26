<?php

namespace Tests\Feature;

use Tests\TestCase;

class CheckDeploymentReadinessTest extends TestCase
{
    public function test_deployment_preflight_passes_for_a_ready_runtime(): void
    {
        $this->app['env'] = 'production';

        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=',
            'app.url' => 'https://panel.example.test',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);

        $this->artisan('panel:check-deployment')
            ->expectsOutputToContain('Preflight aprobado')
            ->assertSuccessful();
    }

    public function test_deployment_preflight_fails_when_production_security_settings_are_invalid(): void
    {
        $this->app['env'] = 'production';

        config([
            'app.env' => 'production',
            'app.debug' => true,
            'app.key' => '',
            'app.url' => 'http://localhost',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);

        $this->artisan('panel:check-deployment')
            ->expectsOutputToContain('Configure APP_DEBUG=false.')
            ->expectsOutputToContain('Configure APP_KEY')
            ->expectsOutputToContain('Configure APP_URL con la URL HTTPS definitiva del panel.')
            ->assertFailed();
    }

    public function test_deployment_preflight_fails_for_an_unsupported_database_driver(): void
    {
        $this->app['env'] = 'production';

        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=',
            'app.url' => 'https://panel.example.test',
            'database.default' => 'unsupported',
        ]);

        $this->artisan('panel:check-deployment')
            ->expectsOutputToContain('Configure un controlador compatible')
            ->assertFailed();
    }
}
