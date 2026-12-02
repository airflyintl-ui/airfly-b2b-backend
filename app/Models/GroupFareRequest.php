<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GroupFareRequest extends Model
{
    use HasFactory;

    protected $table = 'group_fare_requests';

    protected $fillable = [
        'group_fare_offer_id',
        'group_fare_offer_date_id',
        'agent_id',
        'passenger_count',

        // Contact information
        'contact_person',
        'contact_number',
        'contact_email',

        // Legacy single document support
        'document_path',

        // Request status
        'status',
        'admin_note',

        // Request-time flight and fare snapshots
        'departure_date_snapshot',
        'airline_name_snapshot',
        'flight_number_snapshot',
        'fare_snapshot',
        'currency_snapshot',
        'flight_type_snapshot',
        'transit_hours_snapshot',
        'transit_minutes_snapshot',
        'connection_type_snapshot',
        'stops_snapshot',
        'total_seats_snapshot',
        'available_seats_snapshot',
    ];

    protected $casts = [
        'group_fare_offer_id' => 'integer',
        'group_fare_offer_date_id' => 'integer',
        'agent_id' => 'integer',
        'passenger_count' => 'integer',

        'departure_date_snapshot' => 'date',
        'fare_snapshot' => 'decimal:2',

        'transit_hours_snapshot' => 'integer',
        'transit_minutes_snapshot' => 'integer',
        'stops_snapshot' => 'integer',

        'total_seats_snapshot' => 'integer',
        'available_seats_snapshot' => 'integer',
    ];

    /**
     * Parent Group Fare Offer.
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(
            GroupFareOffer::class,
            'group_fare_offer_id'
        );
    }

    /**
     * Selected departure date.
     */
    public function offerDate(): BelongsTo
    {
        return $this->belongsTo(
            GroupFareOfferDate::class,
            'group_fare_offer_date_id'
        );
    }

    /**
     * Agent who submitted the request.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(
            Agent::class,
            'agent_id'
        );
    }

    /**
     * Multiple documents uploaded with this request.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(
            GroupFareRequestDocument::class,
            'group_fare_request_id'
        );
    }

    /**
     * Multiple passengers included in this request.
     */
    public function passengers(): HasMany
    {
        return $this->hasMany(
            GroupFareRequestPassenger::class,
            'group_fare_request_id'
        );
    }
}
