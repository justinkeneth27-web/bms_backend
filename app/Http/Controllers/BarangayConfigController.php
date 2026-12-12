<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BarangayConfig;
use App\Models\Household;
use App\Models\OfficialAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BarangayConfigController extends Controller
{
    /**
     * Get configs for all barangays.
     */
    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $query = BarangayConfig::query();
        if (!empty($user->barangay)) {
            $query->where('name', $user->barangay);
        }

        $configs = $query->get();
        $transformed = [];
        foreach ($configs as $c) {
            $transformed[$c->name] = [
                'name' => $c->name,
                'center' => [
                    'lat' => (float) $c->center_lat,
                    'lng' => (float) $c->center_lng,
                ],
                'puroks' => $c->puroks ?? [],
                'hotline' => $c->hotline,
                'evacuationLead' => $c->evacuation_lead,
                'alternateHotline' => $c->alternate_hotline,
                'emergencyRadioChannel' => $c->emergency_radio_channel,
                'residentCenterChangeUnlocked' => (bool) $c->resident_center_change_unlocked,
            ];
        }

        return response()->json(['success' => true, 'data' => $transformed]);
    }

    /**
     * Update or create barangay config.
     */
    public function update(Request $request, string $name): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required.',
            ], 403);
        }

        if (!empty($user->barangay) && strcasecmp($name, $user->barangay) !== 0) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized cross-jurisdiction action: you can only configure Barangay {$user->barangay}.",
            ], 403);
        }

        $validated = $request->validate([
            'hotline' => 'nullable|string|max:100',
            'evacuationLead' => 'nullable|string|max:150',
            'alternateHotline' => 'nullable|string|max:100',
            'emergencyRadioChannel' => 'nullable|string|max:100',
            'residentCenterChangeUnlocked' => 'sometimes|boolean',
            'center' => 'nullable|array',
            'center.lat' => 'nullable|numeric',
            'center.lng' => 'nullable|numeric',
            'puroks' => 'nullable|array',
        ]);

        $isNagsipit = strcasecmp($name, 'Nagsipit') === 0;
        $config = BarangayConfig::firstOrNew(
            ['name' => $name],
            [
                'center_lat' => $isNagsipit ? 13.3560 : 13.3421,
                'center_lng' => $isNagsipit ? 123.7150 : 123.6980,
                'puroks' => $isNagsipit
                    ? ['Purok 1', 'Purok 2', 'Purok 3', 'Purok 4', 'Purok 5', 'Purok 6']
                    : ['Purok 1', 'Purok 2', 'Purok 3', 'Purok 4', 'Purok 5', 'Purok 6', 'Purok 7'],
            ]
        );

        if (empty($config->hotline)) {
            $config->hotline = $isNagsipit ? '(052) 742-2099 / 0918-777-0202' : '(052) 742-1088 / 0917-555-0101';
        }
        if (empty($config->evacuation_lead)) {
            $config->evacuation_lead = $isNagsipit ? 'DRRM Officer Cynthia Ramos' : 'Barangay Captain Rolando Santos';
        }
        if (!empty($validated['hotline'])) {
            $config->hotline = $validated['hotline'];
        }
        if (!empty($validated['evacuationLead'])) {
            $config->evacuation_lead = $validated['evacuationLead'];
        }
        if (array_key_exists('alternateHotline', $validated)) {
            $config->alternate_hotline = $validated['alternateHotline'];
        }
        if (array_key_exists('emergencyRadioChannel', $validated)) {
            $config->emergency_radio_channel = $validated['emergencyRadioChannel'];
        }
        if (array_key_exists('residentCenterChangeUnlocked', $validated)) {
            $config->resident_center_change_unlocked = $validated['residentCenterChangeUnlocked'];
        }
        if (!empty($validated['center']['lat']) && !empty($validated['center']['lng'])) {
            $config->center_lat = $validated['center']['lat'];
            $config->center_lng = $validated['center']['lng'];
        }
        if (!empty($validated['puroks'])) {
            $config->puroks = $validated['puroks'];
        }
        DB::transaction(function () use ($config, $name, $validated): void {
            $config->save();

            if ($validated['residentCenterChangeUnlocked'] ?? false) {
                Household::where('barangay', $name)
                    ->where(function ($query) {
                        $query->where('resident_status_attempts', '>', 0)
                            ->orWhere('resident_evacuation_choice_used', true);
                    })
                    ->update([
                        'resident_status_attempts' => 0,
                        'resident_evacuation_choice_used' => false,
                    ]);
            }
        });

        $changeDetails = array_key_exists('residentCenterChangeUnlocked', $validated)
            ? (
                $config->resident_center_change_unlocked
                    ? 'Resident status attempts and one-time Evacuated choices were reset; resident evacuation center changes are unlocked.'
                    : 'Resident evacuation center changes were locked.'
            )
            : "Barangay configuration updated: Hotline {$config->hotline}, Lead: {$config->evacuation_lead}.";

        ActivityLog::record(
            'CONFIG_UPDATE',
            $request->input('officerName', 'DRRM Administrator'),
            $request->input('officerRole', 'Command Administrator'),
            $name,
            "Barangay {$name} Settings",
            $changeDetails
        );

        return response()->json([
            'success' => true,
            'message' => "Configuration for {$name} saved to database.",
            'data' => [
                'name' => $config->name,
                'center' => [
                    'lat' => (float) $config->center_lat,
                    'lng' => (float) $config->center_lng,
                ],
                'puroks' => $config->puroks ?? [],
                'hotline' => $config->hotline,
                'evacuationLead' => $config->evacuation_lead,
                'alternateHotline' => $config->alternate_hotline,
                'emergencyRadioChannel' => $config->emergency_radio_channel,
                'residentCenterChangeUnlocked' => (bool) $config->resident_center_change_unlocked,
            ],
        ]);
    }
}
