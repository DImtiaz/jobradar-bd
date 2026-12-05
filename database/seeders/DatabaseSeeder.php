<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@jobradar.test'],
            ['name' => 'Admin', 'password' => 'password', 'email_verified_at' => now()],
        );
        $admin->forceFill(['is_admin' => true])->save();

        User::firstOrCreate(
            ['email' => 'user@jobradar.test'],
            ['name' => 'Demo User', 'password' => 'password', 'email_verified_at' => now()],
        );

        $this->call([
            SkillSeeder::class,
            CompanySeeder::class,
            JobPostSeeder::class,
        ]);
    }
}
