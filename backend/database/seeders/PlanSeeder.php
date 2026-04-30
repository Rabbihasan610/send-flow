<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlanSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $plans = [
            [
                'code' => 'starter',
                'name' => 'Starter',
                'hourly_limit' => 1000,
                'monthly_limit' => 50000,
                'max_users' => 3,
                'max_domains' => 2,
                'price_cents' => 1900,
            ],
            [
                'code' => 'growth',
                'name' => 'Growth',
                'hourly_limit' => 5000,
                'monthly_limit' => 300000,
                'max_users' => 10,
                'max_domains' => 10,
                'price_cents' => 7900,
            ],
            [
                'code' => 'scale',
                'name' => 'Scale',
                'hourly_limit' => 20000,
                'monthly_limit' => 1500000,
                'max_users' => 50,
                'max_domains' => 50,
                'price_cents' => 24900,
            ],
        ];

        foreach ($plans as $plan) {
            DB::table('plans')->updateOrInsert(
                ['code' => $plan['code']],
                array_merge($plan, [
                    'currency' => 'USD',
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]),
            );
        }
    }
}

