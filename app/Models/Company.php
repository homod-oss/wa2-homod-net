<?php

namespace App\Models;

class Company extends UuidModel
{
    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function employees()
    {
        return $this->hasMany(User::class);
    }

    public function whatsappAccounts()
    {
        return $this->hasMany(WhatsappAccount::class);
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function departments()
    {
        return $this->hasMany(Department::class);
    }

    public function navigationItems()
    {
        return $this->hasMany(NavigationItem::class);
    }

    public function files()
    {
        return $this->hasMany(ManagedFile::class);
    }
}
