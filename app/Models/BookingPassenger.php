<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingPassenger extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'position',
        'passenger_type',
        'first_name',
        'last_name',
        'date_of_birth',
        'gender',
        'nationality',
        'passport_number',
        'passport_expiry',
    ];

    protected $casts = [
        'position' => 'integer',
        'date_of_birth' => 'date',
        'passport_expiry' => 'date',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
