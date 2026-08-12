<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class Conversation extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['first_response_due_at' => 'datetime', 'first_response_at' => 'datetime', 'resolution_due_at' => 'datetime', 'resolved_at' => 'datetime', 'whatsapp_window_expires_at' => 'datetime', 'last_customer_message_at' => 'datetime', 'last_message_at' => 'datetime', 'opt_out_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function whatsappAccount()
    {
        return $this->belongsTo(WhatsappAccount::class);
    }

    public function whatsappGroup()
    {
        return $this->belongsTo(WhatsappGroup::class);
    }
}
