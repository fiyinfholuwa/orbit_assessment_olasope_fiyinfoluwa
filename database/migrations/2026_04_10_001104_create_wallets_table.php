<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('balance', 15, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamps();
            
            $table->unique(['user_id', 'currency']);
            $table->index(['user_id', 'balance']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};