<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductionLoginHintTest extends TestCase
{
    public function test_demo_accounts_are_hidden_on_login_page_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('admin@kpi.test')
            ->assertDontSee('Akun demo');
    }

    public function test_demo_accounts_are_shown_on_login_page_outside_production(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('admin@kpi.test');
    }
}
