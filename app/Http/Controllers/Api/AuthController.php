<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    /**
     * Send new agency registration notification through Brevo.
     */
    private function sendRegistrationNotification(Agent $agent): void
    {
        try {
            $apiKey = config('services.brevo.api_key');
            $endpoint = config('services.brevo.endpoint');

            if (!$apiKey || !$endpoint) {
                Log::warning('Brevo registration notification skipped: configuration missing.');
                return;
            }

            $civilAviation = $agent->civil_aviation_license_no
                ?: 'Not provided';

            $emailBody = "
                <h2>New Agency Registration - Airfly B2B Portal</h2>
                <p><strong>Agency Name:</strong> {$agent->agency_name}</p>
                <p><strong>Owner Name:</strong> {$agent->owner_name}</p>
                <p><strong>Email:</strong> {$agent->email}</p>
                <p><strong>Phone:</strong> {$agent->mobile}</p>
                <p><strong>Address:</strong> {$agent->address}</p>
                <p><strong>Trade License:</strong> {$agent->trade_license}</p>
                <p><strong>Civil Aviation License:</strong> {$civilAviation}</p>
                <p><strong>Status:</strong> {$agent->status}</p>
                <p><strong>Agent ID:</strong> {$agent->id}</p>
            ";

            $response = Http::withHeaders([
                'api-key' => $apiKey,
                'accept' => 'application/json',
                'content-type' => 'application/json',
            ])->timeout(20)->post($endpoint, [
                'sender' => [
                    'name' => 'AIR FLY INTERNATIONAL',
                    'email' => 'airflyintl@gmail.com',
                ],
                'to' => [
                    [
                        'email' => 'airflyintl@gmail.com',
                        'name' => 'Airfly Admin',
                    ],
                ],
                'subject' => 'New Agency Registration - Airfly B2B Portal',
                'htmlContent' => $emailBody,
            ]);

            if (!$response->successful()) {
                Log::error('Brevo registration notification failed.', [
                    'status' => $response->status(),
                    'response' => $response->body(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Brevo registration notification exception.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * AGENT REGISTER
     */
    public function register(Request $request)
    {
        $civilAviationRequired = filter_var(
            SystemSetting::getValue('civil_aviation_required', '1'),
            FILTER_VALIDATE_BOOLEAN
        );

        $validated = $request->validate([
            'agency_name' => 'required|string|max:255',
            'owner_name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:agents,email',
            'phone' => 'required|string|max:30',
            'address' => 'required|string|max:1000',
            'trade_license' => 'required|string|max:255|unique:agents,trade_license',

            'civil_aviation_license_no' => $civilAviationRequired
                ? 'required|string|max:100'
                : 'nullable|string|max:100',

            'password' => 'required|string|min:6|confirmed',
        ]);

        $licenseNumber = isset($validated['civil_aviation_license_no'])
            ? trim($validated['civil_aviation_license_no'])
            : null;

        $agent = Agent::create([
            'agency_name' => $validated['agency_name'],
            'owner_name' => $validated['owner_name'],
            'email' => strtolower($validated['email']),
            'mobile' => $validated['phone'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'trade_license' => $validated['trade_license'],

            'civil_aviation_license_no' => $licenseNumber,
            'civil_aviation_agency_name' => $licenseNumber
                ? $validated['agency_name']
                : null,
            'civil_aviation_verified' => false,
            'civil_aviation_verified_at' => null,
            'civil_aviation_required' => $civilAviationRequired,

            'password' => Hash::make($validated['password']),
            'wallet' => 0,
            'status' => 'pending',
        ]);

        // Send notification without interrupting registration.
        $this->sendRegistrationNotification($agent);

        return response()->json([
            'success' => true,
            'message' => 'Agency registered successfully. Please wait for admin approval.',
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

        $agent = Agent::where('email', strtolower($request->email))->first();

        if (
            !$agent ||
            !Hash::check($request->password, $agent->password)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password',
            ], 401);
        }

        if ($agent->status !== 'approved') {
            return response()->json([
                'success' => false,
                'message' => $agent->status === 'rejected'
                    ? 'Your agency registration has been rejected. Please contact admin.'
                    : 'Your agency registration is pending admin approval.',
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
```
