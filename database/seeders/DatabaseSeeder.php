<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(IdentitySeeder::class);
        if (app()->environment(['local', 'testing', 'demo'])) {
            $this->call([StockSeeder::class, CommerceSeeder::class, DemoSalesSeeder::class]);
        }
    }
}
