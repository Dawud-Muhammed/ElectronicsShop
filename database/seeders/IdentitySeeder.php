<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Access;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class IdentitySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->call([PermissionSeeder::class, RoleSeeder::class, AdminGrantSeeder::class]);
            if (! app()->environment(['local', 'testing', 'demo'])) {
                $this->call(InitialAdminSeeder::class);

                return;
            }
            $ids = [];
            foreach ([['BDR', 'Bahir Dar', 'Lake Tana Road, Bahir Dar', 20000, '18:00'], ['ADD', 'Addis Ababa', 'Bole Road, Addis Ababa', 15000, '17:00']] as [$code,$name,$address,$fee,$until]) {
                $ids[] = DB::table('branches')->where('code', $code)->value('id') ?? DB::table('branches')->insertGetId([
                    'name' => $name, 'code' => $code, 'address' => $address, 'phone' => '+25190000000'.count($ids), 'pickup' => true,
                    'delivery' => true, 'delivery_fee' => $fee, 'closes_at' => $until, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $roles = DB::table('roles')->whereNotNull('template')->pluck('id', 'template');
            $secret = config('identity.demo_password');
            $hosted = app()->environment('demo');
            if ($hosted && (! is_string($secret) || strlen(trim($secret)) < 20 || strlen($secret) > 72 || str_contains($secret, chr(0)))) {
                throw new \RuntimeException('Set HOSTED_DEMO_PASSWORD to a random value of 20–72 bytes before seeding.');
            }
            $password = Hash::make($secret);
            $demo = [
                'owner' => ['Shop owner', 'owner', []],
                'manager' => ['Sara Bekele', 'Branch manager', [0, 1]],
                'customer' => ['Abel Tesfaye', 'customer', []],
                'cashier' => ['Hana Alemu', 'Cashier', [0]],
                'sales' => ['Biniam Desta', 'Sales associate', [0]],
                'reviewer' => ['Amina Hassan', 'Payment reviewer', [0]],
                'stock' => ['Liya Yonas', 'Stockkeeper', [0, 1]],
                'technician' => ['Selam Hailu', 'Technician', [0, 1]],
            ];
            foreach ($demo as $account => [$name,$kind,$locations]) {
                $email = $account.'@electronics.test';
                $existing = User::where('email', $email)->first();
                if ($existing) {
                    if ($hosted && ! Hash::check($secret, $existing->password)) {
                        $existing->update(['password' => $password]);
                        Access::invalidate($existing->id);
                    }
                    continue;
                }
                $user = User::forceCreate([
                    'email' => $email, 'name' => $name, 'kind' => $locations ? 'staff' : $kind,
                    'active' => true, 'password' => $password, 'phone' => '+251900000'.str_pad((string) array_search($account, array_keys($demo)), 3, '0', STR_PAD_LEFT),
                ]);
                foreach ($locations as $ix) {
                    DB::table('branch_user_roles')->insert([
                        'branch_id' => $ids[$ix], 'user_id' => $user->id, 'role_id' => $roles[$kind],
                    ]);
                }
                if ($account === 'manager') {
                    DB::table('branches')->whereIn('id', $ids)->whereNull('manager_id')->update(['manager_id' => $user->id]);
                }
            }
        });
    }
}
