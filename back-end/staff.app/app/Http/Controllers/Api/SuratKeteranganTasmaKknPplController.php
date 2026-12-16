<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\UploudSuratToDrive;
use App\Models\LogSurat;
use App\Models\NoSurat;
use App\Models\Prodi;
use App\Models\SuratKeteranganTasmaKknPpl;
use App\Models\TandaTangan;
use App\Services\SuratService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class SuratKeteranganTasmaKknPplController extends Controller
{
    public function index(Request $request)
    {
        $data = SuratKeteranganTasmaKknPpl::leftJoin('prodi', 'prodi.id', '=', 'surat_keterangan_tasma_kkn_ppl.prodi_id');

        $data->select(
            'surat_keterangan_tasma_kkn_ppl.id as id',
            'surat_keterangan_tasma_kkn_ppl.nomor_surat',
            'surat_keterangan_tasma_kkn_ppl.ketua',
            'surat_keterangan_tasma_kkn_ppl.nama_lengkap',
            'surat_keterangan_tasma_kkn_ppl.tempat_lahir',
            'surat_keterangan_tasma_kkn_ppl.tanggal_lahir',
            'surat_keterangan_tasma_kkn_ppl.nim',
            'surat_keterangan_tasma_kkn_ppl.prodi_id',
            'surat_keterangan_tasma_kkn_ppl.jenis_kelamin',
            'surat_keterangan_tasma_kkn_ppl.prodi_mhs',
            'surat_keterangan_tasma_kkn_ppl.alamat_rumah',
            'surat_keterangan_tasma_kkn_ppl.kelas_pondok',
            'surat_keterangan_tasma_kkn_ppl.tanggal',
            'surat_keterangan_tasma_kkn_ppl.drive_file_id',
            'surat_keterangan_tasma_kkn_ppl.drive_link',
            'surat_keterangan_tasma_kkn_ppl.status',
            'surat_keterangan_tasma_kkn_ppl.created_at',
            'surat_keterangan_tasma_kkn_ppl.updated_at',
            'prodi.nama as nama_prodi',
            'prodi.alias as alias_prodi',
            'prodi.nama_kepala as nama_kepala_prodi'
        );

        if ($request->filled("prodi_id")) {
            $data->where('prodi_id', $request->prodi_id);
        }

        $login = Auth::user()->prodi;
        if ($login) {
            $data->where('prodi_id', $login->id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $data->where(function ($q) use ($search) {
                $q->orWhere('nim', 'like', "%{$search}%")
                    ->orWhere('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('prodi_mhs', 'like', "%{$search}%")
                    ->orWhere('kelas_pondok', 'like', "%{$search}%");
            });
        }

        $auth = Auth::user()->jenis_kelamin;
        if ($auth == 'L') {
            $data->where('surat_keterangan_tasma_kkn_ppl.jenis_kelamin', 'L');
        } else {
            $data->where('surat_keterangan_tasma_kkn_ppl.jenis_kelamin', 'P');
        }

        $data->orderBy(
            $request->input('sortBy', 'id'),
            $request->input('sortType', 'desc')
        );

        $data = $data->paginate($request->input('limit', 10));

        return response()->json(
            [
                'status' => true,
                'data' => $data,
                'message' => 'Data berhasil diambil'
            ]
        );
    }

    public function store(Request $request)
    {
        Log::info($request->all());
        try {
            $validator = Validator::make($request->all(), [
                'prodi_id' => 'nullable|exists:prodi,id',
                'no_surat' => 'required|string|max:255|unique:nomor,nomor',
                'tanda_tangan_id' => 'nullable|exists:tanda_tangan,id',
                'nama_mhs' => 'required|string|max:255',
                'tempat_lahir' => 'required|string|max:100',
                'tanggal_lahir' => 'required|date',
                'nim' => 'required|string|max:255',
                'prodi_mhs' => 'required|string|max:255',
                'alamat_rumah' => 'required|string',
                'kelas_pondok' => 'required|string|max:255',
                'tanggal' => 'required|date',
                'petanda_tangan' => 'nullable|in:ya,tidak,stempel',
                'ketua' => 'nullable|string|max:255',
                'nidn' => 'nullable|string|max:255',
            ], [
                'no_surat.unique' => 'Nomor surat sudah terpakai',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => false,
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validate = $validator->validated();
            Log::info($validate);

            $login = $validate['prodi_mhs'];
            $no_surat = $validate['no_surat'];

            $noSurat = \App\Services\SuratService::formatNomorSurat('STTKP', $no_surat, $validate['tanggal'], $validate['prodi_id'] ?? null);

            $sktkp                = new SuratKeteranganTasmaKknPpl();
            $sktkp->nomor_surat   = $noSurat;
            $settingTasma = \App\Models\SettingJabatan::with('tandaTangan')->where('kunci_jabatan', 'ketua_tasma')->first();
            $sktkp->tanda_tangan_id = $validate['tanda_tangan_id'] ?? ($settingTasma ? $settingTasma->tanda_tangan_id : null);
            $sktkp->ketua = $settingTasma && $settingTasma->tandaTangan ? $settingTasma->tandaTangan->nama : null;

            $sktkp->nama_lengkap  = $validate['nama_mhs'];
            $sktkp->tempat_lahir  = $validate['tempat_lahir'];
            $sktkp->tanggal_lahir = $validate['tanggal_lahir'];
            $sktkp->nim           = $validate['nim'];
            $sktkp->prodi_id      = $validate['prodi_id'] ?? null;
            $sktkp->jenis_kelamin = Auth::user()->jenis_kelamin;
            $sktkp->prodi_mhs     = $validate['prodi_mhs'];
            $sktkp->alamat_rumah  = $validate['alamat_rumah'];
            $sktkp->kelas_pondok  = $validate['kelas_pondok'];
            $sktkp->tanggal       = $validate['tanggal'];
            $sktkp->user_id       = Auth::user()->id;
            $sktkp->status        = 'pending';
            $sktkp->petanda_tangan = $validate['petanda_tangan'] ?? 'tidak';
            
            $signer = \App\Services\SuratService::resolveSigner('STTKP', [
                'prodi_id' => $validate['prodi_id'] ?? null,
                'tanda_tangan_id' => $validate['tanda_tangan_id'] ?? null,
                'ketua' => $validate['ketua'] ?? null,
                'nidn' => $validate['nidn'] ?? ($validate['nidn_kepala'] ?? null),
            ]);
            $sktkp->ketua = $signer['ketua'];
            $sktkp->nidn = $signer['nidn'];
            $sktkp->save();

            $Nomor                = new NoSurat();
            $Nomor->nomor = $no_surat;
            $Nomor->user_id       = Auth::user()->id;
            $Nomor->save();

            $log                  = new LogSurat();
            $log->nomor = $no_surat;
            $log->nomor_surat   = $noSurat;
            $log->nama_surat    = 'Surat Keterangan TASMA, KKN, PPL';
            $log->user_id       = Auth::user()->id;
            $log->save();

            // Re-fetch record with joins to build the new PDF
            $data = SuratKeteranganTasmaKknPpl::leftJoin('prodi', 'prodi.id', '=', 'surat_keterangan_tasma_kkn_ppl.prodi_id')
                ->leftJoin('fakultas_prodi', 'fakultas_prodi.prodi_id', '=', 'prodi.id')
                ->leftJoin('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
                ->leftJoin('tanda_tangan', 'tanda_tangan.id', '=', 'surat_keterangan_tasma_kkn_ppl.tanda_tangan_id')
                ->select(
                    'fakultas.nama as fakultas',
                    'surat_keterangan_tasma_kkn_ppl.*',
                    'prodi.nama as nama_prodi',
                    'prodi.alias as alias_prodi',
                    'tanda_tangan.nama as nama_ttd',
                    'tanda_tangan.gambar as ttd',
                )
                ->where('surat_keterangan_tasma_kkn_ppl.id', $sktkp->id)
                ->first();

            if ($data) {
                $pdfData = $this->buildPdfData($data);
                $pdf = Pdf::loadView('pdf.surat_tasma_kkn_ppl', $pdfData)->setPaper('a4', 'portrait');

                $prodiName = Auth::user()?->prodi ? Auth::user()->prodi->nama : ($data->nama_prodi ?? 'UMUM');
                $directory = \App\Services\SuratService::resolvePdfDirectory($prodiName, 'SuratKeteranganTasmaKknPplController');
                $safeNim = \App\Services\SuratService::sanitizeFileSegment($data->nim ?? null, (string) $data->id);
                $fileName = 'surat_keterangan_tasma_kkn_ppl_' . $safeNim . '_' . uniqid() . '.pdf';

                $path = $directory . $fileName;
                $pdf->save($path);

                $data->update(['local_path' => $path]);

                $nameTable = 'Surat Keterangan TASMA, KKN, PPL';
                UploudSuratToDrive::dispatch($data->id, $nameTable, $data->nama_prodi, SuratKeteranganTasmaKknPpl::class);
            }

            return response()->json([
                'status' => true,
                'message' => 'Data berhasil ditambahkan'
            ]);
        } catch (\Throwable $th) {
            Log::error($th->getMessage());
            return response()->json([
                'status' => false,
                'message' => 'Data gagal ditambahkan'
            ]);
        }
    }

    public function show($id)
    {
        $sktkp = SuratKeteranganTasmaKknPpl::leftJoin('prodi', 'prodi.id', '=', 'surat_keterangan_tasma_kkn_ppl.prodi_id')
            ->select(
                'surat_keterangan_tasma_kkn_ppl.*',
                'prodi.nama as nama_prodi',
                'prodi.alias as alias_prodi',
                'prodi.nama_kepala as nama_kepala_prodi'
            )
            ->where('surat_keterangan_tasma_kkn_ppl.id', $id)
            ->first();

        if (!$sktkp) {
            return response()->json([
                'status' => false,
                'message' => 'Data tidak ditemukan'
            ], 404);
        }


        $nomorStr = $sktkp->nomor_surat ?? $sktkp->nomor ?? null;
        if ($nomorStr) {
            $parts = explode('/', $nomorStr);
            $firstPart = $parts[0];
            if (strpos($firstPart, '-') !== false) {
                $firstPart = substr($firstPart, strpos($firstPart, '-') + 1);
            }
            $sktkp->no_surat = trim($firstPart);
        }

        return response()->json([
            'status' => true,
            'data' => $sktkp,
            'message' => 'Data berhasil diambil'
        ]);
    }

    public function update(Request $request, $id)
    {
        Log::info($request->all());
        try {
            $validator = Validator::make($request->all(), [
                'no_surat' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($id) {
                        $sktkp = \App\Models\SuratKeteranganTasmaKknPpl::find($id);
                        if ($sktkp) {
                            $originalNoSurat = '';
                            $nomorStr = $sktkp->nomor_surat ?? $sktkp->nomor ?? null;
                            if ($nomorStr) {
                                $parts = explode('/', $nomorStr);
                                $firstPart = $parts[0];
                                if (strpos($firstPart, '-') !== false) {
                                    $firstPart = substr($firstPart, strpos($firstPart, '-') + 1);
                                }
                                $originalNoSurat = trim($firstPart);
                            }
                            if ($value !== $originalNoSurat) {
                                if (\App\Models\NoSurat::where('nomor', $value)->exists()) {
                                    $fail('Nomor surat sudah terpakai.');
                                }
                            }
                        }
                    }
                ],
                'prodi_id' => 'nullable|exists:prodi,id',
                'tanda_tangan_id' => 'nullable|exists:tanda_tangan,id',
                'nama_mhs' => 'required|string|max:255',
                'tempat_lahir' => 'required|string|max:100',
                'tanggal_lahir' => 'required|date',
                'nim' => 'required|string|max:255',
                'prodi_mhs' => 'required|string|max:255',
                'alamat_rumah' => 'required|string',
                'kelas_pondok' => 'required|string|max:255',
                'tanggal' => 'required|date',
                'petanda_tangan' => 'nullable|in:ya,tidak,stempel',
                'ketua' => 'nullable|string|max:255',
                'nidn' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => false,
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validate = $validator->validated();




            $sktkp = SuratKeteranganTasmaKknPpl::find($id);
            if (!$sktkp) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data tidak ditemukan'
                ]);
            }

            $oldDriveFileId = $sktkp->drive_file_id;
            $oldLocalPath = $sktkp->local_path;

            $noSurat = \App\Services\SuratService::formatNomorSurat('STTKP', $validate['no_surat'], $validate['tanggal'], $validate['prodi_id'] ?? null);
            $sktkp->nomor_surat = $noSurat;

            $settingTasma = \App\Models\SettingJabatan::with('tandaTangan')
                ->where('kunci_jabatan', 'ketua_tasma')
                ->first();

            $sktkp->prodi_id = $validate['prodi_id'] ?? $sktkp->prodi_id;
            $sktkp->tanda_tangan_id = $settingTasma?->tanda_tangan_id
                ?? (!empty($validate['tanda_tangan_id']) ? $validate['tanda_tangan_id'] : $sktkp->tanda_tangan_id);
            $sktkp->nama_lengkap = $validate['nama_mhs'];
            $sktkp->tempat_lahir = $validate['tempat_lahir'];
            $sktkp->tanggal_lahir = $validate['tanggal_lahir'];
            $sktkp->nim = $validate['nim'];
            $sktkp->jenis_kelamin = Auth::user()->jenis_kelamin;
            $sktkp->prodi_mhs = $validate['prodi_mhs'];
            $sktkp->alamat_rumah = $validate['alamat_rumah'];
            $sktkp->kelas_pondok = $validate['kelas_pondok'];
            $sktkp->tanggal = $validate['tanggal'];

            // Delete old file from Google Drive if exists
            if (!empty($oldDriveFileId)) {
                \App\Services\GoogleDrive::deleteFile($oldDriveFileId);
            }
            if (!empty($oldLocalPath) && file_exists($oldLocalPath)) {
                @unlink($oldLocalPath);
            }

            $sktkp->drive_file_id = null;
            $sktkp->drive_link = null;
            $sktkp->tanggal = $validate['tanggal'];
            $sktkp->petanda_tangan = $validate['petanda_tangan'] ?? 'tidak';
            
            $signer = \App\Services\SuratService::resolveSigner('STTKP', [
                'prodi_id' => $validate['prodi_id'] ?? $sktkp->prodi_id ?? null,
                'tanda_tangan_id' => $settingTasma?->tanda_tangan_id ?? ($validate['tanda_tangan_id'] ?? null),
                'ketua' => $settingTasma?->tandaTangan?->nama ?? ($validate['ketua'] ?? null),
                'nidn' => $settingTasma?->nidn ?? ($validate['nidn'] ?? ($validate['nidn_kepala'] ?? null)),
            ]);
            $sktkp->ketua = $signer['ketua'] ?? $sktkp->ketua;
            $sktkp->nidn = $signer['nidn'] ?? $sktkp->nidn;
            $sktkp->save();

            // Re-fetch record with joins to build the new PDF
            $data = SuratKeteranganTasmaKknPpl::leftJoin('prodi', 'prodi.id', '=', 'surat_keterangan_tasma_kkn_ppl.prodi_id')
                ->leftJoin('fakultas_prodi', 'fakultas_prodi.prodi_id', '=', 'prodi.id')
                ->leftJoin('fakultas', 'fakultas.id', '=', 'fakultas_prodi.fakultas_id')
                ->leftJoin('tanda_tangan', 'tanda_tangan.id', '=', 'surat_keterangan_tasma_kkn_ppl.tanda_tangan_id')
                ->select(
                    'fakultas.nama as fakultas',
                    'surat_keterangan_tasma_kkn_ppl.*',
                    'prodi.nama as nama_prodi',
                    'prodi.alias as alias_prodi',
                    'tanda_tangan.nama as nama_ttd',
                    'tanda_tangan.gambar as ttd',
                )
                ->where('surat_keterangan_tasma_kkn_ppl.id', $sktkp->id)
                ->first();

            if ($data) {
                $pdfData = $this->buildPdfData($data);
                $pdf = Pdf::loadView('pdf.surat_tasma_kkn_ppl', $pdfData)->setPaper('a4', 'portrait');

                $prodiName = Auth::user()?->prodi ? Auth::user()->prodi->nama : ($data->nama_prodi ?? 'UMUM');
                $directory = \App\Services\SuratService::resolvePdfDirectory($prodiName, 'SuratKeteranganTasmaKknPplController');
                $safeNim = \App\Services\SuratService::sanitizeFileSegment($data->nim ?? null, (string) $data->id);
                $fileName = 'surat_keterangan_tasma_kkn_ppl_' . $safeNim . '_' . uniqid() . '.pdf';

                $path = $directory . $fileName;
                $pdf->save($path);

                $data->update(['local_path' => $path]);

                $nameTable = 'Surat Keterangan TASMA, KKN, PPL';
                UploudSuratToDrive::dispatch($data->id, $nameTable, $data->nama_prodi, SuratKeteranganTasmaKknPpl::class);
            }

            return response()->json([
                'status' => true,
                'message' => 'Data berhasil diupdate'
            ]);
        } catch (\Throwable $th) {
            Log::error($th);
            return response()->json([
                'status' => false,
                'message' => 'Data gagal diupdate'
            ]);
        }
    }

    public function destroy($id)
    {
        try {
            $sktkp = SuratKeteranganTasmaKknPpl::find($id);
            if (!$sktkp) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data tidak ditemukan'
                ], 404);
            }

            $sktkp->delete();

            return response()->json([
                'status' => true,
                'message' => 'Data berhasil dihapus'
            ]);
        } catch (\Throwable $th) {
            Log::error($th);
            return response()->json([
                'status' => false,
                'message' => 'Data gagal dihapus'
            ]);
        }
    }

    public function downloadPdf($id)
    {
        try {
            $data = SuratKeteranganTasmaKknPpl::find($id);

            if (!$data) {
                return response()->json(['status' => false, 'message' => 'Data tidak ditemukan'], 404);
            }

            if (empty($data->local_path) || !file_exists($data->local_path)) {
                return response()->json(['status' => false, 'message' => 'File PDF tidak ditemukan di server'], 404);
            }

            $fileName = basename($data->local_path);

            return response()->file($data->local_path, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $fileName . '"'
            ]);
        } catch (\Throwable $th) {
            \Illuminate\Support\Facades\Log::error($th->getMessage());
            return response()->json(['status' => false, 'message' => 'Gagal download PDF']);
        }
    }

    private function buildPdfData($data)
    {
        $kopPath = base_path('../public_html/img/kop.jpg');
        $kopBase64 = \App\Services\SuratService::getBase64Image($kopPath);

        // Fetch signature from setting_jabatan
        $settingTasma = \App\Models\SettingJabatan::with('tandaTangan')->where('kunci_jabatan', 'ketua_tasma')->first();
        $namaKetua = 'Ketua TASMA';
        $tddBase64 = '';

        if ($settingTasma && $settingTasma->tandaTangan) {
            $namaKetua = $settingTasma->tandaTangan->nama;
        }

        if (isset($data->petanda_tangan) && in_array($data->petanda_tangan, ['ya'])) {
            if ($settingTasma && $settingTasma->tandaTangan) {
                if ($settingTasma->tandaTangan->gambar) {
                    if (str_starts_with($settingTasma->tandaTangan->gambar, 'data:image')) {
                        $tddBase64 = $settingTasma->tandaTangan->gambar;
                    } else {
                        $tddPath = base_path('../public_html/' . $settingTasma->tandaTangan->gambar);
                        if (file_exists($tddPath)) {
                            $tddBase64 = \App\Services\SuratService::getBase64Image($tddPath);
                        }
                    }
                } elseif ($settingTasma->tandaTangan->tdd) {
                    $tddBase64 = $settingTasma->tandaTangan->tdd;
                }
            }
        }

        $stempelBase64 = '';
        if (isset($data->petanda_tangan) && in_array($data->petanda_tangan, ['ya', 'stempel'])) {
            $stempelPath = base_path('../public_html/img/stempel.png');
            if (file_exists($stempelPath)) {
                $stempelBase64 = \App\Services\SuratService::getBase64Image($stempelPath, 'image/png');
            }
        }

        return [
            'nomor_surat' => $data->nomor_surat,
            'ketua' => !empty($data->ketua) ? $data->ketua : $namaKetua,
            'nidn' => $data->nidn,
            'nama' => $data->nama_lengkap,
            'tempat_lahir' => $data->tempat_lahir,
            'tanggal_lahir' => \App\Services\SuratService::formatTanggalIndonesian($data->tanggal_lahir),
            'nim' => $data->nim,
            'tanggal' => \App\Services\SuratService::formatTanggalIndonesian($data->tanggal),
            'fakultas' => $data->fakultas,
            'prodi' => $data->prodi_mhs,
            'alamat' => $data->alamat_rumah,
            'kelas' => $data->kelas_pondok,
            'jenis_kelamin' => $data->jenis_kelamin,
            'tanggal_surat' => \App\Services\SuratService::formatTanggalIndonesian($data->tanggal),
            'kopBase64' => $kopBase64,
            'ttd' => $tddBase64,
            'stempel' => $stempelBase64,
                    'petanda_tangan' => $data->petanda_tangan ?? ($petandaTangan ?? 'tidak'),
        ];
    }

    public function getProdi()
    {
        try {
            $login = Auth::user()->prodi;
            if ($login) {
                $prodi = Prodi::where('id', $login->id)->first();
            } else {
                $prodi = Prodi::all();
            }
            return response()->json([
                'status' => true,
                'data' => $prodi
            ]);
        } catch (\Throwable $th) {
            Log::info($th->getMessage());
            return response()->json([
                'status' => false,
                'message' => 'Data gagal diunduh'
            ]);
        }
    }
}
