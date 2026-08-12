<?php

namespace App\Models;

class SalesQuote extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected $table = 'sales_quotes';

    protected function casts(): array
    {
        return ['subtotal_halalas' => 'integer', 'discount_halalas' => 'integer', 'tax_halalas' => 'integer', 'total_halalas' => 'integer', 'valid_until' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(SalesQuoteItem::class);
    }

    public function opportunity()
    {
        return $this->belongsTo(SalesOpportunity::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
