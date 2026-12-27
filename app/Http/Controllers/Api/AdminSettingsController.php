<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminSettingsController extends Controller
{
    /**
     * GET ADMIN SETTINGS
     */
    public function index()
    {
        $civilAviationRequired = filter_var(
            SystemSetting::getValue('civil_aviation_required', '1'),
            FILTER_VALIDATE_BOOLEAN
        );

        return response()->json([
            'success' => true,
            'message' => 'System settings retrieved successfully.',
            'settings' => [
                'exchange_rate' => SystemSetting::getValue('exchange_rate'),
                'service_charge' => SystemSetting::getValue('service_charge'),
                'civil_aviation_required' => $civilAviationRequired,
            ],
        ]);
    }

    /**
     * UPDATE ADMIN SETTINGS
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'exchange_rate' => [
                'sometimes',
                'required',
                'numeric',
                'min:0.0001',
            ],

            'service_charge' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'civil_aviation_required' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ]);

        DB::transaction(function () use ($validated) {

            if (array_key_exists('exchange_rate', $validated)) {
                SystemSetting::setValue(
                    'exchange_rate',
                    $validated['exchange_rate']
                );
            }

            if (array_key_exists('service_charge', $validated)) {
                SystemSetting::setValue(
                    'service_charge',
                    $validated['service_charge']
                );
            }

            if (array_key_exists('civil_aviation_required', $validated)) {
                SystemSetting::setValue(
                    'civil_aviation_required',
                    $validated['civil_aviation_required'] ? '1' : '0'
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'System settings updated successfully.',
            'settings' => [
                'exchange_rate' => SystemSetting::getValue('exchange_rate'),
                'service_charge' => SystemSetting::getValue('service_charge'),
                'civil_aviation_required' => filter_var(
                    SystemSetting::getValue('civil_aviation_required', '1'),
                    FILTER_VALIDATE_BOOLEAN
                ),
            ],
        ]);
    }

    /**
     * PUBLIC SETTINGS
     * Registration page can read Civil Aviation requirement.
     * No admin settings can be modified through this endpoint.
     */
    public function publicSettings()
    {
        $civilAviationRequired = filter_var(
            SystemSetting::getValue('civil_aviation_required', '1'),
            FILTER_VALIDATE_BOOLEAN
        );

        return response()->json([
            'success' => true,
            'settings' => [
                'civil_aviation_required' => $civilAviationRequired,
            ],
        ]);
    }
}
