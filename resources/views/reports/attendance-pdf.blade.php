<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — {{ $month }}</title>
    <style>
        @page { margin: 26px 30px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1c2622; margin: 0; }
        .header { display: table; width: 100%; border-bottom: 2px solid #123a2f; padding-bottom: 10px; margin-bottom: 14px; }
        .header-left { display: table-cell; vertical-align: top; }
        .header-right { display: table-cell; vertical-align: top; text-align: right; width: 35%; }
        .brand { font-size: 16px; font-weight: bold; color: #123a2f; letter-spacing: 0.02em; }
        .title { font-size: 13px; font-weight: bold; color: #123a2f; }
        .muted { color: #5b6761; }
        .small { font-size: 8.5px; }
        .summary-bar { display: table; width: 100%; margin-bottom: 14px; border-collapse: separate; border-spacing: 6px 0; }
        .summary-cell { display: table-cell; background: #f4f7f5; border: 1px solid #dde4e0; border-radius: 4px; padding: 7px 9px; width: 20%; }
        .summary-label { font-size: 8px; text-transform: uppercase; letter-spacing: 0.08em; color: #5b6761; }
        .summary-value { font-size: 13px; font-weight: bold; color: #123a2f; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th {
            background: #123a2f;
            color: #ffffff;
            text-align: left;
            font-size: 8.5px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 6px 6px;
            border: 1px solid #0d2b22;
        }
        table.data td {
            padding: 5px 6px;
            border-bottom: 1px solid #e6ebe8;
            vertical-align: top;
        }
        table.data tr:nth-child(even) td { background: #fafcfb; }
        .right { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .footer { margin-top: 16px; border-top: 1px solid #dde4e0; padding-top: 8px; font-size: 8px; color: #5b6761; display: table; width: 100%; }
        .footer-left { display: table-cell; }
        .footer-right { display: table-cell; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="brand">{{ $company?->name ?? config('app.name', 'Casa Luma') }}</div>
            <div class="small muted">{{ $company?->address ?? 'Laporan Resmi Operasional Kehadiran' }}</div>
        </div>
        <div class="header-right">
            <div class="title">{{ $title }}</div>
            <div class="small muted">Periode: {{ $range['from'] }} s/d {{ $range['to'] }}</div>
            <div class="small muted">Dicetak: {{ $printedAt }} oleh {{ $actor }}</div>
        </div>
    </div>

    <div class="summary-bar">
        <div class="summary-cell">
            <div class="summary-label">Karyawan</div>
            <div class="summary-value">{{ $totals['employees'] }}</div>
        </div>
        <div class="summary-cell">
            <div class="summary-label">Tingkat Hadir</div>
            <div class="summary-value">{{ number_format((float) $totals['attendance_rate'], 1, ',', '.') }}%</div>
        </div>
        <div class="summary-cell">
            <div class="summary-label">Hadir</div>
            <div class="summary-value">{{ $totals['present'] }}</div>
        </div>
        <div class="summary-cell">
            <div class="summary-label">Telat</div>
            <div class="summary-value">{{ $totals['late'] }}</div>
        </div>
        <div class="summary-cell">
            <div class="summary-label">Absen / Cuti</div>
            <div class="summary-value">{{ $totals['absent'] }} / {{ $totals['leave'] }}</div>
        </div>
    </div>

    @if ($type === 'detail')
        <table class="data">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Departemen</th>
                    <th>Status</th>
                    <th>Shift</th>
                    <th>Masuk</th>
                    <th>Pulang</th>
                    <th class="right">Telat (m)</th>
                    <th class="right">Kerja (m)</th>
                    <th class="right">Lembur (m)</th>
                    <th>Trust</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td class="mono">{{ $row[0] }}</td>
                        <td class="mono">{{ $row[1] }}</td>
                        <td><strong>{{ $row[2] }}</strong></td>
                        <td>{{ $row[3] ?? '—' }}</td>
                        <td>{{ $row[4] ?? '—' }}</td>
                        <td>{{ $row[5] ?? '—' }}</td>
                        <td class="mono">{{ $row[6] ?? '—' }}</td>
                        <td class="mono">{{ $row[7] ?? '—' }}</td>
                        <td class="right mono">{{ $row[8] }}</td>
                        <td class="right mono">{{ $row[10] }}</td>
                        <td class="right mono">{{ $row[11] }}</td>
                        <td>{{ $row[12] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="muted">Tidak ada catatan absensi pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Departemen</th>
                    <th class="right">Jadwal</th>
                    <th class="right">Hadir</th>
                    <th class="right">Telat</th>
                    <th class="right">Absen</th>
                    <th class="right">Cuti</th>
                    <th class="right">Telat (m)</th>
                    <th class="right">Kerja (jam)</th>
                    <th class="right">Lembur (jam)</th>
                    <th class="right">Cuti (hari)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td class="mono">{{ $row[0] }}</td>
                        <td><strong>{{ $row[1] }}</strong></td>
                        <td>{{ $row[2] ?? '—' }}</td>
                        <td class="right mono">{{ $row[3] }}</td>
                        <td class="right mono">{{ $row[4] }}</td>
                        <td class="right mono">{{ $row[5] }}</td>
                        <td class="right mono">{{ $row[6] }}</td>
                        <td class="right mono">{{ $row[7] }}</td>
                        <td class="right mono">{{ $row[8] }}</td>
                        <td class="right mono">{{ $row[9] }}</td>
                        <td class="right mono">{{ $row[10] }}</td>
                        <td class="right mono">{{ $row[11] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="muted">Tidak ada data karyawan pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="footer">
        <div class="footer-left">Dokumen ini dihasilkan otomatis oleh sistem Casa Luma · Zona waktu {{ $company?->timezone ?? 'Asia/Makassar' }}</div>
        <div class="footer-right">Rahasia Perusahaan</div>
    </div>
</body>
</html>
