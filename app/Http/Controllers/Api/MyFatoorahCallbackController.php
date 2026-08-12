<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\IntegrationConnection;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Services\MyFatoorahService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MyFatoorahCallbackController extends Controller
{
    public function __invoke(Request $request, SalesInvoice $invoice, MyFatoorahService $myFatoorah)
    {
        $paymentId = (string) $request->query('paymentId', $request->query('paymentId'));
        $connection = IntegrationConnection::query()->withoutGlobalScopes()->where('company_id', $invoice->company_id)->where('provider', 'myfatoorah')->where('status', 'active')->firstOrFail();
        $paid = false;
        if ($paymentId !== '') {
            $status = $myFatoorah->paymentStatus($connection, $paymentId);
            $paid = $myFatoorah->isPaid($status);
            if ($paid) {
                DB::transaction(function () use ($invoice, $paymentId) {
                    $locked = SalesInvoice::query()->withoutGlobalScopes()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                    $locked->update(['status' => 'paid', 'paid_at' => now(), 'provider_payment_id' => $paymentId]);
                    SalesOrder::query()->withoutGlobalScopes()->whereKey($locked->sales_order_id)->update(['status' => 'paid', 'paid_halalas' => $locked->amount_halalas]);
                });
            }
        }

        return response()->view('payment-result', ['paid' => $paid, 'reference' => $invoice->reference]);
    }
}
