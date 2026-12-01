<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupFareRequestDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'group_fare_request_id',
        'document_path',
        'original_name',
        'mime_type',
        'file_size',
    ];

    protected $casts = [
        'group_fare_request_id' => 'integer',
        'file_size' => 'integer',
    ];

    public function groupFareRequest(): BelongsTo
    {
        return $this->belongsTo(
            GroupFareRequest::class,
            'group_fare_request_id'
        );
    }
}
