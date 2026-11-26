<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PvitTransaction extends Model
{
    public const PENDING = 'PENDING';

    public const SUCCESS = 'SUCCESS';

    public const FAILED = 'FAILED';

    protected $fillable = [
        'reference',
        'pvit_transaction_id',
        'operator',
        'amount',
        'customer_phone',
        'status',
        'callback_payload',
        'callback_received_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'callback_payload' => 'array',
        'callback_received_at' => 'datetime',
    ];
}
