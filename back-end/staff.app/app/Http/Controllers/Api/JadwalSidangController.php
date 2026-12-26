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
    private function applyProdiScope($query, ?Prodi $loginProdi, $prodiId = null): void
    {
        $targetProdi = $loginProdi ?: ($prodiId ? Prodi::find($prodiId) : null);
        if (!$targetProdi && empty($prodiId)) {
            return;
        }

        $query->where(function ($q) use ($targetProdi, $prodiId) {
            if ($targetProdi) {
                $q->where('pengajuan_judul.prodi_id', $targetProdi->id)
                  ->orWhere('pengajuan_judul.prodi', $targetProdi->nama)
                  ->orWhere('pengajuan_judul.prodi', $targetProdi->alias)
                  ->orWhereRaw('LOWER(TRIM(pengajuan_judul.prodi)) = ?', [strtolower(trim($targetProdi->nama))])
                  ->orWhereRaw('LOWER(TRIM(pengajuan_judul.prodi)) = ?', [strtolower(trim($targetProdi->alias))]);
            } elseif (!empty($prodiId)) {
                $q->where('pengajuan_judul.prodi_id', $prodiId);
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

    public function getMahasiswa(Request $request)
    {
        $user = Auth::user();
        $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

        $query = PengajuanJudul::leftJoin('prodi', 'prodi.id', '=', 'pengajuan_judul.prodi_id')
            ->select(
                'pengajuan_judul.id',
                'pengajuan_judul.nim',
                'pengajuan_judul.nama_mhs',
                'pengajuan_judul.prodi_id',
                'pengajuan_judul.judul_proposal_skripsi',
                'pengajuan_judul.dosen_penasehat',
                'pengajuan_judul.jenis_kelamin',
                DB::raw('COALESCE(prodi.nama, pengajuan_judul.prodi) as nama_prodi')
            );

        $this->applyProdiScope($query, $loginProdi, $request->input('prodi_id'));
        $this->applyGenderScope($query, $user);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->orWhere('pengajuan_judul.nim', 'LIKE', "%{$search}%")
                  ->orWhere('pengajuan_judul.nama_mhs', 'LIKE', "%{$search}%")
                  ->orWhere('pengajuan_judul.judul_proposal_skripsi', 'LIKE', "%{$search}%")
                  ->orWhere('pengajuan_judul.dosen_penasehat', 'LIKE', "%{$search}%")
                  ->orWhere('pengajuan_judul.prodi', 'LIKE', "%{$search}%")
                  ->orWhere('prodi.nama', 'LIKE', "%{$search}%");
            });
        }

        $result = $query->orderBy('pengajuan_judul.id', 'desc')->get();

        return response()->json([
            'status'  => true,
            'data'    => $result,
            'message' => 'Data mahasiswa pengajuan judul berhasil diambil',
        ]);
    }

    public function index(Request $request)
    {
        Log::info('JadwalSidang index:', $request->all());

        $user = Auth::user();
        $loginProdi = $user?->prodi ?: ($user?->prodi_id ? Prodi::find($user->prodi_id) : null);

        $query = JadwalSidang::query()->withCount([
            'mahasiswaSidang' => function ($q) use ($loginProdi, $user) {
                if ($loginProdi || (strtolower($user?->level?->nama ?? '') !== 'admin' && in_array($user?->jenis_kelamin, ['L', 'P'], true))) {
                    $q->whereHas('pengajuanJudul', function ($pj) use ($loginProdi, $user) {
                        $this->applyProdiScope($pj, $loginProdi);
                        $this->applyGenderScope($pj, $user);
                    });
                }
            }
        ]);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('tgl_sidang', 'LIKE', "%{$search}%")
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
                'tgl_sidang'                     => 'required|date|unique:jadwal_sidang,tgl_sidang',
                'semester'                       => 'nullable|string|max:100',
                'tempat'                         => 'nullable|string|max:255',
                'pengajuan_judul_ids'            => 'nullable|array',
                'pengajuan_judul_ids.*'          => 'exists:pengajuan_judul,id',
                'peserta'                        => 'nullable|array',
                'peserta.*.pengajuan_judul_id'   => 'required|exists:pengajuan_judul,id',
                'peserta.*.ketua_sidang'         => 'nullable|string|max:255',
                'peserta.*.penguji_1'            => 'nullable|string|max:255',
                'peserta.*.penguji_2'            => 'nullable|string|max:255',
                'peserta.*.jam'                  => 'nullable|string|max:50',
                'peserta.*.tempat'               => 'nullable|string|max:255',
                'peserta.*.ruang'                => 'nullable|string|max:50',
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

                $pesertaMap = $this->normalizePesertaPayload($validated);
                foreach ($pesertaMap as $pjId => $item) {
                    MahasiswaSidang::updateOrCreate(
                        [
                            'jadwal_sidang_id'   => $jadwal->id,
                            'pengajuan_judul_id' => $pjId,
                        ],
                        [
                            'ketua_sidang' => $item['ketua_sidang'] ?? null,
                            'penguji_1'    => $item['penguji_1'] ?? null,
                            'penguji_2'    => $item['penguji_2'] ?? null,
                            'jam'          => $item['jam'] ?? null,
                            'tempat'       => $item['tempat'] ?? null,
                            'ruang'        => $item['ruang'] ?? null,
                        ]
                    );
                }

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

            $jadwal->load('mahasiswaSidang.pengajuanJudul');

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
                if ($loginProdi || (strtolower($user?->level?->nama ?? '') !== 'admin' && in_array($user?->jenis_kelamin, ['L', 'P'], true))) {
                    $q->whereHas('pengajuanJudul', function ($pj) use ($loginProdi, $user) {
                        $this->applyProdiScope($pj, $loginProdi);
                        $this->applyGenderScope($pj, $user);
                    });
                }
                $q->with('pengajuanJudul.prodiRel');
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
                'tgl_sidang'                     => ['required', 'date', Rule::unique('jadwal_sidang', 'tgl_sidang')->ignore($id)],
                'semester'                       => 'nullable|string|max:100',
                'tempat'                         => 'nullable|string|max:255',
                'pengajuan_judul_ids'            => 'nullable|array',
                'pengajuan_judul_ids.*'          => 'exists:pengajuan_judul,id',
                'peserta'                        => 'nullable|array',
                'peserta.*.pengajuan_judul_id'   => 'required|exists:pengajuan_judul,id',
                'peserta.*.ketua_sidang'         => 'nullable|string|max:255',
                'peserta.*.penguji_1'            => 'nullable|string|max:255',
                'peserta.*.penguji_2'            => 'nullable|string|max:255',
                'peserta.*.jam'                  => 'nullable|string|max:50',
                'peserta.*.tempat'               => 'nullable|string|max:255',
                'peserta.*.ruang'                => 'nullable|string|max:50',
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

                if ($request->has('peserta') || $request->has('pengajuan_judul_ids')) {
                    $pesertaMap = $this->normalizePesertaPayload($validated);
                    $ids = array_keys($pesertaMap);

                    // Hanya sinkronkan mahasiswa dalam cakupan prodi/gender user agar tidak menimpa peserta prodi lain
                    $deleteQuery = MahasiswaSidang::where('jadwal_sidang_id', $jadwal->id);
                    if (!empty($ids)) {
                        $deleteQuery->whereNotIn('pengajuan_judul_id', $ids);
                    }
                    if ($loginProdi || (strtolower($user?->level?->nama ?? '') !== 'admin' && in_array($user?->jenis_kelamin, ['L', 'P'], true))) {
                        $deleteQuery->whereHas('pengajuanJudul', function ($pj) use ($loginProdi, $user) {
                            $this->applyProdiScope($pj, $loginProdi);
                            $this->applyGenderScope($pj, $user);
                        });
                    }
                    $deleteQuery->delete();

                    foreach ($pesertaMap as $pjId => $item) {
                        MahasiswaSidang::updateOrCreate(
                            [
                                'jadwal_sidang_id'   => $jadwal->id,
                                'pengajuan_judul_id' => $pjId,
                            ],
                            [
                                'ketua_sidang' => $item['ketua_sidang'] ?? null,
                                'penguji_1'    => $item['penguji_1'] ?? null,
                                'penguji_2'    => $item['penguji_2'] ?? null,
                                'jam'          => $item['jam'] ?? null,
                                'tempat'       => $item['tempat'] ?? null,
                                'ruang'        => $item['ruang'] ?? null,
                            ]
                        );
                    }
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
                if ($loginProdi || (strtolower($user?->level?->nama ?? '') !== 'admin' && in_array($user?->jenis_kelamin, ['L', 'P'], true))) {
                    $q->whereHas('pengajuanJudul', function ($pj) use ($loginProdi, $user) {
                        $this->applyProdiScope($pj, $loginProdi);
                        $this->applyGenderScope($pj, $user);
                    });
                }
                $q->with('pengajuanJudul.prodiRel')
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

        $firstProdi = $loginProdi ?: ($jadwal->mahasiswaSidang->first()?->pengajuanJudul?->prodiRel);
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
            if (!$pj) {
                continue;
            }

            $dss = $daftarSidangByNim->get($pj->nim);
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
                'nama'      => $pj->nama_mhs,
                'nim'       => $pj->nim,
                'no_hp'     => $dss?->no_hp ?? $dss?->no_wa ?? '',
                'p1'        => $dss?->pembimbing1 ?: ($pj->dosen_penasehat ?: ''),
                'p2'        => $dss?->pembimbing2 ?: '',
                'ks'        => $ms->ketua_sidang ?: '',
                'penguji_1' => $ms->penguji_1 ?: '',
                'penguji_2' => $ms->penguji_2 ?: '',
                'judul'     => $dss?->judul_skripsi ?: $pj->judul_proposal_skripsi,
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

    private function normalizePesertaPayload(array $validated): array
    {
        $map = [];

        if (!empty($validated['peserta']) && is_array($validated['peserta'])) {
            foreach ($validated['peserta'] as $item) {
                $pjId = (int) ($item['pengajuan_judul_id'] ?? 0);
                if ($pjId > 0) {
                    $map[$pjId] = [
                        'ketua_sidang' => $item['ketua_sidang'] ?? null,
                        'penguji_1'    => $item['penguji_1'] ?? null,
                        'penguji_2'    => $item['penguji_2'] ?? null,
                        'jam'          => $item['jam'] ?? null,
                        'tempat'       => $item['tempat'] ?? null,
                        'ruang'        => $item['ruang'] ?? null,
                    ];
                }
            }
            return $map;
        }

        if (!empty($validated['pengajuan_judul_ids']) && is_array($validated['pengajuan_judul_ids'])) {
            foreach (array_unique(array_map('intval', $validated['pengajuan_judul_ids'])) as $pjId) {
                if ($pjId > 0) {
                    $map[$pjId] = [];
                }
            }
        }

        return $map;
    }
}
