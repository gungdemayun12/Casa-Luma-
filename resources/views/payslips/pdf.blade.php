<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji {{ $run->period }} — {{ $item->employee?->employee_code }}</title>
    <style>
        @page { margin: 26px 32px 30px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1c2622; margin: 0; line-height: 1.4; }
        table { border-collapse: collapse; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .right { text-align: right; }
        .muted { color: #5b6761; }
        .small { font-size: 8.4px; }
        .nowrap { white-space: nowrap; }

        /* Letterhead */
        .letterhead { width: 100%; table-layout: fixed; border-bottom: 2.5px solid #123a2f; padding-bottom: 10px; margin-bottom: 12px; }
        .letterhead td { vertical-align: top; }
        .company-name { font-size: 17px; font-weight: bold; color: #123a2f; letter-spacing: 0.02em; }
        .company-meta { font-size: 8.4px; color: #5b6761; margin-top: 1px; }
        .doc-title { font-size: 14px; font-weight: bold; color: #123a2f; letter-spacing: 0.14em; text-transform: uppercase; white-space: nowrap; }
        .doc-period { font-size: 10.5px; font-weight: bold; margin-top: 1px; white-space: nowrap; }
        .badge { display: inline-block; border: 1px solid #cfd6d1; border-radius: 3px; padding: 1.5px 6px; font-size: 8px; font-weight: bold; color: #3c4a43; }
        .badge-final { border-color: #123a2f; background: #123a2f; color: #ffffff; }
        .badge-draft { border-color: #d97706; background: #fef3c7; color: #92400e; }

        /* Employee info */
        .info-box { width: 100%; border: 1px solid #d5ded9; background: #f7faf8; border-radius: 4px; padding: 9px 11px; margin-bottom: 12px; }
        .info-grid { width: 100%; table-layout: fixed; }
        .info-grid td { padding: 2.5px 5px; vertical-align: top; font-size: 9.4px; }
        .info-grid .lbl { color: #5b6761; width: 15%; }
        .info-grid .val { color: #1c2622; width: 35%; font-weight: 600; }

        /* Section heading */
        .section-title {
            margin: 0 0 5px;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: #123a2f;
            border-left: 3px solid #123a2f;
            padding-left: 6px;
        }

        /* Two-column earnings/deductions */
        .cols { width: 100%; }
        .cols > tbody > tr > td { width: 50%; vertical-align: top; }
        .cols .gap { width: 12px; padding: 0; }

        table.lines { width: 100%; }
        table.lines th {
            background: #123a2f;
            color: #ffffff;
            text-align: left;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 5px 7px;
            border: 1px solid #0d2b22;
        }
        table.lines th.right { text-align: right; }
        table.lines td { padding: 5px 7px; border-bottom: 1px solid #e5ebe7; vertical-align: top; font-size: 9.2px; }
        table.lines tr:nth-child(even) td { background: #fafcfa; }
        table.lines tfoot td { font-weight: bold; background: #eef3f0; border-top: 1.5px solid #123a2f; border-bottom: 1.5px solid #123a2f; padding: 6px 7px; }

        /* Summary band */
        .summary { width: 100%; margin-top: 12px; border: 1px solid #123a2f; border-radius: 4px; overflow: hidden; }
        .summary td { padding: 7px 11px; vertical-align: middle; }
        .summary .lbl { font-size: 8.6px; letter-spacing: 0.06em; text-transform: uppercase; color: #3c4a43; }
        .summary .amt { font-size: 10.5px; font-weight: bold; }
        .summary .net { background: #123a2f; color: #ffffff; }
        .summary .net .lbl { color: #cfe0d8; }
        .summary .net .amt { font-size: 14px; color: #ffffff; }
        .terbilang { margin-top: 7px; border: 1px dashed #cfd6d1; background: #fbfcfb; border-radius: 4px; padding: 6px 10px; font-size: 8.8px; color: #3c4a43; }
        .terbilang strong { color: #123a2f; }

        /* Bottom panels */
        .bottom { width: 100%; margin-top: 12px; }
        .bottom > tbody > tr > td { width: 50%; vertical-align: top; }
        .bottom .gap { width: 12px; padding: 0; }
        .panel { border: 1px solid #d5ded9; border-radius: 4px; padding: 8px 10px; }
        .panel-title { font-size: 8.6px; font-weight: bold; letter-spacing: 0.06em; text-transform: uppercase; color: #123a2f; margin-bottom: 4px; }
        .kv { width: 100%; }
        .kv td { padding: 2.5px 0; font-size: 9px; border-bottom: 1px dashed #e7ece9; }
        .kv tr:last-child td { border-bottom: none; }

        /* Signatures */
        .signature { margin-top: 26px; width: 100%; }
        .signature td { width: 33.33%; vertical-align: bottom; text-align: center; padding: 0 10px; }
        .signature .role { font-size: 8.4px; color: #5b6761; }
        .signature .space { height: 40px; }
        .signature .line { border-top: 1px solid #3c4a43; margin: 0 auto 3px; width: 82%; }
        .signature .name { font-weight: bold; font-size: 9.2px; }

        .footnote { margin-top: 18px; border-top: 1px solid #dde4e0; padding-top: 7px; color: #5b6761; font-size: 7.8px; line-height: 1.5; }
        .confidential { margin-top: 5px; text-align: center; font-size: 7.4px; letter-spacing: 0.16em; text-transform: uppercase; color: #9aa5a0; }
    </style>
</head>
<body>
    @php
        $months = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $periodLabel = ($months[(int) substr($run->period, 5, 2)] ?? substr($run->period, 5, 2)).' '.substr($run->period, 0, 4);
        $salary = $item->salary_snapshot ?? [];
        $snapshot = $item->attendance_snapshot ?? [];
        $earnings = collect($item->lines)->where('type', 'earning');
        $deductions = collect($item->lines)->where('type', 'deduction');
        $rupiah = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
        $statusLabel = $run->status === 'approved' ? 'FINAL / DISETUJUI' : ($run->status === 'pending' ? 'MENUNGGU PERSETUJUAN' : 'DRAF');
        $overtimeRaw = $snapshot['overtime_minutes'] ?? 0;
        $overtimeTotal = is_array($overtimeRaw) ? array_sum(array_map('intval', $overtimeRaw)) : (int) $overtimeRaw;
        $leaveDaysTotal = (int) ($snapshot['leave_days'] ?? $snapshot['unpaid_leave_days'] ?? 0);
        $empName = $salary['name'] ?? $item->employee?->name ?? '—';
        $empCode = $salary['employee_code'] ?? $item->employee?->employee_code ?? '—';
        $empDept = $salary['department'] ?? $item->employee?->department?->name ?? '—';
        $empPos = $salary['position'] ?? $item->employee?->position?->name ?? '—';
        $joinDate = $item->employee?->join_date?->format('d/m/Y') ?? '—';
        $bankName = $item->employee?->bank_name;
        $bankAccount = $item->employee?->bank_account_number;
        $slipNumber = 'SLP/'.$run->period.'/'.str_pad((string) $item->id, 5, '0', STR_PAD_LEFT);

        // Terbilang (angka menjadi kata) untuk nilai rupiah bersih.
        $angka = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        $bilang = function ($n) use (&$bilang, $angka) {
            $n = (int) $n;
            if ($n === 0) return 'nol';
            if ($n < 12) return $angka[$n] ?? '';
            if ($n < 20) return $bilang($n - 10).' belas';
            if ($n < 100) return $bilang(intdiv($n, 10)).' puluh'.($n % 10 ? ' '.$bilang($n % 10) : '');
            if ($n < 200) return 'seratus'.($n % 100 ? ' '.$bilang($n % 100) : '');
            if ($n < 1000) return $bilang(intdiv($n, 100)).' ratus'.($n % 100 ? ' '.$bilang($n % 100) : '');
            if ($n < 2000) return 'seribu'.($n % 1000 ? ' '.$bilang($n % 1000) : '');
            if ($n < 1000000) return $bilang(intdiv($n, 1000)).' ribu'.($n % 1000 ? ' '.$bilang($n % 1000) : '');
            if ($n < 1000000000) return $bilang(intdiv($n, 1000000)).' juta'.($n % 1000000 ? ' '.$bilang($n % 1000000) : '');
            return $bilang(intdiv($n, 1000000000)).' miliar'.($n % 1000000000 ? ' '.$bilang($n % 1000000000) : '');
        };
        $terbilang = ucfirst(trim(preg_replace('/\s+/', ' ', $bilang(max(0, (int) $item->net))))).' rupiah';
    @endphp

    {{-- Letterhead --}}
    <table class="letterhead">
        <tr>
            <td style="width: 62%;">
                <div class="company-name">{{ $company?->name ?? config('app.name', 'Casa Luma') }}</div>
                <div class="company-meta">{{ $company?->address ?? 'Dokumen Resmi Penggajian Karyawan' }}</div>
                <div class="company-meta">Zona waktu operasional: {{ $company?->timezone ?? 'Asia/Makassar' }}</div>
            </td>
            <td style="width: 38%; text-align: right;">
                <div class="doc-title">Slip Gaji</div>
                <div class="doc-period">Periode {{ $periodLabel }}</div>
                <div style="margin-top: 4px;">
                    <span class="badge {{ $run->status === 'approved' ? 'badge-final' : 'badge-draft' }}">{{ $statusLabel }}</span>
                    <span class="badge">Revisi {{ $run->revision }}</span>
                </div>
                <div class="company-meta" style="margin-top: 3px;">No. {{ $slipNumber }}</div>
            </td>
        </tr>
    </table>

    {{-- Employee info --}}
    <div class="info-box">
        <table class="info-grid">
            <tr>
                <td class="lbl">Nama karyawan</td>
                <td class="val">{{ $empName }}</td>
                <td class="lbl">NIK / Kode</td>
                <td class="val mono">{{ $empCode }}</td>
            </tr>
            <tr>
                <td class="lbl">Departemen</td>
                <td class="val">{{ $empDept }}</td>
                <td class="lbl">Jabatan</td>
                <td class="val">{{ $empPos }}</td>
            </tr>
            <tr>
                <td class="lbl">Tanggal masuk</td>
                <td class="val">{{ $joinDate }}</td>
                <td class="lbl">Tanggal terbit</td>
                <td class="val">{{ $run->approved_at ? $run->approved_at->format('d/m/Y') : 'Belum disetujui' }}</td>
            </tr>
            <tr>
                <td class="lbl">Rekening</td>
                <td class="val mono">{{ $bankName ? $bankName : 'Belum diatur' }}</td>
                <td class="lbl">No. rekening</td>
                <td class="val mono">{{ $bankAccount ?: '—' }}</td>
            </tr>
        </table>
    </div>

    {{-- Earnings & deductions side by side --}}
    <table class="cols">
        <tr>
            <td>
                <div class="section-title">Pendapatan</div>
                <table class="lines">
                    <thead>
                        <tr>
                            <th>Komponen</th>
                            <th class="right" style="width: 26%;">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($earnings as $line)
                            <tr>
                                <td>
                                    {{ $line->label }}
                                    @if ($line->note)<div class="small muted">{{ $line->note }}</div>@endif
                                </td>
                                <td class="right mono nowrap">{{ $rupiah($line->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="muted">Tidak ada komponen pendapatan.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total pendapatan (bruto)</td>
                            <td class="right mono nowrap">{{ $rupiah($item->gross) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </td>
            <td class="gap"></td>
            <td>
                <div class="section-title">Potongan</div>
                <table class="lines">
                    <thead>
                        <tr>
                            <th>Komponen</th>
                            <th class="right" style="width: 26%;">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($deductions as $line)
                            <tr>
                                <td>
                                    {{ $line->label }}
                                    @if ($line->note)<div class="small muted">{{ $line->note }}</div>@endif
                                </td>
                                <td class="right mono nowrap">− {{ $rupiah($line->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="muted">Tidak ada potongan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total potongan</td>
                            <td class="right mono nowrap">− {{ $rupiah($item->deductions) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </td>
        </tr>
    </table>

    {{-- Net pay summary --}}
    <table class="summary">
        <tr>
            <td style="width: 30%;">
                <div class="lbl">Total pendapatan</div>
                <div class="amt mono">{{ $rupiah($item->gross) }}</div>
            </td>
            <td style="width: 30%;">
                <div class="lbl">Total potongan</div>
                <div class="amt mono">− {{ $rupiah($item->deductions) }}</div>
            </td>
            <td class="net" style="width: 40%; text-align: right;">
                <div class="lbl">Gaji bersih (take home pay)</div>
                <div class="amt mono">{{ $rupiah($item->net) }}</div>
            </td>
        </tr>
    </table>
    <div class="terbilang">Terbilang: <strong>{{ $terbilang }}</strong></div>

    {{-- Attendance & payment panels --}}
    <table class="bottom">
        <tr>
            <td>
                <div class="panel">
                    <div class="panel-title">Ringkasan Kehadiran</div>
                    <table class="kv">
                        <tr><td class="muted">Hari kerja periode</td><td class="right mono"><strong>{{ (int) ($snapshot['working_days'] ?? 0) }}</strong> hari</td></tr>
                        <tr><td class="muted">Hari diperhitungkan (prorata)</td><td class="right mono"><strong>{{ (int) ($snapshot['entitled_days'] ?? 0) }}</strong> hari</td></tr>
                        <tr><td class="muted">Keterlambatan</td><td class="right mono"><strong>{{ (int) ($snapshot['late_minutes'] ?? 0) }}</strong> menit</td></tr>
                        <tr><td class="muted">Lembur disetujui</td><td class="right mono"><strong>{{ $overtimeTotal }}</strong> menit</td></tr>
                        <tr><td class="muted">Absen / cuti tidak dibayar</td><td class="right mono"><strong>{{ (int) ($snapshot['absent_days'] ?? 0) }}</strong> / <strong>{{ $leaveDaysTotal }}</strong> hari</td></tr>
                    </table>
                </div>
            </td>
            <td class="gap"></td>
            <td>
                <div class="panel">
                    <div class="panel-title">Keterangan Pembayaran</div>
                    <table class="kv">
                        <tr><td class="muted">Metode</td><td class="right"><strong>Transfer bank</strong></td></tr>
                        <tr><td class="muted">Bank penerima</td><td class="right mono"><strong>{{ $bankName ?: 'Belum diatur' }}</strong></td></tr>
                        <tr><td class="muted">Nomor rekening</td><td class="right mono"><strong>{{ $bankAccount ?: '—' }}</strong></td></tr>
                        <tr><td class="muted">Status payroll</td><td class="right"><strong>{{ strtoupper($run->status) }}</strong></td></tr>
                        <tr><td class="muted">Revisi</td><td class="right mono"><strong>{{ $run->revision }}</strong></td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    {{-- Signatures --}}
    <table class="signature">
        <tr>
            <td>
                <div class="role">Disiapkan oleh (HR / Payroll)</div>
                <div class="space"></div>
                <div class="line"></div>
                <div class="name">{{ $run->creator?->name ?? 'Sistem HR' }}</div>
            </td>
            <td>
                <div class="role">Disetujui oleh (Pimpinan)</div>
                <div class="space"></div>
                <div class="line"></div>
                <div class="name">{{ $run->approver?->name ?? 'Menunggu persetujuan' }}</div>
            </td>
            <td>
                <div class="role">Diterima oleh (Karyawan)</div>
                <div class="space"></div>
                <div class="line"></div>
                <div class="name">{{ $empName }}</div>
            </td>
        </tr>
    </table>

    <div class="footnote">
        <strong>Catatan:</strong> Slip gaji ini diterbitkan otomatis oleh sistem {{ $company?->name ?? 'Casa Luma' }} pada {{ now('UTC')->format('d/m/Y H:i') }} UTC.
        Komponen gaji mengacu pada snapshot data kepegawaian dan absensi saat payroll dibuat. Bila terdapat ketidaksesuaian, hubungi HR maksimal 7 hari kerja sejak slip diterbitkan.
    </div>
    <div class="confidential">Dokumen rahasia · hanya untuk karyawan yang bersangkutan</div>
</body>
</html>
