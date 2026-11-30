<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdminCommand extends Command
{
    protected $signature = 'shop:create-admin 
        {email : The email address of the administrator} 
        {--name=Admin : The full name of the administrator} 
        {--password-env=SHOP_ADMIN_PASSWORD : Environment variable containing the password} 
        {--promote : Promote an existing user to Admin} 
        {--verified : Mark the administrator email as verified}';

    protected $description = 'Create or promote an administrator account with security audit logging';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("Invalid email address format: {$email}");
            return Command::FAILURE;
        }

        $existing = User::where('email', $email)->first();
        if ($existing && ! $this->option('promote')) {
            $this->error("A user with email '{$email}' already exists. Use --promote to upgrade their role.");
            return Command::FAILURE;
        }

        // Retrieve password
        $password = $this->resolvePassword();
        if (empty($password)) {
            $this->error('Password cannot be empty.');
            return Command::FAILURE;
        }

        // Validate password against admin security policy (minimum 10 chars, letters & numbers)
        $validator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::min(10)->letters()->numbers()]]
        );

        if ($validator->fails()) {
            $this->error('Password does not meet admin complexity policy:');
            foreach ($validator->errors()->all() as $err) {
                $this->error(" - {$err}");
            }
            return Command::FAILURE;
        }

        $name = (string) $this->option('name');
        $isVerified = $this->option('verified');

        if ($existing) {
            $existing->role = UserRole::Admin;
            if ($name !== 'Admin') {
                $existing->name = $name;
            }
            $existing->password = Hash::make($password);
            if ($isVerified && ! $existing->email_verified_at) {
                $existing->email_verified_at = now();
            }
            $existing->save();

            AuditLogger::record('admin.promoted', 'users', $existing->id, null, [
                'email' => $email,
                'role' => UserRole::Admin->value,
            ]);

            $this->info("User '{$email}' successfully promoted to Administrator.");
            return Command::SUCCESS;
        }

        $user = new User();
        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->role = UserRole::Admin;
        if ($isVerified) {
            $user->email_verified_at = now();
        }
        $user->save();

        AuditLogger::record('admin.created', 'users', $user->id, null, [
            'email' => $email,
            'role' => UserRole::Admin->value,
        ]);

        $this->info("Administrator '{$email}' created successfully.");
        return Command::SUCCESS;
    }

    protected function resolvePassword(): ?string
    {
        $envKey = (string) $this->option('password-env');
        $envPass = getenv($envKey);

        if ($envPass !== false && $envPass !== '') {
            return $envPass;
        }

        if ($this->input->isInteractive()) {
            $secret = $this->secret('Enter administrator password (hidden):');
            $confirm = $this->secret('Confirm administrator password:');

            if ($secret !== $confirm) {
                $this->error('Passwords do not match.');
                return null;
            }
            return $secret;
        }

        $this->error("Password not provided. Set \${$envKey} or run in interactive mode.");
        return null;
    }
}
