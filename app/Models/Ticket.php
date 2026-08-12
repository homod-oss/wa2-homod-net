<?php

namespace App\Models;

class Ticket extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
