<?php

namespace App\Models;

class SalesInvoice extends UuidModel
{
    use Concerns\BelongsToCompany;

    protected $table = 'sales_invoices';

    protected function casts(): array
    {
        return ['amount_halalas' => 'integer', 'due_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }
}
