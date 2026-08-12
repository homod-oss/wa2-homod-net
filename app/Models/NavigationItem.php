<?php

namespace App\Models;

class NavigationItem extends UuidModel
{
    protected function casts(): array
    {
        return ['is_visible' => 'boolean'];
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
