<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class Customer extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['marketing_consent' => 'boolean', 'whatsapp_opt_out_at' => 'datetime', 'whatsapp_marketing_opt_out_at' => 'datetime', 'whatsapp_service_opt_out_at' => 'datetime', 'tags' => 'array', 'last_contact_at' => 'datetime'];
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }
}
