<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionController extends Controller
{
   public function store(Request $request)
{
    $validated = $request->validate([
        'type' => 'required|in:credit,debit',
        'amount' => 'required|numeric|min:0.01',
        'description' => 'nullable|string|max:500',
        'metadata' => 'nullable|array',
        'idempotency_key' => 'required|string|max:255',
    ]);

    $user = $request->user();
    $wallet = $user->wallet;

    if (!$wallet) {
        return response()->json([
            'status' => false,
            'message' => 'Wallet not found for this user.',
        ], 404);
    }

    // idempotency check
    $existing = Transaction::where('idempotency_key', $validated['idempotency_key'])->first();

    if ($existing) {
        return response()->json([
            'status' => true,
            'message' => 'Duplicate request detected. Returning existing transaction.',
            'transaction' => $existing,
            'balance' => $wallet->balance,
        ]);
    }

    try {
        DB::transaction(function () use ($wallet, $validated, $user, &$transaction) {

            $wallet = Wallet::where('id', $wallet->id)->lockForUpdate()->first();

            $reference = 'TXN_' . strtoupper(Str::random(32));

            if ($validated['type'] === 'credit') {

                $transaction = $wallet->credit(
                    $validated['amount'],
                    $reference,
                    $validated['description'] ?? null
                );

            } else {

                if (!$user->isAdmin() && $wallet->balance < $validated['amount']) {
                    throw new \DomainException('Insufficient funds for this transaction.');
                }

                $transaction = $wallet->debit(
                    $validated['amount'],
                    $reference,
                    $validated['description'] ?? null
                );

            }

            $transaction->idempotency_key = $validated['idempotency_key'];
            $transaction->metadata = array_merge($validated['metadata'] ?? [], [
                'idempotency_key' => $validated['idempotency_key'],
            ]);

            $transaction->save();
        });

        Cache::forget("balance_{$user->id}");

        return response()->json([
            'status' => true,
            'message' => 'Transaction completed successfully.',
            'transaction' => $transaction,
            'balance' => $wallet->fresh()->balance,
        ], 201);

    } catch (\DomainException $e) {
        return response()->json([
            'status' => false,
            'message' => $e->getMessage(),
        ], 422);

    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'Transaction failed. Please try again later.'. $e->getMessage(),
        ], 500);
    }
}


public function index(Request $request)
{
    try {
        $filters = $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'type' => 'nullable|in:credit,debit',
            'status' => 'nullable|string',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:0',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $user = $request->user();

        $query = Transaction::query()->with('wallet');

        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        // Filters
        if (!empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['min_amount'])) {
            $query->where('amount', '>=', $filters['min_amount']);
        }

        if (!empty($filters['max_amount'])) {
            $query->where('amount', '<=', $filters['max_amount']);
        }

        $transactions = $query
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return response()->json([
            'status' => true,
            'message' => 'Transactions retrieved successfully.',
            'data' => $transactions
        ]);

    } catch (\Throwable $e) {

        return response()->json([
            'status' => false,
            'message' => 'Failed to fetch transactions. Please try again later.',
        ], 500);
    }
}
public function show(Request $request, string $id)
{
    try {
        $transaction = $request->user()
            ->transactions()
            ->with('wallet')
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'message' => 'Transaction retrieved successfully.',
            'data' => $transaction,
        ], 200);

    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {

        return response()->json([
            'status' => false,
            'message' => 'Transaction not found.',
        ], 404);

    } catch (\Throwable $e) {

        return response()->json([
            'status' => false,
            'message' => 'Failed to retrieve transaction.',
        ], 500);
    }
}

public function balance(Request $request)
{
    $user = $request->user();

    $wallet = Cache::remember("wallet_{$user->id}", 60, function () use ($user) {
        return $user->wallet;
    });

    if (!$wallet) {
        return response()->json([
            'status' => false,
            'message' => 'Wallet not found.',
        ], 404);
    }

    return response()->json([
        'status' => true,
        'messsage' => 'balance fetched',
        'balance' => $wallet,
    ]);
}

public function summary(Request $request)
{
    try {
        $userId = $request->user()->id;

        $summary = Cache::remember("txn_summary_{$userId}", 60, function () use ($userId) {

            return Transaction::where('user_id', $userId)
                ->selectRaw('
                    COALESCE(SUM(CASE WHEN type = "credit" THEN amount ELSE 0 END), 0) as total_credit,
                    COALESCE(SUM(CASE WHEN type = "debit" THEN amount ELSE 0 END), 0) as total_debit,
                    COUNT(*) as total_transactions
                ')
                ->first()
                ->toArray(); // IMPORTANT FIX: avoid model serialization issues
        });

        return response()->json([
            'status' => true,
            'message' => 'Transaction summary retrieved successfully.',
            'data' => [
                'total_credit' => (float) $summary['total_credit'],
                'total_debit' => (float) $summary['total_debit'],
                'net_balance' => (float) ($summary['total_credit'] - $summary['total_debit']),
                'total_transactions' => (int) $summary['total_transactions'],
            ]
        ], 200);

    } catch (\Throwable $e) {

        return response()->json([
            'status' => false,
            'message' => 'Failed to retrieve transaction summary.'.$e->getMessage(),
        ], 500);
    }
}
}