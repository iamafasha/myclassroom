<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Kept if the class goes, so the money trail survives.
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            // Which gateway took it, so a payment is always verified where it was made,
            // even after the site switches to another gateway.
            $table->string('gateway');
            // Our reference, sent to the gateway and echoed back on redirect and webhook.
            $table->string('reference')->unique();
            // The gateway's own id for the transaction, once known.
            $table->string('gateway_transaction_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('status')->default('pending'); // pending | successful | failed
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'classroom_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
