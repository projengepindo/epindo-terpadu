<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XsrfCookieIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_do_not_set_the_shared_xsrf_cookie(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertCookieMissing('XSRF-TOKEN');
    }

    public function test_form_post_without_csrf_token_is_still_rejected(): void
    {
        $this->enableCsrfVerification();

        $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'secret-pass'])
            ->assertStatus(419);
    }

    public function test_form_post_with_session_csrf_token_is_accepted(): void
    {
        $this->enableCsrfVerification();

        User::factory()->create([
            'email' => 'staff@example.test',
            'password' => 'secret-pass',
            'is_active' => true,
        ]);

        $this->withSession(['_token' => 'csrf-token-for-test'])
            ->post(route('login.store'), [
                '_token' => 'csrf-token-for-test',
                'email' => 'staff@example.test',
                'password' => 'secret-pass',
            ])
            ->assertRedirect(route('dashboard'));
    }

    /**
     * Laravel melewati verifikasi CSRF saat berjalan di unit test (env "testing").
     */
    private function enableCsrfVerification(): void
    {
        $this->app['env'] = 'local';
    }
}
