<?php

namespace App\Models;

class SalesOpportunity extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected $table = 'sales_opportunities';

    protected function casts(): array
    {
        return ['expected_value_halalas' => 'integer', 'probability' => 'integer', 'next_follow_up_at' => 'datetime', 'won_at' => 'datetime', 'lost_at' => 'datetime', 'ai_insights' => 'array'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function quotes()
    {
        return $this->hasMany(SalesQuote::class, 'opportunity_id');
    }

    public function orders()
    {
        return $this->hasMany(SalesOrder::class, 'opportunity_id');
    }
}
