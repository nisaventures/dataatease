<?php

namespace App\Console\Commands;

use App\Models\StaffUser;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a Data At Ease staff account from the command line, used to set up the
 * first Owner on a new server. Two-step login is set up at first sign-in.
 */
class CreateStaffUser extends Command
{
    protected $signature = 'dae:create-staff {email} {--name=} {--role=Owner}';

    protected $description = 'Create a Data At Ease staff (Super Admin) account';

    public function handle(): int
    {
        $data = [
            'email' => mb_strtolower($this->argument('email')),
            'name' => $this->option('name') ?: $this->ask('Full name'),
            'role' => $this->option('role'),
            'password' => $this->secret('Password (min. 12 characters, mixed case, number, symbol)'),
        ];

        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'unique:staff_users,email'],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'exists:roles,name'],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = Audit::withReason('Created with dae:create-staff', fn () => StaffUser::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'is_active' => true,
        ]));
        $user->assignRole($data['role']);

        $this->info("Staff account created for {$user->email} ({$data['role']}). Two-step login will be set up at first sign-in.");

        return self::SUCCESS;
    }
}
