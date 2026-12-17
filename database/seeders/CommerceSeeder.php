<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CommerceSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'demo'])) {
            return;
        }
        foreach (DB::table('branches')->pluck('id') as $branch) {
            DB::table('payment_accounts')->insertOrIgnore([
                'branch_id' => $branch, 'provider' => 'Telebirr', 'holder' => 'ElectronicsShop demo account',
                'account' => 'DEMO-ONLY', 'instructions' => 'Demonstration only. Do not send money. Use a sample image and a unique sample reference.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
