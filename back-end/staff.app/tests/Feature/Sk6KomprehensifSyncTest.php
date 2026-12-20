<?php

namespace Tests\Feature;

use App\Jobs\UploudSuratToDrive;
use App\Models\IntegrationApiKey;
use App\Models\Level;
use App\Models\Prodi;
use App\Models\Sk6Signature;
use App\Models\SuratKeterangan6;
use App\Models\SuratKeteranganAdministrasiKeuangan;
use App\Models\SuratKeteranganLulusMataKuliah;
use App\Models\SuratKeteranganQismulAman;
use App\Models\SuratKeteranganTasmaKknPpl;
use App\Models\SuratKeteranganUjianKomprehensifDiniyah;
use App\Models\User;
use App\Services\Sk6KomprehensifSyncService;
use App\Services\Sk6SignatureService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class Sk6KomprehensifSyncTest extends TestCase
{
    private function migrateNonEmptySchema(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();
        if (!$repository->repositoryExists()) {
            $repository->createRepository();
        }

        $paths = array_merge([$this->app->databasePath('migrations')], $migrator->paths(), [
            database_path('migrations/update-sk6-expired'),
        ]);

        $files = collect($migrator->getMigrationFiles($paths))
            ->filter(fn (string $path) => is_file($path) && filesize($path) > 0)
            ->all();

        $migrator->requireFiles($files);
        $migrator->runPending($files);
        Sk6KomprehensifSyncService::resetColumnCache();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateNonEmptySchema();
        config([
            'app.url' => 'http://localhost',
            'simkeu.simkeu_url' => null,
            'services.siakad_komprehensif.url' => 'https://siakad.uiidalwa.web.id/api/komprehensif',
            'services.siakad_komprehensif.api_key' => 'kompre_siakad_9f4b8c2a7e1d6053b9a4e8c1f2d705a3c6b8e912',
        ]);
        URL::forceRootUrl('http://localhost');
    }

    private function createUserAndProdi(): array
    {
        $level = Level::create(['nama' => 'admin']);
        $user = User::create([
            'name' => 'Admin Test',
            'username' => 'admintest',
            'email' => 'admin@test.local',
            'password' => Hash::make('secret123'),
            'level_id' => $level->id,
            'jenis_kelamin' => 'L',
        ]);

        $prodi = Prodi::create([
            'kode' => '88204',
            'alias' => 'PBA',
            'nama' => 'Pendidikan Bahasa Arab',
            'aktif' => 'Y',
            'nama_kepala' => 'Dr. Mustahar Ali Wardana, M.Pd.',
            'nidn_kepala' => '2126056801',
        ]);

        return [$user, $prodi];
    }

    private function createSk6Record(User $user, Prodi $prodi, string $nim, string $nama, string $tanggal, string $suffix): SuratKeterangan6
    {
        $sklmk = (new SuratKeteranganLulusMataKuliah())->forceFill([
            'nomor_surat' => "SKLM-{$suffix}/TEST/2026",
            'prodi_id' => $prodi->id,
            'nama_lengkap' => $nama,
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => $nim,
            'prodi_mahasiswa' => $prodi->nama,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => $tanggal,
            'user_id' => $user->id,
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);
        $sklmk->save();

        $skak = SuratKeteranganAdministrasiKeuangan::create([
            'nomor_surat' => "SKAK-{$suffix}/TEST/2026",
            'prodi_id' => $prodi->id,
            'nama_lengkap' => $nama,
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => $nim,
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => $tanggal,
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $sktkp = SuratKeteranganTasmaKknPpl::create([
            'nomor_surat' => "STTKP-{$suffix}/TEST/2026",
            'prodi_id' => $prodi->id,
            'nama_lengkap' => $nama,
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => $nim,
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => $tanggal,
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $skukd = SuratKeteranganUjianKomprehensifDiniyah::create([
            'nomor_surat' => "SKUKD-{$suffix}/TEST/2026",
            'prodi_id' => $prodi->id,
            'nama_lengkap' => $nama,
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => $nim,
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => $tanggal,
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $skqa = SuratKeteranganQismulAman::create([
            'nomor_surat' => "SKQA-{$suffix}/TEST/2026",
            'prodi_id' => $prodi->id,
            'nama_lengkap' => $nama,
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => $nim,
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal_berlaku_dari' => '2026-12-01',
            'tanggal_berlaku_sampai' => '2027-01-01',
            'tanggal' => $tanggal,
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        return SuratKeterangan6::create([
            'nama_mhs' => $nama,
            'nim' => $nim,
            'tanggal' => $tanggal,
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sklmk->id,
            'surat_keterangan_administrasi_keuangan_id' => $skak->id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sktkp->id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $skukd->id,
            'surat_keterangan_qismul_aman_id' => $skqa->id,
            'drive_link' => 'https://drive.google.com/file/d/OLD_ID/view',
        ]);
    }

    public function test_candidates_only_include_records_starting_from_ttd_effective_date(): void
    {
        [$user, $prodi] = $this->createUserAndProdi();

        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id);
        $apiKey->forceFill(['tanggal_diberlakukan' => '2026-12-12'])->save();

        $oldSk6 = $this->createSk6Record($user, $prodi, '202285290001', 'Mahasiswa Lama', '2026-12-11', '001');
        $activeSk6 = $this->createSk6Record($user, $prodi, '202285290002', 'Mahasiswa Baru', '2026-12-12', '002');

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/sk6/komprehensif/candidates');

        $res->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.tanggal_diberlakukan', '2026-12-12')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeSk6->id)
            ->assertJsonPath('data.0.nim', '202285290002');

        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->assertNotContains($oldSk6->id, $ids);
    }

    public function test_sync_komprehensif_updates_grade_regenerates_pdf_and_dispatches_drive_upload(): void
    {
        Queue::fake();

        [$user, $prodi] = $this->createUserAndProdi();
        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id);
        $apiKey->forceFill(['tanggal_diberlakukan' => '2026-12-12'])->save();

        $sk6 = $this->createSk6Record($user, $prodi, '202385030001', 'A. AFIQ FATHIR', '2026-12-15', '003');
        $sk6->forceFill(['signed_drive_link' => 'https://drive.google.com/file/d/OLD_SIGNED/view'])->save();

        $signatureService = app(Sk6SignatureService::class);
        $signatureService->ensureStepsForSk6($sk6);
        Sk6Signature::where('surat_keterangan_6_id', $sk6->id)->update([
            'status' => 'approved',
            'signed_at' => now(),
        ]);

        Http::fake([
            'https://siakad.uiidalwa.web.id/api/komprehensif/nilai/202385030001' => Http::response([
                'success' => true,
                'message' => 'Data nilai komprehensif mahasiswa berhasil diambil.',
                'data' => [
                    'mahasiswa_id' => 8598,
                    'nim' => '202385030001',
                    'nama' => 'A. AFIQ FATHIR',
                    'status' => 'lulus',
                    'khs_sinkronisasi' => [
                        'sudah_sinkron' => true,
                        'status' => 'lulus',
                        'nilai_akhir' => 88,
                        'nilai_huruf' => 'A-',
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($user, 'sanctum')->postJson("/api/sk6/{$sk6->id}/sync-komprehensif");

        $res->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.komprehensif_display', '88 - A- (Lulus)')
            ->assertJsonPath('data.drive_link', null)
            ->assertJsonPath('data.signed_drive_link', null)
            ->assertJsonPath('data.is_completed', true);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://siakad.uiidalwa.web.id/api/komprehensif/nilai/202385030001'
                && $request->hasHeader('X-API-KEY', 'kompre_siakad_9f4b8c2a7e1d6053b9a4e8c1f2d705a3c6b8e912');
        });

        $sk6->refresh();
        $skukd = $sk6->skUjianKomprehensifDiniyah->fresh();

        $this->assertSame('88', $skukd->nilai_komprehensif_angka);
        $this->assertSame('A-', $skukd->nilai_komprehensif_huruf);
        $this->assertSame('lulus', $skukd->status_komprehensif);
        $this->assertNotNull($skukd->komprehensif_synced_at);

        $this->assertNull($sk6->drive_link);
        $this->assertNull($sk6->signed_drive_link);
        $this->assertFileExists($sk6->local_path);
        $this->assertFileExists($sk6->signed_local_path);
        $this->assertFileExists($skukd->local_path);

        Queue::assertPushed(UploudSuratToDrive::class, 3);
        Queue::assertPushed(UploudSuratToDrive::class, fn (UploudSuratToDrive $job) => $job->modelClass === SuratKeterangan6::class && !$job->isSignedSk6);
        Queue::assertPushed(UploudSuratToDrive::class, fn (UploudSuratToDrive $job) => $job->modelClass === SuratKeterangan6::class && $job->isSignedSk6);
        Queue::assertPushed(UploudSuratToDrive::class, fn (UploudSuratToDrive $job) => $job->modelClass === SuratKeteranganUjianKomprehensifDiniyah::class);

        $sklmkDetail = SuratKeteranganLulusMataKuliah::leftJoin('prodi', 'prodi.id', '=', 'surat_keterangan_lulus_mata_kuliah.prodi_id')
            ->leftJoin('fakultas_prodi', 'fakultas_prodi.prodi_id', '=', 'prodi.id')
            ->leftJoin('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
            ->select('surat_keterangan_lulus_mata_kuliah.*', 'prodi.nama as nama_prodi', 'fakultas.nama as fakultas', 'prodi.alias as alias_prodi', 'prodi.nama_kepala as nama_kepala_prodi')
            ->where('surat_keterangan_lulus_mata_kuliah.id', $sk6->surat_keterangan_lulus_mata_kuliah_id)
            ->first();

        $pdfData = $signatureService->buildSk6PdfData($sk6, $sklmkDetail, true);
        $html = view('pdf.sk_6', $pdfData)->render();
        $this->assertStringContainsString('Nilai Komprehensif', $html);
        $this->assertStringContainsString('88 - A- (Lulus)', $html);
        $this->assertSame(1, substr_count($html, 'Nilai Komprehensif'));
    }

    public function test_sync_komprehensif_without_score_marks_belum_lulus(): void
    {
        Queue::fake();

        [$user, $prodi] = $this->createUserAndProdi();
        $sk6 = $this->createSk6Record($user, $prodi, '202385030099', 'Mahasiswa Belum Nilai', '2026-12-16', '004');

        Http::fake([
            'https://siakad.uiidalwa.web.id/api/komprehensif/nilai/202385030099' => Http::response([
                'success' => true,
                'message' => 'Data nilai komprehensif mahasiswa berhasil diambil.',
                'data' => [
                    'mahasiswa_id' => 9001,
                    'nim' => '202385030099',
                    'nama' => 'Mahasiswa Belum Nilai',
                    'status' => 'belum lulus',
                    'khs_sinkronisasi' => [
                        'sudah_sinkron' => false,
                        'status' => 'tidak lulus',
                        'nilai_akhir' => null,
                        'nilai_huruf' => null,
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($user, 'sanctum')->postJson("/api/sk6/{$sk6->id}/sync-komprehensif");

        $res->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.komprehensif_display', 'Belum Lulus');

        $sk6->refresh();
        $skukd = $sk6->skUjianKomprehensifDiniyah->fresh();
        $this->assertNull($skukd->nilai_komprehensif_angka);
        $this->assertNull($skukd->nilai_komprehensif_huruf);
        $this->assertSame('belum lulus', $skukd->status_komprehensif);

        $signatureService = app(Sk6SignatureService::class);
        $sklmkDetail = SuratKeteranganLulusMataKuliah::leftJoin('prodi', 'prodi.id', '=', 'surat_keterangan_lulus_mata_kuliah.prodi_id')
            ->leftJoin('fakultas_prodi', 'fakultas_prodi.prodi_id', '=', 'prodi.id')
            ->leftJoin('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
            ->select('surat_keterangan_lulus_mata_kuliah.*', 'prodi.nama as nama_prodi', 'fakultas.nama as fakultas', 'prodi.alias as alias_prodi', 'prodi.nama_kepala as nama_kepala_prodi')
            ->where('surat_keterangan_lulus_mata_kuliah.id', $sk6->surat_keterangan_lulus_mata_kuliah_id)
            ->first();

        $pdfData = $signatureService->buildSk6PdfData($sk6, $sklmkDetail, false);
        $html = view('pdf.sk_6', $pdfData)->render();
        $this->assertStringContainsString('Nilai Komprehensif', $html);
        $this->assertStringContainsString('Belum Lulus', $html);
    }

    public function test_external_sk6_api_includes_drive_link_and_signed_drive_link(): void
    {
        [$user, $prodi] = $this->createUserAndProdi();

        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id);
        $apiKey->forceFill(['tanggal_diberlakukan' => '2026-12-12'])->save();

        $sk6 = $this->createSk6Record($user, $prodi, '202385030055', 'Mahasiswa Drive URL', '2026-12-15', '005');
        $sk6->forceFill([
            'drive_link' => 'https://drive.google.com/file/d/UNSIGNED_123/view',
            'signed_drive_link' => 'https://drive.google.com/file/d/SIGNED_456/view',
        ])->save();

        $headers = ['X-API-Key' => $apiKey->api_key];

        $this->getJson('/api/external/sk6', $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.drive_link', 'https://drive.google.com/file/d/UNSIGNED_123/view')
            ->assertJsonPath('data.items.0.signed_drive_link', 'https://drive.google.com/file/d/SIGNED_456/view');

        $this->getJson("/api/external/sk6/{$sk6->id}", $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.drive_link', 'https://drive.google.com/file/d/UNSIGNED_123/view')
            ->assertJsonPath('data.signed_drive_link', 'https://drive.google.com/file/d/SIGNED_456/view');

        $this->getJson("/api/external/sk6/by-nim/{$sk6->nim}", $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.drive_link', 'https://drive.google.com/file/d/UNSIGNED_123/view')
            ->assertJsonPath('data.signed_drive_link', 'https://drive.google.com/file/d/SIGNED_456/view');

        $this->getJson('/api/external/sk6/all', $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.drive_link', 'https://drive.google.com/file/d/UNSIGNED_123/view')
            ->assertJsonPath('data.items.0.signed_drive_link', 'https://drive.google.com/file/d/SIGNED_456/view');
    }
}
