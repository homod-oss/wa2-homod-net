<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __invoke(Request $request, ReportService $service)
    {
        $data = $request->validate(['section' => ['nullable', 'in:all,bookings,customers,whatsapp,support,sales,marketing,companies,employees,branches,departments,files,templates,automation,campaigns,alerts,audit,opportunities,quotes,orders,invoices,approvals,integrations'], 'range' => ['nullable', 'in:7d,30d,90d,365d,all'], 'format' => ['nullable', 'in:json,csv,pdf']]);
        $section = $data['section'] ?? 'all';
        $range = $data['range'] ?? '30d';
        $format = $data['format'] ?? 'json';
        $report = $service->build($request->user(), $section, $range);
        if ($format === 'json') {
            return $report;
        }
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, array_column($report['columns'], 'label'));
                foreach ($report['rows'] as $row) {
                    fputcsv($out, array_map(fn ($c) => $row[$c['key']] ?? '', $report['columns']));
                }fclose($out);
            }, "sawaed-{$section}-{$range}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('report-pdf', ['report' => $report])->render(), 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=sawaed-{$section}-{$range}.pdf"]);
    }
}
