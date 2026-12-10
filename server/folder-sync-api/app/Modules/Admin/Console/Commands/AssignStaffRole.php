<?php

namespace App\Modules\Admin\Console\Commands;

use App\Models\User;
use App\Modules\Admin\Enums\StaffRole;
use App\Modules\Tenancy\Models\StaffMember;
use Illuminate\Console\Command;

class AssignStaffRole extends Command
{
    protected $signature = 'staff:assign {email} {role}';

    protected $description = 'Grant or update a user staff role for the administration portal';

    public function handle(): int
    {
        $role = StaffRole::tryFrom((string) $this->argument('role'));

        if ($role === null) {
            $this->error('Role must be one of: '.implode(', ', array_column(StaffRole::cases(), 'value')));

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with that email address exists.');

            return self::FAILURE;
        }

        StaffMember::updateOrCreate(['user_id' => $user->id], ['role' => $role->value]);
        $this->info(sprintf('Granted %s staff role to %s.', $role->value, $user->email));

        return self::SUCCESS;
    }
}
