<?php

namespace Database\Seeders;

use App\Models\AnomalyAlert;
use App\Models\ReconciliationRecord;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PerformanceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Starting performance data seeding...');
        
        // Create 100 users
        $this->createUsers(100);
        
        // Create 10,000 transactions
        $this->createTransactions(10000);
        
        // Create 5,000 reconciliation records
        $this->createReconciliationRecords(5000);
        
        // Create 2,000 anomaly alerts
        $this->createAnomalyAlerts(2000);
        
        $this->command->info('Performance data seeding completed!');
    }
    
    private function createUsers(int $count): void
    {
        $this->command->info("Creating {$count} users...");
        
        $users = [];
        $wallets = [];
        
        for ($i = 0; $i < $count; $i++) {
            $userId = (string) Str::uuid();
            
            $users[] = [
                'id' => $userId,
                'name' => "Performance User {$i}",
                'email' => "perf_user_{$i}@test.com",
                'password' => bcrypt('password'),
                'role' => $i % 10 === 0 ? 'admin' : 'business_user',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            
            $wallets[] = [
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'balance' => rand(1000, 100000),
                'currency' => 'NGN',
                'version' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        
        DB::table('users')->insert($users);
        DB::table('wallets')->insert($wallets);
    }
    
    private function createTransactions(int $count): void
    {
        $this->command->info("Creating {$count} transactions...");
        
        $userIds = User::pluck('id')->toArray();
        $walletIds = Wallet::pluck('id', 'user_id')->toArray();
        $statuses = ['pending', 'processing', 'completed', 'failed', 'reversed'];
        $types = ['credit', 'debit'];
        
        $batchSize = 1000;
        $batches = ceil($count / $batchSize);
        
        for ($batch = 0; $batch < $batches; $batch++) {
            $transactions = [];
            $startId = $batch * $batchSize;
            $endId = min(($batch + 1) * $batchSize, $count);
            
            for ($i = $startId; $i < $endId; $i++) {
                $userId = $userIds[array_rand($userIds)];
                $type = $types[array_rand($types)];
                $amount = rand(10, 10000);
                $balanceBefore = rand(1000, 100000);
                
                $transactions[] = [
                    'id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'wallet_id' => $walletIds[$userId],
                    'reference' => 'PERF_TXN_' . Str::random(32),
                    'external_reference' => rand(1, 100) > 70 ? 'EXT_' . Str::random(20) : null,
                    'type' => $type,
                    'status' => $statuses[array_rand($statuses)],
                    'amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceBefore + ($type === 'credit' ? $amount : -$amount),
                    'description' => "Performance transaction {$i}",
                    'metadata' => json_encode(['source' => 'performance_test']),
                    'idempotency_key' => Str::random(64),
                    'processed_at' => $type === 'credit' ? now() : null,
                    'created_at' => now()->subDays(rand(0, 365)),
                    'updated_at' => now(),
                ];
            }
            
            DB::table('transactions')->insert($transactions);
            $this->command->info("Inserted transaction batch {$batch}/{$batches}");
        }
    }
    
    private function createReconciliationRecords(int $count): void
    {
        $this->command->info("Creating {$count} reconciliation records...");
        
        $transactionIds = Transaction::pluck('id')->toArray();
        $statuses = ['matched', 'missing', 'mismatched', 'pending'];
        $batchSize = 1000;
        $batches = ceil($count / $batchSize);
        
        for ($batch = 0; $batch < $batches; $batch++) {
            $records = [];
            $startId = $batch * $batchSize;
            $endId = min(($batch + 1) * $batchSize, $count);
            
            for ($i = $startId; $i < $endId; $i++) {
                $status = $statuses[array_rand($statuses)];
                $transactionId = $status === 'matched' && !empty($transactionIds) 
                    ? $transactionIds[array_rand($transactionIds)] 
                    : null;
                
                $records[] = [
                    'batch_id' => 'BATCH_' . Str::random(16),
                    'external_reference' => 'EXT_REF_' . Str::random(20),
                    'external_amount' => rand(10, 10000),
                    'external_currency' => 'NGN',
                    'external_date' => now()->subDays(rand(0, 90))->toDateString(),
                    'external_data' => json_encode(['source' => 'external_system']),
                    'status' => $status,
                    'transaction_id' => $transactionId,
                    'amount_difference' => $status === 'mismatched' ? rand(-500, 500) : null,
                    'notes' => $status === 'mismatched' ? 'Amount mismatch detected' : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            
            DB::table('reconciliation_records')->insert($records);
            $this->command->info("Inserted reconciliation batch {$batch}/{$batches}");
        }
    }
    
    private function createAnomalyAlerts(int $count): void
    {
        $this->command->info("Creating {$count} anomaly alerts...");
        
        $userIds = User::pluck('id')->toArray();
        $types = ['duplicate_transaction', 'amount_spike', 'frequency_spike'];
        $severities = ['low', 'medium', 'high', 'critical'];
        $batchSize = 1000;
        $batches = ceil($count / $batchSize);
        
        for ($batch = 0; $batch < $batches; $batch++) {
            $alerts = [];
            $startId = $batch * $batchSize;
            $endId = min(($batch + 1) * $batchSize, $count);
            
            for ($i = $startId; $i < $endId; $i++) {
                $alerts[] = [
                    'user_id' => $userIds[array_rand($userIds)],
                    'type' => $types[array_rand($types)],
                    'severity' => $severities[array_rand($severities)],
                    'data' => json_encode([
                        'detected_at' => now()->toIso8601String(),
                        'value' => rand(100, 10000),
                    ]),
                    'description' => 'Automated anomaly detection alert',
                    'resolved' => rand(1, 100) > 70,
                    'resolved_at' => rand(1, 100) > 70 ? now() : null,
                    'created_at' => now()->subDays(rand(0, 30)),
                    'updated_at' => now(),
                ];
            }
            
            DB::table('anomaly_alerts')->insert($alerts);
            $this->command->info("Inserted anomaly batch {$batch}/{$batches}");
        }
    }
}