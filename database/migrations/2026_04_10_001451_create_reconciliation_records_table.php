<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_records', function (Blueprint $table) {
            $table->id();
            $table->string('batch_id');
            $table->string('external_reference')->unique();
            $table->decimal('external_amount', 15, 2);
            $table->string('external_currency', 3)->default('USD');
            $table->date('external_date');
            $table->json('external_data');
            $table->enum('status', ['matched', 'missing', 'mismatched', 'pending'])->default('pending');
            $table->foreignUuid('transaction_id')->nullable()->constrained();
            $table->decimal('amount_difference', 15, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->index(['batch_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index('external_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_records');
    }
};