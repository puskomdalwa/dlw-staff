<?php

namespace App\Services;

class SuratService
{
    public static function formatNomorSurat(string $aliasJenisSurat, string $nomor, $tanggal, $prodiId): string
    {
        $jenisSurat = \App\Models\JenisSurat::where('alias', $aliasJenisSurat)->first();
        if (!$jenisSurat) {
            return $nomor;
        }

        $formatStr = $jenisSurat->format_surat;

        // Cari semua tag yang diapit kurung kurawal, termasuk yang mengandung tanda hubung (misal ALIAS-FAKULTAS)
        preg_match_all('/\{([A-Z_-]+)\}/', $formatStr, $matches);
        $tags = $matches[1];

        $tgl = \Carbon\Carbon::parse($tanggal);

        // Ambil data prodi beserta fakultasnya (hanya jika diperlukan oleh tag)
        $prodi = \App\Models\Prodi::find($prodiId);
        $prodiAlias = $prodi ? ($prodi->alias ?? '') : '';

        $aliasFakultas = '';
        if (in_array('ALIAS-FAKULTAS', $tags)) {
            $fak = \Illuminate\Support\Facades\DB::table('fakultas_prodi')
                ->join('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
                ->where('fakultas_prodi.prodi_id', $prodiId)
                ->select('fakultas.alias', 'fakultas.nama')
                ->first();
            $aliasFakultas = $fak ? $fak->alias : '';
        }

        $replacements = [];
        foreach ($tags as $tag) {
            $replacements["{{$tag}}"] = match ($tag) {
                'NO', 'NOMOR'     => $nomor,
                'TGL'             => $tgl->format('d'),
                'BULAN'           => $tgl->format('m'),
                'TAHUN'           => $tgl->format('Y'),
                'PRODI', 'ALIAS_PRODI', 'ALIAS-PRODI' => $prodiAlias,
                'ALIAS-FAKULTAS', 'ALIAS_FAKULTAS'  => $aliasFakultas,
                default           => "{{$tag}}", // biarkan tag asli jika tidak dikenali
            };
        }

        return str_replace(array_keys($replacements), array_values($replacements), $formatStr);
    }
    protected static string $kodeSurat = 'PP.00';
    protected static string $institusi = 'UII.085';

    static function NoSuratKeteranganLulusMataKuliah(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratKeteranganTasmaKknPpl(string $nomor)
    {
        $unit = 'LPKM';
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratKeteranganQismulAman($nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratKeteranganAktifMahasiswa(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }
    // SU- 5192 /UII.085/FT/TL.00/11/2025
    public function NoSuratFakultas(string $nomor, string $unit)
    {
        $kodeSurat = 'TL.00';
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/{$this->institusi}/{$unit}/{$kodeSurat}/{$bulan}/{$tahun}";
    }



    static function NoSuratPernyataanMelakukanVerifikasiNilaiMahasiswa(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratKeterangan(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');

        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratTugas(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratKeteranganTransfer(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoSuratIzinPenelitian(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');
        $kodeSurat = 'TL.00';
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoHasilRapat(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }
    static function NoSuratKeteranganAdministrasiKeuangan(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');
        // Nomor: SU- 1479/UII.085/BAK/KU.01.2/05/2025
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/KU.01.2/{$bulan}/{$tahun}";
    }
    static function NoSuratKomprehensif(string $nomor, string $unit)
    {
        $bulan = date('m');
        $tahun = date('Y');
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    static function NoPengumumanAkademik(string $nomor, string $unit = 'BAAK')
    {
        $bulan = date('m');
        $tahun = date('Y');
        return "SU-{$nomor}/" . self::$institusi . "/{$unit}/" . self::$kodeSurat . "/{$bulan}/{$tahun}";
    }

    /**
     * Mengonversi file gambar menjadi format Base64 secara aman.
     * Mengembalikan null jika file tidak ditemukan, kosong, atau berupa direktori (mencegah crash).
     */
    public static function getBase64Image(?string $path, string $defaultMime = 'image/jpeg'): ?string
    {
        if (empty($path)) {
            return null;
        }

        // Normalisasi path
        $path = realpath($path) ?: $path;

        if (file_exists($path) && is_file($path) && is_readable($path)) {
            try {
                $content = file_get_contents($path);
                if ($content !== false) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $mime = $defaultMime;
                    if ($ext === 'png') {
                        $mime = 'image/png';
                    } elseif ($ext === 'gif') {
                        $mime = 'image/gif';
                    } elseif ($ext === 'svg') {
                        $mime = 'image/svg+xml';
                    }
                    return 'data:' . $mime . ';base64,' . base64_encode($content);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Gagal encode gambar di path {$path}: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Mengonversi format tanggal menjadi bahasa Indonesia (d F Y)
     * secara aman dan melakukan koreksi otomatis untuk penulisan bulan.
     */
    public static function formatTanggalIndonesian($tanggal): string
    {
        if (empty($tanggal)) {
            return '';
        }

        try {
            $formatted = \Carbon\Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y');
            
            // Koreksi teks bulan bahasa Indonesia yang sering keliru/tercampur bahasa Inggris
            $replacements = [
                'Mey' => 'Mei',
                'mey' => 'mei',
                'May' => 'Mei',
                'may' => 'mei',
                'August' => 'Agustus',
                'august' => 'agustus',
                'October' => 'Oktober',
                'october' => 'oktober',
                'December' => 'Desember',
                'december' => 'desember',
            ];
            
            return str_replace(array_keys($replacements), array_values($replacements), $formatted);
        } catch (\Throwable $th) {
            return (string) $tanggal;
        }
    }


    /**
     * Menentukan nama penandatangan (ketua) dan NIDN berdasarkan jenis surat dan parameter konteks.
     *
     * @param string $aliasJenisSurat (ST, SIP, SK, SKAM, SKLM, SKUKD, SKAK, STTKP, SKK, SKP, SKQA, STSPM, SKMS, SKM, SPMVN, SHR, PA, SKY)
     * @param array $params [prodi_id, tanda_tangan_id, ketua, nidn, nidn_kepala, dll]
     * @return array ['ketua' => ?string, 'nidn' => ?string]
     */
    public static function resolveSigner(string $aliasJenisSurat, array $params = []): array
    {
        $ketua = !empty($params['ketua']) ? trim($params['ketua']) : null;
        $nidn = !empty($params['nidn']) ? trim($params['nidn']) : (!empty($params['nidn_kepala']) ? trim($params['nidn_kepala']) : null);
        $prodiId = $params['prodi_id'] ?? null;
        $tandaTanganId = $params['tanda_tangan_id'] ?? null;

        if ($tandaTanganId && empty($ketua)) {
            $ttd = \App\Models\TandaTangan::find($tandaTanganId);
            if ($ttd) {
                $ketua = $ttd->nama;
                if (empty($nidn) && !empty($ttd->nidn)) {
                    $nidn = $ttd->nidn;
                }
            }
        }

        if ($tandaTanganId && empty($nidn)) {
            $sjByTtd = \App\Models\SettingJabatan::where('tanda_tangan_id', $tandaTanganId)
                ->whereNotNull('nidn')
                ->where('nidn', '!=', '')
                ->first();
            if ($sjByTtd) {
                $nidn = $sjByTtd->nidn;
            } elseif (!empty($params['sebagai'])) {
                $sebagaiKey = strtoupper(preg_replace('/\s+/', '_', trim((string) $params['sebagai'])));
                $sjBySebagai = \App\Models\SettingJabatan::whereRaw('UPPER(kunci_jabatan) = ?', [$sebagaiKey])
                    ->whereNotNull('nidn')
                    ->where('nidn', '!=', '')
                    ->first();
                if ($sjBySebagai) {
                    $nidn = $sjBySebagai->nidn;
                }
            }
        }

        $upperAlias = strtoupper($aliasJenisSurat);

        $settingJabatanMap = [
            'SKUKD' => 'ketua_komprehensif',
            'SKAK'  => 'kepala_biro_keuangan',
            'STTKP' => 'ketua_tasma',
            'SKK'   => 'ketua_tasma',
            'SKP'   => 'ketua_tasma',
            'SKQA'  => 'ketua_qismul_aman',
            'STSPM' => 'pengawas_spm',
            'PA'    => 'BAAK',
            'SKSS'  => 'BAAK',
        ];

        if (isset($settingJabatanMap[$upperAlias])) {
            $kunci = $settingJabatanMap[$upperAlias];
            $sj = \App\Models\SettingJabatan::with('tandaTangan')->where('kunci_jabatan', $kunci)->first();
            if ($sj) {
                if (empty($ketua) && $sj->tandaTangan) {
                    $ketua = $sj->tandaTangan->nama;
                }
                if (empty($nidn) && !empty($sj->nidn) && (empty($tandaTanganId) || (int) $sj->tanda_tangan_id === (int) $tandaTanganId)) {
                    $nidn = $sj->nidn;
                }
            }
        }

        // SKMS (Surat Keterangan Daftar S2) ditandatangani oleh Staff Prodi (staff_{alias_prodi})
        if ($upperAlias === 'SKMS' && $prodiId) {
            $prodi = \App\Models\Prodi::find($prodiId);
            if ($prodi) {
                $aliasKey = strtolower(trim((string) ($prodi->alias ?? '')));
                if ($aliasKey !== '') {
                    $sjStaff = \App\Models\SettingJabatan::with('tandaTangan')
                        ->whereRaw('LOWER(TRIM(kunci_jabatan)) = ?', ['staff_' . $aliasKey])
                        ->first();
                    if ($sjStaff) {
                        if (empty($ketua) && $sjStaff->tandaTangan && !empty($sjStaff->tandaTangan->nama)) {
                            $ketua = $sjStaff->tandaTangan->nama;
                        }
                        if (empty($nidn) && !empty($sjStaff->nidn)) {
                            $nidn = $sjStaff->nidn;
                        }
                    }
                }
                // Fallback ke kepala prodi hanya jika nama penandatangan staff prodi belum tersedia
                if (empty($ketua)) {
                    if (!empty($prodi->nama_kepala)) {
                        $ketua = $prodi->nama_kepala;
                    }
                    if (empty($nidn) && !empty($prodi->nidn_kepala)) {
                        $nidn = $prodi->nidn_kepala;
                    }
                }
            }
        }

        if (in_array($upperAlias, ['SKLM', 'SPMVN', 'SHR', 'STHR'])) {
            if ($prodiId) {
                $prodi = \App\Models\Prodi::find($prodiId);
                if ($prodi) {
                    if (empty($ketua) && !empty($prodi->nama_kepala)) {
                        $ketua = $prodi->nama_kepala;
                    }
                    if (empty($nidn) && !empty($prodi->nidn_kepala)) {
                        $nidn = $prodi->nidn_kepala;
                    }
                    if ($upperAlias === 'SPMVN' && (empty($ketua) || empty($nidn))) {
                        $staffKunci = 'staff_' . strtolower($prodi->alias ?? '');
                        $sjStaff = \App\Models\SettingJabatan::with('tandaTangan')->where('kunci_jabatan', $staffKunci)->first();
                        if ($sjStaff) {
                            if (empty($ketua) && $sjStaff->tandaTangan) {
                                $ketua = $sjStaff->tandaTangan->nama;
                            }
                            if (empty($nidn) && !empty($sjStaff->nidn)) {
                                $nidn = $sjStaff->nidn;
                            }
                        }
                    }
                }
            }
        }

        // Dekan lookup for ST, SIP, SKM, SKY, SKAM, SKC, or fallback
        if (in_array($upperAlias, ['ST', 'SIP', 'SKM', 'SKY', 'SKAM', 'SKC']) || empty($ketua)) {
            if ($prodiId) {
                $fak = \Illuminate\Support\Facades\DB::table('fakultas_prodi')
                    ->join('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
                    ->where('fakultas_prodi.prodi_id', $prodiId)
                    ->select('fakultas.dekan', 'fakultas.nidn_dekan', 'fakultas.tanda_tangan_id')
                    ->first();
                if ($fak) {
                    if (empty($ketua)) {
                        if (!empty($fak->dekan)) {
                            $ketua = $fak->dekan;
                        } elseif (!empty($fak->tanda_tangan_id)) {
                            $ttdFak = \App\Models\TandaTangan::find($fak->tanda_tangan_id);
                            if ($ttdFak) {
                                $ketua = $ttdFak->nama;
                            }
                        }
                    }
                    if (empty($nidn)) {
                        $nidn = $fak->nidn_dekan;
                    }
                }

                // Fallback to prodi kepala if still empty
                if (empty($ketua) || empty($nidn)) {
                    $prodi = \App\Models\Prodi::find($prodiId);
                    if ($prodi) {
                        if (empty($ketua) && !empty($prodi->nama_kepala)) {
                            $ketua = $prodi->nama_kepala;
                        }
                        if (empty($nidn) && !empty($prodi->nidn_kepala)) {
                            $nidn = $prodi->nidn_kepala;
                        }
                    }
                }
            }
        }

        // Surat Keterangan Umum (SK) fallback
        if ($upperAlias === 'SK' && empty($nidn) && $prodiId) {
            $prodi = \App\Models\Prodi::find($prodiId);
            if ($prodi && !empty($prodi->nidn_kepala)) {
                $nidn = $prodi->nidn_kepala;
            }
        }

        if (!empty($ketua) && class_exists(\App\Services\DosenService::class)) {
            $ketua = \App\Services\DosenService::formatNamaCapitalWithGelar($ketua);
        }

        $kode = null;
        if (class_exists(\App\Services\DosenService::class)) {
            $dosenIdentity = \App\Services\DosenService::findDosenIdentity($nidn ?: null, $ketua ?: null);
            if (!empty($dosenIdentity['matched'])) {
                if (!empty($dosenIdentity['nidn'])) {
                    $nidn = $dosenIdentity['nidn'];
                }
                if (!empty($dosenIdentity['kode'])) {
                    $kode = $dosenIdentity['kode'];
                }
            }
        }

        return [
            'ketua' => $ketua ?: null,
            'nidn'  => $nidn ?: null,
            'kode'  => $kode ?: null,
        ];
    }

    /**
     * Membersihkan segmen nama file (mis. NIM) agar aman untuk path filesystem.
     */
    public static function sanitizeFileSegment(?string $value, string $fallback = 'doc'): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim((string) ($value ?? '')));
        $clean = trim((string) $clean, '_');
        return $clean !== '' ? $clean : $fallback;
    }

    /**
     * Menentukan direktori penyimpanan PDF yang dapat ditulis (public_html/pdf, fallback ke storage/app/public/pdf).
     */
    public static function resolvePdfDirectory(?string $prodiName, string $controllerFolder): string
    {
        $safeProdi = trim((string) preg_replace('/[\\\\\/:*?"<>|]/', ' ', (string) ($prodiName ?? 'UMUM'))) ?: 'UMUM';
        $safeFolder = trim(str_replace(['..', '\\'], ['', '/'], $controllerFolder), '/');

        $directory = base_path("../public_html/pdf/{$safeProdi}/{$safeFolder}/");
        $canUsePublicHtml = false;
        try {
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory, 0755, true);
            $canUsePublicHtml = is_dir($directory) && is_writable($directory);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Direktori {$directory} tidak dapat dipakai, fallback ke storage/app/public: " . $e->getMessage());
        }

        if (!$canUsePublicHtml) {
            $directory = storage_path("app/public/pdf/{$safeProdi}/{$safeFolder}/");
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory, 0755, true);
        }

        return rtrim($directory, '/\\') . DIRECTORY_SEPARATOR;
    }
}
