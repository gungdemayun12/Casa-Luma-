<?php

namespace App\Support\Export;

use App\Models\Company;
use App\Support\Time\CompanyTime;

class Excel
{
    /**
     * Stream a styled Excel 2003+ SpreadsheetML (.xls) workbook with company header,
     * typed numeric/text cells, and formula-injection protection.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     * @param  array<int, string>  $types  Optional column types: 'number' | 'currency' | 'string'
     */
    public static function stream(
        string $title,
        string $subtitle,
        array $headers,
        iterable $rows,
        string $filename,
        array $types = [],
    ) {
        $company = Company::current();
        $companyName = $company?->name ?? config('app.name', 'Hadir');
        $printedAt = CompanyTime::now()->format('d/m/Y H:i').' '.CompanyTime::timezone();
        $actor = auth()->user()?->name ?? 'Sistem';

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return response()->streamDownload(function () use ($title, $subtitle, $headers, $rows, $types, $companyName, $printedAt, $actor, $esc) {
            echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            echo '<?mso-application progid="Excel.Sheet"?>'."\n";
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'."\n";
            echo ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'."\n";
            echo "<Styles>\n";
            echo '  <Style ss:ID="Title"><Font ss:Bold="1" ss:Size="14" ss:Color="#123A2F"/></Style>'."\n";
            echo '  <Style ss:ID="Meta"><Font ss:Size="9" ss:Color="#5B6761"/></Style>'."\n";
            echo '  <Style ss:ID="Header"><Font ss:Bold="1" ss:Size="10" ss:Color="#FFFFFF"/><Interior ss:Color="#123A2F" ss:Pattern="Solid"/><Alignment ss:Vertical="Center" ss:WrapText="1"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0D2B22"/></Borders></Style>'."\n";
            echo '  <Style ss:ID="Cell"><Font ss:Size="10" ss:Color="#1C2622"/><Alignment ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E6EBE8"/></Borders></Style>'."\n";
            echo '  <Style ss:ID="Num"><Font ss:Size="10" ss:Color="#1C2622"/><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E6EBE8"/></Borders></Style>'."\n";
            echo '  <Style ss:ID="Curr"><Font ss:Size="10" ss:Color="#1C2622"/><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="&quot;Rp &quot;#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E6EBE8"/></Borders></Style>'."\n";
            echo "</Styles>\n";
            echo '<Worksheet ss:Name="'.$esc(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '-', $title) ?: 'Laporan', 0, 31)).'">'."\n";
            echo "<Table>\n";

            $colCount = max(1, count($headers));
            for ($i = 0; $i < $colCount; $i++) {
                $width = ($types[$i] ?? 'string') === 'string' ? 140 : 95;
                echo '  <Column ss:AutoFitWidth="1" ss:Width="'.$width.'"/>'."\n";
            }

            echo '  <Row ss:Height="22"><Cell ss:StyleID="Title" ss:MergeAcross="'.($colCount - 1).'"><Data ss:Type="String">'.$esc($companyName.' — '.$title).'</Data></Cell></Row>'."\n";
            echo '  <Row><Cell ss:StyleID="Meta" ss:MergeAcross="'.($colCount - 1).'"><Data ss:Type="String">'.$esc($subtitle.' | Dicetak: '.$printedAt.' oleh '.$actor).'</Data></Cell></Row>'."\n";
            echo "  <Row/>\n";

            echo '  <Row ss:Height="24">'."\n";
            foreach ($headers as $header) {
                echo '    <Cell ss:StyleID="Header"><Data ss:Type="String">'.$esc(Csv::escape($header)).'</Data></Cell>'."\n";
            }
            echo "  </Row>\n";

            foreach ($rows as $row) {
                echo '  <Row ss:Height="20">'."\n";
                foreach (array_values($row) as $index => $value) {
                    $type = $types[$index] ?? null;
                    if (($type === 'number' || $type === 'currency') && is_numeric($value)) {
                        $style = $type === 'currency' ? 'Curr' : 'Num';
                        echo '    <Cell ss:StyleID="'.$style.'"><Data ss:Type="Number">'.(0 + $value).'</Data></Cell>'."\n";
                    } else {
                        echo '    <Cell ss:StyleID="Cell"><Data ss:Type="String">'.$esc(Csv::escape($value ?? '')).'</Data></Cell>'."\n";
                    }
                }
                echo "  </Row>\n";
            }

            echo "</Table>\n";
            echo "</Worksheet>\n";
            echo "</Workbook>\n";
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
