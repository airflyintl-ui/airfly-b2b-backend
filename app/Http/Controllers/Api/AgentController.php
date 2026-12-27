<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AgentController extends Controller
{
    /**
     * GET /api/admin/agents
     * Get all agents
     */
    public function index()
    {
        $agents = Agent::latest()->get();

        return response()->json([
            'success' => true,
            'agents' => $agents,
        ]);
    }

    /**
     * GET /api/agents/{id}
     * Get single agent
     */
    public function show($id)
    {
        $agent = Agent::find($id);

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Agent not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'agent' => $agent,
        ]);
    }

    /**
     * PUT /api/agents/{id}
     * Update agent details and approval status
     */
    public function update(Request $request, $id)
    {
        $agent = Agent::find($id);

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Agent not found.',
            ], 404);
        }

        $validated = $request->validate([
            'agency_name' => 'sometimes|required|string|max:255',
            'owner_name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|max:255|unique:agents,email,' . $agent->id,
            'phone' => 'sometimes|required|string|max:30',
            'address' => 'sometimes|required|string',
            'trade_license' => 'sometimes|required|string|max:255|unique:agents,trade_license,' . $agent->id,
            'status' => 'sometimes|required|in:pending,approved,rejected,active,inactive',
        ]);

        if (isset($validated['phone'])) {
            $validated['mobile'] = $validated['phone'];
            unset($validated['phone']);
        }

        $agent->forceFill($validated);
        $agent->save();
        $agent->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Agent updated successfully.',
            'agent' => $agent,
        ]);
    }

    /**
     * PATCH /api/admin/agents/{id}/status
     * Activate or deactivate agent
     */
    public function updateStatus(Request $request, $id)
    {
        $agent = Agent::find($id);

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Agent not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'required|in:active,inactive',
        ]);

        $agent->status = $validated['status'];
        $agent->save();
        $agent->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Agent status updated successfully.',
            'agent' => $agent,
        ]);
    }

    /**
     * DELETE /api/admin/agents/{id}
     * Delete only agents without linked financial or booking records
     */
    public function destroy($id)
    {
        $agent = Agent::find($id);

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Agent not found.',
            ], 404);
        }

        $hasBookings = $agent->bookings()->exists();
        $hasRecharges = $agent->recharges()->exists();
        $hasWalletTransactions = $agent->walletTransactions()->exists();

        if ($hasBookings || $hasRecharges || $hasWalletTransactions) {
            return response()->json([
                'success' => false,
                'message' => 'This agent cannot be deleted because booking, recharge, or wallet transaction records exist. Please deactivate the agent instead.',
            ], 422);
        }

        $agent->tokens()->delete();
        $agent->delete();

        return response()->json([
            'success' => true,
            'message' => 'Agent deleted successfully.',
        ]);
    }

    /**
     * POST /api/agents/{id}/reset-password
     * Reset agent password
     */
    public function resetPassword(Request $request, $id)
    {
        $agent = Agent::find($id);

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'Agent not found.',
            ], 404);
        }

        $validated = $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        $agent->password = Hash::make($validated['password']);
        $agent->save();

        $agent->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Agent password reset successfully.',
        ]);
    }
}
