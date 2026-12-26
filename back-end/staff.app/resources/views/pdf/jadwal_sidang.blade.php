<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Jadwal Ujian Skripsi</title>
    <style>
        @page {
            margin: 0.6cm 1cm 0.8cm 1cm;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 9.5pt;
            line-height: 1.25;
            color: #000;
        }

        .kop {
            text-align: center;
            margin-bottom: 6px;
        }

        .kop img {
            width: 96%;
            height: auto;
            display: block;
            margin: 0 auto;
        }

        .title-block {
            text-align: center;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 10px;
            font-size: 11pt;
            line-height: 1.35;
        }

        .group-block {
            margin-bottom: 14px;
        }

        table.meta-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
            font-weight: bold;
            font-size: 9.5pt;
        }

        table.meta-info td {
            padding: 2px 4px;
            border: none;
            vertical-align: top;
        }

        table.jadwal {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        table.jadwal thead {
            display: table-header-group;
        }

        table.jadwal tr {
            page-break-inside: avoid;
        }

        table.jadwal th,
        table.jadwal td {
            border: 1px solid #000;
            padding: 4px 5px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.jadwal th {
            text-align: center;
            font-weight: bold;
            font-size: 9.5pt;
        }

        .text-center {
            text-align: center;
        }

        .text-bold {
            font-weight: bold;
        }

        .judul-skripsi {
            text-align: center;
            text-transform: uppercase;
        }

        .line-item {
            margin-bottom: 2px;
        }

        .line-item:last-child {
            margin-bottom: 0;
        }
    </style>
</head>
<body>
    @if(!empty($kopBase64))
        <div class="kop">
            <img src="{{ $kopBase64 }}" alt="Kop Surat">
        </div>
    @endif

    <div class="title-block">
        <div>JADWAL UJIAN SKRIPSI SEMESTER {{ strtoupper($semester) }}</div>
        @if(!empty($fakultasProdiTitle))
            <div>{{ strtoupper($fakultasProdiTitle) }}</div>
        @endif
    </div>

    @forelse($groups as $group)
        <div class="group-block">
            <table class="meta-info">
                <tr>
                    <td style="width: 36%;">Hari, Tanggal : {{ $hariTanggal }}</td>
                    <td style="width: 46%; text-align: center;">Tempat : {{ $group['tempat'] ?: '-' }}</td>
                    <td style="width: 18%; text-align: right;">Ruang : {{ $group['ruang'] ?: '-' }}</td>
                </tr>
            </table>

            <table class="jadwal">
                <thead>
                    <tr>
                        <th style="width: 4%;">NO</th>
                        <th style="width: 10%;">JAM</th>
                        <th style="width: 18%;">NAMA / NIM</th>
                        <th style="width: 22%;">PEMBIMBING SKRIPSI</th>
                        <th style="width: 23%;">TIM PENGUJI SKRIPSI</th>
                        <th style="width: 23%;">JUDUL SKRIPSI</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($group['rows'] as $idx => $row)
                        <tr>
                            <td class="text-center text-bold">{{ $idx + 1 }}</td>
                            <td class="text-center text-bold">{{ $row['jam'] ?: '-' }}</td>
                            <td class="text-center">
                                <div class="text-bold" style="text-transform: uppercase;">{{ $row['nama'] }}</div>
                                <div>{{ $row['nim'] }}</div>
                                @if(!empty($row['no_hp']))
                                    <div>{{ $row['no_hp'] }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="line-item">P1 : &nbsp;{{ $row['p1'] }}</div>
                                <div class="line-item">P2 : &nbsp;{{ $row['p2'] }}</div>
                            </td>
                            <td>
                                <div class="line-item">KS : {{ $row['ks'] }}</div>
                                <div class="line-item">Penguji 1 : &nbsp;{{ $row['penguji_1'] }}</div>
                                <div class="line-item">Penguji 2 : &nbsp;{{ $row['penguji_2'] }}</div>
                            </td>
                            <td class="judul-skripsi">{{ $row['judul'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p style="text-align: center; margin-top: 20px;">Belum ada peserta sidang terdaftar pada jadwal ini.</p>
    @endforelse
</body>
</html>
