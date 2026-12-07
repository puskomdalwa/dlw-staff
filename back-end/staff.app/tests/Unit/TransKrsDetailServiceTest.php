<?php

namespace Tests\Unit;

use App\Services\TransKrsDetailService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TransKrsDetailServiceTest extends TestCase
{
    public function test_store_skripsi_nilai_posts_without_api_token(): void
    {
        config(['services.siakad.url' => 'https://siakad.example.test']);

        Http::fake([
            'https://siakad.example.test/api/transkrsdetail' => Http::response([
                'success' => true,
                'message' => 'Nilai akhir mata kuliah Skripsi berhasil disimpan.',
                'data' => [
                    'id' => 10,
                    'nim' => '202685010011',
                    'nama_mk' => 'Skripsi',
                    'nilai_akhir' => 88,
                    'nilai_huruf' => 'A-',
                    'nilai_bobot' => 3.75,
                ],
            ], 200),
        ]);

        $result = TransKrsDetailService::storeSkripsiNilai(' 202685010011 ', 88);

        $this->assertTrue($result['success']);
        $this->assertSame(200, $result['status']);
        $this->assertSame('A-', $result['data']['nilai_huruf']);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://siakad.example.test/api/transkrsdetail'
                && $request->method() === 'POST'
                && $request['nim'] === '202685010011'
                && (float) $request['nilai_akhir'] === 88.0
                && ! $request->hasHeader('Authorization')
                && ! $request->hasHeader('X-API-TOKEN')
                && ! $request->hasHeader('apikey');
        });
    }

    public function test_store_skripsi_nilai_bulk_chunks_and_filters_invalid_rows(): void
    {
        config(['services.siakad.url' => 'https://siakad.example.test/api/']);

        Http::fake([
            'https://siakad.example.test/api/transkrsdetail/bulk' => Http::sequence()
                ->push([
                    'success' => true,
                    'message' => 'Proses bulk selesai: 2 berhasil diperbarui, 0 tidak ditemukan.',
                    'data' => [
                        'updated_count' => 2,
                        'not_found_count' => 0,
                        'not_found_nims' => [],
                    ],
                ], 200)
                ->push([
                    'success' => true,
                    'message' => 'Proses bulk selesai: 0 berhasil diperbarui, 1 tidak ditemukan.',
                    'data' => [
                        'updated_count' => 0,
                        'not_found_count' => 1,
                        'not_found_nims' => ['2026004'],
                    ],
                ], 200),
        ]);

        $result = TransKrsDetailService::storeSkripsiNilaiBulk([
            ['nim' => '2026001', 'nilai_akhir' => 88],
            ['nim' => '', 'nilai_akhir' => 90],
            ['nim' => '2026002', 'nilai_akhir' => 92.5],
            ['nim' => '2026003', 'nilai_akhir' => 150],
            ['nim' => '2026004', 'nilai_akhir' => 79],
        ], 2);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['updated_count']);
        $this->assertSame(1, $result['not_found_count']);
        $this->assertSame(['2026004'], $result['not_found_nims']);
        $this->assertCount(2, $result['skipped']);
        $this->assertCount(2, $result['chunks']);
    }

    public function test_crud_helper_methods(): void
    {
        config(['services.siakad.url' => 'https://siakad.example.test/api']);

        Http::fake([
            'https://siakad.example.test/api/transkrsdetail?nim=2026001' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'nim' => '2026001']],
                'meta' => ['total' => 1],
            ], 200),
            'https://siakad.example.test/api/transkrsdetail/1' => Http::sequence()
                ->push(['success' => true, 'data' => ['id' => 1, 'nilai_akhir' => 80]], 200)
                ->push(['success' => true, 'message' => 'Updated', 'data' => ['id' => 1, 'nilai_akhir' => 90]], 200)
                ->push(['success' => true, 'message' => 'Deleted'], 200),
        ]);

        $list = TransKrsDetailService::getList(['nim' => '2026001']);
        $this->assertTrue($list['success']);
        $this->assertCount(1, $list['data']);

        $item = TransKrsDetailService::find(1);
        $this->assertSame(80, $item['nilai_akhir']);

        $updated = TransKrsDetailService::update(1, ['nilai_akhir' => 90]);
        $this->assertTrue($updated['success']);
        $this->assertSame(90, $updated['data']['nilai_akhir']);

        $deleted = TransKrsDetailService::delete(1);
        $this->assertTrue($deleted['success']);
    }

    public function test_store_skripsi_nilai_bulk_defaults_to_50_items_per_batch_when_over_50(): void
    {
        config(['services.siakad.url' => 'https://siakad.example.test/api']);

        $sentBatches = [];
        Http::fake([
            'https://siakad.example.test/api/transkrsdetail/bulk' => function (Request $request) use (&$sentBatches) {
                $items = $request['items'] ?? [];
                $sentBatches[] = count($items);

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

        $items = [];
        for ($i = 1; $i <= 125; $i++) {
            $items[] = [
                'nim' => '2026' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'nilai_akhir' => 85,
            ];
        }

        $result = TransKrsDetailService::storeSkripsiNilaiBulk($items);

        $this->assertTrue($result['success']);
        $this->assertSame(50, $result['batch_size']);
        $this->assertSame(125, $result['total_items']);
        $this->assertSame(3, $result['total_batches']);
        $this->assertSame(125, $result['updated_count']);
        $this->assertSame([50, 50, 25], $sentBatches);
    }

    public function test_extract_numeric_nilai_handles_yudisium_formats(): void
    {
        $this->assertSame(83.75, TransKrsDetailService::extractNumericNilai('83,75 / A-'));
        $this->assertSame(80.0, TransKrsDetailService::extractNumericNilai('80 / B+'));
        $this->assertSame(90.5, TransKrsDetailService::extractNumericNilai('90.5'));
        $this->assertSame(88.0, TransKrsDetailService::extractNumericNilai(88));
        $this->assertNull(TransKrsDetailService::extractNumericNilai('-'));
        $this->assertNull(TransKrsDetailService::extractNumericNilai('A-'));
        $this->assertNull(TransKrsDetailService::extractNumericNilai(''));
    }
}
