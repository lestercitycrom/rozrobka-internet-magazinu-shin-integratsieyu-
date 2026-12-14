<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Enums\UserRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class SeedE2eAdmin extends Command
{
    protected $signature = 'e2e:seed-admin {--email= : E2E-only email address} {--password= : E2E-only password}';

    protected $description = 'Create the isolated administrator used by local and testing browser checks.';

    public function handle(): int
    {
        if (! $this->laravel->environment(['local', 'testing'])) {
            $this->components->error('The E2E admin can only be seeded in local or testing environments.');

            return self::FAILURE;
        }

        $accounts = [
            [UserRole::Owner, 'E2E Administrator', $this->option('email') ?? config('e2e.admin_email'), $this->option('password') ?? config('e2e.admin_password')],
            [UserRole::Operations, 'E2E Operations', config('e2e.operations_email'), config('e2e.operations_password')],
        ];
        if (filled(config('e2e.editor_email')) || filled(config('e2e.editor_password'))) {
            $accounts[] = [UserRole::Editor, 'E2E Editor', config('e2e.editor_email'), config('e2e.editor_password')];
        }

        $validated = [];
        foreach ($accounts as [$role, $name, $address, $password]) {
            $email = mb_strtolower(trim((string) $address));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || (string) $password === '' || isset($validated[$email])) {
                $this->components->error('Provide a distinct E2E-only email and password for each configured account.');

                return self::INVALID;
            }

            $validated[$email] = [$name, $role, $password];
        }

        foreach ($validated as $email => [$name, $role, $password]) {
            User::query()->firstOrNew(['email' => $email])->forceFill([
                'name' => $name,
                'password' => Hash::make($password),
                'role' => $role,
                'locale' => 'nb',
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();
        }

        $this->components->info('E2E admin accounts are ready.');

        return self::SUCCESS;
    }
}
