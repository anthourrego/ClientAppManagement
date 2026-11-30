<?php

namespace Tests\Feature\Http\Middleware;

use Tests\TestCase;

class HandleInertiaRequestsTest extends TestCase
{
    public function test_composer_package_version_is_shared_with_the_login_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Login')
                ->where('appVersion', '1.0.0'));
    }
}
