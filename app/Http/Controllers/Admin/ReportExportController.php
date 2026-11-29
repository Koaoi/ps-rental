<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\ReportService;
use App\Support\ReportFilters;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    /** Titik koma agar terbaca benar di Excel berbahasa Indonesia. */
    private const DELIMITER = ';';

    public function __invoke(Request $request, string $kind, ReportService $reports, ActivityLogger $log): StreamedResponse
    {
        abort_unless(in_array($kind, ['pendapatan', 'periode'], true), 404);

        $filters = ReportFilters::make(
            (string) $request->query('dari', ''),
            (string) $request->query('sampai', ''),
            (string) $request->query('tipe', ''),
            (string) $request->query('metode', ''),
            (string) $request->query('jenis', ''),
        );

        $filename = "laporan-{$kind}-{$filters->start->format('Ymd')}-{$filters->end->format('Ymd')}.csv";

        $log->record('report.exported', null, [
            'name' => 'Laporan '.$kind,
            'from' => $filters->start->toDateString(),
            'to' => $filters->end->toDateString(),
        ], $request->user());

        return response()->streamDownload(function () use ($kind, $filters, $reports) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 agar Excel membaca huruf dengan benar

            $put = fn (array $row) => fputcsv($out, array_map([self::class, 'safe'], $row), self::DELIMITER, '"', '');

            if ($kind === 'pendapatan') {
                $put(['Tanggal bayar', 'Order ID', 'Jenis', 'Kode transaksi', 'Station', 'Tipe PlayStation', 'Metode', 'Jumlah (Rp)']);

                $sum = 0;

                foreach ($reports->paymentRows($filters) as $row) {
                    $sum += (int) $row->amount;

                    $put([
                        Carbon::parse($row->paid_at)->format('Y-m-d H:i:s'),
                        $row->order_id,
                        $row->kind,
                        $row->code,
                        $row->station_name,
                        $row->type_name,
                        PaymentMethod::tryFrom($row->method)?->label() ?? $row->method,
                        (int) $row->amount,
                    ]);
                }

                $put(['', '', '', '', '', '', 'TOTAL', $sum]);
            } else {
                $series = $reports->series($filters);

                $put(['Periode', 'Rental (Rp)', 'Pembayaran rental', 'F&B (Rp)', 'Pembayaran F&B', 'Total (Rp)', 'Jumlah pembayaran']);

                $tot = ['rental' => 0, 'rental_count' => 0, 'food' => 0, 'food_count' => 0, 'total' => 0, 'count' => 0];

                foreach ($series['rows'] as $row) {
                    foreach (array_keys($tot) as $key) {
                        $tot[$key] += $row[$key];
                    }

                    $put([$row['key'], $row['rental'], $row['rental_count'], $row['food'], $row['food_count'], $row['total'], $row['count']]);
                }

                $put(['TOTAL', $tot['rental'], $tot['rental_count'], $tot['food'], $tot['food_count'], $tot['total'], $tot['count']]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Cegah injeksi rumus spreadsheet: sel berawalan = + - @ diberi tanda petik. */
    public static function safe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}