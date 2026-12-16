<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! DB::table('branches')->exists()) {
            DB::table('branches')->insert([
                'name' => 'Main branch', 'code' => 'MAIN', 'address' => 'Set address', 'phone' => 'Set phone', 'pickup' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (User::where('kind', 'owner')->exists()) {
            return;
        }
        $data = Validator::make([
            'name' => config('identity.owner_name'), 'email' => strtolower(config('identity.owner_email') ?? ''),
            'password' => config('identity.owner_password'),
        ], ['name' => 'required|string|max:100', 'email' => 'required|email|unique:users', 'password' => 'required|min:12|max:72'])->validate();
        User::forceCreate($data + ['kind' => 'owner', 'active' => true]);
    }
}
