<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('option_chain_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('underlying', 30);
            $table->string('expiry', 9);
            $table->dateTime('sample_slot');
            $table->dateTime('sampled_at');
            $table->decimal('spot', 14, 4);
            $table->decimal('call_oi', 22, 2)->nullable();
            $table->decimal('put_oi', 22, 2)->nullable();
            $table->decimal('pcr', 12, 6)->nullable();
            $table->decimal('call_volume', 22, 2)->nullable();
            $table->decimal('put_volume', 22, 2)->nullable();
            $table->decimal('average_atm_iv', 10, 4)->nullable();
            $table->decimal('support_strike', 14, 4)->nullable();
            $table->decimal('resistance_strike', 14, 4)->nullable();
            $table->unsignedSmallInteger('oi_contracts_available')->default(0);
            $table->unsignedSmallInteger('oi_contracts_total')->default(0);
            $table->string('market_bias', 24)->default('insufficient_data');
            $table->string('market_state', 32)->default('insufficient_data');
            $table->json('contracts');
            $table->timestamps();

            $table->unique(['underlying', 'expiry', 'sample_slot']);
            $table->index(['underlying', 'expiry', 'sampled_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('option_chain_snapshots');
    }
};
