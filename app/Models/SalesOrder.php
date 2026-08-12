<?php

namespace App\Models;

class SalesOrder extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected $table = 'sales_orders';

    protected function casts(): array
    {
        return ['total_halalas' => 'integer', 'paid_halalas' => 'integer', 'due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function invoice()
    {
        return $this->hasOne(SalesInvoice::class);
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
