<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CompleteWorkflowTest extends TestCase
{
    use RefreshDatabase, WithFaker;
    
    private string $userToken;
    private string $adminToken;
    private User $user;
    private User $admin;
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Create admin user
        $this->admin = User::create([
            'id' => \Illuminate\Support\Str::uuid(),
            'name' => 'Admin User',
            'email' => 'admin@test.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);
        
        Wallet::create([
            'id' => \Illuminate\Support\Str::uuid(),
            'user_id' => $this->admin->id,
            'balance' => 100000,
            'currency' => 'NGN',
            'version' => 0,
        ]);
        
        // Create business user
        $this->user = User::create([
            'id' => \Illuminate\Support\Str::uuid(),
            'name' => 'Business User',
            'email' => 'user@test.com',
            'password' => bcrypt('password'),
            'role' => 'business_user',
        ]);
        
        Wallet::create([
            'id' => \Illuminate\Support\Str::uuid(),
            'user_id' => $this->user->id,
            'balance' => 5000,
            'currency' => 'USD',
            'version' => 0,
        ]);
        
        // Get tokens
        $this->userToken = $this->postJson('/api/login', [
            'email' => 'user@test.com',
            'password' => 'password',
        ])->json('token');
        
        $this->adminToken = $this->postJson('/api/login', [
            'email' => 'admin@test.com',
            'password' => 'password',
        ])->json('token');
    }
    
    /** @test */
    public function test_complete_user_registration_flow()
    {
        // 1. Register new user
        $registerResponse = $this->postJson('/api/register', [
            'name' => 'New User',
            'email' => 'newuser@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        
        $registerResponse->assertStatus(201);
        $this->assertEquals(0, $registerResponse->json('wallet.balance'));
        
        $token = $registerResponse->json('token');
        
        // 2. Check initial balance
        $balanceResponse = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/balance');
        
        $balanceResponse->assertStatus(200);
        $this->assertEquals(0, $balanceResponse->json('balance'));
        
        // 3. Make deposit
        $depositResponse = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/create/transactions', [
                'type' => 'credit',
                'amount' => 1000,
                'description' => 'Initial deposit',
                'idempotency_key' => 'deposit_' . uniqid(),
            ]);
        
        $depositResponse->assertStatus(201);
        $this->assertEquals(1000, $depositResponse->json('balance'));
        
        // 4. Make payment
        $paymentResponse = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/transactions', [
                'type' => 'debit',
                'amount' => 250,
                'description' => 'Product purchase',
                'idempotency_key' => 'payment_' . uniqid(),
            ]);
        
        $paymentResponse->assertStatus(201);
        $this->assertEquals(750, $paymentResponse->json('balance'));
        
        // 5. Check transaction history
        $historyResponse = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/transactions');
        
        $historyResponse->assertStatus(200);
        $this->assertCount(2, $historyResponse->json('data'));
    }
    
    /** @test */
    public function test_transaction_idempotency()
    {
        $idempotencyKey = 'unique_idempotency_key_' . uniqid();
        
        // First request
        $response1 = $this->withHeader('Authorization', "Bearer $this->userToken")
            ->postJson('/api/create/transaction', [
                'type' => 'credit',
                'amount' => 500,
                'description' => 'Idempotent test',
                'idempotency_key' => $idempotencyKey,
            ]);
        
        $response1->assertStatus(201);
        $balance1 = $response1->json('balance');
        
        // Second request with same key
        $response2 = $this->withHeader('Authorization', "Bearer $this->userToken")
            ->postJson('/api/transactions', [
                'type' => 'credit',
                'amount' => 500,
                'description' => 'Idempotent test duplicate',
                'idempotency_key' => $idempotencyKey,
            ]);
        
        $response2->assertStatus(200);
        $balance2 = $response2->json('balance');
        
        // Balance should be the same
        $this->assertEquals($balance1, $balance2);
        
        // Only one transaction should exist
        $transactionCount = $this->user->transactions()->count();
        $this->assertEquals(1, $transactionCount);
    }
    
    /** @test */
    public function test_concurrent_transactions()
    {
        $initialBalance = $this->user->wallet->balance;
        $concurrentRequests = 20;
        
        $responses = [];
        
        for ($i = 0; $i < $concurrentRequests; $i++) {
            $responses[] = $this->withHeader('Authorization', "Bearer $this->userToken")
                ->postJson('/api/create/transaction', [
                    'type' => 'debit',
                    'amount' => 10,
                    'description' => "Concurrent test {$i}",
                    'idempotency_key' => "concurrent_{$i}_" . uniqid(),
                ]);
        }
        
        // All should succeed
        foreach ($responses as $response) {
            $this->assertTrue(in_array($response->status(), [200, 201]));
        }
        
        // Final balance should be initial - (20 * 10)
        $expectedBalance = $initialBalance - ($concurrentRequests * 10);
        $finalBalance = $this->user->wallet->fresh()->balance;
        
        $this->assertEquals($expectedBalance, $finalBalance);
    }
    
    
    
    /** @test */
    public function test_insufficient_funds_handling()
    {
        $balance = $this->user->wallet->balance;
        
        // Try to debit more than balance
        $response = $this->withHeader('Authorization', "Bearer $this->userToken")
            ->postJson('/api/create/transactions', [
                'type' => 'debit',
                'amount' => $balance + 1000,
                'description' => 'Overdraft attempt',
                'idempotency_key' => 'overdraft_' . uniqid(),
            ]);
        
        $response->assertStatus(422);
        $this->assertEquals('Insufficient funds', $response->json('error'));
    }
    
    
    /** @test */
    public function test_transaction_filtering()
    {
        // Create various transactions
        $transactions = [
            ['type' => 'credit', 'amount' => 100, 'desc' => 'Small credit'],
            ['type' => 'credit', 'amount' => 1000, 'desc' => 'Large credit'],
            ['type' => 'debit', 'amount' => 50, 'desc' => 'Small debit'],
            ['type' => 'debit', 'amount' => 500, 'desc' => 'Large debit'],
        ];
        
        foreach ($transactions as $index => $txn) {
            $this->withHeader('Authorization', "Bearer $this->userToken")
                ->postJson('/api/transactions', [
                    'type' => $txn['type'],
                    'amount' => $txn['amount'],
                    'description' => $txn['desc'],
                    'idempotency_key' => "filter_test_{$index}_" . uniqid(),
                ]);
        }
        
        // Filter by type
        $creditResponse = $this->withHeader('Authorization', "Bearer $this->userToken")
            ->getJson('/api/transactions?type=credit');
        
        $creditResponse->assertStatus(200);
        $this->assertCount(2, $creditResponse->json('data'));
        
        // Filter by amount range
        $rangeResponse = $this->withHeader('Authorization', "Bearer $this->userToken")
            ->getJson('/api/transactions?min_amount=100&max_amount=500');
        
        $rangeResponse->assertStatus(200);
        $this->assertCount(2, $rangeResponse->json('data')); // 100 and 500
    }
}