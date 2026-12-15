<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OptionChainSnapshot extends Model
{
    protected $fillable = [
        'underlying',
        'expiry',
        'sample_slot',
        'sampled_at',
        'spot',
        'call_oi',
        'put_oi',
        'pcr',
        'call_volume',
        'put_volume',
        'average_atm_iv',
        'support_strike',
        'resistance_strike',
        'oi_contracts_available',
        'oi_contracts_total',
        'market_bias',
        'market_state',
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
        'contracts',
    ];

    protected function casts(): array
    {
        return [
            'sample_slot' => 'immutable_datetime',
            'sampled_at' => 'immutable_datetime',
            'spot' => 'float',
            'call_oi' => 'float',
            'put_oi' => 'float',
            'pcr' => 'float',
            'call_volume' => 'float',
            'put_volume' => 'float',
            'average_atm_iv' => 'float',
            'support_strike' => 'float',
            'resistance_strike' => 'float',
            'oi_contracts_available' => 'integer',
            'oi_contracts_total' => 'integer',
            'underlying_open' => 'float',
            'underlying_high' => 'float',
            'underlying_low' => 'float',
            'underlying_close' => 'float',
            'underlying_volume' => 'float',
            'underlying_vwap' => 'float',
            'underlying_rvol' => 'float',
            'underlying_rvol_sessions' => 'integer',
            'futures_oi' => 'float',
            'futures_oi_change' => 'float',
            'contracts' => 'array',
        ];
    }
}
