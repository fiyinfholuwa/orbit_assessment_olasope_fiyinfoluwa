<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Transaction;
use App\Models\AnomalyAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DetectAnomalies implements ShouldQueue
{
    use Queueable;
    
    protected User $user;
    
    public function __construct(User $user)
    {
        $this->user = $user;
    }
    
    public function handle(): void
    {
        // Detect duplicates
        $this->detectDuplicates();
        
        // Detect amount spikes
        $this->detectAmountSpikes();
        
        // Detect frequency spikes
        $this->detectFrequencySpikes();
    }
    
    private function detectDuplicates(): void
    {
        $timeWindow = Carbon::now()->subMinutes(5);
        
        $duplicates = Transaction::where('user_id', $this->user->id)
            ->where('created_at', '>=', $timeWindow)
            ->select('amount', 'type', DB::raw('COUNT(*) as count'))
            ->having('count', '>', 1)
            ->groupBy('amount', 'type')
            ->get();
        
        foreach ($duplicates as $duplicate) {
            AnomalyAlert::create([
                'user_id' => $this->user->id,
                'type' => 'duplicate_transaction',
                'severity' => 'medium',
                'data' => [
                    'amount' => $duplicate->amount,
                    'type' => $duplicate->type,
                    'count' => $duplicate->count,
                ],
                'description' => "Duplicate transactions detected: {$duplicate->count} transactions of {$duplicate->amount}",
            ]);
        }
    }
    
    private function detectAmountSpikes(): void
    {
        $stats = Transaction::where('user_id', $this->user->id)
            ->where('status', 'completed')
            ->select(
                DB::raw('AVG(amount) as avg_amount'),
                DB::raw('STDDEV(amount) as stddev_amount')
            )
            ->first();
        
        if ($stats && $stats->stddev_amount > 0) {
            $threshold = $stats->avg_amount + (3 * $stats->stddev_amount);
            
            $spikes = Transaction::where('user_id', $this->user->id)
                ->where('amount', '>', $threshold)
                ->where('created_at', '>=', Carbon::now()->subHours(24))
                ->get();
            
            foreach ($spikes as $spike) {
                AnomalyAlert::create([
                    'user_id' => $this->user->id,
                    'type' => 'amount_spike',
                    'severity' => 'high',
                    'data' => [
                        'transaction_id' => $spike->id,
                        'amount' => $spike->amount,
                        'threshold' => $threshold,
                    ],
                    'description' => "Unusual transaction amount detected: {$spike->amount}",
                ]);
            }
        }
    }
    
    private function detectFrequencySpikes(): void
    {
        $lastHour = Carbon::now()->subHour();
        $maxTransactionsPerHour = 10;
        
        $count = Transaction::where('user_id', $this->user->id)
            ->where('created_at', '>=', $lastHour)
            ->count();
        
        if ($count > $maxTransactionsPerHour) {
            AnomalyAlert::create([
                'user_id' => $this->user->id,
                'type' => 'frequency_spike',
                'severity' => 'medium',
                'data' => [
                    'transaction_count' => $count,
                    'max_allowed' => $maxTransactionsPerHour,
                ],
                'description' => "High transaction frequency detected: {$count} transactions in the last hour",
            ]);
        }
    }
}