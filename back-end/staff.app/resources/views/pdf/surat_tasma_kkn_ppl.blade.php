<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Surat Keterangan TASMA, KKN, dan PPL</title>

    <style>
        @page {
            margin: 0cm 2cm 2cm 2cm;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 12pt;
            line-height: 1.5;
        }

        /* KOP SURAT */
        .kop {
            margin-top: 0.1cm;
            margin-left: -1.5cm;
            margin-right: -1.5cm;
            margin-bottom: 15px;
        }

        .kop img {
            margin-top: 0px;
            width: 100%;
            height: auto;
            display: block;
        }

        .text-center {
            text-align: center;
        }

        .judul {
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            margin-top: 10px;
        }

        .nomor {
            margin-top: 5px;
            margin-bottom: 15px;
        }

        .paragraf {
            text-align: justify;
            text-indent: 1.25cm;
            margin-bottom: 10px;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-left: 1.25cm;
            margin-top: 10px;
            margin-bottom: 15px;
        }

        table.data td {
            padding: 2px 0;
            vertical-align: top;
        }

        table.data td.label {
            width: 150px;
        }

        .list-persyaratan {
            margin-left: 1.25cm;
            margin-bottom: 15px;
        }

        .list-persyaratan ol {
            margin: 0;
            padding-left: 20px;
        }

        .list-persyaratan li {
            margin-bottom: 3px;
        }

        table.ttd {
            width: 100%;
            margin-top: 30px;
        }

        .nama-ttd {
            margin-top: 70px;
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>

<body>

    <!-- KOP -->
    <div class="kop">
        @if (!empty($kopBase64))
            <img src="{{ $kopBase64 }}" alt="Kop Surat UII Dalwa">
        @endif
    </div>

    <!-- JUDUL -->
    <div class="text-center">
        <div class="judul">SURAT KETERANGAN TASMA</div>
        <div class="nomor">
            Nomor: {{ $nomor_surat }}
        </div>
    </div>

    <!-- PEMBUKA -->
    <div class="paragraf">
        Yang bertanda tangan di bawah ini kami, Ketua LPKM Universitas Islam Internasional
        Darullughah Wadda'wah Bangil Pasuruan menerangkan dengan sesungguhnya bahwa:
    </div>

    <!-- DATA MAHASISWA -->
    <table class="data">
        <tr>
            <td class="label">Nama Lengkap</td>
            <td width="10">:</td>
            <td>{{ $nama }}</td>
        </tr>
        <tr>
            <td class="label">Tempat Tgl. Lahir</td>
            <td>:</td>
            <td>{{ $tempat_lahir }}, {{ $tanggal_lahir }}</td>
        </tr>
        <tr>
            <td class="label">NIM</td>
            <td>:</td>
            <td>{{ $nim }}</td>
        </tr>
        <tr>
            <td class="label">Fakultas/Prodi</td>
            <td>:</td>
            <td>{{ $fakultas }}/{{ $prodi }}</td>
        </tr>
        <tr>
            <td class="label">Alamat Rumah</td>
            <td>:</td>
            <td>{{ $alamat }}</td>
        </tr>
        <tr>
            <td class="label">Kelas</td>
            <td>:</td>
            <td>{{ $kelas }}</td>
        </tr>
    </table>

    <!-- ISI -->
    <div class="paragraf">
        Mahasiswa tersebut benar-benar aktif dan telah memenuhi segala persyaratan akademik
        untuk mengikuti ujian skripsi antara lain:
    </div>

    <div class="list-persyaratan">
        <ol>
            <li>Telah dinyatakan lulus sebagai peserta Tasma;</li>
            <li>Telah dinyatakan lulus sebagai peserta KKN;</li>
            <li>Telah dinyatakan lulus sebagai peserta PPL.</li>
        </ol>
    </div>

    <div class="paragraf">
        Adapun bukti-bukti dan keterangan, tentang hal yang tersebut diatas sebagaimana
        terlampir, dan apabila dikemudian hari terdapat kesalahan pada catatan kami dan yang
        bersangkutan terbukti tidak sesuai dengan ketentuan diatas, maka surat keterangan ini bisa dicabut
        kembali.
    </div>

    <div class="paragraf">
        Demikian surat keterangan ini kami buat dengan sebenar-benarnya sebagai prasyarat agar
        mahasiswa tersebut bisa mengikuti ujian skripsi.
    </div>

    <!-- AREA TTD & STEMPEL -->
    <!-- TANDA TANGAN -->
    <table class="ttd" width="100%" cellpadding="0" cellspacing="0" style="margin-top:50px;">
        <tr>
            <td width="60%"></td>

            <!-- BLOK KANAN -->
            <td width="40%" style="text-align:center;">
                Pasuruan, {{ $tanggal_surat }}<br>
                Ketua TASMA, KKN & PPL<br>

                <!-- AREA TTD (OVERLAY AMAN) -->
                <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: -20px; margin-bottom: -25px;">
                    <tr>
                        <td style="height:115px; text-align:center; vertical-align:middle; padding:0;">
                            <div style="position: relative; width: 100%; height: 115px;">
                                @if(!empty($stempel))
                                <img src="{{ $stempel }}" style="position: absolute; left: -10px; top: 2px; width: 110px; height: 110px; z-index: 2;">
                                @endif

                                @if(!empty($ttd))
                                <img src="{{ $ttd }}" style="position: absolute; left: 0px; top: 10px; width: 200px; z-index: 1;">
                                @endif
                            </div>
                        </td>
                    </tr>
                </table>
                @php
    $finalKepala = !empty($ketua) ? $ketua : null;
    $finalNidn   = !empty($nidn) ? $nidn : null;
    if (empty($finalKepala) || empty($finalNidn)) {
        $fallback = \App\Services\SuratService::resolveSigner('STTKP', [
            'ketua' => $finalKepala,
            'nidn'  => $finalNidn,
        ]);
        if (empty($finalKepala)) $finalKepala = $fallback['ketua'] ?? '';
        if (empty($finalNidn)) $finalNidn = $fallback['nidn'] ?? '';
    }
    $finalNidn = \App\Services\DosenService::resolveNidn($finalNidn, $finalKepala);
@endphp
                <div class="nama-ttd" style="margin-top:4px;">
                    {{ $finalKepala }}
                </div>
                @if(!empty($finalNidn))
                <div style="margin-top:2px; font-size:10pt;">NIDN. {{ $finalNidn }}</div>
                @endif
            </td>
        </tr>
    </table>

</body>

</html>