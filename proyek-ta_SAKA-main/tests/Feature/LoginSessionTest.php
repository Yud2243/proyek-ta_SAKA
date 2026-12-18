<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_an_expired_login_form_returns_to_login_and_can_be_submitted_again(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $loginUrl = route('login');

        $this->withSession(['_token' => 'current-token'])
            ->post(route('login.store'), $credentials + ['_token' => 'expired-token'])
            ->assertStatus(303)
            ->assertRedirect($loginUrl);
        $this->assertGuest();

        $this->get($loginUrl)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Sesi login berakhir.');

        $this->post(route('login.store'), $credentials + ['_token' => 'current-token'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_missing_csrf_token_still_returns_419_outside_browser_login(): void
    {
        $this->postJson(route('login.store'))->assertStatus(419);
        $this->post(route('logout'))->assertStatus(419);
    }
}
