<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Household;
use App\Models\HouseholdAccount;
use App\Models\OfficialAccount;
use App\Models\ReliefBatch;
use App\Models\ReliefDistribution;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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

        $query = ReliefDistribution::with('batch');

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

        /** @var \Illuminate\Database\Eloquent\Collection<int, ReliefDistribution> $records */
        $records = $query->orderBy('distributed_at', 'desc')->get();

        $transformed = $records->map(function (ReliefDistribution $record): array {
            return $this->transformDistribution($record);
        });

        return response()->json(['success' => true, 'data' => $transformed]);
    }

    /**
     * List relief batches for an official's barangay.
     */
    public function indexBatches(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required to view relief batches.',
            ], 403);
        }

        $validated = $request->validate([
            'barangay' => 'nullable|in:Buang,Nagsipit',
        ]);
        $barangay = $user->barangay ?: ($validated['barangay'] ?? null);
        if (!$barangay) {
            return response()->json([
                'success' => false,
                'message' => 'A barangay is required to list relief batches.',
            ], 422);
        }

        $batches = ReliefBatch::where('barangay', $barangay)
            ->orderByDesc('created_at')
            ->get(['id', 'name', 'barangay']);

        return response()->json(['success' => true, 'data' => $batches]);
    }

    /**
     * Create a named relief batch.
     */
    public function storeBatch(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user() ?: $request->user();
        if (!($user instanceof OfficialAccount)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Official authentication required to create relief batches.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'barangay' => 'nullable|in:Buang,Nagsipit',
        ]);
        $barangay = $user->barangay ?: ($validated['barangay'] ?? null);
        if (!$barangay) {
            return response()->json([
                'success' => false,
                'message' => 'A barangay is required to create a relief batch.',
            ], 422);
        }

        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json([
                'success' => false,
                'message' => 'The batch name cannot be empty.',
            ], 422);
        }

        if (ReliefBatch::where('barangay', $barangay)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'A relief batch with this name already exists in this barangay.',
            ], 422);
        }

        try {
            $batch = ReliefBatch::create([
                'id' => 'batch-' . Str::uuid(),
                'barangay' => $barangay,
                'name' => $name,
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? (string) $exception->getCode()) === '23505') {
                return response()->json([
                    'success' => false,
                    'message' => 'A relief batch with this name already exists in this barangay.',
                ], 422);
            }

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $batch->id,
                'name' => $batch->name,
                'barangay' => $batch->barangay,
            ],
        ], 201);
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
            'householdId' => ['required', 'string', Rule::exists((new Household())->getTable(), 'id')],
            'batchId' => ['required', 'string', Rule::exists((new ReliefBatch())->getTable(), 'id')],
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

        $batch = ReliefBatch::whereKey($validated['batchId'])
            ->where('barangay', $household->barangay)
            ->first();
        if (!$batch) {
            return response()->json([
                'success' => false,
                'message' => "The selected relief batch does not belong to this household's barangay.",
            ], 422);
        }

        $alreadyDistributed = ReliefDistribution::where('household_id', $household->id)
            ->where('batch_id', $batch->id)
            ->exists();
        if ($alreadyDistributed) {
            return response()->json([
                'success' => false,
                'message' => 'This household has already received a relief distribution in this batch.',
            ], 409);
        }

        try {
            $record = DB::transaction(function () use ($validated, $household, $batch) {
                $record = ReliefDistribution::create([
                    'id' => 'rel-' . Str::uuid(),
                    'household_id' => $household->id,
                    'batch_id' => $batch->id,
                    'recipient_name' => $household->head_of_family,
                    'barangay' => $household->barangay,
                    'purok' => $household->purok,
                    'item' => $validated['item'],
                    'qty' => $validated['qty'],
                    'location' => $validated['location'],
                    'distributed_at' => Carbon::now('UTC'),
                    'officer_name' => $validated['officerName'],
                    'notes' => $validated['notes'] ?? null,
                ]);

                return $record->load('batch');
            });
        } catch (QueryException $exception) {
            $constraint = $exception->errorInfo[2] ?? $exception->getMessage();
            if (
                ($exception->errorInfo[0] ?? (string) $exception->getCode()) === '23505'
                && str_contains($constraint, 'relief_distributions_household_batch_unique')
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'This household has already received a relief distribution in this batch.',
                ], 409);
            }

            throw $exception;
        }

        ActivityLog::record(
            'RELIEF_DISTRIBUTED',
            $validated['officerName'],
            'Relief Operations Officer',
            $household->barangay,
            "{$household->id} ({$household->head_of_family})",
            "Dispatched {$validated['qty']} x {$validated['item']} to {$household->head_of_family} at {$validated['location']}."
        );

        return response()->json([
            'success' => true,
            'data' => $this->transformDistribution($record),
        ], 201);
    }

    private function transformDistribution(ReliefDistribution $record): array
    {
        return [
            'id' => $record->id,
            'householdId' => $record->household_id,
            'batchId' => $record->batch_id,
            'batchName' => $record->batch?->name,
            'recipientName' => $record->recipient_name,
            'barangay' => $record->barangay,
            'purok' => $record->purok,
            'item' => $record->item,
            'qty' => $record->qty,
            'location' => $record->location,
            'timestamp' => $record->distributed_at?->copy()->utc()->toIso8601String(),
            'officerName' => $record->officer_name,
            'notes' => $record->notes,
        ];
    }
}
