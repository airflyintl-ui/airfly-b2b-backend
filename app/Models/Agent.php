<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;

class Agent extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'agents';

    protected $fillable = [
        'agency_name',
        'owner_name',
        'email',
        'mobile',
        'phone',
        'address',
        'trade_license',

        // Civil Aviation information
        'civil_aviation_license_no',
        'civil_aviation_agency_name',
        'civil_aviation_email',
        'civil_aviation_phone',
        'civil_aviation_expiry_date',
        'civil_aviation_registry_status',
        'civil_aviation_verified',
        'civil_aviation_verified_at',
        'civil_aviation_required',

        // Account information
        'password',
        'wallet',
        'status',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'wallet' => 'decimal:2',
        'civil_aviation_verified' => 'boolean',
        'civil_aviation_required' => 'boolean',
        'civil_aviation_expiry_date' => 'date',
        'civil_aviation_verified_at' => 'datetime',
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function recharges()
    {
        return $this->hasMany(Recharge::class);
    }

    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
