<?php

namespace App\Console\Commands;

use App\Enums\CompanyType;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('ownlabel:create-director {email? : Their email address} {name? : Their full name}')]
#[Description('Create a Go Local director (for the first login) and print a link to set their password')]
class CreateDirector extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email') ?? $this->ask('Email address');
        $name = $this->argument('name') ?? $this->ask('Full name');

        $validator = Validator::make(compact('email', 'name'), [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $company = Company::query()->firstOrCreate(
            ['type' => CompanyType::GoLocal],
            ['name' => 'Go Local Wholesale'],
        );

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'role' => UserRole::Director,
            'company_id' => $company->id,
            'password' => Str::password(32),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $token = Password::broker()->createToken($user);
        $link = route('password.reset', ['token' => $token, 'email' => $user->email]);

        $this->info("{$user->name} is a director. Send them this link to choose a password (it expires in ".config('auth.passwords.users.expire', 60).' minutes):');
        $this->line($link);

        return self::SUCCESS;
    }
}
