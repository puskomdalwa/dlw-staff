<?php

namespace App\Imports;

use App\Http\Controllers\Api\SkYudisiumController;
use App\Models\LogSurat;
use App\Models\NoSurat;
use App\Models\Prodi;
use App\Models\SkYudisium;
use App\Services\SuratService;
use App\Services\TransKrsDetailService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;

class SkYudisiumImport implements ToCollection, SkipsEmptyRows
{
    private $prodiId;
    private $tanggal;
    private $petandaTangan;
    private $nomorSurat;
    private $userId;
    private $ketua;
    private $nidn;
    private bool $lockToProdi;
    private $batchId;

    private $successCount = 0;
    private $failedCount = 0;
    private $skippedRows = [];
    private $errors = [];
    private ?int $firstSavedId = null;
    private ?int $firstSavedProdiId = null;
    private ?string $firstSavedNomorSurat = null;
    private ?string $driveProdiName = null;
    private ?string $generatedPdfPath = null;
    private array $siakadNilaiItems = [];

    /**
     * Cache lookup untuk menghindari query berulang per baris.
     */
    private ?Collection $allProdisCache = null;
    private array $fakultasTtdCache = [];
    private array $signerCache = [];

    public function __construct(
        $prodiId = null,
        $tanggal = null,
        $petandaTangan = 'tidak',
        $nomorSurat = null,
        $userId = null,
        $ketua = null,
        $nidn = null,
        bool $lockToProdi = false
    ) {
        $this->prodiId = ($prodiId && (int) $prodiId > 0) ? (int) $prodiId : null;
        $this->tanggal = $tanggal ?: date('Y-m-d');
        $this->petandaTangan = $petandaTangan ?: 'tidak';
        $this->nomorSurat = $nomorSurat ? trim((string) $nomorSurat) : null;
        $this->userId = $userId;
        $this->ketua = $ketua ? trim((string) $ketua) : null;
        $this->nidn = $nidn ? trim((string) $nidn) : null;
        $this->lockToProdi = $lockToProdi && $this->prodiId !== null;
        $this->batchId = 'SKY-' . date('YmdHis') . '-' . Str::random(6);
    }

    public function collection(Collection $rows)
    {
        if ($rows->isEmpty()) {
            $this->errors[] = 'File Excel kosong atau tidak memiliki baris data.';
            return;
        }

        $headerInfo = $this->detectHeaderRow($rows);
        if (!$headerInfo) {
            $this->failedCount = max(1, $rows->count());
            $this->errors[] = 'Header kolom wajib (NIM dan Nama) tidak ditemukan pada 15 baris pertama file.';
            return;
        }

        $headerMap = $headerInfo['map'];
        $headerRowIndex = $headerInfo['row_index'];

        $defaultProdi = $this->prodiId ? Prodi::find($this->prodiId) : null;
        $batchNomorSurat = null;
        $batchNumberInitialized = false;
        $firstSavedSk = null;

        foreach ($rows as $index => $rawRow) {
            if ($index <= $headerRowIndex) {
                continue;
            }

            $rowNumber = $index + 1;
            $rowValues = $rawRow instanceof Collection ? $rawRow->values()->all() : array_values((array) $rawRow);
            $assocRow = $this->mapRowByHeaders($headerMap, $rowValues);

            try {
                $nim = $this->firstNonEmpty($assocRow, [
                    'nim',
                    'nomor_induk_mahasiswa',
                    'no_induk_mahasiswa',
                    'no_induk',
                    'nomor_induk',
                    'nim_mahasiswa',
                    'nimko',
                ]);

                $nama = $this->firstNonEmpty($assocRow, [
                    'nama',
                    'nama_mhs',
                    'nama_mahasiswa',
                    'nama_lengkap',
                    'nama_lengkap_mahasiswa',
                ]);

                $prodiName = $this->firstNonEmpty($assocRow, [
                    'prodi',
                    'program_studi',
                    'prodi_mhs',
                    'jurusan',
                    'jurusan_prodi',
                ]);

                $nilaiSkripsi = $this->firstNonEmpty($assocRow, [
                    'nilai_skripsi',
                    'nilai',
                    'skripsi',
                    'nilai_ujian',
                    'nilai_yudisium',
                ]);

                $jkRaw = strtoupper($this->firstNonEmpty($assocRow, [
                    'jenis_kelamin',
                    'jk',
                    'l_p',
                    'lp',
                    'kelamin',
                    'gender',
                ]));
                $jenisKelamin = ($jkRaw === 'P' || str_starts_with($jkRaw, 'PEREMPUAN')) ? 'P' : 'L';

                if ($nim === '' && $nama === '') {
                    continue;
                }

                if ($nim === '' || $nama === '') {
                    $this->failedCount++;
                    $this->skippedRows[] = "Baris {$rowNumber}: NIM atau Nama Mahasiswa kosong";
                    continue;
                }

                // Jika akun login terikat pada prodi tertentu, kunci prodi_id ke prodi user agar data tampil di daftar prodi tersebut
                if ($this->lockToProdi && $this->prodiId) {
                    $targetProdiId = $this->prodiId;
                    $targetProdiName = $defaultProdi?->nama ?: ($prodiName !== '' ? $prodiName : 'UMUM');
                } else {
                    $matchedProdi = $prodiName !== '' ? $this->resolveProdi($prodiName) : null;
                    $targetProdiId = $matchedProdi?->id ?? $this->prodiId;
                    $targetProdiName = $matchedProdi?->nama ?? ($prodiName !== '' ? $prodiName : ($defaultProdi?->nama ?: 'UMUM'));
                }

                // Siapkan nomor surat batch secara lazy agar prodi_id dari baris Excel bisa ikut dipakai bila form prodi_id kosong
                if (!$batchNumberInitialized && !empty($this->nomorSurat)) {
                    $batchNomorSurat = $this->initializeBatchNomorSurat($targetProdiId);
                    $batchNumberInitialized = true;
                }

                // Resolve Nomor Surat per baris jika diisi, atau gunakan nomor surat batch
                $rowNomorSurat = $this->firstNonEmpty($assocRow, ['nomor_surat', 'no_surat']);
                if ($rowNomorSurat !== '') {
                    $finalNomorSurat = str_contains($rowNomorSurat, '/')
                        ? $rowNomorSurat
                        : SuratService::formatNomorSurat('SKY', $rowNomorSurat, $this->tanggal, $targetProdiId);
                } else {
                    $finalNomorSurat = $batchNomorSurat;
                }

                $ttdId = $this->resolveFakultasTtdId($targetProdiId);
                $signer = $this->resolveBatchSigner($targetProdiId, $ttdId);

                $sk = new SkYudisium();
                $sk->batch_id        = $this->batchId;
                $sk->nama_mhs        = $nama;
                $sk->nim             = $nim;
                $sk->prodi           = $targetProdiName ?: 'UMUM';
                $sk->prodi_id        = $targetProdiId;
                $sk->tanda_tangan_id = $ttdId;
                $sk->tanggal         = $this->tanggal;
                $sk->jenis_kelamin   = $jenisKelamin;
                $sk->nomor_surat     = $finalNomorSurat;
                $sk->nilai_skripsi   = $nilaiSkripsi !== '' ? $nilaiSkripsi : null;
                $sk->petanda_tangan  = $this->petandaTangan;
                $sk->user_id         = $this->userId;
                $sk->status          = 'pending';
                $sk->ketua           = $signer['ketua'] ?? null;
                $sk->nidn            = $signer['nidn'] ?? null;
                $sk->save();

                if (!$firstSavedSk) {
                    $firstSavedSk = $sk;
                    $this->firstSavedId = $sk->id;
                    $this->firstSavedProdiId = $sk->prodi_id ? (int) $sk->prodi_id : null;
                    $this->firstSavedNomorSurat = $sk->nomor_surat;
                    $this->driveProdiName = $defaultProdi?->nama ?: ($sk->prodi ?: 'UMUM');
                }

                $numericNilai = TransKrsDetailService::extractNumericNilai($nilaiSkripsi);
                if ($numericNilai !== null) {
                    $this->siakadNilaiItems[] = [
                        'nim' => $nim,
                        'nilai_akhir' => $numericNilai,
                    ];
                }

                $this->successCount++;
            } catch (\Throwable $e) {
                $this->failedCount++;
                $this->errors[] = "Baris {$rowNumber}: " . $e->getMessage();
                Log::error("SkYudisiumImport row {$rowNumber} error: " . $e->getMessage());
            }
        }

        // Generate 1 PDF utuh untuk seluruh mahasiswa di batch ini setelah seluruh baris tersimpan
        if ($firstSavedSk && $this->successCount > 0) {
            $controller = new SkYudisiumController();
            $this->generatedPdfPath = $controller->generatePdfFile($firstSavedSk->id);
        }
    }

    /**
     * Deteksi baris header pada 15 baris awal sehingga file dengan baris judul di atas tetap dapat diimport.
     */
    private function detectHeaderRow(Collection $rows): ?array
    {
        $nimAliases = ['nim', 'nomor_induk_mahasiswa', 'no_induk_mahasiswa', 'no_induk', 'nomor_induk', 'nim_mahasiswa', 'nimko'];
        $namaAliases = ['nama', 'nama_mhs', 'nama_mahasiswa', 'nama_lengkap', 'nama_lengkap_mahasiswa'];

        $maxScan = min(15, $rows->count());
        for ($i = 0; $i < $maxScan; $i++) {
            $row = $rows->get($i);
            $cells = $row instanceof Collection ? $row->values()->all() : array_values((array) $row);

            $map = [];
            foreach ($cells as $colIndex => $cellValue) {
                $slug = Str::slug(trim((string) $cellValue), '_');
                if ($slug !== '') {
                    $map[$slug] = $colIndex;
                }
            }

            $hasNim = count(array_intersect($nimAliases, array_keys($map))) > 0;
            $hasNama = count(array_intersect($namaAliases, array_keys($map))) > 0;

            if ($hasNim && $hasNama) {
                return [
                    'row_index' => $i,
                    'map' => $map,
                ];
            }
        }

        return null;
    }

    private function mapRowByHeaders(array $headerMap, array $rowValues): array
    {
        $assoc = [];
        foreach ($headerMap as $key => $colIndex) {
            $assoc[$key] = trim((string) ($rowValues[$colIndex] ?? ''));
        }
        return $assoc;
    }

    private function firstNonEmpty(array $assocRow, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($assocRow[$key]) && $assocRow[$key] !== '') {
                return $assocRow[$key];
            }
        }
        return '';
    }

    private function resolveProdi(string $prodiName): ?Prodi
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $prodiName));
        if ($clean === '') {
            return null;
        }

        if ($this->allProdisCache === null) {
            $this->allProdisCache = Prodi::all();
        }

        $lowerClean = mb_strtolower($clean);
        // Ekstrak teks di dalam tanda kurung jika ada, mis. "Ekonomi Syariah (ESy)" -> "esy"
        $parenAlias = '';
        if (preg_match('/\(([^)]+)\)/', $clean, $m)) {
            $parenAlias = mb_strtolower(trim($m[1]));
        }
        $withoutParen = trim((string) preg_replace('/\([^)]*\)/', '', $clean));
        $strippedDegree = mb_strtolower(trim((string) preg_replace('/^(s1|s2|s3|d3|d4|prodi|program\s+studi)\s+/i', '', $withoutParen)));

        foreach ($this->allProdisCache as $prodi) {
            $dbNama = mb_strtolower(trim((string) ($prodi->nama ?? '')));
            $dbAlias = mb_strtolower(trim((string) ($prodi->alias ?? '')));

            if ($dbNama === $lowerClean || ($dbAlias !== '' && $dbAlias === $lowerClean)) {
                return $prodi;
            }
            if ($strippedDegree !== '' && ($dbNama === $strippedDegree || ($dbAlias !== '' && $dbAlias === $strippedDegree))) {
                return $prodi;
            }
            if ($parenAlias !== '' && $dbAlias !== '' && $dbAlias === $parenAlias) {
                return $prodi;
            }
        }

        foreach ($this->allProdisCache as $prodi) {
            $dbNama = mb_strtolower(trim((string) ($prodi->nama ?? '')));
            $dbAlias = mb_strtolower(trim((string) ($prodi->alias ?? '')));

            if (
                ($dbNama !== '' && (str_contains($dbNama, $lowerClean) || str_contains($lowerClean, $dbNama)))
                || ($strippedDegree !== '' && $dbNama !== '' && (str_contains($dbNama, $strippedDegree) || str_contains($strippedDegree, $dbNama)))
                || ($dbAlias !== '' && preg_match('/\b' . preg_quote($dbAlias, '/') . '\b/i', $clean))
            ) {
                return $prodi;
            }
        }

        return null;
    }

    private function initializeBatchNomorSurat(?int $fallbackProdiId): string
    {
        $rawNo = trim((string) $this->nomorSurat);
        if (str_contains($rawNo, '/')) {
            return $rawNo;
        }

        $effectiveProdiId = $this->prodiId ?: $fallbackProdiId;
        $formatted = SuratService::formatNomorSurat('SKY', $rawNo, $this->tanggal, $effectiveProdiId);

        if (!NoSurat::where('nomor', $rawNo)->exists()) {
            $nomorObj = new NoSurat();
            $nomorObj->nomor = $rawNo;
            $nomorObj->user_id = $this->userId ?? 1;
            $nomorObj->save();
        }

        $log = new LogSurat();
        $log->nomor = $rawNo;
        $log->nomor_surat = $formatted;
        $log->nama_surat = 'SK Yudisium';
        $log->user_id = $this->userId ?? 1;
        $log->save();

        return $formatted;
    }

    private function resolveFakultasTtdId(?int $targetProdiId): ?int
    {
        if (!$targetProdiId) {
            return null;
        }

        if (array_key_exists($targetProdiId, $this->fakultasTtdCache)) {
            return $this->fakultasTtdCache[$targetProdiId];
        }

        $ttdId = null;
        $fakultas = DB::table('fakultas_prodi')
            ->join('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
            ->where('fakultas_prodi.prodi_id', $targetProdiId)
            ->select('fakultas.tanda_tangan_id')
            ->first();

        if ($fakultas) {
            $rawTtd = $fakultas->tanda_tangan_id;
            if (is_array($rawTtd)) {
                $ttdId = isset($rawTtd[0]) ? (int) $rawTtd[0] : null;
            } elseif (is_numeric($rawTtd)) {
                $ttdId = (int) $rawTtd;
            } elseif (is_string($rawTtd)) {
                $decoded = json_decode($rawTtd, true);
                $ttdId = is_array($decoded)
                    ? (isset($decoded[0]) ? (int) $decoded[0] : null)
                    : (is_numeric($rawTtd) ? (int) $rawTtd : null);
            }
        }

        return $this->fakultasTtdCache[$targetProdiId] = $ttdId;
    }

    private function resolveBatchSigner(?int $targetProdiId, ?int $ttdId): array
    {
        $cacheKey = ($targetProdiId ?? '0') . '_' . ($ttdId ?? '0');
        if (isset($this->signerCache[$cacheKey])) {
            return $this->signerCache[$cacheKey];
        }

        return $this->signerCache[$cacheKey] = SuratService::resolveSigner('SKY', [
            'prodi_id' => $targetProdiId,
            'tanda_tangan_id' => $ttdId,
            'ketua' => $this->ketua,
            'nidn' => $this->nidn,
        ]);
    }

    public function getBatchId(): string
    {
        return $this->batchId;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getFailedCount(): int
    {
        return $this->failedCount;
    }

    public function getSkippedRows(): array
    {
        return $this->skippedRows;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getFirstSavedId(): ?int
    {
        return $this->firstSavedId;
    }

    public function getFirstSavedProdiId(): ?int
    {
        return $this->firstSavedProdiId;
    }

    public function getFirstSavedNomorSurat(): ?string
    {
        return $this->firstSavedNomorSurat;
    }

    public function getDriveProdiName(): ?string
    {
        return $this->driveProdiName;
    }

    public function getGeneratedPdfPath(): ?string
    {
        return $this->generatedPdfPath;
    }

    /**
     * Daftar NIM & nilai skripsi numerik yang siap disinkronkan ke API SIAKAD.
     *
     * @return array<int, array{nim: string, nilai_akhir: float}>
     */
    public function getSiakadNilaiItems(): array
    {
        return $this->siakadNilaiItems;
    }
}
