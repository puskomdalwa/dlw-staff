<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\UploudSuratToDrive;
use App\Models\DaftarSidangSkripsi;
use App\Models\JadwalSidang;
use App\Models\MahasiswaSidang;
use App\Models\PengajuanJudul;
use App\Models\Prodi;
use App\Services\GoogleDrive;
use App\Services\SuratService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class JadwalSidangController extends Controller
{
    private function applyProdiScope($query, ?Prodi $loginProdi, $prodiId = null, string $table = 'pengajuan_judul'): void
    {
        $targetProdi = $loginProdi ?: ($prodiId ? Prodi::find($prodiId) : null);
        if (!$targetProdi && empty($prodiId)) {
            return;
        }

        $query->where(function ($q) use ($targetProdi, $prodiId, $table) {
            if ($targetProdi) {
                $q->where("{$table}.prodi_id", $targetProdi->id)
                  ->orWhere("{$table}.prodi", $targetProdi->nama)
                  ->orWhere("{$table}.prodi", $targetProdi->alias)
                  ->orWhereRaw("LOWER(TRIM({$table}.prodi)) = ?", [strtolower(trim($targetProdi->nama))])
                  ->orWhereRaw("LOWER(TRIM({$table}.prodi)) = ?", [strtolower(trim($targetProdi->alias))]);
            } elseif (!empty($prodiId)) {
                $q->where("{$table}.prodi_id", $prodiId);
            }
        });
    }

    private function applyGenderScope($query, $user): void
    {
        $isAdmin = strtolower($user?->level?->nama ?? '') === 'admin';
        if ($user && !$isAdmin) {
            $authGender = $user->jenis_kelamin;
            if ($authGender === 'L' || $authGender === 'P') {
                $query->where(function ($q) use ($authGender) {
                    $q->where('pengajuan_judul.jenis_kelamin', $authGender)
                      ->orWhereNull('pengajuan_judul.jenis_kelamin');
                });
            }
        }
    }

    private function scopeMahasiswaSidangByUser($query, ?Prodi $loginProdi, $user): void
    {
        $hasGenderFilter = strtolower($user?->level?->nama ?? '') !== 'admin'
            && in_array($user?->jenis_kelamin, ['L', 'P'], true);

        if (!$loginProdi && !$hasGenderFilter) {
            return;
        }

        $query->where(function ($outer) use ($loginProdi, $user, $hasGenderFilter) {
            if ($loginProdi) {
                $outer->whereHas('daftarSidangSkripsi', function ($dss) use ($loginProdi) {
                    $this->applyProdiScope($dss, $loginProdi, null, 'daftar_sidang_skripsi');
                });
            }
            $outer->orWhereHas('pengajuanJudul', function ($pj) use ($loginProdi, $user, $hasGenderFilter) {
                if ($loginProdi) {
                    $this->applyProdiScope($pj, $loginProdi, null, 'pengajuan_judul');
                }
                if ($hasGenderFilter) {
                    $this->applyGenderScope($pj, $user);
                }
            });
        });
    }

    public function getMahasiswa(Request $request)
    {
        $user = Auth::user();
        $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

        $query = DaftarSidangSkripsi::leftJoin('prodi', 'prodi.id', '=', 'daftar_sidang_skripsi.prodi_id')
            ->select(
                'daftar_sidang_skripsi.id',
                'daftar_sidang_skripsi.id as daftar_sidang_skripsi_id',
                'daftar_sidang_skripsi.nim',
                'daftar_sidang_skripsi.nama as nama_mhs',
                'daftar_sidang_skripsi.nama',
                'daftar_sidang_skripsi.prodi_id',
                'daftar_sidang_skripsi.judul_skripsi',
                'daftar_sidang_skripsi.judul_skripsi as judul_proposal_skripsi',
                'daftar_sidang_skripsi.pembimbing1',
                'daftar_sidang_skripsi.pembimbing2',
                'daftar_sidang_skripsi.pembimbing1 as dosen_penasehat',
                'daftar_sidang_skripsi.periode_sidang',
                DB::raw('COALESCE(prodi.nama, daftar_sidang_skripsi.prodi) as nama_prodi')
            );

        $this->applyProdiScope($query, $loginProdi, $request->input('prodi_id'), 'daftar_sidang_skripsi');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->orWhere('daftar_sidang_skripsi.nim', 'LIKE', "%{$search}%")
                  ->orWhere('daftar_sidang_skripsi.nama', 'LIKE', "%{$search}%")
                  ->orWhere('daftar_sidang_skripsi.judul_skripsi', 'LIKE', "%{$search}%")
                  ->orWhere('daftar_sidang_skripsi.pembimbing1', 'LIKE', "%{$search}%")
                  ->orWhere('daftar_sidang_skripsi.pembimbing2', 'LIKE', "%{$search}%")
                  ->orWhere('daftar_sidang_skripsi.prodi', 'LIKE', "%{$search}%")
                  ->orWhere('prodi.nama', 'LIKE', "%{$search}%");
            });
        }

        $result = $query->orderBy('daftar_sidang_skripsi.id', 'desc')->get();

        return response()->json([
            'status'  => true,
            'data'    => $result,
            'message' => 'Data mahasiswa daftar sidang skripsi berhasil diambil',
        ]);
    }

    public function index(Request $request)
    {
        Log::info('JadwalSidang index:', $request->all());

        $user = Auth::user();
        $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

        $query = JadwalSidang::query()->withCount([
            'mahasiswaSidang' => function ($q) use ($loginProdi, $user) {
                $this->scopeMahasiswaSidangByUser($q, $loginProdi, $user);
            }
        ]);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('tgl_sidang', 'LIKE', "%{$search}%")
                  ->orWhereHas('mahasiswaSidang.daftarSidangSkripsi', function ($sub) use ($search) {
                      $sub->where('nama', 'LIKE', "%{$search}%")
                          ->orWhere('nim', 'LIKE', "%{$search}%")
                          ->orWhere('judul_skripsi', 'LIKE', "%{$search}%");
                  })
                  ->orWhereHas('mahasiswaSidang.pengajuanJudul', function ($sub) use ($search) {
                      $sub->where('nama_mhs', 'LIKE', "%{$search}%")
                          ->orWhere('nim', 'LIKE', "%{$search}%")
                          ->orWhere('judul_proposal_skripsi', 'LIKE', "%{$search}%");
                  });
            });
        }

        $allowedSort = ['id', 'tgl_sidang', 'mahasiswa_sidang_count', 'created_at'];
        $sortBy = in_array($request->input('sortBy'), $allowedSort, true)
            ? $request->input('sortBy')
            : 'tgl_sidang';
        $sortType = strtolower($request->input('sortType', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortBy, $sortType);

        if ($request->has('all') && filter_var($request->input('all'), FILTER_VALIDATE_BOOLEAN)) {
            $result = $query->get();
        } else {
            $result = $query->paginate($request->input('limit', 10));
        }

        return response()->json([
            'status'  => true,
            'data'    => $result,
            'message' => 'Data jadwal sidang berhasil diambil',
        ]);
    }

    public function store(Request $request)
    {
        Log::info('JadwalSidang store:', $request->all());

        try {
            $validator = Validator::make($request->all(), [
                'tgl_sidang'                       => 'required|date|unique:jadwal_sidang,tgl_sidang',
                'semester'                         => 'nullable|string|max:100',
                'tempat'                           => 'nullable|string|max:255',
                'daftar_sidang_skripsi_ids'        => 'nullable|array',
                'daftar_sidang_skripsi_ids.*'      => 'exists:daftar_sidang_skripsi,id',
                'pengajuan_judul_ids'              => 'nullable|array',
                'pengajuan_judul_ids.*'            => 'exists:pengajuan_judul,id',
                'peserta'                          => 'nullable|array',
                'peserta.*.daftar_sidang_skripsi_id' => 'nullable|exists:daftar_sidang_skripsi,id',
                'peserta.*.pengajuan_judul_id'     => 'nullable|exists:pengajuan_judul,id',
                'peserta.*.ketua_sidang'           => 'nullable|string|max:255',
                'peserta.*.penguji_1'              => 'nullable|string|max:255',
                'peserta.*.penguji_2'              => 'nullable|string|max:255',
                'peserta.*.jam'                    => 'nullable|string|max:50',
                'peserta.*.tempat'                 => 'nullable|string|max:255',
                'peserta.*.ruang'                  => 'nullable|string|max:50',
            ], [
                'tgl_sidang.unique' => 'Tanggal sidang sudah digunakan pada jadwal lain.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Validasi gagal',
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $validated = $validator->validated();
            $user = Auth::user();
            $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

            $jadwal = DB::transaction(function () use ($validated) {
                $jadwal = JadwalSidang::create([
                    'tgl_sidang' => $validated['tgl_sidang'],
                    'semester'   => $validated['semester'] ?? null,
                    'tempat'     => $validated['tempat'] ?? null,
                    'status'     => 'pending',
                ]);

                $this->syncPesertaRecords($jadwal, $validated);

                return $jadwal;
            });

            $pdfInfo = $this->generateAndSavePdf($jadwal, $loginProdi, $user);
            $jadwal->update(['local_path' => $pdfInfo['path']]);

            try {
                UploudSuratToDrive::dispatch(
                    $jadwal->id,
                    'Jadwal Sidang',
                    $pdfInfo['prodiName'],
                    JadwalSidang::class
                );
            } catch (\Throwable $driveEx) {
                Log::warning('Dispatch UploudSuratToDrive JadwalSidang store gagal: ' . $driveEx->getMessage());
            }

            $jadwal->load(['mahasiswaSidang.daftarSidangSkripsi', 'mahasiswaSidang.pengajuanJudul']);

            return response()->json([
                'status'  => true,
                'data'    => $jadwal,
                'message' => 'Jadwal sidang berhasil ditambahkan',
            ], 201);
        } catch (\Throwable $th) {
            Log::error($th);
            return response()->json([
                'status'  => false,
                'message' => 'Jadwal sidang gagal ditambahkan: ' . $th->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        $user = Auth::user();
        $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

        $jadwal = JadwalSidang::with([
            'mahasiswaSidang' => function ($q) use ($loginProdi, $user) {
                $this->scopeMahasiswaSidangByUser($q, $loginProdi, $user);
                $q->with(['daftarSidangSkripsi.prodiRel', 'pengajuanJudul.prodiRel']);
            },
        ])->find($id);

        if (!$jadwal) {
            return response()->json([
                'status'  => false,
                'message' => 'Jadwal sidang tidak ditemukan',
            ], 404);
        }

        $jadwal->setAttribute('mahasiswa_sidang_count', $jadwal->mahasiswaSidang->count());

        return response()->json([
            'status'  => true,
            'data'    => $jadwal,
            'message' => 'Detail jadwal sidang berhasil diambil',
        ]);
    }

    public function update(Request $request, $id)
    {
        Log::info('JadwalSidang update:', $request->all());

        try {
            $jadwal = JadwalSidang::find($id);
            if (!$jadwal) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Jadwal sidang tidak ditemukan',
                ], 404);
            }

            $validator = Validator::make($request->all(), [
                'tgl_sidang'                       => ['required', 'date', Rule::unique('jadwal_sidang', 'tgl_sidang')->ignore($id)],
                'semester'                         => 'nullable|string|max:100',
                'tempat'                           => 'nullable|string|max:255',
                'daftar_sidang_skripsi_ids'        => 'nullable|array',
                'daftar_sidang_skripsi_ids.*'      => 'exists:daftar_sidang_skripsi,id',
                'pengajuan_judul_ids'              => 'nullable|array',
                'pengajuan_judul_ids.*'            => 'exists:pengajuan_judul,id',
                'peserta'                          => 'nullable|array',
                'peserta.*.daftar_sidang_skripsi_id' => 'nullable|exists:daftar_sidang_skripsi,id',
                'peserta.*.pengajuan_judul_id'     => 'nullable|exists:pengajuan_judul,id',
                'peserta.*.ketua_sidang'           => 'nullable|string|max:255',
                'peserta.*.penguji_1'              => 'nullable|string|max:255',
                'peserta.*.penguji_2'              => 'nullable|string|max:255',
                'peserta.*.jam'                    => 'nullable|string|max:50',
                'peserta.*.tempat'                 => 'nullable|string|max:255',
                'peserta.*.ruang'                  => 'nullable|string|max:50',
            ], [
                'tgl_sidang.unique' => 'Tanggal sidang sudah digunakan pada jadwal lain.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Validasi gagal',
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $validated = $validator->validated();
            $user = Auth::user();
            $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

            $oldDriveFileId = $jadwal->drive_file_id;
            $oldLocalPath = $jadwal->local_path;

            DB::transaction(function () use ($jadwal, $validated, $request, $loginProdi, $user) {
                $jadwal->update([
                    'tgl_sidang'    => $validated['tgl_sidang'],
                    'semester'      => $validated['semester'] ?? $jadwal->semester,
                    'tempat'        => $validated['tempat'] ?? $jadwal->tempat,
                    'drive_file_id' => null,
                    'drive_link'    => null,
                    'status'        => 'pending',
                ]);

                if ($request->has('peserta') || $request->has('daftar_sidang_skripsi_ids') || $request->has('pengajuan_judul_ids')) {
                    $this->syncPesertaRecords($jadwal, $validated, $loginProdi, $user, true);
                }
            });

            if (!empty($oldDriveFileId)) {
                try {
                    GoogleDrive::deleteFile($oldDriveFileId);
                } catch (\Throwable $driveDelEx) {
                    Log::warning('Hapus file Drive lama JadwalSidang gagal: ' . $driveDelEx->getMessage());
                }
            }
            if (!empty($oldLocalPath) && file_exists($oldLocalPath)) {
                @unlink($oldLocalPath);
            }

            $jadwal->refresh();
            $pdfInfo = $this->generateAndSavePdf($jadwal, $loginProdi, $user);
            $jadwal->update(['local_path' => $pdfInfo['path']]);

            try {
                UploudSuratToDrive::dispatch(
                    $jadwal->id,
                    'Jadwal Sidang',
                    $pdfInfo['prodiName'],
                    JadwalSidang::class
                );
            } catch (\Throwable $driveEx) {
                Log::warning('Dispatch UploudSuratToDrive JadwalSidang update gagal: ' . $driveEx->getMessage());
            }

            return $this->show($jadwal->id);
        } catch (\Throwable $th) {
            Log::error($th);
            return response()->json([
                'status'  => false,
                'message' => 'Jadwal sidang gagal diupdate: ' . $th->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $jadwal = JadwalSidang::find($id);
            if (!$jadwal) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Jadwal sidang tidak ditemukan',
                ], 404);
            }

            if (!empty($jadwal->drive_file_id)) {
                try {
                    GoogleDrive::deleteFile($jadwal->drive_file_id);
                } catch (\Throwable $driveDelEx) {
                    Log::warning('Hapus file Drive JadwalSidang destroy gagal: ' . $driveDelEx->getMessage());
                }
            }
            if (!empty($jadwal->local_path) && file_exists($jadwal->local_path)) {
                @unlink($jadwal->local_path);
            }

            $jadwal->mahasiswaSidang()->delete();
            $jadwal->delete();

            return response()->json([
                'status'  => true,
                'message' => 'Jadwal sidang berhasil dihapus',
            ]);
        } catch (\Throwable $th) {
            Log::error($th);
            return response()->json([
                'status'  => false,
                'message' => 'Jadwal sidang gagal dihapus',
            ], 500);
        }
    }

    public function downloadPdf($id)
    {
        try {
            $user = Auth::user();
            $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

            $jadwal = JadwalSidang::find($id);

            if (!$jadwal) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Jadwal sidang tidak ditemukan',
                ], 404);
            }

            if (empty($jadwal->local_path) || !file_exists($jadwal->local_path)) {
                $pdfInfo = $this->generateAndSavePdf($jadwal, $loginProdi, $user);
                $jadwal->update(['local_path' => $pdfInfo['path']]);
            }

            $fileName = basename($jadwal->local_path);

            return response()->file($jadwal->local_path, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $fileName . '"',
            ]);
        } catch (\Throwable $th) {
            Log::error('JadwalSidang downloadPdf error: ' . $th->getMessage(), ['exception' => $th]);
            return response()->json([
                'status'  => false,
                'message' => 'Gagal download PDF jadwal sidang: ' . $th->getMessage(),
            ], 500);
        }
    }

    private function generateAndSavePdf(JadwalSidang $jadwal, ?Prodi $loginProdi, $user): array
    {
        $jadwal->load([
            'mahasiswaSidang' => function ($q) use ($loginProdi, $user) {
                $this->scopeMahasiswaSidangByUser($q, $loginProdi, $user);
                $q->with(['daftarSidangSkripsi.prodiRel', 'pengajuanJudul.prodiRel'])
                  ->orderByRaw("COALESCE(ruang, '1') asc")
                  ->orderByRaw("COALESCE(jam, '') asc")
                  ->orderBy('id', 'asc');
            },
        ]);

        $kopPath = base_path('../public_html/img/kop.jpg');
        $kopBase64 = SuratService::getBase64Image($kopPath);

        $tglCarbon = Carbon::parse($jadwal->tgl_sidang)->locale('id');
        $hariList = [
            'Sunday'    => 'Ahad',
            'Monday'    => 'Senin',
            'Tuesday'   => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday'  => 'Kamis',
            'Friday'    => 'Jumat',
            'Saturday'  => 'Sabtu',
        ];
        $hari = $hariList[$tglCarbon->format('l')] ?? $tglCarbon->translatedFormat('l');
        $hariTanggal = $hari . ', ' . SuratService::formatTanggalIndonesian($jadwal->tgl_sidang);

        $semester = $jadwal->semester;
        if (empty($semester)) {
            $month = (int) $tglCarbon->format('n');
            $year = (int) $tglCarbon->format('Y');
            if ($month >= 8) {
                $semester = 'GANJIL ' . $year . '/' . ($year + 1);
            } elseif ($month === 1) {
                $semester = 'GANJIL ' . ($year - 1) . '/' . $year;
            } else {
                $semester = 'GENAP ' . ($year - 1) . '/' . $year;
            }
        }

        $firstMs = $jadwal->mahasiswaSidang->first();
        $firstProdi = $loginProdi ?: ($firstMs?->daftarSidangSkripsi?->prodiRel ?? $firstMs?->pengajuanJudul?->prodiRel);
        $fakultasProdiTitle = '';
        if ($firstProdi) {
            $fak = DB::table('fakultas_prodi')
                ->join('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
                ->where('fakultas_prodi.prodi_id', $firstProdi->id)
                ->select('fakultas.nama')
                ->first();
            $fakNama = $fak ? ('FAKULTAS ' . preg_replace('/^fakultas\s+/i', '', trim($fak->nama))) : '';
            $prodiNama = 'PROGRAM STUDI ' . trim($firstProdi->nama);
            $fakultasProdiTitle = trim($fakNama . ' ' . $prodiNama);
        }

        $nims = $jadwal->mahasiswaSidang
            ->map(fn ($ms) => $ms->pengajuanJudul?->nim)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $daftarSidangByNim = collect();
        if (!empty($nims)) {
            $daftarSidangByNim = DaftarSidangSkripsi::whereIn('nim', $nims)
                ->orderBy('id', 'desc')
                ->get()
                ->unique('nim')
                ->keyBy('nim');
        }

        $groupsMap = [];
        foreach ($jadwal->mahasiswaSidang as $ms) {
            $pj = $ms->pengajuanJudul;
            $dss = $ms->daftarSidangSkripsi ?: ($pj ? $daftarSidangByNim->get($pj->nim) : null);
            if (!$dss && !$pj) {
                continue;
            }

            $tempat = trim((string) ($ms->tempat ?: ($jadwal->tempat ?: '')));
            $ruang = trim((string) ($ms->ruang ?: '1'));
            $groupKey = $tempat . '||' . $ruang;

            if (!isset($groupsMap[$groupKey])) {
                $groupsMap[$groupKey] = [
                    'tempat' => $tempat,
                    'ruang'  => $ruang,
                    'rows'   => [],
                ];
            }

            $groupsMap[$groupKey]['rows'][] = [
                'jam'       => $ms->jam ?: '',
                'nama'      => $dss?->nama ?: ($pj?->nama_mhs ?? ''),
                'nim'       => $dss?->nim ?: ($pj?->nim ?? ''),
                'no_hp'     => $dss?->no_hp ?? $dss?->no_wa ?? '',
                'p1'        => $dss?->pembimbing1 ?: ($pj?->dosen_penasehat ?? ''),
                'p2'        => $dss?->pembimbing2 ?: '',
                'ks'        => $ms->ketua_sidang ?: '',
                'penguji_1' => $ms->penguji_1 ?: '',
                'penguji_2' => $ms->penguji_2 ?: '',
                'judul'     => $dss?->judul_skripsi ?: ($pj?->judul_proposal_skripsi ?? ''),
            ];
        }

        $pdf = Pdf::loadView('pdf.jadwal_sidang', [
            'kopBase64'          => $kopBase64,
            'semester'           => $semester,
            'fakultasProdiTitle' => $fakultasProdiTitle,
            'hariTanggal'        => $hariTanggal,
            'groups'             => array_values($groupsMap),
        ])->setPaper('a4', 'landscape');

        $prodiName = $loginProdi?->nama ?? ($firstProdi?->nama ?? 'UMUM');
        $directory = SuratService::resolvePdfDirectory($prodiName, 'JadwalSidangController');
        $safeDate = SuratService::sanitizeFileSegment((string) $jadwal->tgl_sidang, (string) $jadwal->id);
        $fileName = 'jadwal_sidang_' . $safeDate . '_' . uniqid() . '.pdf';
        $path = $directory . $fileName;

        $pdf->save($path);

        return [
            'path'      => $path,
            'prodiName' => $prodiName,
        ];
    }

    private function syncPesertaRecords(
        JadwalSidang $jadwal,
        array $validated,
        ?Prodi $loginProdi = null,
        $user = null,
        bool $deleteUnselected = false
    ): void {
        $items = $this->normalizePesertaList($validated);

        if ($deleteUnselected) {
            $dssIds = array_values(array_filter(array_column($items, 'daftar_sidang_skripsi_id')));
            $pjIds = array_values(array_filter(array_column($items, 'pengajuan_judul_id')));

            $deleteQuery = MahasiswaSidang::where('jadwal_sidang_id', $jadwal->id);
            if (!empty($dssIds) || !empty($pjIds)) {
                $deleteQuery->where(function ($q) use ($dssIds, $pjIds) {
                    if (!empty($dssIds)) {
                        $q->where(function ($sub) use ($dssIds) {
                            $sub->whereNotNull('daftar_sidang_skripsi_id')
                                ->whereNotIn('daftar_sidang_skripsi_id', $dssIds);
                        });
                    }
                    if (!empty($pjIds)) {
                        $q->orWhere(function ($sub) use ($pjIds) {
                            $sub->whereNull('daftar_sidang_skripsi_id')
                                ->whereNotIn('pengajuan_judul_id', $pjIds);
                        });
                    }
                });
            }
            $this->scopeMahasiswaSidangByUser($deleteQuery, $loginProdi, $user);
            $deleteQuery->delete();
        }

        foreach ($items as $item) {
            $dssId = $item['daftar_sidang_skripsi_id'] ?? null;
            $pjId = $item['pengajuan_judul_id'] ?? null;

            if ($dssId && !$pjId) {
                $dss = DaftarSidangSkripsi::find($dssId);
                if ($dss && !empty($dss->nim)) {
                    $pjId = PengajuanJudul::where('nim', $dss->nim)->latest('id')->value('id');
                }
            }

            $matchKeys = ['jadwal_sidang_id' => $jadwal->id];
            if ($dssId) {
                $matchKeys['daftar_sidang_skripsi_id'] = $dssId;
            } elseif ($pjId) {
                $matchKeys['pengajuan_judul_id'] = $pjId;
            } else {
                continue;
            }

            MahasiswaSidang::updateOrCreate($matchKeys, [
                'pengajuan_judul_id' => $pjId,
                'ketua_sidang'       => $item['ketua_sidang'] ?? null,
                'penguji_1'          => $item['penguji_1'] ?? null,
                'penguji_2'          => $item['penguji_2'] ?? null,
                'jam'                => $item['jam'] ?? null,
                'tempat'             => $item['tempat'] ?? null,
                'ruang'              => $item['ruang'] ?? null,
            ]);
        }
    }

    private function normalizePesertaList(array $validated): array
    {
        $list = [];

        if (!empty($validated['peserta']) && is_array($validated['peserta'])) {
            foreach ($validated['peserta'] as $item) {
                $dssId = !empty($item['daftar_sidang_skripsi_id']) ? (int) $item['daftar_sidang_skripsi_id'] : null;
                $pjId = !empty($item['pengajuan_judul_id']) ? (int) $item['pengajuan_judul_id'] : null;
                if ($dssId || $pjId) {
                    $list[] = [
                        'daftar_sidang_skripsi_id' => $dssId,
                        'pengajuan_judul_id'       => $pjId,
                        'ketua_sidang'             => $item['ketua_sidang'] ?? null,
                        'penguji_1'                => $item['penguji_1'] ?? null,
                        'penguji_2'                => $item['penguji_2'] ?? null,
                        'jam'                      => $item['jam'] ?? null,
                        'tempat'                   => $item['tempat'] ?? null,
                        'ruang'                    => $item['ruang'] ?? null,
                    ];
                }
            }
            return $list;
        }

        if (!empty($validated['daftar_sidang_skripsi_ids']) && is_array($validated['daftar_sidang_skripsi_ids'])) {
            foreach (array_unique(array_map('intval', $validated['daftar_sidang_skripsi_ids'])) as $dssId) {
                if ($dssId > 0) {
                    $list[] = ['daftar_sidang_skripsi_id' => $dssId];
                }
            }
            return $list;
        }

        if (!empty($validated['pengajuan_judul_ids']) && is_array($validated['pengajuan_judul_ids'])) {
            foreach (array_unique(array_map('intval', $validated['pengajuan_judul_ids'])) as $pjId) {
                if ($pjId > 0) {
                    $list[] = ['pengajuan_judul_id' => $pjId];
                }
            }
        }

        return $list;
    }
}
