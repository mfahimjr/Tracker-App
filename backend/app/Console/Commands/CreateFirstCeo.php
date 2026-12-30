<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

/**
 * Creates the first CEO on a new database (decided 8 December 2026). Accounts are by
 * invitation only, so someone has to exist before anyone can be invited. Refuses to run
 * once any CEO exists, so it cannot be used to add a second owner.
 */
#[Signature('tracker:create-ceo {email} {name}')]
#[Description('Create the first CEO account on a new database')]
class CreateFirstCeo extends Command
{
    public function handle(): int
    {
        if (! Role::query()->where('name', 'CEO')->where('guard_name', 'web')->exists()) {
            $this->error('Roles are missing. Run php artisan db:seed --class=RoleSeeder first.');

            return self::FAILURE;
        }
        if (User::role('CEO', 'web')->exists()) {
            $this->error('A CEO already exists. Invite further people from Settings, Invitations.');

            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->argument('name'));
        $password = (string) $this->secret('Password (8 to 72 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ],
        );
        if ($validator->fails() || strlen($password) > 72) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            if (strlen($password) > 72) {
                $this->error('The password must not be longer than 72 bytes.');
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $name, $password) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'is_active' => true]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole('CEO');
            activity()->performedOn($user)->log('first CEO created from the console');
        });

        $this->info("Created CEO {$email}. Sign in, then invite your team from Settings.");

        return self::SUCCESS;
    }
}
