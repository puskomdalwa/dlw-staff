<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FormPengambilanIjazah;
use App\Models\IntegrationApiKey;
use App\Models\PengambilanIjazahSignature;
use App\Services\PengambilanIjazahSignatureService;
use App\Services\SignatureStepFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class PengambilanIjazahSignatureController extends Controller
{
    private const SERVICE_KEY = 'pengambilan_ijazah_external';
    private const SERVICE_NAME = 'Form Pengambilan Ijazah External Integration';
    private const KEY_PREFIX = 'pij_';
    private const STEP_RULE = 'required|in:keuangan_pondok,baku_kabag,baku_aupk,baak,warek_1';
    private const STEP_ITEM_RULE = 'string|in:keuangan_pondok,baku_kabag,baku_aupk,baak,warek_1';

    public function __construct(private PengambilanIjazahSignatureService $signatureService)
    {
    }

    /**
     * Internal UI: Get 4-step signature timeline for a FormPengambilanIjazah record.
     */
    public function timeline($id)
    {
        $form = FormPengambilanIjazah::find($id);
        if (!$form) {
            return response()->json([
                'status' => false,
                'message' => 'Data Form Pengambilan Ijazah tidak ditemukan',
            ], 404);
        }

        $effectiveDate = $this->signatureService->getEffectiveDate();
        $effectiveDateFormatted = $this->signatureService->getEffectiveDateFormatted($effectiveDate);
        $isTimelineActive = $this->signatureService->isTimelineActive($form, $effectiveDate);
        $steps = $isTimelineActive ? $this->signatureService->formatTimeline($form, true, false) : [];
        $signedCount = collect($steps)->where('status', 'approved')->count();

        return response()->json([
            'status' => true,
            'data' => [
                'form' => [
                    'id' => $form->id,
                    'nama_mhs' => $form->nama_mhs,
                    'nim' => $form->nim,
                    'prodi' => $form->prodi,
                    'jenis_kelamin' => $form->jenis_kelamin,
                    'tanggal_sidang' => $form->tanggal_sidang,
                    'record_date' => $this->signatureService->getRecordEffectiveDate($form),
                    'is_timeline_active' => $isTimelineActive,
                    'tanggal_diberlakukan' => $effectiveDate,
                    'tanggal_diberlakukan_formatted' => $effectiveDateFormatted,
                    'signed_count' => $signedCount,
                    'total_steps' => count($steps),
                    'is_completed' => $isTimelineActive ? $this->signatureService->isCompleted($form) : false,
                    'drive_link' => $form->drive_link,
                    'signed_drive_link' => $form->signed_drive_link,
                ],
                'steps' => $steps,
            ],
            'message' => $isTimelineActive
                ? 'Timeline TTD Form Pengambilan Ijazah berhasil diambil'
                : 'Data Form Pengambilan Ijazah ini berada sebelum tanggal diberlakukan timeline TTD QR',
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

        $form = FormPengambilanIjazah::find($id);
        if (!$form) {
            return response()->json([
                'status' => false,
                'message' => 'Data Form Pengambilan Ijazah tidak ditemukan',
            ], 404);
        }

        $effectiveDate = $this->signatureService->getEffectiveDate();
        if (!$this->signatureService->isTimelineActive($form, $effectiveDate)) {
            $formatted = $this->signatureService->getEffectiveDateFormatted($effectiveDate) ?? $effectiveDate;
            return response()->json([
                'status' => false,
                'message' => "Data Form Pengambilan Ijazah ini berada sebelum tanggal diberlakukan timeline ({$formatted}).",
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
            $this->signatureService->confirmStep($form, $stepKey, [
                'signer_name' => $request->input('signer_name'),
                'signer_nidn' => $request->input('signer_nidn'),
                'notes' => $request->input('notes'),
                'source' => 'web_staff',
                'user_id' => Auth::id(),
            ]);

            $fresh = $form->fresh();
            $steps = $this->signatureService->formatTimeline($fresh, true, false);
            $signedCount = collect($steps)->where('status', 'approved')->count();

            return response()->json([
                'status' => true,
                'data' => [
                    'steps' => $steps,
                    'signed_count' => $signedCount,
                    'total_steps' => count($steps),
                    'is_completed' => $this->signatureService->isCompleted($fresh),
                    'drive_link' => $fresh->drive_link,
                    'signed_drive_link' => $fresh->signed_drive_link,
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

        $form = FormPengambilanIjazah::find($id);
        if (!$form) {
            return response()->json([
                'status' => false,
                'message' => 'Data Form Pengambilan Ijazah tidak ditemukan',
            ], 404);
        }

        $effectiveDate = $this->signatureService->getEffectiveDate();
        if (!$this->signatureService->isTimelineActive($form, $effectiveDate)) {
            $formatted = $this->signatureService->getEffectiveDateFormatted($effectiveDate) ?? $effectiveDate;
            return response()->json([
                'status' => false,
                'message' => "Data Form Pengambilan Ijazah ini berada sebelum tanggal diberlakukan timeline ({$formatted}).",
            ], 422);
        }

        try {
            $this->signatureService->revokeStep($form, $stepKey);
            $fresh = $form->fresh();
            $steps = $this->signatureService->formatTimeline($fresh, true, false);
            $signedCount = collect($steps)->where('status', 'approved')->count();

            return response()->json([
                'status' => true,
                'data' => [
                    'steps' => $steps,
                    'signed_count' => $signedCount,
                    'total_steps' => count($steps),
                    'is_completed' => $this->signatureService->isCompleted($fresh),
                    'drive_link' => $fresh->drive_link,
                    'signed_drive_link' => $fresh->signed_drive_link,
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
    public function integrationConfig()
    {
        $record = IntegrationApiKey::getOrCreateForService(
            self::SERVICE_KEY,
            self::SERVICE_NAME,
            self::KEY_PREFIX,
            Auth::id()
        );

        return response()->json([
            'status' => true,
            'data' => $this->formatIntegrationConfigData($record),
            'message' => 'Konfigurasi integrasi API Form Pengambilan Ijazah berhasil diambil',
        ]);
    }

    /**
     * Internal UI: Update integration settings (such as tanggal_diberlakukan) for Form Pengambilan Ijazah.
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

        $record = IntegrationApiKey::getOrCreateForService(
            self::SERVICE_KEY,
            self::SERVICE_NAME,
            self::KEY_PREFIX,
            Auth::id()
        );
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
                ? 'Tanggal diberlakukan timeline & API Form Pengambilan Ijazah berhasil disimpan.'
                : 'Pembatasan tanggal diberlakukan Form Pengambilan Ijazah direset (semua data aktif).',
        ]);
    }

    private function formatIntegrationConfigData(IntegrationApiKey $record): array
    {
        $hasColumn = Schema::hasColumn('integration_api_keys', 'tanggal_diberlakukan');
        $effectiveDate = $hasColumn
            ? SignatureStepFilter::normalizeDateString($record->tanggal_diberlakukan)
            : null;

        return [
            'base_url' => url('/api/external/form-pengambilan-ijazah'),
            'verify_base_url' => url('/verify/form-pengambilan-ijazah'),
            'api_key' => $record->api_key,
            'is_active' => $record->is_active,
            'has_effective_date_column' => $hasColumn,
            'tanggal_diberlakukan' => $effectiveDate,
            'tanggal_diberlakukan_formatted' => $this->signatureService->getEffectiveDateFormatted($effectiveDate),
            'last_used_at' => $record->last_used_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
            'step_keys' => [
                ['step_order' => 1, 'step_key' => 'keuangan_pondok', 'title' => 'Keuangan Pondok'],
                ['step_order' => 2, 'step_key' => 'baku_kabag', 'title' => 'Kabag BAKU (Keuangan Jamiah)'],
                ['step_order' => 3, 'step_key' => 'baku_aupk', 'title' => 'Kepala Biro AUPK (Keuangan Jamiah)'],
                ['step_order' => 4, 'step_key' => 'baak', 'title' => 'Kepala BAAK (Akademik Jamiah)'],
                ['step_order' => 5, 'step_key' => 'warek_1', 'title' => 'Wakil Rektor I'],
            ],
        ];
    }

    /**
     * Internal UI: Regenerate API Key for external integration.
     */
    public function regenerateApiKey()
    {
        $record = IntegrationApiKey::getOrCreateForService(
            self::SERVICE_KEY,
            self::SERVICE_NAME,
            self::KEY_PREFIX,
            Auth::id()
        );
        $record->update([
            'api_key' => IntegrationApiKey::generateKey(self::KEY_PREFIX),
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'status' => true,
            'data' => [
                'base_url' => url('/api/external/form-pengambilan-ijazah'),
                'verify_base_url' => url('/verify/form-pengambilan-ijazah'),
                'api_key' => $record->api_key,
                'is_active' => $record->is_active,
                'updated_at' => $record->updated_at?->toIso8601String(),
            ],
            'message' => 'API Key berhasil digenerate ulang',
        ]);
    }

    /**
     * Internal UI: Get module-level default signers for all 4 steps.
     */
    public function getSignerDefaults()
    {
        return response()->json([
            'status' => true,
            'data' => $this->signatureService->getSignerDefaults(),
            'message' => 'Default penandatangan Form Pengambilan Ijazah berhasil diambil',
        ]);
    }

    /**
     * Internal UI: Update module-level default signers and optionally apply across existing rows.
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
                ? "Default penandatangan disimpan dan diterapkan ke {$result['affected_signatures']} tahap tanda tangan."
                : 'Default penandatangan berhasil disimpan untuk data baru berikutnya.',
        ]);
    }

    /**
     * External API: List Form Pengambilan Ijazah records with signature progress (only active effective-date records).
     */
    public function externalIndex(Request $request)
    {
        return $this->buildExternalIndexResponse($request, true);
    }

    /**
     * External API: List ALL Form Pengambilan Ijazah records (including pre-effective-date) with timeline status flags.
     */
    public function externalIndexAll(Request $request)
    {
        return $this->buildExternalIndexResponse($request, false);
    }

    /**
     * External API: Show single record by ID with full timeline (only active effective-date records).
     */
    public function externalShow($id)
    {
        return $this->buildExternalShowResponse($id, true);
    }

    /**
     * External API: Show single record by ID (including pre-effective-date) with timeline status flags.
     */
    public function externalShowAll($id)
    {
        return $this->buildExternalShowResponse($id, false);
    }

    /**
     * External API: Show latest record by student NIM (only active effective-date records).
     */
    public function externalShowByNim(string $nim)
    {
        return $this->buildExternalShowByNimResponse($nim, true);
    }

    /**
     * External API: Show latest record by student NIM (including pre-effective-date) with timeline status flags.
     */
    public function externalShowByNimAll(string $nim)
    {
        return $this->buildExternalShowByNimResponse($nim, false);
    }

    private function buildExternalIndexResponse(Request $request, bool $onlyEffective)
    {
        $effectiveDate = $this->signatureService->getEffectiveDate();
        $effectiveDateFormatted = $onlyEffective
            ? null
            : $this->signatureService->getEffectiveDateFormatted($effectiveDate);

        $query = FormPengambilanIjazah::orderByDesc('id');

        if ($onlyEffective) {
            SignatureStepFilter::applyEffectiveDateFilter(
                $query,
                $effectiveDate,
                'created_at'
            );
        }

        if ($request->filled('nim')) {
            $query->where('nim', $request->input('nim'));
        }
        if ($request->filled('prodi')) {
            $query->where('prodi', 'like', '%' . $request->input('prodi') . '%');
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('nim', 'like', "%{$search}%")
                    ->orWhere('nama_mhs', 'like', "%{$search}%")
                    ->orWhere('prodi', 'like', "%{$search}%");
            });
        }

        try {
            $gender = SignatureStepFilter::resolveGenderFilter($request);
            if ($gender !== null) {
                $query->where('jenis_kelamin', $gender);
            }

            SignatureStepFilter::applyExternalListFilters($query, $request, PengambilanIjazahSignatureService::STEP_ORDER);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $limit = min(max((int) $request->input('limit', 15), 1), 100);
        $paginated = $query->paginate($limit);

        $rows = $paginated->getCollection()->map(function (FormPengambilanIjazah $form) use ($onlyEffective, $effectiveDate, $effectiveDateFormatted) {
            return $this->formatExternalItem($form, false, !$onlyEffective, $effectiveDate, $effectiveDateFormatted);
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
            'message' => 'Daftar Form Pengambilan Ijazah berhasil diambil',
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
        $form = FormPengambilanIjazah::find($id);
        if (!$form || ($onlyEffective && !$this->signatureService->isTimelineActive($form))) {
            return response()->json([
                'status' => false,
                'message' => 'Data Form Pengambilan Ijazah tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->formatExternalItem($form, true, !$onlyEffective),
            'message' => 'Detail Form Pengambilan Ijazah berhasil diambil',
        ]);
    }

    private function buildExternalShowByNimResponse(string $nim, bool $onlyEffective)
    {
        $query = FormPengambilanIjazah::where('nim', $nim);
        if ($onlyEffective) {
            SignatureStepFilter::applyEffectiveDateFilter(
                $query,
                $this->signatureService->getEffectiveDate(),
                'created_at'
            );
        }
        $form = $query->orderByDesc('id')->first();

        if (!$form) {
            return response()->json([
                'status' => false,
                'message' => "Data Form Pengambilan Ijazah untuk NIM '{$nim}' tidak ditemukan",
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->formatExternalItem($form, true, !$onlyEffective),
            'message' => 'Detail Form Pengambilan Ijazah berhasil diambil',
        ]);
    }

    /**
     * External API: Confirm/sign a step by record ID.
     */
    public function externalSign(Request $request, $id)
    {
        $form = FormPengambilanIjazah::find($id);
        if (!$form || !$this->signatureService->isTimelineActive($form)) {
            return response()->json([
                'status' => false,
                'message' => 'Data Form Pengambilan Ijazah tidak ditemukan',
            ], 404);
        }

        return $this->handleExternalSign($request, $form);
    }

    /**
     * External API: Confirm/sign a step by student NIM (uses latest record for NIM).
     */
    public function externalSignByNim(Request $request, string $nim)
    {
        $query = FormPengambilanIjazah::where('nim', $nim);
        SignatureStepFilter::applyEffectiveDateFilter(
            $query,
            $this->signatureService->getEffectiveDate(),
            'created_at'
        );
        $form = $query->orderByDesc('id')->first();

        if (!$form) {
            return response()->json([
                'status' => false,
                'message' => "Data Form Pengambilan Ijazah untuk NIM '{$nim}' tidak ditemukan",
            ], 404);
        }

        return $this->handleExternalSign($request, $form);
    }

    /**
     * External API: Revoke a step confirmation by record ID.
     */
    public function externalRevoke(Request $request, $id)
    {
        $form = FormPengambilanIjazah::find($id);
        if (!$form || !$this->signatureService->isTimelineActive($form)) {
            return response()->json([
                'status' => false,
                'message' => 'Data Form Pengambilan Ijazah tidak ditemukan',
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

        $this->signatureService->revokeStep($form, $request->input('step_key'));

        return response()->json([
            'status' => true,
            'data' => $this->formatExternalItem($form->fresh(), true),
            'message' => 'Konfirmasi TTD berhasil dibatalkan',
        ]);
    }

    /**
     * Public API: Verify QR token as JSON.
     */
    public function verifyJson(string $token)
    {
        $sig = PengambilanIjazahSignature::with('formPengambilanIjazah')
            ->where('signature_token', $token)
            ->first();

        if (!$sig || $sig->status !== 'approved') {
            return response()->json([
                'status' => false,
                'verified' => false,
                'message' => 'Tanda tangan QR tidak ditemukan atau belum terkonfirmasi.',
            ], 404);
        }

        $form = $sig->formPengambilanIjazah;
        return response()->json([
            'status' => true,
            'verified' => true,
            'data' => [
                'nama_mhs' => $form?->nama_mhs,
                'nim' => $form?->nim,
                'prodi' => $form?->prodi,
                'step_key' => $sig->step_key,
                'title' => $sig->title,
                'signer_name' => $sig->signer_name,
                'signer_nidn' => $sig->signer_nidn,
                'signed_at' => $sig->signed_at?->toIso8601String(),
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
        $sig = PengambilanIjazahSignature::with('formPengambilanIjazah')
            ->where('signature_token', $token)
            ->first();

        $timeline = $sig && $sig->formPengambilanIjazah
            ? $this->signatureService->formatTimeline($sig->formPengambilanIjazah, false, false)
            : [];

        return response()->view('verify.pengambilan_ijazah', [
            'signature' => $sig,
            'form' => $sig?->formPengambilanIjazah,
            'timeline' => $timeline,
        ]);
    }

    private function handleExternalSign(Request $request, FormPengambilanIjazah $form)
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
            $step = $this->signatureService->confirmStep($form, $request->input('step_key'), [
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
                    'signed_by_source' => $step->signed_by_source,
                    'verify_url' => url('/verify/form-pengambilan-ijazah/' . $step->signature_token),
                ],
                'form' => $this->formatExternalItem($form->fresh(), true),
            ],
            'message' => "TTD QR untuk step '{$step->step_key}' berhasil dikonfirmasi",
        ]);
    }

    private function formatExternalItem(
        FormPengambilanIjazah $form,
        bool $withQr = false,
        bool $withTimelineFlags = false,
        ?string $effectiveDate = null,
        ?string $effectiveDateFormatted = null
    ): array {
        $isTimelineActive = true;
        if ($withTimelineFlags) {
            $effectiveDate = func_num_args() >= 4 ? $effectiveDate : $this->signatureService->getEffectiveDate();
            $effectiveDateFormatted = func_num_args() >= 5
                ? $effectiveDateFormatted
                : $this->signatureService->getEffectiveDateFormatted($effectiveDate);
            $isTimelineActive = $this->signatureService->isTimelineActive($form, $effectiveDate);
        }

        $steps = $isTimelineActive ? $this->signatureService->formatTimeline($form, $withQr) : [];
        $signedCount = collect($steps)->where('status', 'approved')->count();

        $item = [
            'id' => $form->id,
            'nama_mhs' => $form->nama_mhs,
            'nim' => $form->nim,
            'prodi' => $form->prodi,
            'jenis_kelamin' => $form->jenis_kelamin,
            'dosen_pembimbing' => $form->dosen_pembimbing,
            'tanggal_sidang' => $form->tanggal_sidang,
            'created_at' => $form->created_at?->toIso8601String(),
            'drive_link' => $form->drive_link,
            'signed_drive_link' => $form->signed_drive_link,
            'signed_count' => $signedCount,
            'total_steps' => count($steps),
            'is_completed' => $isTimelineActive && $signedCount === count($steps),
            'steps' => $steps,
        ];

        if ($withTimelineFlags) {
            $item['record_date'] = $this->signatureService->getRecordEffectiveDate($form);
            $item['is_timeline_active'] = $isTimelineActive;
            $item['tanggal_diberlakukan'] = $effectiveDate;
            $item['tanggal_diberlakukan_formatted'] = $effectiveDateFormatted;
        }

        return $item;
    }
}
