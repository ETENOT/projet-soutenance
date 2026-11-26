<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pvit_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('pvit_transaction_id')->nullable();
            $table->string('operator');
            $table->unsignedInteger('amount');
            $table->string('customer_phone');
            $table->string('status')->default('PENDING');
            $table->json('callback_payload')->nullable();
            $table->timestamp('callback_received_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pvit_transactions');
    }
};
