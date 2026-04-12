<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AnomalyAlert;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnomalyController extends Controller
{
    
public function index(Request $request)
{
    try {
        $user = $request->user();

        $alerts = AnomalyAlert::where('user_id', $user->id)
            ->where('resolved', false)
            ->orderByDesc('severity')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'status' => true,
            'message' => 'Anomaly alerts retrieved successfully.',
            'data' => $alerts
        ]);

    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'Failed to fetch anomaly alerts.',
        ], 500);
    }
}
  
public function check(Request $request)
{
    try {
        $user = $request->user();

        $alerts = [];

        $duplicates = $this->detectDuplicates($user) ?? [];
        $alerts = array_merge($alerts, $duplicates);

        // Detect amount spikes
        $spikes = $this->detectAmountSpikes($user) ?? [];
        $alerts = array_merge($alerts, $spikes);

        // Detect frequency spikes
        $frequency = $this->detectFrequencySpikes($user) ?? [];
        $alerts = array_merge($alerts, $frequency);

        return response()->json([
            'status' => true,
            'message' => 'Anomaly check completed successfully.',
            'data' => [
                'alerts_detected' => count($alerts),
                'alerts' => $alerts,
            ]
        ]);

    } catch (\Throwable $e) {

       
        return response()->json([
            'status' => false,
            'message' => 'Failed to run anomaly detection.',
        ], 500);
    }
}
    
    private function detectDuplicates($user)
    {
        $timeWindow = Carbon::now()->subMinutes(5);
        
        $duplicates = Transaction::where('user_id', $user->id)
            ->where('created_at', '>=', $timeWindow)
            ->select('amount', 'type', DB::raw('COUNT(*) as count'))
            ->having('count', '>', 1)
            ->groupBy('amount', 'type')
            ->get();
        
        $alerts = [];
        
        foreach ($duplicates as $duplicate) {
            $alert = AnomalyAlert::create([
                'user_id' => $user->id,
                'type' => 'duplicate_transaction',
                'severity' => 'medium',
                'data' => [
                    'amount' => $duplicate->amount,
                    'type' => $duplicate->type,
                    'count' => $duplicate->count,
                ],
                'description' => "Duplicate transactions detected: {$duplicate->count} transactions of {$duplicate->amount} within 5 minutes",
            ]);
            $alerts[] = $alert;
        }
        
        return $alerts;
    }
    
    private function detectAmountSpikes($user)
    {
        $stats = Transaction::where('user_id', $user->id)
            ->where('status', 'completed')
            ->select(
                DB::raw('AVG(amount) as avg_amount'),
                DB::raw('STDDEV(amount) as stddev_amount')
            )
            ->first();
        
        if (!$stats || $stats->stddev_amount == 0) {
            return [];
        }
        
        $threshold = $stats->avg_amount + (3 * $stats->stddev_amount);
        
        $spikes = Transaction::where('user_id', $user->id)
            ->where('amount', '>', $threshold)
            ->where('created_at', '>=', Carbon::now()->subHours(24))
            ->get();
        
        $alerts = [];
        
        foreach ($spikes as $spike) {
            $alert = AnomalyAlert::create([
                'user_id' => $user->id,
                'type' => 'amount_spike',
                'severity' => 'high',
                'data' => [
                    'transaction_id' => $spike->id,
                    'amount' => $spike->amount,
                    'threshold' => $threshold,
                ],
                'description' => "Unusual transaction amount detected: {$spike->amount} (threshold: {$threshold})",
            ]);
            $alerts[] = $alert;
        }
        
        return $alerts;
    }
    
    private function detectFrequencySpikes($user)
    {
        $lastHour = Carbon::now()->subHour();
        $maxTransactionsPerHour = 10;
        
        $count = Transaction::where('user_id', $user->id)
            ->where('created_at', '>=', $lastHour)
            ->count();
        
        if ($count > $maxTransactionsPerHour) {
            $alert = AnomalyAlert::create([
                'user_id' => $user->id,
                'type' => 'frequency_spike',
                'severity' => 'medium',
                'data' => [
                    'transaction_count' => $count,
                    'max_allowed' => $maxTransactionsPerHour,
                ],
                'description' => "High transaction frequency detected: {$count} transactions in the last hour",
            ]);
            
            return [$alert];
        }
        
        return [];
    }

public function resolve(Request $request, int $id)
{
    try {
        $alert = AnomalyAlert::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$alert) {
            return response()->json([
                'status' => false,
                'message' => 'Alert not found.',
            ], 404);
        }

        if ($alert->resolved) {
            return response()->json([
                'status' => true,
                'message' => 'Alert is already resolved.',
            ]);
        }

        $alert->resolved = true;
        $alert->resolved_at = now();
        $alert->save();

        return response()->json([
            'status' => true,
            'message' => 'Alert resolved successfully.',
            'data' => $alert
        ]);

    } catch (\Throwable $e) {
        return response()->json([
            'status' => false,
            'message' => 'Failed to resolve alert.',
        ], 500);
    }
}
}