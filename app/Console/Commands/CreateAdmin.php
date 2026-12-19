<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Create the first website administrator interactively';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Open an interactive terminal to create the first administrator.');

            return self::FAILURE;
        }

        if (User::where('is_admin', true)->exists()) {
            $this->error('An administrator already exists. No account was changed.');

            return self::FAILURE;
        }

        $this->info('Create the first website administrator');
        $this->line('Use your website email and a new password from your password manager.');

        do {
            $name = trim((string) $this->ask('Name'));
            $email = Str::lower(trim((string) $this->ask('Email address')));
            $validator = Validator::make(compact('name', 'email'), [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            ]);

            if ($validator->fails()) {
                $this->error('Enter a name and a valid email address that is not already registered.');
            }
        } while ($validator->fails());

        $this->line('Use 16 or more characters, up to 72 bytes. Password input is hidden.');
        do {
            $password = (string) $this->secret('New website password', false);
            $valid = mb_strlen($password) >= 16 && strlen($password) <= 72
                && ! hash_equals((string) config('database.connections.mysql.password'), $password)
                && ! hash_equals((string) config('app.key'), $password);

            if (! $valid) {
                $this->error('Use a new, separate password within the length limits.');
            } elseif (! hash_equals($password, (string) $this->secret('Confirm password', false))) {
                $this->error('Passwords did not match. Enter both again.');
                $valid = false;
            }
        } while (! $valid);

        try {
            $user = new User(compact('name', 'email'));
            $user->password = $password;
            $user->is_admin = true;
            $user->saveOrFail();
        } catch (Throwable) {
            $this->error('Could not create the account. Check the database and retry.');

            return self::FAILURE;
        }

        $this->info('Administrator created. Sign in at /admin.');

        return self::SUCCESS;
    }
}
