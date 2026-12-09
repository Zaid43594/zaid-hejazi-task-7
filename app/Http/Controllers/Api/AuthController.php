<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\PatientProfile;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'phone'         => 'required|string|max:20|unique:users,phone',
            'email'         => 'nullable|email|max:255|unique:users,email',
            'password'      => 'required|string|min:8|confirmed',
            'date_of_birth' => 'nullable|date|before:today',
            'gender'        => 'nullable|in:male,female',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name'      => $data['name'],
                'phone'     => $data['phone'],
                'email'     => $data['email'] ?? null,
                'password'  => $data['password'], // hashed by the "hashed" cast
                'is_active' => true,
            ]);

            $user->assignRole(RoleName::Patient->value);

            PatientProfile::create([
                'user_id'       => $user->id,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender'        => $data['gender'] ?? null,
            ]);

            return $user;
        });

        $token = auth('api')->login($user);

        return ApiResponse::success($this->tokenPayload($token, $user), 'Account created successfully', 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'phone'    => 'required|string',
            'password' => 'required|string',
        ]);

        $token = auth('api')->attempt($credentials);

        if (! $token) {
            throw new BusinessRuleException('Invalid phone or password', 401);
        }

        $user = auth('api')->user();

        if (! $user->is_active) {
            auth('api')->logout();
            throw new BusinessRuleException('This account is deactivated', 403);
        }

        return ApiResponse::success($this->tokenPayload($token, $user), 'Logged in successfully');
    }

    public function me()
    {
        return ApiResponse::success($this->userData(auth('api')->user()));
    }

    public function refresh()
    {
        $user  = auth('api')->user();
        $token = auth('api')->refresh();

        return ApiResponse::success($this->tokenPayload($token, $user), 'Token refreshed');
    }

    public function logout()
    {
        auth('api')->logout();

        return ApiResponse::success(null, 'Logged out successfully');
    }

    private function tokenPayload(string $token, User $user): array
    {
        return [
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => auth('api')->factory()->getTTL() * 60,
            'user'         => $this->userData($user),
        ];
    }

    private function userData(User $user): array
    {
        return [
            'id'          => $user->id,
            'name'        => $user->name,
            'phone'       => $user->phone,
            'email'       => $user->email,
            'roles'       => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
        ];
    }
}
