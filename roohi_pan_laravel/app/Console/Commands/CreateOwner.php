<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules;

class CreateOwner extends Command
{
    protected $signature = 'app:create-owner';

    protected $description = 'Create an owner account with full application permissions';

    public function handle(): int
    {
        $username = $this->ask('Owner username', 'admin');
        $email = $this->ask('Email address (optional)');
        $password = $this->secret('Password');
        $passwordConfirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'username' => $username,
            'email' => $email === '' ? null : $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $username,
            'username' => $username,
            'email' => $email === '' ? null : $email,
            'password' => $password,
            'role' => 'owner',
        ]);

        $this->info("Owner account '{$username}' created.");

        return self::SUCCESS;
    }
}
