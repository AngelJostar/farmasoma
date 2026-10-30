<?php

namespace App\Http\Controllers;

use App\Services\MarketingReport;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, MarketingReport $report)
    {
        return view('marketing.reports', $report->data($request));
    }

    public function export(Request $request, MarketingReport $report)
    {
        $data = $report->data($request);

        return response()->streamDownload(function () use ($data) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Campaña', 'Empresa', 'Canal', 'Leads', 'Conversaciones', 'Convertidos', 'Tasa de conversión', 'Presupuesto MXN']);
            foreach ($data['rows']->sortByDesc('leads') as $row) {
                fputcsv($file, array_map(function ($cell) {
                    $value = (string) $cell;

                    return preg_match('/^[\s]*[=+@\-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
                }, array_values($row)));
            }
            fclose($file);
        }, 'farmasoma-reportes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
