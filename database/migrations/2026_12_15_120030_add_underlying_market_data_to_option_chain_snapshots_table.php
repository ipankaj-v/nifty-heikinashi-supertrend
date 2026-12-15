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
        Schema::table('option_chain_snapshots', function (Blueprint $table): void {
            $table->decimal('underlying_open', 14, 4)->nullable();
            $table->decimal('underlying_high', 14, 4)->nullable();
            $table->decimal('underlying_low', 14, 4)->nullable();
            $table->decimal('underlying_close', 14, 4)->nullable();
            $table->decimal('underlying_volume', 22, 2)->nullable();
            $table->decimal('underlying_vwap', 14, 4)->nullable();
            $table->decimal('underlying_rvol', 12, 4)->nullable();
            $table->unsignedSmallInteger('underlying_rvol_sessions')->default(0);
            $table->decimal('futures_oi', 22, 2)->nullable();
            $table->decimal('futures_oi_change', 22, 2)->nullable();
            $table->string('futures_buildup', 24)->nullable();
            $table->string('market_decision', 24)->default('no_trade');
            $table->string('breakout_status', 24)->default('unconfirmed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('option_chain_snapshots', function (Blueprint $table): void {
            $table->dropColumn([
                'underlying_open',
                'underlying_high',
                'underlying_low',
                'underlying_close',
                'underlying_volume',
                'underlying_vwap',
                'underlying_rvol',
                'underlying_rvol_sessions',
                'futures_oi',
                'futures_oi_change',
                'futures_buildup',
                'market_decision',
                'breakout_status',
            ]);
        });
    }
};
