<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GroupFareOfferDate extends Model
{
    use HasFactory;

    protected $table = 'group_fare_offer_dates';

    protected $fillable = [
        'group_fare_offer_id',
        'departure_date',
        'airline_name',
        'flight_number',
        'fare',
        'currency',
        'flight_type',
        'meal_info',
        'transit_hours',
        'transit_minutes',
        'connection_type',
        'stops',
        'total_seats',
        'available_seats',
        'is_active',
    ];

    protected $casts = [
        'departure_date' => 'date',
        'fare' => 'decimal:2',
        'transit_hours' => 'integer',
        'transit_minutes' => 'integer',
        'stops' => 'integer',
        'total_seats' => 'integer',
        'available_seats' => 'integer',
        'is_active' => 'boolean',
    ];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(
            GroupFareOffer::class,
            'group_fare_offer_id'
        );
    }

    public function requests(): HasMany
    {
        return $this->hasMany(
            GroupFareRequest::class,
            'group_fare_offer_date_id'
        );
    }
}
