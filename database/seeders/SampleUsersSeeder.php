<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SampleUsersSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['name' => 'Alex Santos', 'last_name' => 'Santos', 'email' => 'santos.alex@gsu.com', 'role' => 'admin', 'position' => 'GSU Administrator'],
            ['name' => 'Jamie Reyes', 'last_name' => 'Reyes', 'email' => 'reyes.jamie@gsu.com', 'role' => 'admin', 'position' => 'GSU Administrator'],
            ['name' => 'Taylor Cruz', 'last_name' => 'Cruz', 'email' => 'cruz.taylor@gsu.com', 'role' => 'admin', 'position' => 'GSU Administrator'],
            ['name' => 'Morgan Navarro', 'last_name' => 'Navarro', 'email' => 'navarro.morgan@cmg.com', 'role' => 'college_staff', 'position' => 'College Main Staff', 'college_name' => 'CMG'],
            ['name' => 'Riley Bautista', 'last_name' => 'Bautista', 'email' => 'bautista.riley@ccis.com', 'role' => 'college_staff', 'position' => 'College Main Staff', 'college_name' => 'CCIS'],
            ['name' => 'Jordan Mendoza', 'last_name' => 'Mendoza', 'email' => 'mendoza.jordan@cea.com', 'role' => 'college_staff', 'position' => 'College Main Staff', 'college_name' => 'CEA'],
            ['name' => 'Casey Garcia', 'last_name' => 'Garcia', 'email' => 'garcia.casey@org.com', 'role' => 'org_staff', 'position' => 'Organization Representative', 'organization_name' => 'Student Organization 1'],
            ['name' => 'Avery Flores', 'last_name' => 'Flores', 'email' => 'flores.avery@org.com', 'role' => 'org_staff', 'position' => 'Organization Representative', 'organization_name' => 'Student Organization 2'],
            ['name' => 'Sam Torres', 'last_name' => 'Torres', 'email' => 'torres.sam@org.com', 'role' => 'org_staff', 'position' => 'Organization Representative', 'organization_name' => 'Student Organization 3'],
        ];

        $generatedPasswords = false;

        foreach ($accounts as $account) {
            $user = User::query()->firstOrNew(['email' => $account['email']]);
            $isNew = ! $user->exists;
            $needsSecurePassword = $isNew || Hash::check('password123', (string) $user->password);
            $collegeName = $account['college_name'] ?? null;
            $attributes = [
                ...$account,
                'college_id' => $collegeName
                    ? College::query()->where('name', $collegeName)->value('id')
                    : null,
                'college_name' => $collegeName,
                'organization_name' => $account['organization_name'] ?? null,
            ];

            if ($needsSecurePassword) {
                $password = 'Ua!' . bin2hex(random_bytes(16)) . 'aA';
                $attributes['password'] = Hash::make($password);
                $generatedPasswords = true;
            }

            $user->fill($attributes);
            $user->is_active = true;
            $user->email_verified_at ??= now();
            $user->save();

            if ($needsSecurePassword) {
                $this->command?->line($account['email'] . '  ' . $password);
            }
        }

        if ($generatedPasswords) {
            $this->command?->warn('New passwords are shown once above. Store them in a password manager.');
        }
    }
}
