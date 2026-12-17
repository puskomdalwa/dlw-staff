<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\IntegrationApiKey;
use App\Models\Sk6Signature;
use App\Models\SuratKeterangan6;
use App\Services\SignatureStepFilter;
use App\Services\Sk6SignatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class Sk6SignatureController extends Controller
{
    private const STEP_RULE = 'required|in:kaprodi,kkn,keamanan,baku_kabag,baku_aupk,idaroh_syuun,warek_1';
    private const STEP_ITEM_RULE = 'string|in:kaprodi,kkn,keamanan,baku_kabag,baku_aupk,idaroh_syuun,warek_1';

    public function __construct(private Sk6SignatureService $signatureService)
    {
    }

    /**
     * Internal UI: Get 6-step signature timeline for an SK6 record.
     */
    public function timeline($id)
    {
        $sk6 = SuratKeterangan6::with(['prodi', 'skLulusMk', 'skAdminKeuangan', 'skTasmaKknPpl', 'skUjianKomprehensifDiniyah', 'skQismulAman'])->find($id);
        if (!$sk6) {
            return response()->json([
                'status' => false,
                'message' => 'Data SK6 tidak ditemukan',
            ], 404);
        }

        $effectiveDate = $this->signatureService->getEffectiveDate();
        $effectiveDateFormatted = $this->signatureService->getEffectiveDateFormatted($effectiveDate);
        $isTimelineActive = $this->signatureService->isTimelineActive($sk6, $effectiveDate);
        if ($isTimelineActive) {
            $this->signatureService->expireOverdueSignatures($sk6->id);
        }
        $steps = $isTimelineActive ? $this->signatureService->formatTimeline($sk6, true, false, false) : [];
        $signedCount = collect($steps)->where('status', 'approved')->count();

        return response()->json([
            'status' => true,
            'data' => [
                'sk6' => [
                    'id' => $sk6->id,
                    'nama_mhs' => $sk6->nama_mhs,
                    'nim' => $sk6->nim,
                    'prodi_id' => $sk6->prodi_id,
                    'prodi_nama' => $sk6->prodi?->nama,
                    'tanggal' => $sk6->tanggal,
                    'record_date' => $this->signatureService->getRecordEffectiveDate($sk6),
                    'is_timeline_active' => $isTimelineActive,
                    'tanggal_diberlakukan' => $effectiveDate,
                    'tanggal_diberlakukan_formatted' => $effectiveDateFormatted,
                    'signed_count' => $signedCount,
                    'total_steps' => count($steps),
                    'is_completed' => $isTimelineActive ? $this->signatureService->isCompleted($sk6, false) : false,
                ],
                'steps' => $steps,
            ],
            'message' => $isTimelineActive
                ? 'Timeline TTD SK6 berhasil diambil'
                : 'Data SK6 ini berada sebelum tanggal diberlakukan timeline TTD QR',
        ]);
    }

    /**
     * Internal UI: Confirm/sign a step directly from staff web app.
     */
    public function confirm(Request $request, $id, string $stepKey)
    {
        if (!$this->signatureService->isStaffSignableStep($stepKey)) {
            return response()->json([
                'status' => false,
                'message' => 'Tahap ini hanya dapat ditandatangani melalui website pihak terkait (eksternal).',
            ], 403);
        }

        $sk6 = SuratKeterangan6::find($id);
        if (!$sk6) {
            return response()->json([
                'status' => false,
                'message' => 'Data SK6 tidak ditemukan',
            ], 404);
        }

        $effectiveDate = $this->signatureService->getEffectiveDate();
        if (!$this->signatureService->isTimelineActive($sk6, $effectiveDate)) {
            $formatted = $this->signatureService->getEffectiveDateFormatted($effectiveDate) ?? $effectiveDate;
            return response()->json([
                'status' => false,
                'message' => "Data SK6 ini berada sebelum tanggal diberlakukan timeline ({$formatted}).",
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'signer_name' => 'nullable|string|max:255',
            'signer_nidn' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $this->signatureService->confirmStep($sk6, $stepKey, [
                'signer_name' => $request->input('signer_name'),
                'signer_nidn' => $request->input('signer_nidn'),
                'notes' => $request->input('notes'),
                'source' => 'web_staff',
                'user_id' => Auth::id(),
            ]);

            $freshSk6 = $sk6->fresh();
            $steps = $this->signatureService->formatTimeline($freshSk6, true, false, false);
            $signedCount = collect($steps)->where('status', 'approved')->count();

            return response()->json([
                'status' => true,
                'data' => [
                    'steps' => $steps,
                    'signed_count' => $signedCount,
                    'total_steps' => count($steps),
                    'is_completed' => $this->signatureService->isCompleted($freshSk6, false),
                ],
                'message' => 'Konfirmasi TTD QR berhasil disimpan',
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Internal UI: Revoke a step confirmation back to pending.
     */
    public function revoke($id, string $stepKey)
    {
        if (!$this->signatureService->isStaffSignableStep($stepKey)) {
            return response()->json([
                'status' => false,
                'message' => 'Tahap ini hanya dapat dibatalkan melalui website pihak terkait (eksternal).',
            ], 403);
        }

        $sk6 = SuratKeterangan6::find($id);
        if (!$sk6) {
            return response()->json([
                'status' => false,
                'message' => 'Data SK6 tidak ditemukan',
            ], 404);
        }

        $effectiveDate = $this->signatureService->getEffectiveDate();
        if (!$this->signatureService->isTimelineActive($sk6, $effectiveDate)) {
            $formatted = $this->signatureService->getEffectiveDateFormatted($effectiveDate) ?? $effectiveDate;
            return response()->json([
                'status' => false,
                'message' => "Data SK6 ini berada sebelum tanggal diberlakukan timeline ({$formatted}).",
            ], 422);
        }

        try {
            $this->signatureService->revokeStep($sk6, $stepKey);
            $freshSk6 = $sk6->fresh();
            $steps = $this->signatureService->formatTimeline($freshSk6, true, false, false);
            $signedCount = collect($steps)->where('status', 'approved')->count();

            return response()->json([
                'status' => true,
                'data' => [
                    'steps' => $steps,
                    'signed_count' => $signedCount,
                    'total_steps' => count($steps),
                    'is_completed' => $this->signatureService->isCompleted($freshSk6, false),
                ],
                'message' => 'Konfirmasi TTD berhasil dibatalkan',
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Internal UI: Get Base URL & API Key configuration for external integration.
     */
    public function integrationConfig(Request $request)
    {
        $record = IntegrationApiKey::getOrCreateDefault(Auth::id());

        return response()->json([
            'status' => true,
            'data' => $this->formatIntegrationConfigData($record),
            'message' => 'Konfigurasi integrasi API SK6 berhasil diambil',
        ]);
    }

    /**
     * Internal UI: Update integration settings (such as tanggal_diberlakukan) for SK6.
     */
    public function updateIntegrationConfig(Request $request)
    {
        if (!Schema::hasColumn('integration_api_keys', 'tanggal_diberlakukan')) {
            return response()->json([
                'status' => false,
                'message' => 'Kolom tanggal_diberlakukan belum ada di database. Jalankan: php artisan migrate --path=database/migrations/update-start-timeline',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'tanggal_diberlakukan' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Format tanggal diberlakukan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $record = IntegrationApiKey::getOrCreateDefault(Auth::id());
        $effectiveDate = $request->filled('tanggal_diberlakukan')
            ? SignatureStepFilter::normalizeDateString($request->input('tanggal_diberlakukan'))
            : null;

        $record->forceFill([
            'tanggal_diberlakukan' => $effectiveDate,
        ])->save();

        return response()->json([
            'status' => true,
            'data' => $this->formatIntegrationConfigData($record->fresh()),
            'message' => $effectiveDate
                ? 'Tanggal diberlakukan timeline & API SK6 berhasil disimpan.'
                : 'Pembatasan tanggal diberlakukan SK6 direset (semua data aktif).',
        ]);
    }

    private function formatIntegrationConfigData(IntegrationApiKey $record): array
    {
        $hasColumn = Schema::hasColumn('integration_api_keys', 'tanggal_diberlakukan');
        $effectiveDate = $hasColumn
            ? SignatureStepFilter::normalizeDateString($record->tanggal_diberlakukan)
            : null;

        return [
            'base_url' => url('/api/external/sk6'),
            'verify_base_url' => url('/verify/sk6'),
            'api_key' => $record->api_key,
            'is_active' => $record->is_active,
            'has_effective_date_column' => $hasColumn,
            'tanggal_diberlakukan' => $effectiveDate,
            'tanggal_diberlakukan_formatted' => $this->signatureService->getEffectiveDateFormatted($effectiveDate),
            'last_used_at' => $record->last_used_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
            'step_keys' => [
                ['step_order' => 1, 'step_key' => 'kaprodi', 'title' => 'Ketua Program Studi ({Prodi})'],
                ['step_order' => 2, 'step_key' => 'kkn', 'title' => 'Ketua TASMA, KKN & PPL'],
                ['step_order' => 3, 'step_key' => 'keamanan', 'title' => 'Ketua Qismul Aman'],
                ['step_order' => 4, 'step_key' => 'baku_kabag', 'title' => 'Kabag BAKU'],
                ['step_order' => 5, 'step_key' => 'baku_aupk', 'title' => 'Kepala Biro AUPK'],
                ['step_order' => 6, 'step_key' => 'idaroh_syuun', 'title' => 'Idaroh Syuun (Tanpa Surat)'],
                ['step_order' => 7, 'step_key' => 'warek_1', 'title' => 'Wakil Rektor 1'],
            ],
        ];
    }

    /**
     * Internal UI: Regenerate API Key for external integration.
     */
    public function regenerateApiKey()
    {
        $record = IntegrationApiKey::getOrCreateDefault(Auth::id());
        $record->update([
            'api_key' => IntegrationApiKey::generateKey(),
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'status' => true,
            'data' => [
                'base_url' => url('/api/external/sk6'),
                'verify_base_url' => url('/verify/sk6'),
                'api_key' => $record->api_key,
                'is_active' => $record->is_active,
                'updated_at' => $record->updated_at?->toIso8601String(),
            ],
            'message' => 'API Key berhasil digenerate ulang',
        ]);
    }

    /**
     * Internal UI: Get module-level default signers for all 5 SK6 steps.
     */
    public function getSignerDefaults()
    {
        return response()->json([
            'status' => true,
            'data' => $this->signatureService->getSignerDefaults(),
            'message' => 'Default penandatangan SK6 berhasil diambil',
        ]);
    }

    /**
     * Internal UI: Update module-level default signers for SK6 and optionally apply to existing records.
     */
    public function updateSignerDefaults(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'steps' => 'required|array|min:1',
            'steps.*.step_key' => self::STEP_RULE,
            'steps.*.title' => 'required|string|max:255',
            'steps.*.signer_name' => 'nullable|string|max:255',
            'steps.*.signer_nidn' => 'nullable|string|max:100',
            'apply_to_existing' => 'sometimes|boolean',
            'apply_scope' => 'sometimes|in:all,pending',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $result = $this->signatureService->updateSignerDefaults(
            $request->input('steps'),
            $request->boolean('apply_to_existing', true),
            $request->input('apply_scope', 'all'),
            Auth::id()
        );

        return response()->json([
            'status' => true,
            'data' => $result,
            'message' => $result['applied_to_existing']
                ? "Default penandatangan SK6 disimpan dan diterapkan ke {$result['affected_signatures']} tahap tanda tangan."
                : 'Default penandatangan SK6 berhasil disimpan untuk data baru berikutnya.',
        ]);
    }

    /**
     * External API: List SK6 records with signature progress (only active effective-date records).
     */
    public function externalIndex(Request $request)
    {
        return $this->buildExternalIndexResponse($request, true);
    }

    /**
     * External API: List ALL SK6 records (including pre-effective-date) with timeline status flags.
     */
    public function externalIndexAll(Request $request)
    {
        return $this->buildExternalIndexResponse($request, false);
    }

    /**
     * External API: Show single SK6 by ID with full timeline (only active effective-date records).
     */
    public function externalShow($id)
    {
        return $this->buildExternalShowResponse($id, true);
    }

    /**
     * External API: Show single SK6 by ID (including pre-effective-date) with timeline status flags.
     */
    public function externalShowAll($id)
    {
        return $this->buildExternalShowResponse($id, false);
    }

    /**
     * External API: Show latest SK6 by student NIM (only active effective-date records).
     */
    public function externalShowByNim(string $nim)
    {
        return $this->buildExternalShowByNimResponse($nim, true);
    }

    /**
     * External API: Show latest SK6 by student NIM (including pre-effective-date) with timeline status flags.
     */
    public function externalShowByNimAll(string $nim)
    {
        return $this->buildExternalShowByNimResponse($nim, false);
    }

    private function buildExternalIndexResponse(Request $request, bool $onlyEffective)
    {
        $this->signatureService->expireOverdueSignatures();

        $effectiveDate = $this->signatureService->getEffectiveDate();
        $effectiveDateFormatted = $onlyEffective
            ? null
            : $this->signatureService->getEffectiveDateFormatted($effectiveDate);

        $query = SuratKeterangan6::with(['prodi', 'skLulusMk', 'skAdminKeuangan', 'skTasmaKknPpl', 'skUjianKomprehensifDiniyah', 'skQismulAman'])
            ->orderByDesc('id');

        if ($onlyEffective) {
            SignatureStepFilter::applyEffectiveDateFilter(
                $query,
                $effectiveDate,
                'tanggal',
                'created_at'
            );
        }

        if ($request->filled('nim')) {
            $query->where('nim', $request->input('nim'));
        }
        if ($request->filled('prodi_id')) {
            $query->where('prodi_id', $request->input('prodi_id'));
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('nim', 'like', "%{$search}%")
                    ->orWhere('nama_mhs', 'like', "%{$search}%");
            });
        }

        try {
            $gender = SignatureStepFilter::resolveGenderFilter($request);
            if ($gender !== null) {
                $query->whereHas('skLulusMk', function ($q) use ($gender) {
                    $q->where('jenis_kelamin', $gender);
                });
            }

            SignatureStepFilter::applyExternalListFilters($query, $request, Sk6SignatureService::STEP_ORDER);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $limit = min(max((int) $request->input('limit', 15), 1), 100);
        $paginated = $query->paginate($limit);

        $rows = $paginated->getCollection()->map(function (SuratKeterangan6 $sk6) use ($onlyEffective, $effectiveDate, $effectiveDateFormatted) {
            return $this->formatExternalItem($sk6, false, false, !$onlyEffective, $effectiveDate, $effectiveDateFormatted);
        });

        $payload = [
            'status' => true,
            'data' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'items' => $rows,
            ],
            'message' => 'Daftar SK6 berhasil diambil',
        ];

        if (!$onlyEffective) {
            $payload['integration_settings'] = [
                'tanggal_diberlakukan' => $effectiveDate,
                'tanggal_diberlakukan_formatted' => $effectiveDateFormatted,
            ];
        }

        return response()->json($payload);
    }

    private function buildExternalShowResponse($id, bool $onlyEffective)
    {
        $sk6 = SuratKeterangan6::with(['prodi', 'skLulusMk', 'skAdminKeuangan', 'skTasmaKknPpl', 'skUjianKomprehensifDiniyah', 'skQismulAman'])->find($id);
        if (!$sk6 || ($onlyEffective && !$this->signatureService->isTimelineActive($sk6))) {
            return response()->json([
                'status' => false,
                'message' => 'Data SK6 tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->formatExternalItem($sk6, true, true, !$onlyEffective),
            'message' => 'Detail SK6 berhasil diambil',
        ]);
    }

    private function buildExternalShowByNimResponse(string $nim, bool $onlyEffective)
    {
        $query = SuratKeterangan6::with(['prodi', 'skLulusMk', 'skAdminKeuangan', 'skTasmaKknPpl', 'skUjianKomprehensifDiniyah', 'skQismulAman'])
            ->where('nim', $nim);

        if ($onlyEffective) {
            SignatureStepFilter::applyEffectiveDateFilter(
                $query,
                $this->signatureService->getEffectiveDate(),
                'tanggal',
                'created_at'
            );
        }

        $sk6 = $query->orderByDesc('id')->first();

        if (!$sk6) {
            return response()->json([
                'status' => false,
                'message' => "Data SK6 untuk NIM '{$nim}' tidak ditemukan",
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->formatExternalItem($sk6, true, true, !$onlyEffective),
            'message' => 'Detail SK6 berhasil diambil',
        ]);
    }

    /**
     * External API: Confirm/sign a step by SK6 ID.
     */
    public function externalSign(Request $request, $id)
    {
        $sk6 = SuratKeterangan6::find($id);
        if (!$sk6 || !$this->signatureService->isTimelineActive($sk6)) {
            return response()->json([
                'status' => false,
                'message' => 'Data SK6 tidak ditemukan',
            ], 404);
        }

        return $this->handleExternalSign($request, $sk6);
    }

    /**
     * External API: Confirm/sign a step by student NIM (uses latest SK6 for NIM).
     */
    public function externalSignByNim(Request $request, string $nim)
    {
        $query = SuratKeterangan6::where('nim', $nim);
        SignatureStepFilter::applyEffectiveDateFilter(
            $query,
            $this->signatureService->getEffectiveDate(),
            'tanggal',
            'created_at'
        );
        $sk6 = $query->orderByDesc('id')->first();

        if (!$sk6) {
            return response()->json([
                'status' => false,
                'message' => "Data SK6 untuk NIM '{$nim}' tidak ditemukan",
            ], 404);
        }

        return $this->handleExternalSign($request, $sk6);
    }

    /**
     * External API: Revoke a step confirmation by SK6 ID.
     */
    public function externalRevoke(Request $request, $id)
    {
        $sk6 = SuratKeterangan6::find($id);
        if (!$sk6 || !$this->signatureService->isTimelineActive($sk6)) {
            return response()->json([
                'status' => false,
                'message' => 'Data SK6 tidak ditemukan',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'step_key' => self::STEP_RULE,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $this->signatureService->revokeStep($sk6, $request->input('step_key'));

        return response()->json([
            'status' => true,
            'data' => $this->formatExternalItem($sk6->fresh(), true, false),
            'message' => 'Konfirmasi TTD berhasil dibatalkan',
        ]);
    }

    /**
     * Public API: Verify QR token as JSON.
     */
    public function verifyJson(string $token)
    {
        $sig = Sk6Signature::with(['suratKeterangan6.prodi', 'suratKeterangan6.skLulusMk'])
            ->where('signature_token', $token)
            ->first();

        if ($sig) {
            $this->signatureService->expireOverdueSignatures($sig->surat_keterangan_6_id);
            $sig->refresh();
        }

        if (!$sig || $sig->status !== 'approved') {
            $isExpired = $sig && $sig->status === 'pending' && $sig->last_expired_at !== null;
            return response()->json([
                'status' => false,
                'verified' => false,
                'is_expired' => $isExpired,
                'last_expired_at' => $sig?->last_expired_at?->toIso8601String(),
                'message' => $isExpired
                    ? 'Tanda tangan QR telah kadaluarsa. Mahasiswa wajib menghadap kembali.'
                    : 'Tanda tangan QR tidak ditemukan atau belum terkonfirmasi.',
            ], 404);
        }

        $sk6 = $sig->suratKeterangan6;
        $isCompleted = $sk6 ? $this->signatureService->isCompleted($sk6, false) : false;
        return response()->json([
            'status' => true,
            'verified' => true,
            'is_expired' => false,
            'data' => [
                'nama_mhs' => $sk6?->nama_mhs,
                'nim' => $sk6?->nim,
                'prodi' => $sk6?->prodi?->nama,
                'step_key' => $sig->step_key,
                'title' => $sig->title,
                'signer_name' => $sig->signer_name,
                'signer_nidn' => $sig->signer_nidn,
                'signed_at' => $sig->signed_at?->toIso8601String(),
                'expires_at' => (!$isCompleted && $sig->expires_at) ? $sig->expires_at->toIso8601String() : null,
                'signed_by_source' => $sig->signed_by_source,
            ],
            'message' => 'Tanda tangan QR sah dan terverifikasi.',
        ]);
    }

    /**
     * Public Web Page: Verify QR token when scanned via phone camera.
     */
    public function verifyPage(string $token)
    {
        $sig = Sk6Signature::with([
            'suratKeterangan6.prodi',
            'suratKeterangan6.skLulusMk',
            'suratKeterangan6.skAdminKeuangan',
            'suratKeterangan6.skTasmaKknPpl',
            'suratKeterangan6.skUjianKomprehensifDiniyah',
            'suratKeterangan6.skQismulAman',
        ])->where('signature_token', $token)->first();

        if ($sig) {
            $this->signatureService->expireOverdueSignatures($sig->surat_keterangan_6_id);
            $sig->refresh();
        }

        $timeline = $sig && $sig->suratKeterangan6
            ? $this->signatureService->formatTimeline($sig->suratKeterangan6, false, false, false)
            : [];
        $isCompleted = $sig && $sig->suratKeterangan6
            ? $this->signatureService->isCompleted($sig->suratKeterangan6, false)
            : false;

        return response()->view('verify.sk6', [
            'signature' => $sig,
            'sk6' => $sig?->suratKeterangan6,
            'timeline' => $timeline,
            'isCompleted' => $isCompleted,
        ]);
    }

    private function handleExternalSign(Request $request, SuratKeterangan6 $sk6)
    {
        $validator = Validator::make($request->all(), [
            'step_key' => self::STEP_RULE,
            'signer_name' => 'nullable|string|max:255',
            'signer_nidn' => 'nullable|string|max:100',
            'title' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
            'require_previous_approved' => 'sometimes|boolean',
            'required_steps' => 'sometimes|array',
            'required_steps.*' => self::STEP_ITEM_RULE,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $source = $request->input('source') ?: ('api:' . $request->input('step_key'));
        try {
            $step = $this->signatureService->confirmStep($sk6, $request->input('step_key'), [
                'signer_name' => $request->input('signer_name'),
                'signer_nidn' => $request->input('signer_nidn'),
                'title' => $request->input('title'),
                'notes' => $request->input('notes'),
                'source' => $source,
                'require_previous_approved' => $request->boolean('require_previous_approved', false),
                'required_steps' => $request->input('required_steps', []),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => true,
            'data' => [
                'signed_step' => [
                    'step_order' => $step->step_order,
                    'step_key' => $step->step_key,
                    'title' => $step->title,
                    'signer_name' => $step->signer_name,
                    'signer_nidn' => $step->signer_nidn,
                    'status' => $step->status,
                    'signed_at' => $step->signed_at?->toIso8601String(),
                    'expires_at' => $step->expires_at?->toIso8601String(),
                    'signed_by_source' => $step->signed_by_source,
                    'verify_url' => url('/verify/sk6/' . $step->signature_token),
                ],
                'sk6' => $this->formatExternalItem($sk6->fresh(), true, false),
            ],
            'message' => "TTD QR untuk step '{$step->step_key}' berhasil dikonfirmasi",
        ]);
    }

    private function formatExternalItem(
        SuratKeterangan6 $sk6,
        bool $withQr = false,
        bool $checkExpiry = true,
        bool $withTimelineFlags = false,
        ?string $effectiveDate = null,
        ?string $effectiveDateFormatted = null
    ): array {
        $isTimelineActive = true;
        if ($withTimelineFlags) {
            $effectiveDate = func_num_args() >= 5 ? $effectiveDate : $this->signatureService->getEffectiveDate();
            $effectiveDateFormatted = func_num_args() >= 6
                ? $effectiveDateFormatted
                : $this->signatureService->getEffectiveDateFormatted($effectiveDate);
            $isTimelineActive = $this->signatureService->isTimelineActive($sk6, $effectiveDate);
        }

        $steps = $isTimelineActive ? $this->signatureService->formatTimeline($sk6, $withQr, true, $checkExpiry) : [];
        $signedCount = collect($steps)->where('status', 'approved')->count();

        $item = [
            'id' => $sk6->id,
            'nama_mhs' => $sk6->nama_mhs,
            'nim' => $sk6->nim,
            'prodi_id' => $sk6->prodi_id,
            'prodi_nama' => $sk6->prodi?->nama,
            'jenis_kelamin' => $sk6->skLulusMk?->jenis_kelamin,
            'tanggal' => $sk6->tanggal,
            'created_at' => $sk6->created_at?->toIso8601String(),
            'nomor_surat' => [
                'sklmk' => $sk6->skLulusMk?->nomor_surat,
                'skak' => $sk6->skAdminKeuangan?->nomor_surat,
                'sktkp' => $sk6->skTasmaKknPpl?->nomor_surat,
                'skukd' => $sk6->skUjianKomprehensifDiniyah?->nomor_surat,
                'skqa' => $sk6->skQismulAman?->nomor_surat,
            ],
            'drive_link' => $sk6->drive_link,
            'signed_drive_link' => $sk6->signed_drive_link,
            'signed_count' => $signedCount,
            'total_steps' => count($steps),
            'is_completed' => $isTimelineActive && $signedCount === count($steps),
            'steps' => $steps,
        ];

        if ($withTimelineFlags) {
            $item['record_date'] = $this->signatureService->getRecordEffectiveDate($sk6);
            $item['is_timeline_active'] = $isTimelineActive;
            $item['tanggal_diberlakukan'] = $effectiveDate;
            $item['tanggal_diberlakukan_formatted'] = $effectiveDateFormatted;
        }

        return $item;
    }
}
