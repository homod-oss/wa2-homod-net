<?php

namespace App\Models;

class Message extends UuidModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function hasMedia(): bool
    {
        return filled($this->media_type) && filled($this->media_path);
    }
}
