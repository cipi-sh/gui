<?php

namespace CipiGui\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SeedGuiUser extends Command
{
    protected $signature = 'cipi:seed-gui-user
                            {--email= : Admin email address}
                            {--password= : Admin password (random if omitted)}
                            {--name= : Admin display name}
                            {--reset : Reset password and clear 2FA for the admin user}';

    protected $description = 'Create or update the Cipi GUI admin user';

    public function handle(): int
    {
        $email = $this->option('email') ?? config('cipi-gui.default_admin_email');
        $name = $this->option('name') ?? config('cipi-gui.default_admin_name');
        $password = $this->resolvePassword();

        if ($this->option('reset')) {
            return $this->resetAdmin($email, $name, $password);
        }

        $password ??= Str::password(16);

        $user = $this->userModel()::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                // Hash explicitly: hosts without the `hashed` cast must not store plain text,
                // and the cast leaves an already-hashed value untouched.
                'password' => Hash::make($password),
            ],
        );

        if (Schema::hasColumn($user->getTable(), 'role')) {
            $user->forceFill(['role' => 'admin'])->save();
        }

        $this->info('Cipi GUI admin user ready.');
        $this->line("  Email:    {$email}");
        $this->line("  Password: {$password}");
        $this->newLine();
        $this->comment('Store the password securely. Enable 2FA from Settings after first login.');

        return self::SUCCESS;
    }

    private function resolvePassword(): ?string
    {
        $password = $this->option('password');

        if ($password !== null && $password !== '') {
            return $password;
        }

        $fromEnv = getenv('CIPI_GUI_RESET_PASSWORD');

        if ($fromEnv !== false && $fromEnv !== '') {
            return $fromEnv;
        }

        return null;
    }

    private function resetAdmin(string $email, string $name, ?string $password): int
    {
        if ($password === null || $password === '') {
            $this->error('Password is required when using --reset.');

            return self::FAILURE;
        }

        $user = $this->userModel()::where('email', $email)->first();

        if (! $user) {
            $this->error("No GUI admin user found with email: {$email}");

            return self::FAILURE;
        }

        $attributes = [
            'name' => $name,
            'password' => Hash::make($password),
        ];

        if (Schema::hasColumn('users', 'role')) {
            $attributes['role'] = 'admin';
        }
        if (Schema::hasColumn('users', 'two_factor_secret')) {
            $attributes['two_factor_secret'] = null;
        }
        if (Schema::hasColumn('users', 'two_factor_last_step')) {
            $attributes['two_factor_last_step'] = null;
        }
        if (Schema::hasColumn('users', 'two_factor_enabled')) {
            $attributes['two_factor_enabled'] = false;
        }
        if (Schema::hasColumn('users', 'two_factor_confirmed_at')) {
            $attributes['two_factor_confirmed_at'] = null;
        }

        $user->forceFill($attributes)->save();
        $this->clearUserSessions($user);

        $this->info('Cipi GUI admin user reset.');
        $this->line("  Email:    {$email}");
        $this->line("  Password: {$password}");
        $this->newLine();
        $this->comment('2FA has been disabled. Sign in and re-enable it from Settings if needed.');

        return self::SUCCESS;
    }

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    private function userModel(): string
    {
        return config('auth.providers.users.model', 'App\\Models\\User');
    }

    private function clearUserSessions(\Illuminate\Database\Eloquent\Model $user): void
    {
        if (! Schema::hasTable('sessions')) {
            return;
        }

        if (Schema::hasColumn('sessions', 'user_id')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }
}
