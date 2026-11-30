<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class NotificationLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'payment_id',
        'type',
        'channel',
        'payload',
        'status',
    ];

        public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'read_at' => 'datetime',
        ];
    }

}
