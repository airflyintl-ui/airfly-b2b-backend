<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * AGENT REGISTER
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'agency_name' => 'required|string|max:255',
            'owner_name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:agents,email',
            'phone' => 'required|string|max:30',

            // Civil Aviation License
            'civil_aviation_license_no' => 'required|string|max:100',

            'password' => 'required|string|min:6|confirmed',
        ]);

        $agent = Agent::create([
            'agency_name' => $validated['agency_name'],
            'owner_name' => $validated['owner_name'],
            'email' => $validated['email'],

            // Agent model uses mobile field
            'mobile' => $validated['phone'],

            // Civil Aviation information
            'civil_aviation_license_no' =>
                trim($validated['civil_aviation_license_no']),

            'civil_aviation_agency_name' =>
                $validated['agency_name'],

            'civil_aviation_verified' => false,
            'civil_aviation_verified_at' => null,
            'civil_aviation_required' => true,

            'password' => Hash::make($validated['password']),
            'wallet' => 0,
            'status' => 'active',
        ]);

        $token = $agent
            ->createToken('agent-token')
            ->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Agency Registered Successfully. Civil Aviation License Verification Pending.',
            'token' => $token,
            'agent' => $agent,
        ], 201);
    }


    /**
     * AGENT LOGIN
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $agent = Agent::where('email', $request->email)->first();

        if (
            !$agent ||
            !Hash::check($request->password, $agent->password)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password',
            ], 401);
        }

        if ($agent->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Your agency account is not active.',
            ], 403);
        }

        $agent->tokens()->delete();

        $token = $agent
            ->createToken('agent-token')
            ->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login Successful',
            'token' => $token,
            'agent' => $agent,
        ]);
    }


    /**
     * LOGOUT
     */
    public function logout(Request $request)
    {
        $agent = $request->user();

        if ($agent) {
            $agent->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout Successful',
        ]);
    }
}
