<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TransKrsDetailService
{
    private const MAX_BULK_ITEMS = 2000;

    /**
     * Ambil daftar `trans_krs_detail` dari API SIAKAD (`GET /api/transkrsdetail`).
     *
     * @param  array<string, mixed>  $filters
     * @return array{success: bool, status: int, data: array<int, mixed>, meta: array<string, mixed>, message: string}
     */
    public static function getList(array $filters = []): array
    {
        $url = self::endpoint();
        if ($url === null) {
            return self::missingConfigResponse(['data' => [], 'meta' => []]);
        }

        try {
            $response = self::client()->get($url, $filters);

            return self::formatListResponse($response);
        } catch (Throwable $e) {
            Log::error('TransKrsDetailService::getList gagal: ' . $e->getMessage());

            return [
                'success' => false,
                'status' => 500,
                'message' => $e->getMessage(),
                'data' => [],
                'meta' => [],
            ];
        }
    }

    /**
     * Ambil satu data `trans_krs_detail` berdasarkan ID (`GET /api/transkrsdetail/{id}`).
     *
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        $url = self::endpoint((string) $id);
        if ($url === null) {
            return null;
        }

        try {
            $response = self::client()->get($url);
            if ($response->successful()) {
                $body = $response->json();

                return is_array($body['data'] ?? null) ? $body['data'] : null;
            }

            Log::warning("TransKrsDetailService::find gagal untuk ID {$id}", [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (Throwable $e) {
            Log::error("TransKrsDetailService::find exception untuk ID {$id}: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Simpan `nilai_akhir` mata kuliah Skripsi berdasarkan NIM (`POST /api/transkrsdetail`).
     *
     * @return array{success: bool, status: int, message: string, data: array<string, mixed>|null}
     */
    public static function storeSkripsiNilai(string $nim, float $nilaiAkhir): array
    {
        $url = self::endpoint();
        if ($url === null) {
            return self::missingConfigResponse(['data' => null]);
        }

        $payload = [
            'nim' => trim($nim),
            'nilai_akhir' => round($nilaiAkhir, 2),
        ];

        try {
            $response = self::client()
                ->retry(2, 500, null, false)
                ->post($url, $payload);

            return self::formatItemResponse($response, 'TransKrsDetailService::storeSkripsiNilai');
        } catch (Throwable $e) {
            Log::error("TransKrsDetailService::storeSkripsiNilai gagal untuk NIM {$payload['nim']}: " . $e->getMessage());

            return [
                'success' => false,
                'status' => 500,
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Kirim banyak nilai Skripsi secara batch/queue (`POST /api/transkrsdetail/bulk`).
     * Otomatis memecah payload jika lebih dari 2000 item per request.
     *
     * @param  array<int, array{nim: string, nilai_akhir: float|int|string}>  $items
     * @return array{success: bool, status: int, message: string, batch_ids: array<int, string>, batches: array<int, mixed>, skipped: array<int, mixed>}
     */
    public static function storeSkripsiNilaiBulk(array $items, int $chunkSize = self::MAX_BULK_ITEMS): array
    {
        $url = self::endpoint('bulk');
        if ($url === null) {
            return self::missingConfigResponse([
                'batch_ids' => [],
                'batches' => [],
                'skipped' => [],
            ]);
        }

        $normalized = [];
        $skipped = [];

        foreach ($items as $index => $item) {
            $nim = trim((string) ($item['nim'] ?? ''));
            $rawScore = $item['nilai_akhir'] ?? null;

            if ($nim === '' || $rawScore === null || $rawScore === '' || ! is_numeric($rawScore)) {
                $skipped[] = [
                    'index' => $index,
                    'nim' => $nim,
                    'reason' => 'NIM kosong atau nilai_akhir bukan angka.',
                ];
                continue;
            }

            $score = round((float) $rawScore, 2);
            if ($score < 0 || $score > 100) {
                $skipped[] = [
                    'index' => $index,
                    'nim' => $nim,
                    'reason' => 'nilai_akhir harus di antara 0 sampai 100.',
                ];
                continue;
            }

            $normalized[] = [
                'nim' => $nim,
                'nilai_akhir' => $score,
            ];
        }

        if ($normalized === []) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Tidak ada item valid untuk dikirim.',
                'batch_ids' => [],
                'batches' => [],
                'skipped' => $skipped,
            ];
        }

        $effectiveChunkSize = max(1, min(self::MAX_BULK_ITEMS, $chunkSize));
        $batches = [];
        $batchIds = [];
        $allSuccess = true;
        $lastStatus = 202;
        $lastMessage = 'Data nilai Skripsi masuk antrean untuk diproses.';

        foreach (array_chunk($normalized, $effectiveChunkSize) as $chunk) {
            try {
                $response = self::client(60)->post($url, ['items' => $chunk]);
                $body = $response->json() ?? [];
                $lastStatus = $response->status();

                if (! $response->successful() || empty($body['success'])) {
                    $allSuccess = false;
                    $lastMessage = (string) ($body['message'] ?? 'Gagal mengirim batch ke SIAKAD.');
                    Log::warning('TransKrsDetailService::storeSkripsiNilaiBulk gagal', [
                        'status' => $lastStatus,
                        'body' => $response->body(),
                    ]);
                } else {
                    $lastMessage = (string) ($body['message'] ?? $lastMessage);
                    if (! empty($body['data']['batch_id'])) {
                        $batchIds[] = (string) $body['data']['batch_id'];
                    }
                }

                $batches[] = [
                    'status' => $lastStatus,
                    'success' => $response->successful() && ! empty($body['success']),
                    'message' => $body['message'] ?? null,
                    'data' => $body['data'] ?? null,
                ];
            } catch (Throwable $e) {
                $allSuccess = false;
                $lastStatus = 500;
                $lastMessage = $e->getMessage();
                Log::error('TransKrsDetailService::storeSkripsiNilaiBulk exception: ' . $e->getMessage());

                $batches[] = [
                    'status' => 500,
                    'success' => false,
                    'message' => $e->getMessage(),
                    'data' => null,
                ];
            }
        }

        return [
            'success' => $allSuccess,
            'status' => $lastStatus,
            'message' => $lastMessage,
            'batch_ids' => $batchIds,
            'batches' => $batches,
            'skipped' => $skipped,
        ];
    }

    /**
     * Cek progres batch bulk import di SIAKAD (`GET /api/transkrsdetail/bulk/{batchId}`).
     *
     * @return array{success: bool, status: int, message: string, data: array<string, mixed>|null}
     */
    public static function getBulkStatus(string $batchId): array
    {
        $url = self::endpoint('bulk/' . urlencode(trim($batchId)));
        if ($url === null) {
            return self::missingConfigResponse(['data' => null]);
        }

        try {
            $response = self::client()->get($url);

            return self::formatItemResponse($response, 'TransKrsDetailService::getBulkStatus');
        } catch (Throwable $e) {
            Log::error("TransKrsDetailService::getBulkStatus gagal untuk batch {$batchId}: " . $e->getMessage());

            return [
                'success' => false,
                'status' => 500,
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Perbarui data `trans_krs_detail` (`PUT /api/transkrsdetail/{id}`).
     *
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, status: int, message: string, data: array<string, mixed>|null}
     */
    public static function update(int $id, array $payload): array
    {
        $url = self::endpoint((string) $id);
        if ($url === null) {
            return self::missingConfigResponse(['data' => null]);
        }

        try {
            $response = self::client()->put($url, $payload);

            return self::formatItemResponse($response, 'TransKrsDetailService::update');
        } catch (Throwable $e) {
            Log::error("TransKrsDetailService::update gagal untuk ID {$id}: " . $e->getMessage());

            return [
                'success' => false,
                'status' => 500,
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Hapus satu data `trans_krs_detail` (`DELETE /api/transkrsdetail/{id}`).
     *
     * @return array{success: bool, status: int, message: string, data: null}
     */
    public static function delete(int $id): array
    {
        $url = self::endpoint((string) $id);
        if ($url === null) {
            return self::missingConfigResponse(['data' => null]);
        }

        try {
            $response = self::client()->delete($url);

            return self::formatItemResponse($response, 'TransKrsDetailService::delete');
        } catch (Throwable $e) {
            Log::error("TransKrsDetailService::delete gagal untuk ID {$id}: " . $e->getMessage());

            return [
                'success' => false,
                'status' => 500,
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    private static function client(int $timeout = 30)
    {
        return Http::acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->connectTimeout(10);
    }

    private static function endpoint(string $suffix = ''): ?string
    {
        $baseUrl = config('services.siakad.url') ?: config('simkeu.simkeu_url');
        if (empty($baseUrl)) {
            return null;
        }

        $trimmed = rtrim((string) $baseUrl, '/');
        $path = parse_url($trimmed, PHP_URL_PATH) ?: '';
        if (! str_ends_with(strtolower($path), '/api')) {
            $trimmed .= '/api';
        }

        $url = $trimmed . '/transkrsdetail';

        return $suffix !== '' ? $url . '/' . ltrim($suffix, '/') : $url;
    }

    /**
     * @return array{success: bool, status: int, data: array<int, mixed>, meta: array<string, mixed>, message: string}
     */
    private static function formatListResponse(Response $response): array
    {
        $body = $response->json() ?? [];
        $ok = $response->successful() && ! empty($body['success']);

        if (! $ok) {
            Log::warning('TransKrsDetailService::getList gagal', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }

        return [
            'success' => $ok,
            'status' => $response->status(),
            'message' => (string) ($body['message'] ?? ($ok ? 'OK' : 'Request gagal.')),
            'data' => is_array($body['data'] ?? null) ? $body['data'] : [],
            'meta' => is_array($body['meta'] ?? null) ? $body['meta'] : [],
        ];
    }

    /**
     * @return array{success: bool, status: int, message: string, data: array<string, mixed>|null}
     */
    private static function formatItemResponse(Response $response, string $context): array
    {
        $body = $response->json() ?? [];
        $ok = $response->successful() && ! empty($body['success']);

        if (! $ok) {
            Log::warning("{$context} gagal", [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }

        return [
            'success' => $ok,
            'status' => $response->status(),
            'message' => (string) ($body['message'] ?? ($ok ? 'OK' : 'Request gagal.')),
            'data' => is_array($body['data'] ?? null) ? $body['data'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function missingConfigResponse(array $extra = []): array
    {
        return array_merge([
            'success' => false,
            'status' => 500,
            'message' => 'URL API SIAKAD belum dikonfigurasi (SIAKAD_API_URL / SIMKEU_URL).',
        ], $extra);
    }
}
