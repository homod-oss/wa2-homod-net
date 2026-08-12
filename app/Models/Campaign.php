<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

class Campaign extends UuidModel
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['audience_filters' => 'array', 'scheduled_at' => 'datetime'];
    }

    public function template()
    {
        return $this->belongsTo(WhatsappTemplate::class, 'whatsapp_template_id');
    }
}
