<?php

namespace App\Erp\Services;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Spreadsheet / CSV export and QR codes. PDF & printing are done by the browser (print dialog -> Save as PDF). */
class Output
{
    private static function cell(array $r, array $c)
    {
        $v = $r[$c['key']] ?? null;
        if ($v === null) return '';
        if (in_array($c['type'] ?? '', ['money', 'num', 'wt']) && is_numeric($v)) return (float) $v;
        return is_scalar($v) ? $v : json_encode($v);
    }

    private static function cols(array $report): array
    {
        return array_values(array_filter($report['columns'] ?? [], fn ($c) => ($c['type'] ?? '') !== 'image' && !empty($c['key'])));
    }

    public static function xlsx(array $report, string $file): string
    {
        $cols = self::cols($report);
        $aoa = [[$report['title'] ?? 'Report'], [$report['subtitle'] ?? ''], [], array_column($cols, 'label')];
        foreach ($report['rows'] ?? [] as $r) $aoa[] = array_map(fn ($c) => self::cell($r, $c), $cols);
        $s = new Spreadsheet();
        $sh = $s->getActiveSheet()->setTitle('Report');
        $sh->fromArray($aoa, null, 'A1', true);
        $sh->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sh->getStyle('A4:' . $sh->getHighestColumn() . '4')->getFont()->setBold(true);
        foreach ($cols as $i => $c) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $sh->getColumnDimension($col)->setWidth(max(10, min(60, (int) round(($c['width'] ?? 110) / 7))));
            if (in_array($c['type'] ?? '', ['money'])) $sh->getStyle($col . '5:' . $col . (count($aoa) + 1))->getNumberFormat()->setFormatCode('#,##0.00');
            if (in_array($c['type'] ?? '', ['wt'])) $sh->getStyle($col . '5:' . $col . (count($aoa) + 1))->getNumberFormat()->setFormatCode('#,##0.000');
        }
        (new Xlsx($s))->save($file);
        return $file;
    }

    public static function csv(array $report, string $file): string
    {
        $cols = self::cols($report);
        $fh = fopen($file, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_column($cols, 'label'));
        foreach ($report['rows'] ?? [] as $r) fputcsv($fh, array_map(fn ($c) => self::cell($r, $c), $cols));
        fclose($fh);
        return $file;
    }

    public static function qr(string $text): string
    {
        $o = new QROptions(['outputBase64' => true, 'scale' => 4, 'quietzoneSize' => 1]);
        return (new QRCode($o))->render($text);
    }
}
