<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupFareRequestPassenger extends Model
{
    use HasFactory;

    protected $table = 'group_fare_request_passengers';

    protected $fillable = [
        'group_fare_request_id',
        'passenger_name',
    ];

    protected $casts = [
        'group_fare_request_id' => 'integer',
    ];

    public function groupFareRequest(): BelongsTo
    {
        return $this->belongsTo(
            GroupFareRequest::class,
            'group_fare_request_id'
        );
    }
}
