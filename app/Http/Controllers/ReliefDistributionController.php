<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Household;
use App\Models\HouseholdAccount;
use App\Models\OfficialAccount;
use App\Models\ReliefDistribution;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReliefDistributionController extends Controller
{
    /**
     * List relief distributions.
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

        $query = ReliefDistribution::query();

        if ($user instanceof HouseholdAccount) {
            if (empty($user->household_id)) {
                return response()->json(['success' => true, 'data' => []]);
            }
            $query->where('household_id', $user->household_id);
        } elseif ($user instanceof OfficialAccount) {
            // Server-Side Jurisdiction Query Scoping
            if (!empty($user->barangay)) {
                $query->where('barangay', $user->barangay);
            } elseif ($request->filled('barangay')) {
                $query->where('barangay', $request->query('barangay'));
            }

            if ($request->filled('household_id')) {
                $query->where('household_id', $request->query('household_id'));
            }
        } else {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $records = $query->orderBy('distributed_at', 'desc')->get();

        $transformed = $records->map(function ($r) {
            return [
                'id' => $r->id,
                'householdId' => $r->household_id,
                'recipientName' => $r->recipient_name,
                'barangay' => $r->barangay,
                'purok' => $r->purok,
                'item' => $r->item,
                'qty' => $r->qty,
                'location' => $r->location,
                'timestamp' => $r->distributed_at ? $r->distributed_at->toIso8601String() : null,
                'officerName' => $r->officer_name,
                'notes' => $r->notes,
            ];
        });

        return response()->json(['success' => true, 'data' => $transformed]);
    }

    /**
     * Record new distribution.
     */
    public function store(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required to record relief distributions.',
            ], 403);
        }

        $validated = $request->validate([
            'householdId' => 'required|string|exists:households,id',
            'item' => 'required|string|max:150',
            'qty' => 'required|string|max:50',
            'location' => 'required|string|max:150',
            'officerName' => 'required|string|max:150',
            'notes' => 'nullable|string',
        ]);

        $household = Household::findOrFail($validated['householdId']);

        if (!empty($user->barangay) && strcasecmp($household->barangay, $user->barangay) !== 0) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized cross-jurisdiction action: this household belongs to Barangay {$household->barangay}.",
            ], 403);
        }

        $id = 'rel-' . strtolower(substr($household->barangay, 0, 3)) . '-' . (ReliefDistribution::count() + 1);

        $record = ReliefDistribution::create([
            'id' => $id,
            'household_id' => $household->id,
            'recipient_name' => $household->head_of_family,
            'barangay' => $household->barangay,
            'purok' => $household->purok,
            'item' => $validated['item'],
            'qty' => $validated['qty'],
            'location' => $validated['location'],
            'distributed_at' => Carbon::now('Asia/Manila'),
            'officer_name' => $validated['officerName'],
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLog::record(
            'RELIEF_DISTRIBUTED',
            $validated['officerName'],
            'Relief Operations Officer',
            $household->barangay,
            "{$household->id} ({$household->head_of_family})",
            "Dispatched {$validated['qty']} x {$validated['item']} to {$household->head_of_family} at {$validated['location']}."
        );

        return response()->json(['success' => true, 'data' => $record], 201);
    }
}
