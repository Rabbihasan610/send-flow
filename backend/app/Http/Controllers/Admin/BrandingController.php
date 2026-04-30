<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrandSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandingController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = BrandSetting::query()
            ->where('is_active', true)
            ->get()
            ->mapWithKeys(fn (BrandSetting $setting) => [$setting->key => $setting->value]);

        return response()->json(['branding' => $settings]);
    }

    public function update(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'tagline' => ['sometimes', 'string', 'max:180'],
            'colors' => ['sometimes', 'array'],
            'logo' => ['sometimes', 'array'],
        ]);

        foreach ($payload as $key => $value) {
            BrandSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'is_active' => true],
            );
        }

        return response()->json(['message' => 'Brand settings updated']);
    }
}

