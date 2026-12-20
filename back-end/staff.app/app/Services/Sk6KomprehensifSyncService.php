<?php

namespace App\Services;

use App\Models\SuratKeteranganUjianKomprehensifDiniyah;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class Sk6KomprehensifSyncService
{
    private static ?bool $columnsReady = null;

    public static function hasKomprehensifColumns(): bool
    {
        if (self::$columnsReady === true) {
            return true;
        }

        $ready = Schema::hasColumns('surat_keterangan_ujian_komprehensif_diniyah', [
            'nilai_komprehensif_angka',
            'nilai_komprehensif_huruf',
            'status_komprehensif',
            'komprehensif_synced_at',
        ]);

        if ($ready) {
            self::$columnsReady = true;
        }

        return $ready;
    }

    public static function resetColumnCache(): void
    {
        self::$columnsReady = null;
    }

    public static function formatNumericScore(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $floatVal = (float) $value;
            if ((float) ((int) $floatVal) === $floatVal) {
                return (string) ((int) $floatVal);
            }

            return rtrim(rtrim(number_format($floatVal, 2, '.', ''), '0'), '.');
        }

        $trimmed = trim((string) $value);
        return $trimmed !== '' ? $trimmed : null;
    }

    public static function formatStatusLabel(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'lulus' => 'Lulus',
            'tidak lulus' => 'Tidak Lulus',
            default => 'Belum Lulus',
        };
    }

    public static function formatNilaiKomprehensif(
        mixed $angka,
        ?string $huruf,
        ?string $status,
        mixed $syncedAt = null
    ): ?string {
        $formattedAngka = self::formatNumericScore($angka);
        $formattedHuruf = $huruf !== null ? trim($huruf) : '';
        $normalizedStatus = $status !== null ? strtolower(trim($status)) : '';

        if ($formattedAngka === null && $formattedHuruf === '' && $normalizedStatus === '' && empty($syncedAt)) {
            return null;
        }

        if ($formattedAngka !== null && $formattedHuruf !== '') {
            $statusLabel = self::formatStatusLabel($normalizedStatus !== '' ? $normalizedStatus : 'belum lulus');
            return "{$formattedAngka} - {$formattedHuruf} ({$statusLabel})";
        }

        return 'Belum Lulus';
    }

    public static function formatFromModel(mixed $skukd): ?string
    {
        if (!$skukd) {
            return null;
        }

        $angka = data_get($skukd, 'nilai_komprehensif_angka');
        $huruf = data_get($skukd, 'nilai_komprehensif_huruf');
        $status = data_get($skukd, 'status_komprehensif');
        $syncedAt = data_get($skukd, 'komprehensif_synced_at');

        return self::formatNilaiKomprehensif($angka, $huruf, $status, $syncedAt);
    }

    /**
     * Fetch komprehensif KHS synchronization data for a student NIM from SIAKAD API.
     *
     * @return array{
     *   nilai_angka: ?string,
     *   nilai_huruf: ?string,
     *   status: string,
     *   display: string,
     *   raw_khs: array
     * }
     */
    public function fetchNilaiByNim(string $nim): array
    {
        $cleanNim = trim($nim);
        if ($cleanNim === '') {
            throw new \InvalidArgumentException('NIM mahasiswa tidak boleh kosong.');
        }

        $baseUrl = rtrim((string) config('services.siakad_komprehensif.url'), '/');
        $apiKey = (string) config('services.siakad_komprehensif.api_key');

        if ($baseUrl === '' || $apiKey === '') {
            throw new \RuntimeException('Konfigurasi API SIAKAD Komprehensif belum diatur.');
        }

        $url = $baseUrl . '/nilai/' . rawurlencode($cleanNim);

        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'X-API-KEY' => $apiKey,
            ])
            ->get($url);

        $json = $response->json();

        if ($response->status() === 401) {
            throw new \RuntimeException($json['message'] ?? 'API Key SIAKAD Komprehensif tidak valid atau tidak aktif.');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException($json['message'] ?? "Mahasiswa dengan NIM {$cleanNim} tidak ditemukan di SIAKAD.");
        }

        if ($response->failed() || !is_array($json) || !($json['success'] ?? false)) {
            $msg = is_array($json) ? ($json['message'] ?? null) : null;
            throw new \RuntimeException($msg ?: "Gagal mengambil nilai komprehensif SIAKAD (HTTP {$response->status()}).");
        }

        $khs = data_get($json, 'data.khs_sinkronisasi');
        if (!is_array($khs)) {
            $khs = [];
        }

        $nilaiAkhir = self::formatNumericScore($khs['nilai_akhir'] ?? null);
        $nilaiHurufRaw = isset($khs['nilai_huruf']) ? trim((string) $khs['nilai_huruf']) : '';
        $nilaiHuruf = $nilaiHurufRaw !== '' ? $nilaiHurufRaw : null;
        $statusRaw = isset($khs['status']) ? strtolower(trim((string) $khs['status'])) : '';

        $hasGrade = $nilaiAkhir !== null && $nilaiHuruf !== null;
        $status = $hasGrade
            ? ($statusRaw !== '' ? $statusRaw : 'belum lulus')
            : 'belum lulus';

        $display = self::formatNilaiKomprehensif($nilaiAkhir, $nilaiHuruf, $status, now()) ?? 'Belum Lulus';

        return [
            'nilai_angka' => $hasGrade ? $nilaiAkhir : null,
            'nilai_huruf' => $hasGrade ? $nilaiHuruf : null,
            'status' => $status,
            'display' => $display,
            'raw_khs' => $khs,
        ];
    }

    public function applyToSkukd(SuratKeteranganUjianKomprehensifDiniyah $skukd, array $fetched): void
    {
        $skukd->forceFill([
            'nilai_komprehensif_angka' => $fetched['nilai_angka'],
            'nilai_komprehensif_huruf' => $fetched['nilai_huruf'],
            'status_komprehensif' => $fetched['status'],
            'komprehensif_synced_at' => now(),
        ])->save();
    }
}
