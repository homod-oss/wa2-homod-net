<?php

namespace App\Models;

class OutboxMessage extends UuidModel
{
    protected function casts(): array
    {
        return ['template_parameters' => 'array', 'available_at' => 'datetime', 'leased_until' => 'datetime', 'attempts' => 'integer'];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function whatsappAccount()
    {
        return $this->belongsTo(WhatsappAccount::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
