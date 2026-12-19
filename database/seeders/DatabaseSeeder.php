<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Michael', 'email' => 'michael@example.com'],
            ['name' => 'Bola Customer', 'email' => 'bola@example.com'],
        ];

        foreach ($users as $attributes) {
            $user = User::firstOrCreate(['email' => $attributes['email']], [
                'name' => $attributes['name'],
                'password' => 'password',
            ]);

            $token = $user->createToken('demo')->plainTextToken;

            $this->command->info("{$user->email} (wallet #{$user->wallet->id}) token: {$token}");
        }
    }
}
