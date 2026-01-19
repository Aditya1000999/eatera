<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class LoginController extends Controller
{
    public function register(Request $r)
    {
        try {
            $r->validate([
                'name' => 'required|string',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|min:6',
                'password_confirmation' => 'required|same:password',
                'gender' => 'required|in:male,female,other',
                'date_of_birth' => 'required|date',
                'weight' => 'required|numeric|min:20|max:300',
                'height' => 'required|numeric|min:100|max:250',
                'diet_goal' => 'required|in:deficit,maintain,bulking',
            ]);

            $user = User::create([
                'name' => $r->name,
                'email' => $r->email,
                'password' => Hash::make($r->password),
                'role' => 'calomate',
            ]);

            // Hitung umur
            $age = Carbon::parse($r->date_of_birth)->age;

            // Harris-Benedict BMR
            $bmr = ($r->gender === 'male')
                ? (10 * $r->weight) + (6.25 * $r->height) - (5 * $age) + 5
                : (10 * $r->weight) + (6.25 * $r->height) - (5 * $age) - 161;

            $adjustment = match ($r->diet_goal) {
                'deficit' => -300,
                'bulking' => 300,
                default => 0,
            };

            $targetCalories = round($bmr + $adjustment);

            UserProfile::create([
                'user_id' => $user->id,
                'gender' => $r->gender,
                'date_of_birth' => $r->date_of_birth,
                'weight' => $r->weight,
                'height' => $r->height,
                'diet_goal' => $r->diet_goal,
                'target_calories' => $targetCalories,
            ]);

            Log::info('Registration successful', [
                'user_id' => $user->id,
                'email' => $user->email,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Registration successful, please login',
                'data' => [
                    'user' => $user,
                ],
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {

            Log::warning('Registration validation failed', [
                'errors' => $e->errors(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {

            Log::error('Registration error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Registration failed',
            ], 500);
        }
    }

    public function login(Request $r)
    {
        Log::info('Login attempt', [
            'email' => $r->email,
            'ip' => $r->ip(),
            'user_agent' => $r->userAgent(),
        ]);

        try {
            $r->validate([
                'email' => 'required|email',
                'password' => 'required',
            ]);

            $user = User::where('email', $r->email)->first();

            Log::info('User lookup', [
                'email' => $r->email,
                'found' => (bool) $user,
                'user_id' => $user?->id,
            ]);

            if (!$user || !Hash::check($r->password, $user->password)) {
                Log::warning('Login failed - invalid credentials', [
                    'email' => $r->email,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            // Hapus token lama
            $user->tokens()->delete();

            // Buat token baru
            $token = $user->createToken('api-token')->plainTextToken;

            // Load profile
            $user->load('profile');

            Log::info('Login successful', [
                'user_id' => $user->id,
                'has_profile' => (bool) $user->profile,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'token' => $token,
                    'profile' => $user->profile,
                ],
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {

            Log::warning('Login validation failed', [
                'errors' => $e->errors(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {

            Log::error('Login error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Login failed',
            ], 500);
        }
    }

    public function logout(Request $r)
    {
        try {
            $userId = $r->user()->id;
            $r->user()->tokens()->delete();

            Log::info('Logout successful', [
                'user_id' => $userId,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Logged out successfully',
            ], 200);

        } catch (\Exception $e) {

            Log::error('Logout error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Logout failed',
            ], 500);
        }
    }
}
