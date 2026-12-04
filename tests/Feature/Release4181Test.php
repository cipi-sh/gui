<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Services\AuthThrottle;
use CipiGui\Services\TwoFactorService;
use CipiGui\Tests\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;

/**
 * 4.18.1 (issue #34): failed sign-ins and failed 2FA codes are counted and the
 * next try waits; the invite link is throttled; an authenticator code is good
 * once.
 */
class Release4181Test extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private function wrongPassword(string $email = 'mario@cipi.local'): \Illuminate\Testing\TestResponse
    {
        return $this->post('/login', ['email' => $email, 'password' => 'not-the-password']);
    }

    private function wrongCode(): string
    {
        $valid = (new Google2FA)->getCurrentOtp(self::SECRET);

        return str_pad((string) (((int) $valid + 500000) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function withSecondFactor(): \CipiGui\Tests\Fixtures\User
    {
        return $this->member(['two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString(self::SECRET)]);
    }

    #[Test]
    public function the_sixth_password_is_not_tried_even_when_it_is_the_right_one(): void
    {
        $this->member();

        foreach (range(1, 5) as $i) {
            $this->wrongPassword()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        $this->post('/login', ['email' => 'mario@cipi.local', 'password' => 'secret-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Too many attempts', session('errors')->first('email'));
    }

    #[Test]
    public function a_json_request_gets_a_429(): void
    {
        $this->member();
        foreach (range(1, 5) as $i) {
            $this->postJson('/login', ['email' => 'mario@cipi.local', 'password' => 'nope'])->assertStatus(422);
        }

        $this->postJson('/login', ['email' => 'mario@cipi.local', 'password' => 'nope'])
            ->assertStatus(429)
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function the_limits_and_the_lockout_are_the_panels_config(): void
    {
        config(['cipi-gui.throttle.login_attempts' => 2, 'cipi-gui.throttle.lockout_seconds' => 90]);
        $this->member();

        $this->wrongPassword();
        $this->wrongPassword();
        $this->post('/login', ['email' => 'mario@cipi.local', 'password' => 'secret-password']);

        $this->assertGuest();
        $this->assertLessThanOrEqual(90, $this->availableForEmail('mario@cipi.local'));
        $this->assertGreaterThan(0, $this->availableForEmail('mario@cipi.local'));
    }

    private function availableForEmail(string $email): int
    {
        return RateLimiter::availableIn('cipi-gui:login:'.$email.'|127.0.0.1');
    }

    #[Test]
    public function another_account_is_not_locked_by_the_first(): void
    {
        $this->member();
        $this->admin();
        foreach (range(1, 6) as $i) {
            $this->wrongPassword();
        }

        $this->post('/login', ['email' => 'admin@cipi.local', 'password' => 'secret-password'])->assertRedirect();
        $this->assertAuthenticated();
    }

    #[Test]
    public function one_address_trying_many_accounts_is_stopped_too(): void
    {
        config(['cipi-gui.throttle.login_ip_attempts' => 3]);
        $this->admin();

        foreach (['a', 'b', 'c'] as $name) {
            $this->wrongPassword($name.'@cipi.local');
        }

        $this->post('/login', ['email' => 'admin@cipi.local', 'password' => 'secret-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function a_good_sign_in_starts_the_count_again(): void
    {
        $this->member();
        foreach (range(1, 4) as $i) {
            $this->wrongPassword();
        }
        $this->post('/login', ['email' => 'mario@cipi.local', 'password' => 'secret-password'])->assertRedirect();
        $this->post('/logout');

        foreach (range(1, 4) as $i) {
            $this->wrongPassword()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }
    }

    #[Test]
    public function the_sixth_code_is_not_tried_even_when_it_is_the_right_one(): void
    {
        $this->actingAs($this->withSecondFactor());

        foreach (range(1, 5) as $i) {
            $this->post('/2fa', ['code' => $this->wrongCode()])->assertSessionHasErrors(['code' => 'Invalid authentication code.']);
        }

        $this->post('/2fa', ['code' => (new Google2FA)->getCurrentOtp(self::SECRET)])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('code'));
        $this->assertNull(session('cipi_gui_2fa_verified'));
    }

    #[Test]
    public function a_right_code_clears_the_count(): void
    {
        $this->actingAs($this->withSecondFactor());
        foreach (range(1, 4) as $i) {
            $this->post('/2fa', ['code' => $this->wrongCode()]);
        }

        $this->post('/2fa', ['code' => (new Google2FA)->getCurrentOtp(self::SECRET)])->assertRedirect();
        $this->assertTrue(session('cipi_gui_2fa_verified'));
        $this->assertSame(0, RateLimiter::attempts(AuthThrottle::twoFactorKey(auth()->user())));
    }

    #[Test]
    public function a_code_is_good_once(): void
    {
        $user = $this->withSecondFactor();
        $service = app(TwoFactorService::class);
        $code = (new Google2FA)->getCurrentOtp(self::SECRET);

        $this->assertTrue(Schema::hasColumn('users', TwoFactorService::LAST_STEP));
        $this->assertTrue($service->verify($user, $code));
        $this->assertGreaterThan(0, (int) $user->fresh()->{TwoFactorService::LAST_STEP});
        $this->assertFalse($service->verify($user->fresh(), $code), 'the same code, a second time');
        $this->assertFalse($service->verify($user, $code), 'also from a model that was loaded before');
    }

    #[Test]
    public function the_code_that_confirmed_the_secret_does_not_sign_in(): void
    {
        $user = $this->member();
        $service = app(TwoFactorService::class);
        $code = (new Google2FA)->getCurrentOtp(self::SECRET);

        $this->assertTrue($service->enable($user, self::SECRET, $code));
        $this->assertFalse($service->verify($user->fresh(), $code));
    }

    #[Test]
    public function a_wrong_code_moves_nothing_and_turning_2fa_off_forgets_the_step(): void
    {
        $user = $this->withSecondFactor();
        $service = app(TwoFactorService::class);

        $this->assertFalse($service->verify($user, $this->wrongCode()));
        $this->assertNull($user->fresh()->{TwoFactorService::LAST_STEP});

        $this->assertTrue($service->verify($user, (new Google2FA)->getCurrentOtp(self::SECRET)));
        $service->disable($user->fresh());
        $this->assertNull($user->fresh()->{TwoFactorService::LAST_STEP});
    }

    #[Test]
    public function the_invite_page_and_its_form_are_throttled_per_address(): void
    {
        config(['cipi-gui.throttle.invite_per_minute' => 3]);

        foreach (range(1, 3) as $i) {
            $this->get('/invite/'.str_repeat('a', 48))->assertOk();
        }

        $this->get('/invite/'.str_repeat('b', 48))->assertStatus(429);
        $this->post('/invite/'.str_repeat('c', 48), [])->assertStatus(429);
    }

    #[Test]
    public function the_passkey_routes_keep_the_limits_they_had(): void
    {
        $routes = file_get_contents(__DIR__.'/../../routes/web.php');

        $this->assertStringContainsString("'login'])->middleware('throttle:10,1')", $routes);
        $this->assertStringContainsString("'loginOptions'])->middleware('throttle:30,1')", $routes);
    }
}
