<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BarangayConfig;
use App\Models\EvacuationCenter;
use App\Models\Household;
use App\Models\HouseholdAccount;
use App\Models\OfficialAccount;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HouseholdController extends Controller
{
    private const RESIDENT_STATUS_UPDATE_LIMIT = 2;

    /**
     * Transform a Household Eloquent model to React camelCase interface.
     */
    public static function transformHousehold(Household $h): array
    {
        return [
            'id' => $h->id,
            'headOfFamily' => $h->head_of_family,
            'birthday' => $h->birthday instanceof \DateTimeInterface ? $h->birthday->format('Y-m-d') : (is_string($h->birthday) ? $h->birthday : ''),
            'age' => (int) $h->age,
            'contactNumber' => $h->contact_number,
            'numberOfMembers' => (int) $h->number_of_members,
            'houseNumber' => $h->house_number ?? '',
            'purok' => $h->purok,
            'barangay' => $h->barangay,
            'completeAddress' => $h->complete_address,
            'location' => $h->location ?? ['lat' => 13.3421, 'lng' => 123.6980],
            'status' => $h->status,
            'statusNote' => $h->status_note,
            'residentStatusAttempts' => (int) $h->resident_status_attempts,
            'residentEvacuationChoiceUsed' => (bool) $h->resident_evacuation_choice_used,
            'evacuationVerificationStatus' => $h->evacuation_verification_status ?? 'Not Reported',
            'evacuationCenterId' => $h->evacuation_center_id,
            'verificationStatus' => $h->verification_status,
            'specialNeeds' => $h->special_needs ?? [],
            'familyMembers' => $h->family_members ?? [],
            'lastStatusUpdate' => $h->last_status_update ? $h->last_status_update->toIso8601String() : Carbon::now('Asia/Manila')->toIso8601String(),
            'createdAt' => $h->created_at ? $h->created_at->toIso8601String() : Carbon::now('Asia/Manila')->toIso8601String(),
        ];
    }

    /**
     * Transform a collection of Household models into a JSON-ready list.
     *
     * @param iterable<mixed> $households
     * @return array<int, array<string, mixed>>
     */
    private static function transformHouseholds(iterable $households): array
    {
        $transformed = [];
        foreach ($households as $h) {
            if ($h instanceof Household) {
                $transformed[] = self::transformHousehold($h);
            }
        }
        return $transformed;
    }

    /**
     * List households with filtering and search.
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

        $query = Household::query();

        // Resident users may ONLY view their own linked household record
        if ($user instanceof HouseholdAccount) {
            if (!empty($user->household_id)) {
                $query->where('id', $user->household_id);
            } else {
                $query->where('head_of_family', $user->head_of_family)
                      ->where('barangay', $user->barangay);
            }

            $households = $query->get();
            $transformed = self::transformHouseholds($households);

            return response()->json([
                'success' => true,
                'count' => count($transformed),
                'data' => $transformed,
            ]);
        }

        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        // Server-Side Jurisdiction Query Scoping (DPA / RA 10173 Compliance)
        if (!empty($user->barangay)) {
            $query->where('barangay', $user->barangay);
        } elseif ($request->filled('barangay')) {
            $query->where('barangay', $request->query('barangay'));
        }

        if ($request->filled('purok') && $request->query('purok') !== 'All Puroks') {
            $query->where('purok', $request->query('purok'));
        }

        if ($request->filled('status') && $request->query('status') !== 'ALL') {
            $query->where('status', strtoupper($request->query('status')));
        }

        if ($request->filled('verification') && $request->query('verification') !== 'ALL') {
            $query->where('verification_status', $request->query('verification'));
        }

        if ($request->filled('search')) {
            $search = '%' . $request->query('search') . '%';
            $query->where(function ($q) use ($search) {
                $q->where('head_of_family', 'ILIKE', $search)
                  ->orWhere('id', 'ILIKE', $search)
                  ->orWhere('contact_number', 'ILIKE', $search)
                  ->orWhere('complete_address', 'ILIKE', $search);
            });
        }

        $households = $query->orderBy('created_at', 'desc')->get();

        $transformed = self::transformHouseholds($households);

        return response()->json([
            'success' => true,
            'count' => count($transformed),
            'data' => $transformed,
        ]);
    }

    /**
     * Store new household.
     */
    public function store(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required to register households.',
            ], 403);
        }

        $validated = $request->validate([
            'headOfFamily' => 'required|string|max:150',
            'birthday' => 'nullable|string',
            'age' => 'required|integer|min:1',
            'contactNumber' => 'required|string|max:50',
            'numberOfMembers' => 'required|integer|min:1',
            'houseNumber' => 'nullable|string|max:50',
            'purok' => 'required|string',
            'barangay' => 'required|in:Buang,Nagsipit',
            'completeAddress' => 'required|string',
            'location' => 'required|array',
            'location.lat' => 'required|numeric',
            'location.lng' => 'required|numeric',
            'status' => 'required|in:SAFE,MODERATE,EMERGENCY',
            'statusNote' => 'nullable|string',
            'evacuationCenterId' => 'nullable|string|exists:evacuation_centers,id',
            'verificationStatus' => 'required|in:Pending,Verified',
            'specialNeeds' => 'nullable|array',
            'familyMembers' => 'nullable|array',
        ]);

        if (!empty($user->barangay) && strcasecmp($validated['barangay'], $user->barangay) !== 0) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized cross-jurisdiction action: you can only register households in Barangay {$user->barangay}.",
            ], 403);
        }

        $bShort = strtolower(substr($validated['barangay'], 0, 3));
        $id = $request->input('id') ?? ('hh-' . $bShort . '-' . (Household::where('barangay', $validated['barangay'])->count() + 1));

        $household = Household::create([
            'id' => $id,
            'head_of_family' => $validated['headOfFamily'],
            'birthday' => !empty($validated['birthday']) ? $validated['birthday'] : null,
            'age' => $validated['age'],
            'contact_number' => $validated['contactNumber'],
            'number_of_members' => $validated['numberOfMembers'],
            'house_number' => $validated['houseNumber'] ?? null,
            'purok' => $validated['purok'],
            'barangay' => $validated['barangay'],
            'complete_address' => $validated['completeAddress'],
            'location' => $validated['location'],
            'status' => $validated['status'],
            'status_note' => $validated['statusNote'] ?? null,
            'evacuation_center_id' => $validated['evacuationCenterId'] ?? null,
            'resident_evacuation_choice_used' =>
                $validated['status'] === 'MODERATE' || !empty($validated['evacuationCenterId']),
            'verification_status' => $validated['verificationStatus'],
            'special_needs' => $validated['specialNeeds'] ?? [],
            'family_members' => $validated['familyMembers'] ?? [],
            'last_status_update' => Carbon::now('Asia/Manila'),
        ]);

        if ($household->evacuation_center_id) {
            EvacuationCenter::find($household->evacuation_center_id)?->recalculateAssignedCount();
        }

        ActivityLog::record(
            'CREATE',
            $request->input('officerName', 'Barangay DRRM Desk'),
            $request->input('officerRole', 'DRRM Officer'),
            $household->barangay,
            "Household ID {$household->id} ({$household->head_of_family})",
            "Registered new household in {$household->purok} with {$household->number_of_members} members. Status: {$household->status}."
        );

        return response()->json(['success' => true, 'data' => self::transformHousehold($household)], 201);
    }

    /**
     * Update an existing household record.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required to modify household records.',
            ], 403);
        }

        $household = Household::findOrFail($id);

        // Security Guard: Prevent cross-jurisdiction updates
        if (!empty($user->barangay) && strtolower($household->barangay) !== strtolower($user->barangay)) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized cross-jurisdiction action: this record belongs to Barangay {$household->barangay}.",
            ], 403);
        }

        $validated = $request->validate([
            'headOfFamily' => 'sometimes|required|string|max:150',
            'birthday' => 'nullable|string',
            'age' => 'sometimes|required|integer|min:1',
            'contactNumber' => 'sometimes|required|string|max:50',
            'numberOfMembers' => 'sometimes|required|integer|min:1',
            'houseNumber' => 'nullable|string|max:50',
            'purok' => 'sometimes|required|string',
            'barangay' => 'sometimes|required|in:Buang,Nagsipit',
            'completeAddress' => 'sometimes|required|string',
            'location' => 'nullable|array',
            'status' => 'sometimes|required|in:SAFE,MODERATE,EMERGENCY',
            'statusNote' => 'nullable|string',
            'evacuationCenterId' => 'nullable|string',
            'verificationStatus' => 'sometimes|required|in:Pending,Verified',
            'specialNeeds' => 'nullable|array',
            'familyMembers' => 'nullable|array',
        ]);

        if (isset($validated['headOfFamily'])) $household->head_of_family = $validated['headOfFamily'];
        if (array_key_exists('birthday', $validated)) $household->birthday = !empty($validated['birthday']) ? $validated['birthday'] : null;
        if (isset($validated['age'])) $household->age = $validated['age'];
        if (isset($validated['contactNumber'])) $household->contact_number = $validated['contactNumber'];
        if (isset($validated['numberOfMembers'])) $household->number_of_members = $validated['numberOfMembers'];
        if (array_key_exists('houseNumber', $validated)) $household->house_number = $validated['houseNumber'];
        if (isset($validated['purok'])) $household->purok = $validated['purok'];
        if (isset($validated['barangay'])) $household->barangay = $validated['barangay'];
        if (isset($validated['completeAddress'])) $household->complete_address = $validated['completeAddress'];
        if (isset($validated['location'])) $household->location = $validated['location'];
        if (isset($validated['status'])) $household->status = $validated['status'];
        if (array_key_exists('statusNote', $validated)) $household->status_note = $validated['statusNote'];
        if (array_key_exists('evacuationCenterId', $validated)) {
            $oldCenter = $household->evacuation_center_id;
            $household->evacuation_center_id = !empty($validated['evacuationCenterId']) ? $validated['evacuationCenterId'] : null;
            if ($oldCenter) EvacuationCenter::find($oldCenter)?->recalculateAssignedCount();
            if ($household->evacuation_center_id) EvacuationCenter::find($household->evacuation_center_id)?->recalculateAssignedCount();
        }
        if ($household->status === 'MODERATE' || $household->evacuation_center_id) {
            $household->resident_evacuation_choice_used = true;
        }
        if (isset($validated['verificationStatus'])) $household->verification_status = $validated['verificationStatus'];
        if (isset($validated['specialNeeds'])) $household->special_needs = $validated['specialNeeds'];
        if (isset($validated['familyMembers'])) $household->family_members = $validated['familyMembers'];
        $household->last_status_update = Carbon::now('Asia/Manila');
        $household->save();

        ActivityLog::record(
            'EDIT',
            $request->input('officerName', 'Barangay DRRM Desk'),
            $request->input('officerRole', 'DRRM Officer'),
            $household->barangay,
            "Household ID {$household->id} ({$household->head_of_family})",
            "Updated household record for {$household->head_of_family} in {$household->purok}."
        );

        return response()->json(['success' => true, 'data' => self::transformHousehold($household)]);
    }

    /**
     * Broadcast alert status to all households of a barangay.
     */
    public function broadcastStatus(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Only Barangay Officials can broadcast emergency status directives.',
            ], 403);
        }

        $validated = $request->validate([
            'barangay' => 'required|in:Buang,Nagsipit',
            'status' => 'required|in:SAFE,MODERATE,EMERGENCY',
            'statusNote' => 'nullable|string',
            'officerName' => 'nullable|string',
            'officerRole' => 'nullable|string',
        ]);

        // Security Guard: Prevent broadcasting outside assigned jurisdiction
        if (!empty($user->barangay) && strtolower($validated['barangay']) !== strtolower($user->barangay)) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized: You can only broadcast status directives for your jurisdiction (Barangay {$user->barangay}).",
            ], 403);
        }

        $updates = [
            'status' => $validated['status'],
            'status_note' => $validated['statusNote'] ?? null,
            'last_status_update' => Carbon::now('Asia/Manila'),
        ];
        if ($validated['status'] === 'MODERATE') {
            $updates['resident_evacuation_choice_used'] = true;
        }
        Household::where('barangay', $validated['barangay'])->update($updates);

        ActivityLog::record(
            'STATUS_CHANGE',
            $validated['officerName'] ?? 'DRRM Operations Head',
            $validated['officerRole'] ?? 'Command Center',
            $validated['barangay'],
            "All Residents of Barangay {$validated['barangay']}",
            "Broadcasted status '{$validated['status']}' to all households. Directive: " . ($validated['statusNote'] ?? 'None')
        );

        return response()->json([
            'success' => true,
            'message' => "Successfully broadcasted status {$validated['status']} to Barangay {$validated['barangay']}.",
        ]);
    }

    /**
     * Update household alert status.
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $household = Household::findOrFail($id);
        $oldStatus = $household->status;
        $oldEvacuationVerificationStatus = $household->evacuation_verification_status ?? 'Not Reported';

        if ($user instanceof HouseholdAccount) {
            $ownsHousehold = (!empty($user->household_id) && $household->id === $user->household_id) ||
                (empty($user->household_id) &&
                 strcasecmp($household->head_of_family, $user->head_of_family) === 0 &&
                 strcasecmp($household->barangay, $user->barangay) === 0);
            if (!$ownsHousehold) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Residents can only update their own household status.',
                ], 403);
            }
        } elseif ($user instanceof OfficialAccount) {
            // Security Guard: Prevent cross-jurisdiction status changes
            if (!empty($user->barangay) && strtolower($household->barangay) !== strtolower($user->barangay)) {
                return response()->json([
                    'success' => false,
                    'message' => "Unauthorized cross-jurisdiction action: this record belongs to Barangay {$household->barangay}.",
                ], 403);
            }
        } else {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'status' => 'required|in:SAFE,MODERATE,EMERGENCY',
            'statusNote' => 'nullable|string',
            'evacuationCenterId' => 'nullable|string',
            'verificationStatus' => 'nullable|in:Pending,Verified',
            'evacuationVerificationStatus' => 'nullable|in:Not Reported,Pending,Verified,Needs Follow-up',
            'officerName' => 'nullable|string',
            'officerRole' => 'nullable|string',
        ]);

        if ($user instanceof HouseholdAccount && array_key_exists('evacuationVerificationStatus', $validated)) {
            return response()->json([
                'success' => false,
                'message' => 'Residents cannot verify evacuation reports.',
            ], 403);
        }

        if (
            $user instanceof OfficialAccount &&
            isset($validated['evacuationVerificationStatus']) &&
            $validated['status'] !== 'MODERATE'
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Evacuation reports can only be verified while the household is marked evacuated.',
            ], 422);
        }

        if (
            $user instanceof HouseholdAccount &&
            $validated['status'] === 'MODERATE' &&
            $household->resident_evacuation_choice_used
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You have already used your Evacuated choice. Contact barangay staff to unlock it again.',
            ], 403);
        }

        if (
            $user instanceof HouseholdAccount &&
            $household->status === 'MODERATE' &&
            $validated['status'] === 'MODERATE' &&
            array_key_exists('evacuationCenterId', $validated) &&
            ($validated['evacuationCenterId'] ?: null) !== $household->evacuation_center_id &&
            BarangayConfig::where('name', $household->barangay)->first()?->resident_center_change_unlocked !== true
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Your barangay has locked evacuation center changes.',
            ], 403);
        }

        if (array_key_exists('evacuationCenterId', $validated) && !empty($validated['evacuationCenterId'])) {
            $centerModel = EvacuationCenter::find($validated['evacuationCenterId']);
            if (!$centerModel || strcasecmp($centerModel->barangay, $household->barangay) !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid evacuation center for this barangay.',
                ], 422);
            }
        }

        $household->status = $validated['status'];
        if (isset($validated['statusNote'])) {
            $household->status_note = $validated['statusNote'];
        }
        if ($user instanceof HouseholdAccount) {
            $household->evacuation_verification_status =
                $validated['status'] === 'MODERATE' ? 'Pending' : 'Not Reported';
        } elseif (isset($validated['evacuationVerificationStatus'])) {
            $household->evacuation_verification_status = $validated['evacuationVerificationStatus'];
        } elseif ($validated['status'] !== 'MODERATE') {
            $household->evacuation_verification_status = 'Not Reported';
        } elseif ($oldStatus !== 'MODERATE') {
            $household->evacuation_verification_status = 'Pending';
        }
        if (isset($validated['verificationStatus'])) {
            $household->verification_status = $validated['verificationStatus'];
        } elseif ($validated['status'] === 'SAFE') {
            $household->verification_status = 'Verified';
        }
        if ($user instanceof OfficialAccount && $validated['status'] === 'MODERATE') {
            $household->resident_evacuation_choice_used = true;
        }
        $oldCenter = $household->evacuation_center_id;
        $newCenter = $oldCenter;
        $centerChanged = false;
        if (array_key_exists('evacuationCenterId', $validated)) {
            $incomingCenter = !empty($validated['evacuationCenterId']) ? $validated['evacuationCenterId'] : null;
            $newCenter = $incomingCenter;
            $centerChanged = ($oldCenter !== $newCenter);
            $household->evacuation_center_id = $newCenter;
        }
        $household->last_status_update = Carbon::now('Asia/Manila');
        if ($user instanceof HouseholdAccount) {
            $attemptRecorded = DB::transaction(function () use ($household, $validated): bool {
                $query = Household::whereKey($household->id)
                    ->where('resident_status_attempts', '<', self::RESIDENT_STATUS_UPDATE_LIMIT);

                if ($validated['status'] === 'MODERATE') {
                    $query->where('resident_evacuation_choice_used', false);
                    $household->resident_evacuation_choice_used = true;
                }

                $updated = $query->increment('resident_status_attempts');

                if ($updated === 0) {
                    return false;
                }

                $household->save();
                return true;
            });

            if (!$attemptRecorded) {
                $household->refresh();
                if (
                    $validated['status'] === 'MODERATE' &&
                    $household->resident_evacuation_choice_used
                ) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You have already used your Evacuated choice. Contact barangay staff to unlock it again.',
                    ], 403);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'You have used your two status updates. Please contact barangay staff to unlock resident status again.',
                ], 403);
            }

            $household->refresh();
        } else {
            $household->save();
        }

        if ($centerChanged) {
            if ($oldCenter) {
                EvacuationCenter::find($oldCenter)?->recalculateAssignedCount();
            }
            if ($newCenter) {
                EvacuationCenter::find($newCenter)?->recalculateAssignedCount();
            }
        }

        ActivityLog::record(
            'STATUS_CHANGE',
            $validated['officerName'] ?? 'Barangay DRRM Desk',
            $validated['officerRole'] ?? 'Duty Officer',
            $household->barangay,
            "Household ID {$household->id} ({$household->head_of_family})",
            "Changed alert status from {$oldStatus} to {$household->status}." .
                ($oldEvacuationVerificationStatus !== $household->evacuation_verification_status
                    ? " Evacuation report marked {$household->evacuation_verification_status}."
                    : '')
        );

        return response()->json(['success' => true, 'data' => self::transformHousehold($household)]);
    }

    /**
     * Delete household.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required to delete household records.',
            ], 403);
        }

        $household = Household::findOrFail($id);

        // Security Guard: Prevent cross-jurisdiction deletions
        if (!empty($user->barangay) && $household->barangay !== $user->barangay) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized cross-jurisdiction action: this record belongs to Barangay {$household->barangay}.",
            ], 403);
        }

        $b = $household->barangay;
        $name = $household->head_of_family;
        $evacId = $household->evacuation_center_id;

        $household->delete();

        if ($evacId) {
            EvacuationCenter::find($evacId)?->recalculateAssignedCount();
        }

        ActivityLog::record(
            'DELETE',
            $request->input('officerName', 'Barangay Administrator'),
            $request->input('officerRole', 'Super Admin'),
            $b,
            "Household ID {$id} ({$name})",
            "Record permanently purged from the official database registry."
        );

        return response()->json(['success' => true, 'message' => 'Household deleted successfully.']);
    }
}
