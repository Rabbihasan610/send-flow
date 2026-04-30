<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MetaController extends Controller
{
    public function roles(): JsonResponse
    {
        return response()->json([
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function permissions(): JsonResponse
    {
        return response()->json([
            'permissions' => Permission::query()->orderBy('group')->orderBy('name')->get(),
        ]);
    }

    public function plans(): JsonResponse
    {
        return response()->json([
            'plans' => DB::table('plans')->where('is_active', true)->orderBy('price_cents')->get(),
        ]);
    }
}

