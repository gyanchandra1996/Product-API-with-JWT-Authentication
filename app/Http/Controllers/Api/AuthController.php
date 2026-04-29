<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthController extends BaseController
{
    // ── Register ──────────────────────────────────────
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $token = JWTAuth::fromUser($user);

        return $this->success(
            $this->respondWithToken($token, $user),
            'User registered successfully',
            201
        );
    }

    // ── Login ─────────────────────────────────────────
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $credentials = $request->only('email', 'password');

        try {
            if (!$token = JWTAuth::attempt($credentials)) {
                return $this->error('Invalid email or password', 401);
            }
        } catch (JWTException $e) {
            return $this->error('Could not create token', 500);
        }

        return $this->success(
            $this->respondWithToken($token, auth()->user()),
            'Login successful'
        );
    }

    // ── Get Authenticated User ────────────────────────
    public function me()
    {
        return $this->success(auth()->user(), 'Authenticated user');
    }

    // ── Refresh Token ─────────────────────────────────
    public function refresh()
    {
        try {
            $newToken = JWTAuth::parseToken()->refresh();
            return $this->success(
                $this->respondWithToken($newToken, auth()->user()),
                'Token refreshed'
            );
        } catch (JWTException $e) {
            return $this->error('Token cannot be refreshed', 401);
        }
    }

    // ── Logout ────────────────────────────────────────
    public function logout()
    {
        try {
            JWTAuth::parseToken()->invalidate();
            return $this->success(null, 'Logged out successfully');
        } catch (JWTException $e) {
            return $this->error('Failed to logout', 500);
        }
    }

    // ── Helper: Build token response ──────────────────
    private function respondWithToken(string $token, $user): array
    {
        return [
            'user'         => $user,
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => config('jwt.ttl') * 60, // seconds
        ];
    }
}