<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    public function show(string $token)
    {
        $booking = Booking::query()->with(['customer', 'product'])->where('certificate_token', $token)->where('status', 'completed')->firstOrFail();

        return view('certificate', compact('booking'));
    }

    public function pdf(Request $request, string $token)
    {
        $booking = Booking::query()->with(['customer', 'product'])->where('certificate_token', $token)->where('status', 'completed')->firstOrFail();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('certificate', compact('booking'))->render(), 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="certificate-'.$booking->public_reference.'.pdf"']);
    }
}
