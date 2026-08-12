<?php

namespace App\Models;

class SalesQuoteItem extends UuidModel
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price_halalas' => 'integer', 'tax_rate' => 'decimal:2', 'line_total_halalas' => 'integer'];
    }

    public function quote()
    {
        return $this->belongsTo(SalesQuote::class, 'sales_quote_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
