<?php

namespace Database\Seeders;

use App\Models\BrandSetting;
use App\Models\ThemePreset;
use Illuminate\Database\Seeder;

class BrandThemeSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $settings = [
            'name' => config('branding.name'),
            'tagline' => config('branding.tagline'),
            'support_email' => config('branding.support_email'),
            'colors' => config('branding.colors'),
            'logo' => config('branding.logo'),
        ];

        foreach ($settings as $key => $value) {
            BrandSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'is_active' => true],
            );
        }

        ThemePreset::query()->updateOrCreate(
            ['name' => 'SendPilot Light'],
            [
                'mode' => 'light',
                'tokens' => [
                    'bg' => '#f8fafc',
                    'surface' => '#ffffff',
                    'text' => '#0f172a',
                    'muted' => '#475569',
                    'primary' => '#0a84ff',
                    'success' => '#14b8a6',
                    'warning' => '#f59e0b',
                    'danger' => '#ef4444',
                ],
                'is_default' => true,
            ],
        );

        ThemePreset::query()->updateOrCreate(
            ['name' => 'SendPilot Dark'],
            [
                'mode' => 'dark',
                'tokens' => [
                    'bg' => '#020617',
                    'surface' => '#0f172a',
                    'text' => '#e2e8f0',
                    'muted' => '#94a3b8',
                    'primary' => '#38bdf8',
                    'success' => '#2dd4bf',
                    'warning' => '#f59e0b',
                    'danger' => '#fb7185',
                ],
                'is_default' => false,
            ],
        );
    }
}

