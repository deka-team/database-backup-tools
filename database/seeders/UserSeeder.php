<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $password = env('ADMIN_PASSWORD') ?: throw new \RuntimeException('Set ADMIN_PASSWORD before running the user seeder.');

        User::truncate();
        User::create([
            'name' => 'Super Admin',
            'email' => 'riskihajar@deka.dev',
            'password' => bcrypt($password),
        ]);
    }
}
