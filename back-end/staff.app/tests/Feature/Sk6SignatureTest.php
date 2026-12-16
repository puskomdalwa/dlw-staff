<?php

namespace Tests\Feature;

use App\Models\IntegrationApiKey;
use App\Models\Level;
use App\Models\Prodi;
use App\Models\SuratKeterangan6;
use App\Models\SuratKeteranganAdministrasiKeuangan;
use App\Models\SuratKeteranganLulusMataKuliah;
use App\Models\SuratKeteranganQismulAman;
use App\Models\SuratKeteranganTasmaKknPpl;
use App\Models\SuratKeteranganUjianKomprehensifDiniyah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class Sk6SignatureTest extends TestCase
{
    use RefreshDatabase;

    protected function afterRefreshingDatabase(): void
    {
        if (!Schema::hasColumns('sk6_signatures', ['expires_at', 'last_expired_at'])) {
            $this->artisan('migrate', ['--path' => 'database/migrations/update-sk6-expired']);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'http://localhost',
            'simkeu.simkeu_url' => null,
        ]);
        URL::forceRootUrl('http://localhost');
    }

    private function seedSk6Scenario(): array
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

        $sklmk = (new SuratKeteranganLulusMataKuliah())->forceFill([
            'nomor_surat' => 'SKLM-001/TEST/2026',
            'prodi_id' => $prodi->id,
            'nama_lengkap' => 'Ahmad Fauzi',
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => '202285290001',
            'prodi_mahasiswa' => $prodi->nama,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => '2026-11-21',
            'user_id' => $user->id,
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);
        $sklmk->save();

        $skak = SuratKeteranganAdministrasiKeuangan::create([
            'nomor_surat' => 'SKAK-001/TEST/2026',
            'prodi_id' => $prodi->id,
            'nama_lengkap' => 'Ahmad Fauzi',
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => '202285290001',
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => '2026-11-21',
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $sktkp = SuratKeteranganTasmaKknPpl::create([
            'nomor_surat' => 'STTKP-001/TEST/2026',
            'prodi_id' => $prodi->id,
            'nama_lengkap' => 'Ahmad Fauzi',
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => '202285290001',
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => '2026-11-21',
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $skukd = SuratKeteranganUjianKomprehensifDiniyah::create([
            'nomor_surat' => 'SKUKD-001/TEST/2026',
            'prodi_id' => $prodi->id,
            'nama_lengkap' => 'Ahmad Fauzi',
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => '202285290001',
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal' => '2026-11-21',
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $skqa = SuratKeteranganQismulAman::create([
            'nomor_surat' => 'SKQA-001/TEST/2026',
            'prodi_id' => $prodi->id,
            'nama_lengkap' => 'Ahmad Fauzi',
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-01-01',
            'nim' => '202285290001',
            'prodi_mhs' => $prodi->nama,
            'user_id' => $user->id,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI A',
            'tanggal_berlaku_dari' => '2026-11-01',
            'tanggal_berlaku_sampai' => '2026-12-01',
            'tanggal' => '2026-11-21',
            'jenis_kelamin' => 'L',
            'status' => 'pending',
        ]);

        $sk6 = SuratKeterangan6::create([
            'nama_mhs' => 'Ahmad Fauzi',
            'nim' => '202285290001',
            'tanggal' => '2026-11-21',
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sklmk->id,
            'surat_keterangan_administrasi_keuangan_id' => $skak->id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sktkp->id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $skukd->id,
            'surat_keterangan_qismul_aman_id' => $skqa->id,
        ]);

        return [$user, $prodi, $sk6];
    }

    public function test_sk6_timeline_initialization_and_internal_confirm_revoke(): void
    {
        [$user, $prodi, $sk6] = $this->seedSk6Scenario();

        $res = $this->actingAs($user, 'sanctum')->getJson("/api/sk6/{$sk6->id}/signatures");
        $res->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.sk6.total_steps', 6)
            ->assertJsonPath('data.sk6.signed_count', 0);

        $steps = $res->json('data.steps');
        $this->assertSame(['kaprodi', 'kkn', 'keamanan', 'baku_aupk', 'idaroh_syuun', 'warek_1'], array_column($steps, 'step_key'));
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($steps, 'step_order'));
        $this->assertSame('Ketua Program Studi Pendidikan Bahasa Arab', $steps[0]['title']);
        $this->assertSame('Ketua TASMA, KKN & PPL', $steps[1]['title']);
        $this->assertSame('Ketua Qismul Aman', $steps[2]['title']);
        $this->assertSame('Kepala Biro AUPK', $steps[3]['title']);
        $this->assertSame('BAKU', $steps[3]['short_label']);
        $this->assertSame('Idaroh Syuun', $steps[4]['title']);
        $this->assertSame('Idaroh Syuun', $steps[4]['short_label']);
        $this->assertSame('Wakil Rektor 1', $steps[5]['title']);
        $this->assertSame('Wakil Rektor 1', $steps[5]['short_label']);
        $this->assertSame('Dr. Muhamad Solehudin M.H.I.', $steps[5]['signer_name']);
        $this->assertSame([false, false, true, false, false, false], array_column($steps, 'can_sign_in_staff'));

        // External-only steps (including idaroh_syuun) cannot be signed directly from web staff (403)
        foreach (['kaprodi', 'kkn', 'baku_kabag', 'baku_aupk', 'idaroh_syuun', 'warek_1'] as $externalStep) {
            $this->actingAs($user, 'sanctum')
                ->postJson("/api/sk6/{$sk6->id}/signatures/{$externalStep}/confirm")
                ->assertStatus(403);
        }

        // Only Keamanan CAN be signed and revoked directly from web staff
        $confirm = $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6->id}/signatures/keamanan/confirm", [
                'notes' => 'Disetujui langsung di web staff',
            ]);
        $confirm->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.signed_count', 1);

        $token = $confirm->json('data.steps.2.signature_token');
        $this->assertNotEmpty($token);
        $this->assertStringStartsWith('data:image/png;base64,', $confirm->json('data.steps.2.qr_data_uri'));

        // Public QR verification endpoints
        $this->getJson("/api/sk6/verify/{$token}")
            ->assertStatus(200)
            ->assertJsonPath('verified', true)
            ->assertJsonPath('data.step_key', 'keamanan');

        $this->get("/verify/sk6/{$token}")
            ->assertStatus(200)
            ->assertSee('Tanda Tangan QR Terverifikasi');

        // Revoke back to pending
        $revoke = $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6->id}/signatures/keamanan/revoke");
        $revoke->assertStatus(200)
            ->assertJsonPath('data.signed_count', 0);

        // Idaroh Syuun revoke in web staff is blocked (403)
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6->id}/signatures/idaroh_syuun/revoke")
            ->assertStatus(403);

        $sk6->refresh();
        if (!empty($sk6->local_path) && file_exists($sk6->local_path)) {
            $this->assertGreaterThan(1000, filesize($sk6->local_path));
            @unlink($sk6->local_path);
        }
    }

    public function test_external_api_key_authentication_regeneration_and_signing(): void
    {
        [$user, $prodi, $sk6] = $this->seedSk6Scenario();

        // Missing API key -> 401
        $this->getJson('/api/external/sk6')->assertStatus(401);

        // Fetch config as authenticated user
        $cfg = $this->actingAs($user, 'sanctum')->getJson('/api/sk6/integration-config');
        $cfg->assertStatus(200);
        $apiKey = $cfg->json('data.api_key');
        $this->assertStringStartsWith('sk6_', $apiKey);

        // Sign BAKU Kabag step via external API by NIM
        $sign = $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/by-nim/{$sk6->nim}/sign", [
                'step_key' => 'baku_kabag',
                'signer_name' => 'Kabag BAKU Test',
                'source' => 'web-keuangan',
                'notes' => 'Verifikasi Kabag BAKU via web keuangan',
            ]);

        $sign->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.signed_step.step_key', 'baku_kabag')
            ->assertJsonPath('data.signed_step.signed_by_source', 'web-keuangan')
            ->assertJsonPath('data.sk6.signed_count', 1);

        // Regenerate API key
        $regen = $this->actingAs($user, 'sanctum')->postJson('/api/sk6/integration-config/regenerate');
        $regen->assertStatus(200);
        $newKey = $regen->json('data.api_key');
        $this->assertNotSame($apiKey, $newKey);

        // Old key must fail, new key must succeed
        $this->withHeader('X-API-Key', $apiKey)->getJson('/api/external/sk6')->assertStatus(401);
        $this->withHeader('X-API-Key', $newKey)->getJson('/api/external/sk6/' . $sk6->id)
            ->assertStatus(200)
            ->assertJsonPath('data.signed_count', 1);

        // Download PDF must be blocked (422) until all 7 steps (including baku_kabag & warek_1) are signed
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/sk6/download-pdf/{$sk6->id}")
            ->assertStatus(422);

        // Complete remaining 6 steps and verify queue dispatch + PDF download allowed
        Queue::fake();
        foreach (['kaprodi', 'kkn', 'keamanan', 'baku_aupk', 'idaroh_syuun', 'warek_1'] as $stepKey) {
            $this->withHeader('X-API-Key', $newKey)
                ->postJson("/api/external/sk6/{$sk6->id}/sign", ['step_key' => $stepKey])
                ->assertStatus(200);
        }

        Queue::assertPushed(\App\Jobs\UploudSuratToDrive::class, function ($job) use ($sk6) {
            return $job->id === $sk6->id
                && $job->modelClass === SuratKeterangan6::class
                && $job->isSignedSk6 === true;
        });

        $this->actingAs($user, 'sanctum')
            ->get("/api/sk6/download-pdf/{$sk6->id}")
            ->assertStatus(200);

        $sk6->refresh();
        $this->assertNotEmpty($sk6->signed_local_path);
        $this->assertFileExists($sk6->signed_local_path);
        $pdfBinary = file_get_contents($sk6->signed_local_path);
        $this->assertIsString($pdfBinary);
        $this->assertStringContainsString('/Subtype /Image', $pdfBinary);

        $sklmk = \App\Models\SuratKeteranganLulusMataKuliah::find($sk6->surat_keterangan_lulus_mata_kuliah_id);
        $sk6Html = view('pdf.sk_6', app(\App\Services\Sk6SignatureService::class)->buildSk6PdfData($sk6, $sklmk, true))->render();
        $this->assertStringContainsString('QR BAKU AUPK', $sk6Html);
        $this->assertStringContainsString('QR Wakil Rektor 1', $sk6Html);
        $this->assertStringContainsString('Dr. Muhamad Solehudin M.H.I.', $sk6Html);
        $this->assertStringNotContainsString('QR BAKU Kabag', $sk6Html);
        $this->assertStringNotContainsString('QR Idaroh Syuun', $sk6Html);
        @unlink($sk6->signed_local_path);
    }

    public function test_sk6_signer_defaults_can_be_configured_and_applied_across_module(): void
    {
        [$user, $prodi, $sk6] = $this->seedSk6Scenario();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/sk6/signer-defaults')
            ->assertStatus(200)
            ->assertJsonCount(7, 'data');

        $updateRes = $this->actingAs($user, 'sanctum')
            ->postJson('/api/sk6/signer-defaults', [
                'apply_to_existing' => true,
                'apply_scope' => 'all',
                'steps' => [
                    [
                        'step_key' => 'kaprodi',
                        'title' => 'Ketua Program Studi',
                        'signer_name' => '',
                        'signer_nidn' => '',
                    ],
                    [
                        'step_key' => 'kkn',
                        'title' => 'Ketua TASMA, KKN & PPL',
                        'signer_name' => 'Ketua KKN Baru, M.Pd',
                        'signer_nidn' => '556677',
                    ],
                    [
                        'step_key' => 'keamanan',
                        'title' => 'Ketua Qismul Aman',
                        'signer_name' => 'Ketua Qismul Aman Baru',
                        'signer_nidn' => '110022',
                    ],
                    [
                        'step_key' => 'baku_kabag',
                        'title' => 'Kabag BAKU',
                        'signer_name' => 'Pejabat BAKU Kabag Baru, S.E.',
                        'signer_nidn' => '223341',
                    ],
                    [
                        'step_key' => 'baku_aupk',
                        'title' => 'Kepala Biro AUPK',
                        'signer_name' => 'Dr. Pejabat BAKU AUPK Baru, M.H.',
                        'signer_nidn' => '223344',
                    ],
                    [
                        'step_key' => 'idaroh_syuun',
                        'title' => 'Idaroh Syuun',
                        'signer_name' => 'Pejabat Idaroh Syuun Baru, Ph.D.',
                        'signer_nidn' => '889900',
                    ],
                    [
                        'step_key' => 'warek_1',
                        'title' => 'Wakil Rektor 1',
                        'signer_name' => 'Dr. Muhamad Solehudin M.H.I.',
                        'signer_nidn' => '778899',
                    ],
                ],
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.applied_to_existing', true)
            ->assertJsonPath('data.affected_signatures', 6);

        // Kaprodi kept per-prodi auto signer when default left blank
        $this->assertDatabaseHas('sk6_signatures', [
            'surat_keterangan_6_id' => $sk6->id,
            'step_key' => 'kaprodi',
            'signer_name' => 'Dr. Mustahar Ali Wardana, M.Pd.',
        ]);

        // Other steps updated across existing SK6 record
        $this->assertDatabaseHas('sk6_signatures', [
            'surat_keterangan_6_id' => $sk6->id,
            'step_key' => 'idaroh_syuun',
            'title' => 'Idaroh Syuun',
            'signer_name' => 'Pejabat Idaroh Syuun Baru, Ph.D.',
            'signer_nidn' => '889900',
        ]);
        $this->assertDatabaseHas('sk6_signatures', [
            'surat_keterangan_6_id' => $sk6->id,
            'step_key' => 'warek_1',
            'title' => 'Wakil Rektor 1',
            'signer_name' => 'Dr. Muhamad Solehudin M.H.I.',
            'signer_nidn' => '778899',
        ]);
    }

    public function test_external_api_sequential_filters_and_non_skipping_guard(): void
    {
        Queue::fake();
        [$user, $prodi, $sk6A] = $this->seedSk6Scenario();

        // Second SK6 record (legacy/pending, no signatures created yet)
        $sk6B = SuratKeterangan6::create([
            'nama_mhs' => 'Budi Santoso',
            'nim' => '202285290002',
            'tanggal' => '2026-11-21',
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sk6A->surat_keterangan_lulus_mata_kuliah_id,
            'surat_keterangan_administrasi_keuangan_id' => $sk6A->surat_keterangan_administrasi_keuangan_id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sk6A->surat_keterangan_tasma_kkn_ppl_id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $sk6A->surat_keterangan_ujian_komprehensif_diniyah_id,
            'surat_keterangan_qismul_aman_id' => $sk6A->surat_keterangan_qismul_aman_id,
        ]);

        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id)->api_key;

        // Invalid step filter returns 422
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=invalid_step')
            ->assertStatus(422);

        // Before kaprodi signs: ready_for_step=kkn returns 0 items
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=kkn')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 0);

        // With require_previous_approved=true, signing kkn before kaprodi is rejected (422)
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'kkn',
                'require_previous_approved' => true,
            ])
            ->assertStatus(422);

        // Signing with required_steps=['kaprodi'] is also rejected (422)
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'keamanan',
                'required_steps' => ['kaprodi'],
            ])
            ->assertStatus(422);

        // Kaprodi signs sk6A (step 1) with require_previous_approved=true -> succeeds (no earlier steps)
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'kaprodi',
                'require_previous_approved' => true,
            ])
            ->assertStatus(200);

        // Now ready_for_step=kkn returns ONLY sk6A (not sk6B), while ready_for_step=baku_kabag still returns 0
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=kkn')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=baku_kabag')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 0);

        // Equivalent explicit query filters also return ONLY sk6A
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?step_key=kkn&step_status=pending&require_previous_approved=1')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?approved_steps=kaprodi&pending_steps=kkn')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        // BAKU Kabag cannot sign yet with require_previous_approved=true because KKN & Keamanan are still pending
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'baku_kabag',
                'require_previous_approved' => true,
            ])
            ->assertStatus(422);

        // Now KKN can sign sk6A with require_previous_approved=true
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'kkn',
                'require_previous_approved' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.sk6.signed_count', 2);

        // After KKN signs, ready_for_step=kkn is empty and ready_for_step=keamanan has sk6A
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=kkn')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 0);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=keamanan')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        // Keamanan signs -> ready_for_step=baku_kabag has sk6A, ready_for_step=baku_aupk still 0
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'keamanan',
                'require_previous_approved' => true,
            ])
            ->assertStatus(200);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=baku_kabag')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        // BAKU AUPK cannot sign before BAKU Kabag
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'baku_aupk',
                'require_previous_approved' => true,
            ])
            ->assertStatus(422);

        // BAKU Kabag signs -> ready_for_step=baku_aupk now has sk6A, then BAKU AUPK signs
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'baku_kabag',
                'require_previous_approved' => true,
            ])
            ->assertStatus(200);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=baku_aupk')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'baku_aupk',
                'require_previous_approved' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.sk6.signed_count', 5);

        // Warek 1 cannot sign before Idaroh Syuun
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'warek_1',
                'require_previous_approved' => true,
            ])
            ->assertStatus(422);

        // Idaroh Syuun signs -> ready_for_step=warek_1 now has sk6A
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=idaroh_syuun')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/sign", [
                'step_key' => 'idaroh_syuun',
                'require_previous_approved' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.sk6.signed_count', 6);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?ready_for_step=warek_1')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        // Internal UI revoke is blocked for external-only steps (including idaroh_syuun) and allowed for keamanan; external API revoke works
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6A->id}/signatures/idaroh_syuun/revoke")
            ->assertStatus(403);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6A->id}/signatures/baku_aupk/revoke")
            ->assertStatus(403);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6A->id}/signatures/keamanan/revoke")
            ->assertStatus(200)
            ->assertJsonPath('data.signed_count', 4);

        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6A->id}/revoke", ['step_key' => 'baku_aupk'])
            ->assertStatus(200)
            ->assertJsonPath('data.signed_count', 4);

        // Clean up unused variable warning
        $this->assertNotNull($sk6B->id);
    }

    public function test_external_api_gender_putra_putri_filter(): void
    {
        [$user, $prodi, $sk6Putra] = $this->seedSk6Scenario();

        $sklmkPutri = (new SuratKeteranganLulusMataKuliah())->forceFill([
            'nomor_surat' => 'SKLM-002/TEST/2026',
            'prodi_id' => $prodi->id,
            'nama_lengkap' => 'Siti Aminah',
            'tempat_lahir' => 'Pasuruan',
            'tanggal_lahir' => '2002-05-05',
            'nim' => '202285290099',
            'prodi_mahasiswa' => $prodi->nama,
            'alamat_rumah' => 'Bangil',
            'kelas_pondok' => 'VI B',
            'tanggal' => '2026-11-21',
            'user_id' => $user->id,
            'jenis_kelamin' => 'P',
            'status' => 'pending',
        ]);
        $sklmkPutri->save();

        $sk6Putri = SuratKeterangan6::create([
            'nama_mhs' => 'Siti Aminah',
            'nim' => '202285290099',
            'tanggal' => '2026-11-21',
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sklmkPutri->id,
            'surat_keterangan_administrasi_keuangan_id' => $sk6Putra->surat_keterangan_administrasi_keuangan_id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sk6Putra->surat_keterangan_tasma_kkn_ppl_id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $sk6Putra->surat_keterangan_ujian_komprehensif_diniyah_id,
            'surat_keterangan_qismul_aman_id' => $sk6Putra->surat_keterangan_qismul_aman_id,
        ]);

        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id)->api_key;

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?jenis_kelamin=L')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6Putra->id)
            ->assertJsonPath('data.items.0.jenis_kelamin', 'L');

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?jenis_kelamin=putri')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6Putri->id)
            ->assertJsonPath('data.items.0.jenis_kelamin', 'P');

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?jenis_kelamin=invalid')
            ->assertStatus(422);
    }

    public function test_existing_legacy_order_and_warek_title_are_synced_to_revised_timeline(): void
    {
        [$user, $prodi, $sk6] = $this->seedSk6Scenario();

        \Illuminate\Support\Facades\DB::table('sk6_signer_defaults')->insert([
            ['step_order' => 1, 'step_key' => 'kaprodi', 'title' => 'Ketua Program Studi', 'signer_name' => null, 'signer_nidn' => null],
            ['step_order' => 2, 'step_key' => 'baku', 'title' => 'Kepala Biro Administrasi Keuangan', 'signer_name' => 'BAKU', 'signer_nidn' => null],
            ['step_order' => 3, 'step_key' => 'kkn', 'title' => 'Ketua TASMA, KKN & PPL', 'signer_name' => 'KKN', 'signer_nidn' => null],
            ['step_order' => 4, 'step_key' => 'idaroh_syuun', 'title' => 'Wakil Rektor I', 'signer_name' => 'Idaroh', 'signer_nidn' => null],
            ['step_order' => 5, 'step_key' => 'keamanan', 'title' => 'Ketua Qismul Aman', 'signer_name' => 'QA', 'signer_nidn' => null],
        ]);

        \Illuminate\Support\Facades\DB::table('sk6_signatures')->insert([
            ['surat_keterangan_6_id' => $sk6->id, 'step_order' => 1, 'step_key' => 'kaprodi', 'title' => 'Ketua Program Studi', 'status' => 'pending', 'signature_token' => 'tok_1'],
            ['surat_keterangan_6_id' => $sk6->id, 'step_order' => 2, 'step_key' => 'baku', 'title' => 'Kepala Biro Administrasi Keuangan', 'status' => 'pending', 'signature_token' => 'tok_2'],
            ['surat_keterangan_6_id' => $sk6->id, 'step_order' => 3, 'step_key' => 'kkn', 'title' => 'Ketua TASMA, KKN & PPL', 'status' => 'pending', 'signature_token' => 'tok_3'],
            ['surat_keterangan_6_id' => $sk6->id, 'step_order' => 4, 'step_key' => 'idaroh_syuun', 'title' => 'Wakil Rektor I', 'status' => 'pending', 'signature_token' => 'tok_4'],
            ['surat_keterangan_6_id' => $sk6->id, 'step_order' => 5, 'step_key' => 'keamanan', 'title' => 'Ketua Qismul Aman', 'status' => 'pending', 'signature_token' => 'tok_5'],
        ]);

        $defaultsRes = $this->actingAs($user, 'sanctum')->getJson('/api/sk6/signer-defaults');
        $defaultsRes->assertStatus(200);
        $defaults = $defaultsRes->json('data');
        $this->assertSame(['kaprodi', 'kkn', 'keamanan', 'baku_kabag', 'baku_aupk', 'idaroh_syuun', 'warek_1'], array_column($defaults, 'step_key'));
        $this->assertSame('Kepala Biro AUPK', $defaults[4]['title']);
        $this->assertSame('BAKU', $defaults[4]['short_label']);
        $this->assertSame('Idaroh Syuun', $defaults[5]['title']);
        $this->assertSame('Idaroh Syuun', $defaults[5]['short_label']);
        $this->assertSame('Wakil Rektor 1', $defaults[6]['title']);
        $this->assertSame('Dr. Muhamad Solehudin M.H.I.', $defaults[6]['signer_name']);

        // Internal timeline hides baku_kabag and displays 6 visible steps
        $timelineRes = $this->actingAs($user, 'sanctum')->getJson("/api/sk6/{$sk6->id}/signatures");
        $timelineRes->assertStatus(200);
        $steps = $timelineRes->json('data.steps');
        $this->assertSame(['kaprodi', 'kkn', 'keamanan', 'baku_aupk', 'idaroh_syuun', 'warek_1'], array_column($steps, 'step_key'));
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($steps, 'step_order'));
        $this->assertSame('Kepala Biro AUPK', $steps[3]['title']);
        $this->assertSame('BAKU', $steps[3]['short_label']);
        $this->assertSame('Idaroh Syuun', $steps[4]['title']);
        $this->assertSame('Idaroh Syuun', $steps[4]['short_label']);
        $this->assertSame('Wakil Rektor 1', $steps[5]['title']);
        $this->assertSame('Wakil Rektor 1', $steps[5]['short_label']);

        $cfgRes = $this->actingAs($user, 'sanctum')->getJson('/api/sk6/integration-config');
        $cfgRes->assertStatus(200);
        $cfgSteps = $cfgRes->json('data.step_keys');
        $this->assertSame(['kaprodi', 'kkn', 'keamanan', 'baku_kabag', 'baku_aupk', 'idaroh_syuun', 'warek_1'], array_column($cfgSteps, 'step_key'));
        $this->assertSame('Wakil Rektor 1', $cfgSteps[6]['title']);
    }

    public function test_tanggal_diberlakukan_filters_external_api_and_marks_legacy_rows_in_internal_table(): void
    {
        [$user, $prodi, $sk6Old] = $this->seedSk6Scenario();
        $sk6Old->update(['tanggal' => '2026-11-10']);

        $sk6New = SuratKeterangan6::create([
            'nama_mhs' => 'Ahmad Fauzi Baru',
            'nim' => '202285290001',
            'tanggal' => '2026-11-25',
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sk6Old->surat_keterangan_lulus_mata_kuliah_id,
            'surat_keterangan_administrasi_keuangan_id' => $sk6Old->surat_keterangan_administrasi_keuangan_id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sk6Old->surat_keterangan_tasma_kkn_ppl_id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $sk6Old->surat_keterangan_ujian_komprehensif_diniyah_id,
            'surat_keterangan_qismul_aman_id' => $sk6Old->surat_keterangan_qismul_aman_id,
        ]);

        // Set tanggal_diberlakukan = 2026-11-20 via internal config endpoint
        $saveCfg = $this->actingAs($user, 'sanctum')
            ->postJson('/api/sk6/integration-config', [
                'tanggal_diberlakukan' => '2026-11-20',
            ]);
        $saveCfg->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.has_effective_date_column', true)
            ->assertJsonPath('data.tanggal_diberlakukan', '2026-11-20');

        // Re-fetching integration-config via GET must persist tanggal_diberlakukan
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/sk6/integration-config')
            ->assertStatus(200)
            ->assertJsonPath('data.has_effective_date_column', true)
            ->assertJsonPath('data.tanggal_diberlakukan', '2026-11-20');

        $apiKey = $saveCfg->json('data.api_key');

        // Internal table index keeps both rows, marking pre-cutoff as is_timeline_active=false
        $internalIndex = $this->actingAs($user, 'sanctum')->getJson('/api/sk6');
        $internalIndex->assertStatus(200)
            ->assertJsonPath('integration_settings.tanggal_diberlakukan', '2026-11-20')
            ->assertJsonPath('data.total', 2);

        $rows = collect($internalIndex->json('data.data'))->keyBy('id');
        $this->assertFalse($rows[$sk6Old->id]['is_timeline_active']);
        $this->assertSame([], $rows[$sk6Old->id]['signatures']);
        $this->assertTrue($rows[$sk6New->id]['is_timeline_active']);
        $this->assertCount(6, $rows[$sk6New->id]['signatures']);

        // Internal confirm / downloadPdf on pre-cutoff row blocked (422)
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6Old->id}/signatures/keamanan/confirm")
            ->assertStatus(422);
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/sk6/download-pdf/{$sk6Old->id}")
            ->assertStatus(422);

        // External list ONLY exposes records >= 2026-11-20
        $extList = $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6');
        $extList->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6New->id);

        // External show / sign / revoke on pre-cutoff ID return 404
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson("/api/external/sk6/{$sk6Old->id}")
            ->assertStatus(404);
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6Old->id}/sign", ['step_key' => 'kaprodi'])
            ->assertStatus(404);
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6Old->id}/revoke", ['step_key' => 'kaprodi'])
            ->assertStatus(404);

        // by-nim returns active record (even if old & new share NIM)
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6/by-nim/202285290001')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $sk6New->id);

        // External /all list exposes ALL records (including pre-cutoff) with is_timeline_active flag
        $extAllList = $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6/all');
        $extAllList->assertStatus(200)
            ->assertJsonPath('integration_settings.tanggal_diberlakukan', '2026-11-20')
            ->assertJsonPath('data.total', 2);

        $extAllRows = collect($extAllList->json('data.items'))->keyBy('id');
        $this->assertFalse($extAllRows[$sk6Old->id]['is_timeline_active']);
        $this->assertSame('2026-11-20', $extAllRows[$sk6Old->id]['tanggal_diberlakukan']);
        $this->assertSame([], $extAllRows[$sk6Old->id]['steps']);
        $this->assertSame(0, $extAllRows[$sk6Old->id]['total_steps']);
        $this->assertFalse($extAllRows[$sk6Old->id]['is_completed']);

        $this->assertTrue($extAllRows[$sk6New->id]['is_timeline_active']);
        $this->assertSame('2026-11-20', $extAllRows[$sk6New->id]['tanggal_diberlakukan']);
        $this->assertCount(7, $extAllRows[$sk6New->id]['steps']);

        // External /all/{id} returns pre-cutoff record with is_timeline_active=false
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson("/api/external/sk6/all/{$sk6Old->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $sk6Old->id)
            ->assertJsonPath('data.is_timeline_active', false)
            ->assertJsonPath('data.tanggal_diberlakukan', '2026-11-20')
            ->assertJsonPath('data.steps', []);

        // NIM with only pre-cutoff record returns 404 on /by-nim, but 200 with flag on /all/by-nim
        $sk6New->update(['nim' => '202285290099']);
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6/by-nim/202285290001')
            ->assertStatus(404);
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6/all/by-nim/202285290001')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $sk6Old->id)
            ->assertJsonPath('data.is_timeline_active', false)
            ->assertJsonPath('data.steps', []);
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson('/api/external/sk6/by-nim/202285290001/sign', ['step_key' => 'kaprodi'])
            ->assertStatus(404);

        // Resetting tanggal_diberlakukan = null makes all records visible again
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/sk6/integration-config', ['tanggal_diberlakukan' => null])
            ->assertStatus(200)
            ->assertJsonPath('data.tanggal_diberlakukan', null);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 2);
    }

    public function test_idaroh_syuun_and_keamanan_expire_when_sk6_incomplete_and_can_resign(): void
    {
        Queue::fake();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01 10:00:00'));

        [$user, $prodi, $sk6] = $this->seedSk6Scenario();
        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id)->api_key;

        // Sign kaprodi (no expiry), keamanan (3 months), and idaroh_syuun (1 month)
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6->id}/sign", ['step_key' => 'kaprodi'])
            ->assertStatus(200);
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6->id}/sign", ['step_key' => 'keamanan'])
            ->assertStatus(200);
        $idarohRes = $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6->id}/sign", ['step_key' => 'idaroh_syuun'])
            ->assertStatus(200);

        $steps = collect($idarohRes->json('data.sk6.steps'))->keyBy('step_key');
        $this->assertNull($steps['kaprodi']['expires_at']);
        $this->assertNull($steps['kaprodi']['active_duration_months']);
        $this->assertSame(3, $steps['keamanan']['active_duration_months']);
        $this->assertSame(1, $steps['idaroh_syuun']['active_duration_months']);

        $keamananExpiresAt = \Carbon\Carbon::parse($steps['keamanan']['expires_at']);
        $idarohExpiresAt = \Carbon\Carbon::parse($steps['idaroh_syuun']['expires_at']);
        $this->assertSame('2027-03-01 10:00:00', $keamananExpiresAt->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-01 10:00:00', $idarohExpiresAt->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i:s'));

        $idarohToken = $steps['idaroh_syuun']['signature_token'];
        $keamananToken = $steps['keamanan']['signature_token'];

        // After 1 month + 1 minute: idaroh_syuun expires via lazy check, keamanan & kaprodi stay approved
        $this->travelTo(\Carbon\Carbon::parse('2027-01-01 10:01:00'));

        $listAfterOneMonth = $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6')
            ->assertStatus(200);
        $steps1 = collect($listAfterOneMonth->json('data.items.0.steps'))->keyBy('step_key');

        $this->assertTrue($steps1['kaprodi']['is_signed']);
        $this->assertTrue($steps1['keamanan']['is_signed']);
        $this->assertFalse($steps1['keamanan']['is_expired']);

        $this->assertSame('pending', $steps1['idaroh_syuun']['status']);
        $this->assertFalse($steps1['idaroh_syuun']['is_signed']);
        $this->assertTrue($steps1['idaroh_syuun']['is_expired']);
        $this->assertNotNull($steps1['idaroh_syuun']['last_expired_at']);
        $this->assertNull($steps1['idaroh_syuun']['signed_at']);

        // Verify JSON & Verify Page reflect expired status without QR
        $this->getJson("/api/sk6/verify/{$idarohToken}")
            ->assertStatus(404)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('is_expired', true);

        $this->get("/verify/sk6/{$idarohToken}")
            ->assertStatus(200)
            ->assertSee('Tanda Tangan QR Kadaluarsa')
            ->assertSee('Kadaluarsa');

        // After 3 months + 1 minute: keamanan also expires, blocking sequential step baku_kabag
        $this->travelTo(\Carbon\Carbon::parse('2027-03-01 10:01:00'));

        // Sign kkn first so kaprodi & kkn are approved, while keamanan is overdue
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6->id}/sign", ['step_key' => 'kkn'])
            ->assertStatus(200);

        // Attempting to sign baku_kabag with require_previous_approved must fail (422) because keamanan expired
        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$sk6->id}/sign", [
                'step_key' => 'baku_kabag',
                'require_previous_approved' => true,
            ])
            ->assertStatus(422);

        $timelineRes = $this->actingAs($user, 'sanctum')
            ->getJson("/api/sk6/{$sk6->id}/signatures")
            ->assertStatus(200);
        $tlSteps = collect($timelineRes->json('data.steps'))->keyBy('step_key');
        $this->assertFalse($tlSteps['keamanan']['is_signed']);
        $this->assertTrue($tlSteps['keamanan']['is_expired']);
        $this->assertArrayNotHasKey('qr_data_uri', $tlSteps['keamanan']);

        $this->getJson("/api/sk6/verify/{$keamananToken}")
            ->assertStatus(404)
            ->assertJsonPath('is_expired', true);

        // Re-signing keamanan clears is_expired and sets new 3-month expires_at
        $resigned = $this->actingAs($user, 'sanctum')
            ->postJson("/api/sk6/{$sk6->id}/signatures/keamanan/confirm")
            ->assertStatus(200);
        $resignedSteps = collect($resigned->json('data.steps'))->keyBy('step_key');
        $this->assertTrue($resignedSteps['keamanan']['is_signed']);
        $this->assertFalse($resignedSteps['keamanan']['is_expired']);
        $this->assertNull($resignedSteps['keamanan']['last_expired_at']);
        $this->assertArrayHasKey('qr_data_uri', $resignedSteps['keamanan']);

        $this->travelBack();
    }

    public function test_completed_sk6_never_expires_and_artisan_command_only_expires_incomplete(): void
    {
        Queue::fake();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01 10:00:00'));

        [$user, $prodi, $completedSk6] = $this->seedSk6Scenario();
        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id)->api_key;

        // Complete all 7 steps on $completedSk6
        foreach (['kaprodi', 'kkn', 'keamanan', 'baku_kabag', 'baku_aupk', 'idaroh_syuun', 'warek_1'] as $stepKey) {
            $this->withHeader('X-API-Key', $apiKey)
                ->postJson("/api/external/sk6/{$completedSk6->id}/sign", ['step_key' => $stepKey])
                ->assertStatus(200);
        }

        // Create a second incomplete SK6 with only idaroh_syuun signed
        $incompleteSk6 = SuratKeterangan6::create([
            'prodi_id' => $completedSk6->prodi_id,
            'surat_keterangan_lulus_mata_kuliah_id' => $completedSk6->surat_keterangan_lulus_mata_kuliah_id,
            'surat_keterangan_administrasi_keuangan_id' => $completedSk6->surat_keterangan_administrasi_keuangan_id,
            'surat_keterangan_tasma_kkn_ppl_id' => $completedSk6->surat_keterangan_tasma_kkn_ppl_id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $completedSk6->surat_keterangan_ujian_komprehensif_diniyah_id,
            'surat_keterangan_qismul_aman_id' => $completedSk6->surat_keterangan_qismul_aman_id,
            'nama_mhs' => 'Budi Santoso',
            'nim' => '202285290099',
            'tanggal' => '2026-12-01',
        ]);

        $this->withHeader('X-API-Key', $apiKey)
            ->postJson("/api/external/sk6/{$incompleteSk6->id}/sign", ['step_key' => 'idaroh_syuun'])
            ->assertStatus(200);

        // Travel 6 months into the future
        $this->travelTo(\Carbon\Carbon::parse('2027-06-01 10:00:00'));

        // Run artisan command directly (simulating daily scheduler)
        $this->artisan('sk6:expire-signatures')
            ->expectsOutputToContain('Total tanda tangan SK6 kadaluarsa yang direset: 1')
            ->assertExitCode(0);

        // Completed SK6 remains 100% approved & completed
        $completedRes = $this->withHeader('X-API-Key', $apiKey)
            ->getJson("/api/external/sk6/{$completedSk6->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.is_completed', true);
        $completedSteps = collect($completedRes->json('data.steps'))->keyBy('step_key');
        $this->assertTrue($completedSteps['idaroh_syuun']['is_signed']);
        $this->assertFalse($completedSteps['idaroh_syuun']['is_expired']);
        $this->assertTrue($completedSteps['keamanan']['is_signed']);
        $this->assertFalse($completedSteps['keamanan']['is_expired']);

        // Incomplete SK6's idaroh_syuun was expired
        $incompleteRes = $this->withHeader('X-API-Key', $apiKey)
            ->getJson("/api/external/sk6/{$incompleteSk6->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.is_completed', false);
        $incompleteSteps = collect($incompleteRes->json('data.steps'))->keyBy('step_key');
        $this->assertFalse($incompleteSteps['idaroh_syuun']['is_signed']);
        $this->assertTrue($incompleteSteps['idaroh_syuun']['is_expired']);

        $this->travelBack();
    }

    public function test_external_api_filters_sk6_by_created_at_single_date_and_date_range(): void
    {
        [$user, $prodi, $sk6A] = $this->seedSk6Scenario();
        $apiKey = IntegrationApiKey::getOrCreateDefault($user->id)->api_key;

        $sk6B = SuratKeterangan6::create([
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sk6A->surat_keterangan_lulus_mata_kuliah_id,
            'surat_keterangan_administrasi_keuangan_id' => $sk6A->surat_keterangan_administrasi_keuangan_id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sk6A->surat_keterangan_tasma_kkn_ppl_id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $sk6A->surat_keterangan_ujian_komprehensif_diniyah_id,
            'surat_keterangan_qismul_aman_id' => $sk6A->surat_keterangan_qismul_aman_id,
            'nama_mhs' => 'Mahasiswa Dua',
            'nim' => '202285290002',
            'tanggal' => '2026-12-01', // intentionally differs from created_at to prove created_at is used
        ]);

        $sk6C = SuratKeterangan6::create([
            'prodi_id' => $prodi->id,
            'surat_keterangan_lulus_mata_kuliah_id' => $sk6A->surat_keterangan_lulus_mata_kuliah_id,
            'surat_keterangan_administrasi_keuangan_id' => $sk6A->surat_keterangan_administrasi_keuangan_id,
            'surat_keterangan_tasma_kkn_ppl_id' => $sk6A->surat_keterangan_tasma_kkn_ppl_id,
            'surat_keterangan_ujian_komprehensif_diniyah_id' => $sk6A->surat_keterangan_ujian_komprehensif_diniyah_id,
            'surat_keterangan_qismul_aman_id' => $sk6A->surat_keterangan_qismul_aman_id,
            'nama_mhs' => 'Mahasiswa Tiga',
            'nim' => '202285290003',
            'tanggal' => '2026-12-01',
        ]);

        // Update created_at distinctly for each row
        \Illuminate\Support\Facades\DB::table('surat_keterangan_6')
            ->where('id', $sk6A->id)
            ->update(['tanggal' => '2026-12-05', 'created_at' => '2026-12-01 08:15:00', 'updated_at' => '2026-12-01 08:15:00']);
        \Illuminate\Support\Facades\DB::table('surat_keterangan_6')
            ->where('id', $sk6B->id)
            ->update(['created_at' => '2026-12-05 14:30:00', 'updated_at' => '2026-12-05 14:30:00']);
        \Illuminate\Support\Facades\DB::table('surat_keterangan_6')
            ->where('id', $sk6C->id)
            ->update(['created_at' => '2026-12-10 23:59:59', 'updated_at' => '2026-12-10 23:59:59']);

        // Single date via `tanggal`
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?tanggal=2026-12-05')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6B->id);

        // Single date via `date` alias
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?date=2026-12-01')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        // Date range via `tanggal_awal` & `tanggal_akhir`
        $rangeRes = $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?tanggal_awal=2026-12-01&tanggal_akhir=2026-12-05')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 2);
        $this->assertSame([$sk6B->id, $sk6A->id], array_column($rangeRes->json('data.items'), 'id'));

        // Date range via `start_date` & `end_date` aliases
        $aliasRangeRes = $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?start_date=2026-12-05&end_date=2026-12-10')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 2);
        $this->assertSame([$sk6C->id, $sk6B->id], array_column($aliasRangeRes->json('data.items'), 'id'));

        // Open-ended range: `date_from` only and `date_to` only
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?date_from=2026-12-10')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6C->id);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?date_to=2026-12-01')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $sk6A->id);

        // Validation errors return 422
        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?tanggal=2026-02-30')
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?tanggal_awal=2026-12-10&tanggal_akhir=2026-12-01')
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        $this->withHeader('X-API-Key', $apiKey)
            ->getJson('/api/external/sk6?tanggal=2026-12-05&tanggal_awal=2026-12-01')
            ->assertStatus(422)
            ->assertJsonPath('status', false);
    }
}
