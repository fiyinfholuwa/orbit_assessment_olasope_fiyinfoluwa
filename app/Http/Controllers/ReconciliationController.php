<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ReconciliationRecord;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ReconciliationController extends Controller
{
    
    

public function summary(Request $request, ?string $batchId = null)
{
    try {
        $query = ReconciliationRecord::query();

        if ($batchId) {
            $query->where('batch_id', $batchId);
        }

        $baseQuery = clone $query;

        $data = [
            'total_records' => (clone $baseQuery)->count(),
            'matched' => (clone $baseQuery)->where('status', 'matched')->count(),
            'missing' => (clone $baseQuery)->where('status', 'missing')->count(),
            'mismatched' => (clone $baseQuery)->where('status', 'mismatched')->count(),
            'total_amount_mismatch' => (clone $baseQuery)
                ->where('status', 'mismatched')
                ->sum('amount_difference'),
        ];

        return response()->json([
            'status' => true,
            'message' => 'Reconciliation summary retrieved successfully.',
            'data' => $data
        ]);

    } catch (\Throwable $e) {

        return response()->json([
            'status' => false,
            'message' => 'Failed to fetch reconciliation summary.',
        ], 500);
    }
} 

public function records(Request $request)
{
    try {
        $request->validate([
            'status' => 'nullable|string',
            'batch_id' => 'nullable|string',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $records = ReconciliationRecord::query()
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('batch_id'), fn($q) => $q->where('batch_id', $request->batch_id))
            ->with('transaction')
            ->orderByDesc('created_at')
            ->paginate($request->per_page ?? 15);

        return response()->json([
            'status' => true,
            'message' => 'Reconciliation records retrieved successfully.',
            'data' => $records
        ]);

    } catch (\Throwable $e) {

        return response()->json([
            'status' => false,
            'message' => 'Failed to fetch reconciliation records.',
        ], 500);
    }
}
}