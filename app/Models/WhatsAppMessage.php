<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $casts = [
        'parameters' => 'array',
        'available_at' => 'datetime',
        'processed_at' => 'datetime',
    ];
}
