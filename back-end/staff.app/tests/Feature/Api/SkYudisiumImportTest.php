<?php

namespace Tests\Feature\Api;

use App\Jobs\SyncSkYudisiumNilaiToSiakadJob;
use App\Jobs\UploudSuratToDrive;
use App\Models\JenisSurat;
use App\Models\Prodi;
use App\Models\SettingJabatan;
use App\Models\SkYudisium;
use App\Models\SkYudisiumSiakadBatch;
use App\Models\TandaTangan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SkYudisiumImportTest extends TestCase
{
    protected User $user;
    protected Prodi $prodi;
    protected TandaTangan $ttdDekan;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('level', function ($table) {
            $table->id();
            $table->string('nama');
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedBigInteger('level_id');
            $table->unsignedBigInteger('prodi_id')->nullable();
            $table->string('jenis_kelamin')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('prodi', function ($table) {
            $table->id();
            $table->string('nama')->nullable();
            $table->string('kode')->nullable();
            $table->string('alias')->nullable();
            $table->string('nama_kepala')->nullable();
            $table->string('nidn_kepala')->nullable();
            $table->unsignedBigInteger('tanda_tangan_id')->nullable();
            $table->timestamps();
        });

        Schema::create('fakultas', function ($table) {
            $table->id();
            $table->string('kode', 10)->default('FS');
            $table->string('nama', 100);
            $table->string('alias')->nullable();
            $table->string('dekan', 100);
            $table->string('nidn_dekan')->nullable();
            $table->string('nidn')->nullable();
            $table->integer('tanda_tangan_id')->nullable();
            $table->timestamps();
        });

        Schema::create('fakultas_prodi', function ($table) {
            $table->id();
            $table->unsignedBigInteger('fakultas_id');
            $table->unsignedBigInteger('prodi_id');
            $table->timestamps();
        });

        Schema::create('tanda_tangan', function ($table) {
            $table->id();
            $table->string('nama');
            $table->text('tdd')->nullable();
            $table->string('gambar')->nullable();
            $table->integer('user_id')->default(1);
            $table->timestamps();
        });

        Schema::create('setting_jabatan', function ($table) {
            $table->id();
            $table->string('kunci_jabatan')->unique();
            $table->string('nama_jabatan');
            $table->string('nidn')->nullable();
            $table->unsignedBigInteger('tanda_tangan_id')->nullable();
            $table->timestamps();
        });

        Schema::create('nomor', function ($table) {
            $table->id();
            $table->string('nomor')->unique();
            $table->integer('user_id');
            $table->timestamps();
        });

        Schema::create('log_surat', function ($table) {
            $table->id();
            $table->string('nomor');
            $table->string('nomor_surat');
            $table->string('nama_surat');
            $table->integer('user_id');
            $table->timestamps();
        });

        Schema::create('jenis_surat', function ($table) {
            $table->id();
            $table->string('nama')->nullable();
            $table->string('alias')->nullable();
            $table->string('format_surat')->nullable();
            $table->timestamps();
        });

        Schema::create('sk_yudisium', function ($table) {
            $table->id();
            $table->string('batch_id')->nullable()->index();
            $table->string('nama_mhs');
            $table->string('nim');
            $table->string('prodi');
            $table->unsignedBigInteger('tanda_tangan_id')->nullable();
            $table->date('tanggal')->nullable();
            $table->enum('jenis_kelamin', ['L', 'P'])->nullable();
            $table->string('drive_file_id')->nullable();
            $table->string('local_path')->nullable();
            $table->string('drive_link')->nullable();
            $table->enum('status', ['pending', 'uploaded', 'uplouded', 'failed'])->default('pending');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nomor_surat')->nullable();
            $table->string('nilai_skripsi')->nullable();
            $table->integer('prodi_id')->nullable();
            $table->enum('petanda_tangan', ['ya', 'tidak', 'stempel'])->default('tidak');
            $table->string('ketua')->nullable();
            $table->string('nidn')->nullable();
            $table->timestamps();
        });

        Schema::create('sk_yudisium_siakad_batches', function ($table) {
            $table->id();
            $table->string('batch_id', 100)->index();
            $table->string('nomor_surat')->nullable()->index();
            $table->unsignedInteger('prodi_id')->nullable()->index();
            $table->unsignedInteger('batch_number')->default(1);
            $table->unsignedInteger('total_batches')->default(1);
            $table->unsignedInteger('total_items')->default(0);
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('not_found_count')->default(0);
            $table->longText('not_found_nims')->nullable();
            $table->longText('items')->nullable();
            $table->text('response_message')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        DB::table('level')->insert([
            'id' => 1,
            'nama' => 'Admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->ttdDekan = TandaTangan::create([
            'nama' => 'Dr. Dekan Syariah, M.Ag',
            'gambar' => 'img/ttd_dekan.png',
            'user_id' => 1,
        ]);

        $this->prodi = Prodi::create([
            'id' => 3,
            'nama' => 'Ekonomi Syariah',
            'alias' => 'ESy',
            'nama_kepala' => 'Dr. Kaprodi ESy',
            'nidn_kepala' => '11223344',
            'tanda_tangan_id' => $this->ttdDekan->id,
        ]);

        DB::table('fakultas')->insert([
            'id' => 1,
            'kode' => 'FS',
            'nama' => 'Syariah',
            'alias' => 'FS',
            'dekan' => 'Dr. Dekan Syariah, M.Ag',
            'nidn_dekan' => '2104087201',
            'tanda_tangan_id' => $this->ttdDekan->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('fakultas_prodi')->insert([
            'fakultas_id' => 1,
            'prodi_id' => $this->prodi->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        JenisSurat::create([
            'nama' => 'SK Yudisium',
            'alias' => 'SKY',
            'format_surat' => 'SK-{NO}/UII.085/{ALIAS-FAKULTAS}/PP.00/{BULAN}/{TAHUN}',
        ]);

        $this->user = User::factory()->create([
            'level_id' => 1,
            'prodi_id' => null,
            'jenis_kelamin' => 'L',
        ]);
    }

    private function makeXlsxUpload(array $rows, string $filename = 'yudisium.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $rowIdx => $row) {
            foreach ($row as $colIdx => $val) {
                $sheet->setCellValue([$colIdx + 1, $rowIdx + 1], $val);
            }
        }

        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sky_test_', true) . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return new UploadedFile(
            $tempPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_import_excel_with_template_format_and_prodi_id_succeeds(): void
    {
        Queue::fake();

        $file = $this->makeXlsxUpload([
            ['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN'],
            ['2015.85.29.0109', 'AHMAD FAWAID', 'EKONOMI SYARIAH', '83,75 / A-', 'L'],
            ['2018.85.29.0033', 'SITI AISYAH', 'EKONOMI SYARIAH', '88 / A', 'P'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-06',
            'no_surat' => '2346',
            'petanda_tangan' => 'tidak',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 2,
                    'failed' => 0,
                ],
            ]);

        $this->assertDatabaseHas('sk_yudisium', [
            'nim' => '2015.85.29.0109',
            'nama_mhs' => 'AHMAD FAWAID',
            'prodi_id' => $this->prodi->id,
            'nomor_surat' => 'SK-2346/UII.085/FS/PP.00/12/2026',
        ]);

        $saved = SkYudisium::where('nim', '2015.85.29.0109')->first();
        $this->assertNotNull($saved->local_path, 'PDF local_path must be generated');
        $this->assertFileExists($saved->local_path);
        @unlink($saved->local_path);

        Queue::assertPushed(UploudSuratToDrive::class);
    }

    public function test_import_excel_without_prodi_id_fails_when_logged_in_user_has_no_prodi_id(): void
    {
        Queue::fake();

        $file = $this->makeXlsxUpload([
            ['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN'],
            ['2019.85.29.0045', 'ACHMAD ABI SYUJA', 'EKONOMI SYARIAH', '90 / A-', 'L'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'tanggal' => '2026-12-06',
            'no_surat' => '2347',
            'petanda_tangan' => 'tidak',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => false,
            ])
            ->assertJsonValidationErrors(['prodi_id']);
    }

    public function test_import_excel_autofills_prodi_id_from_logged_in_user_when_user_has_prodi_id(): void
    {
        Queue::fake();

        $userWithProdi = User::factory()->create([
            'level_id' => 1,
            'prodi_id' => $this->prodi->id,
            'jenis_kelamin' => 'L',
        ]);

        $file = $this->makeXlsxUpload([
            ['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN'],
            ['2019.85.29.0045', 'ACHMAD ABI SYUJA', 'EKONOMI SYARIAH', '90 / A-', 'L'],
        ]);

        $response = $this->actingAs($userWithProdi, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'tanggal' => '2026-12-06',
            'no_surat' => '2347',
            'petanda_tangan' => 'tidak',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.success', 1);

        $saved = SkYudisium::where('nim', '2019.85.29.0045')->first();
        $this->assertNotNull($saved);
        $this->assertEquals($this->prodi->id, $saved->prodi_id);
        $this->assertEquals('SK-2347/UII.085/FS/PP.00/12/2026', $saved->nomor_surat);
        if ($saved->local_path && file_exists($saved->local_path)) {
            @unlink($saved->local_path);
        }
    }

    public function test_import_csv_file_succeeds(): void
    {
        Queue::fake();

        $csvContent = "NIM,NAMA,PROGRAM_STUDI,NILAI_SKRIPSI,JENIS_KELAMIN\n2021.85.29.0139,CHAIRUL FALAH,EKONOMI SYARIAH,80 / B+,L\n";
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sky_csv_', true) . '.csv';
        file_put_contents($tempPath, $csvContent);

        $file = new UploadedFile($tempPath, 'yudisium.csv', 'text/csv', null, true);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-06',
            'no_surat' => '2348',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $saved = SkYudisium::where('nim', '2021.85.29.0139')->first();
        if ($saved && $saved->local_path && file_exists($saved->local_path)) {
            @unlink($saved->local_path);
        }
    }

    public function test_import_excel_with_numeric_nim_and_different_heading_variants_succeeds(): void
    {
        Queue::fake();

        $file = $this->makeXlsxUpload([
            ['NO', 'No. Induk Mahasiswa', 'Nama Mahasiswa', 'Prodi', 'Nilai', 'L/P'],
            [1, 202185290140, 'BUDI SANTOSO', 'ESy', 87.5, 'L'],
            [2, 202185290141, 'SITI FATIMAH', 'Ekonomi Syariah (ESy)', '89 / A', 'Perempuan'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-06',
            'no_surat' => '2349',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 2,
                    'failed' => 0,
                ],
            ]);

        $this->assertDatabaseHas('sk_yudisium', [
            'nim' => '202185290140',
            'nama_mhs' => 'BUDI SANTOSO',
            'prodi_id' => $this->prodi->id,
        ]);
        $this->assertDatabaseHas('sk_yudisium', [
            'nim' => '202185290141',
            'nama_mhs' => 'SITI FATIMAH',
            'jenis_kelamin' => 'P',
            'prodi_id' => $this->prodi->id,
        ]);

        foreach (SkYudisium::whereNotNull('local_path')->get() as $item) {
            if (file_exists($item->local_path)) {
                @unlink($item->local_path);
            }
        }
    }

    public function test_import_returns_failure_when_no_rows_imported(): void
    {
        Queue::fake();

        $file = $this->makeXlsxUpload([
            ['KOLOM_SALAH_1', 'KOLOM_SALAH_2'],
            ['ABC', 'DEF'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-06',
            'no_surat' => '2350',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => false,
            ]);

        $this->assertDatabaseMissing('nomor', ['nomor' => '2350']);
    }

    public function test_import_excel_with_title_rows_above_header_succeeds(): void
    {
        Queue::fake();

        $file = $this->makeXlsxUpload([
            ['DAFTAR PESERTA YUDISIUM FAKULTAS SYARIAH'],
            ['PERIODE DESEMBER 2026'],
            ['NO', 'NIM', 'NAMA MAHASISWA', 'PRODI', 'NILAI', 'JK'],
            [1, '2020.85.29.0001', 'ZAINAL ABIDIN', 'Ekonomi Syariah', '85 / A-', 'L'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-06',
            'no_surat' => '2351',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $this->assertDatabaseHas('sk_yudisium', [
            'nim' => '2020.85.29.0001',
            'nama_mhs' => 'ZAINAL ABIDIN',
            'ketua' => 'Dr. Dekan Syariah, M.Ag',
            'nidn' => '2104087201',
        ]);

        foreach (SkYudisium::whereNotNull('local_path')->get() as $item) {
            if (file_exists($item->local_path)) {
                @unlink($item->local_path);
            }
        }
    }

    public function test_import_keeps_saved_records_even_when_sync_drive_upload_fails(): void
    {
        config(['filesystems.disks.google.clientId' => 'invalid']);
        $file = $this->makeXlsxUpload([
            ['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN'],
            ['2020.85.29.0002', 'HASAN BASRI', 'EKONOMI SYARIAH', '86 / A-', 'L'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-06',
            'no_surat' => '2352',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 1,
                ],
            ]);

        $this->assertDatabaseHas('sk_yudisium', [
            'nim' => '2020.85.29.0002',
            'nama_mhs' => 'HASAN BASRI',
        ]);

        foreach (SkYudisium::whereNotNull('local_path')->get() as $item) {
            if (file_exists($item->local_path)) {
                @unlink($item->local_path);
            }
        }
    }

    public function test_import_for_prodi_user_locks_prodi_id_even_if_excel_template_says_other_prodi(): void
    {
        Queue::fake();

        $paiProdi = Prodi::create([
            'id' => 8,
            'nama' => 'Pendidikan Agama Islam',
            'alias' => 'PAI',
            'nama_kepala' => 'Dr. Kaprodi PAI',
            'nidn_kepala' => '99887766',
        ]);

        $prodiPaiUser = User::factory()->create([
            'level_id' => 1,
            'prodi_id' => $paiProdi->id,
            'jenis_kelamin' => 'L',
        ]);

        $file = $this->makeXlsxUpload([
            ['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN'],
            ['2020.85.29.0099', 'MAHASISWA PAI', 'EKONOMI SYARIAH', '88 / A', 'L'],
        ]);

        $response = $this->actingAs($prodiPaiUser, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'tanggal' => '2026-12-06',
            'no_surat' => '2353',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.success', 1);

        $this->assertDatabaseHas('sk_yudisium', [
            'nim' => '2020.85.29.0099',
            'prodi_id' => $paiProdi->id,
            'prodi' => 'Pendidikan Agama Islam',
            'user_id' => $prodiPaiUser->id,
        ]);

        foreach (SkYudisium::whereNotNull('local_path')->get() as $item) {
            if (file_exists($item->local_path)) {
                @unlink($item->local_path);
            }
        }
    }

    public function test_import_excel_over_50_rows_syncs_siakad_in_batches_of_50(): void
    {
        Queue::fake([UploudSuratToDrive::class]);
        config(['services.siakad.url' => 'https://siakad.example.test/api']);

        $sentBatchCounts = [];
        Http::fake([
            'https://siakad.example.test/api/transkrsdetail/bulk' => function (\Illuminate\Http\Client\Request $request) use (&$sentBatchCounts) {
                $items = $request['items'] ?? [];
                $sentBatchCounts[] = count($items);

                return Http::response([
                    'success' => true,
                    'message' => 'OK',
                    'data' => [
                        'updated_count' => count($items),
                        'not_found_count' => 0,
                        'not_found_nims' => [],
                    ],
                ], 200);
            },
        ]);

        $rows = [['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN']];
        for ($i = 1; $i <= 120; $i++) {
            $rows[] = [
                '2026.85.29.' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'MAHASISWA ' . $i,
                'EKONOMI SYARIAH',
                '83,75 / A-',
                'L',
            ];
        }

        $file = $this->makeXlsxUpload($rows);

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-07',
            'no_surat' => '2354',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 120,
                    'failed' => 0,
                    'siakad_sync' => [
                        'success' => true,
                        'batch_size' => 50,
                        'total_items' => 120,
                        'total_batches' => 3,
                        'updated_count' => 120,
                    ],
                ],
            ]);

        $this->assertSame([50, 50, 20], $sentBatchCounts);
        $this->assertSame(3, SkYudisiumSiakadBatch::where('status', 'success')->count());

        $batchId = (string) $response->json('data.batch_id');
        $listRes = $this->actingAs($this->user, 'sanctum')->getJson('/api/sk-yudisium/siakad-batches?batch_id=' . urlencode($batchId));
        $listRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'summary' => [
                    'total_batches' => 3,
                    'total_items' => 120,
                    'total_updated' => 120,
                    'success_count' => 3,
                    'failed_count' => 0,
                ],
            ]);

        $firstSk = SkYudisium::where('batch_id', $batchId)->first();
        $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/sk-yudisium/{$firstSk->id}/siakad-batches")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');

        foreach (SkYudisium::whereNotNull('local_path')->get() as $item) {
            if (file_exists($item->local_path)) {
                @unlink($item->local_path);
            }
        }
    }

    public function test_siakad_batch_retry_endpoint_updates_failed_batch_to_success(): void
    {
        Queue::fake([UploudSuratToDrive::class]);
        config(['services.siakad.url' => 'https://siakad.example.test/api']);

        $batch = SkYudisiumSiakadBatch::create([
            'batch_id' => 'SKY-RETRY-001',
            'nomor_surat' => 'SK-999/UII.085/FS/PP.00/12/2026',
            'prodi_id' => $this->prodi->id,
            'batch_number' => 1,
            'total_batches' => 1,
            'total_items' => 2,
            'status' => 'failed',
            'items' => [
                ['nim' => '20260001', 'nilai_akhir' => 88],
                ['nim' => '20260002', 'nilai_akhir' => 91],
            ],
            'response_message' => 'Timeout sebelumnya',
            'user_id' => $this->user->id,
        ]);

        Http::fake([
            'https://siakad.example.test/api/transkrsdetail/bulk' => Http::response([
                'success' => true,
                'message' => 'Proses bulk selesai: 2 berhasil diperbarui, 0 tidak ditemukan.',
                'data' => [
                    'updated_count' => 2,
                    'not_found_count' => 0,
                    'not_found_nims' => [],
                ],
            ], 200),
        ]);

        $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/sk-yudisium/siakad-batches/{$batch->id}/retry")
            ->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'id' => $batch->id,
                    'status' => 'success',
                    'updated_count' => 2,
                    'not_found_count' => 0,
                ],
            ]);
    }

    public function test_import_excel_over_50_rows_dispatches_siakad_queue_job_per_batch(): void
    {
        Queue::fake([UploudSuratToDrive::class, SyncSkYudisiumNilaiToSiakadJob::class]);

        $rows = [['NIM', 'NAMA', 'PROGRAM_STUDI', 'NILAI_SKRIPSI', 'JENIS_KELAMIN']];
        for ($i = 1; $i <= 105; $i++) {
            $rows[] = [
                '2026.85.30.' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'MAHASISWA QUEUE ' . $i,
                'EKONOMI SYARIAH',
                '85 / A-',
                'L',
            ];
        }

        $file = $this->makeXlsxUpload($rows);

        $this->actingAs($this->user, 'sanctum')->post('/api/sk-yudisium/import', [
            'file' => $file,
            'prodi_id' => $this->prodi->id,
            'tanggal' => '2026-12-07',
            'no_surat' => '2355',
        ])->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'success' => 105,
                    'siakad_sync' => [
                        'total_items' => 105,
                        'total_batches' => 3,
                    ],
                ],
            ]);

        Queue::assertPushed(SyncSkYudisiumNilaiToSiakadJob::class, 3);
        $this->assertSame(3, SkYudisiumSiakadBatch::where('status', 'pending')->count());

        foreach (SkYudisium::whereNotNull('local_path')->get() as $item) {
            if (file_exists($item->local_path)) {
                @unlink($item->local_path);
            }
        }
    }
}
