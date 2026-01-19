<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller; 
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Models\UserProfile;
use Carbon\Carbon;

class LoginController extends Controller
{
    public function register(Request $r)
    {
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
            'role' => 'calomate'
        ]);

        $age = Carbon::parse($r->date_of_birth)->age;
        
        $bmr = ($r->gender === 'male')
            ? (10 * $r->weight) + (6.25 * $r->height) - (5 * $age) + 5
            : (10 * $r->weight) + (6.25 * $r->height) - (5 * $age) - 161;

        $adjustment = match ($r->diet_goal) {
            'deficit' => -300,
            'bulking' => 300,
            default => 0,
        };

        $target_calories = round($bmr + $adjustment);

        UserProfile::create([
            'user_id' => $user->id,
            'gender' => $r->gender,
            'date_of_birth' => $r->date_of_birth,
            'weight' => $r->weight,
            'height' => $r->height,
            'diet_goal' => $r->diet_goal,
            'target_calories' => $target_calories,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Register success, please login',
            'data' => [
                'user' => $user
            ]
        ], 201)
        ->header('Access-Control-Allow-Origin', '*')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization');
    }

    public function login(Request $r)
    {
        \Log::info('Login attempt', ['email' => $r->email]);
        
        $r->validate([
            'email'    => 'required|email',
            'password' => 'required'
        ]);

        $user = User::where('email', $r->email)->first();
        
        \Log::info('User lookup', ['found' => !!$user, 'user_id' => $user?->id]);

        if (!$user || !Hash::check($r->password, $user->password)) {
            \Log::warning('Login failed', ['email' => $r->email]);
            
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials'
            ], 401)
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        }

        // Delete old tokens
        $user->tokens()->delete();
        
        $token = $user->createToken('api-token')->plainTextToken;
        
        // Load profile
        $user->load('profile');
        
        \Log::info('Login successful', ['user_id' => $user->id]);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'token' => $token,
                'profile' => $user->profile
            ]
        ], 200)
        ->header('Access-Control-Allow-Origin', '*')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization');
    }

    public function logout(Request $r)
    {
        $r->user()->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ], 200)
        ->header('Access-Control-Allow-Origin', '*')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization');
    }
}