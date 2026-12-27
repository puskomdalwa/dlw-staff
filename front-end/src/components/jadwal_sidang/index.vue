<script lang="ts" setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import Multiselect from "vue-multiselect";
import "vue-multiselect/dist/vue-multiselect.min.css";
import { debounce } from "vuetify/lib/util/helpers.mjs";
import { apiGet } from "../../services/api/request";

interface PesertaDetail {
  daftar_sidang_skripsi_id: number;
  ketua_sidang: string;
  penguji_1: string;
  penguji_2: string;
  jam: string;
  tempat: string;
  ruang: string;
}

const props = defineProps({
  modelValue: Object,
  isEdit: Boolean,
  errors: {
    type: Object,
    default: () => ({}),
  },
  btnLoading: {
    type: Boolean,
    default: false,
  },
});

const form = reactive({
  id: "" as string | number,
  tgl_sidang: new Date().toISOString().slice(0, 10),
  semester: "",
  tempat: "",
  pengajuan_judul_ids: [] as number[],
});

const pesertaDetails = reactive<Record<number, PesertaDetail>>({});
const listMahasiswa = ref<any[]>([]);
const listProdi = ref<any[]>([]);
const prodiFilter = ref("");
const searchKeyword = ref("");
const loadingMahasiswa = ref(false);
const isLoadingData = ref(false);

const optionsDosen = ref<string[]>([]);
const loadingDosen = ref(false);

function formatNamaDosen(dosen: any): string {
  if (!dosen) return "";
  if (typeof dosen === "string") return dosen;
  if (dosen.nama_gelar) return dosen.nama_gelar;

  const gelarDepan = (dosen.gelar_depan || "").trim();
  const gelarBelakang = (dosen.gelar_belakang || "").trim();
  let result = (dosen.nama || "").trim();

  if (gelarDepan) {
    const depanCheck = gelarDepan.replace(/\.+$/, "");
    const regex = new RegExp(`^${depanCheck}(\\.|\\s)`, "i");
    if (!regex.test(result)) {
      result = `${gelarDepan} ${result}`;
    }
  }

  if (gelarBelakang) {
    const cleanGelarBelakang = gelarBelakang.replace(/^[,\s]+/, "");
    const belakangNormalized = cleanGelarBelakang
      .replace(/\./g, "")
      .toLowerCase();
    const resultNormalized = result.replace(/\./g, "").toLowerCase();
    if (!resultNormalized.includes(belakangNormalized)) {
      result = `${result.replace(/^[,\s]+|[,\s]+$/g, "")}, ${cleanGelarBelakang}`;
    }
  }

  return result.trim();
}

const searchDosen = debounce(async (params: string) => {
  const keyword = (params || "").trim();
  if (!keyword) {
    optionsDosen.value = [];
    return;
  }

  try {
    loadingDosen.value = true;
    const response = await apiGet("/get-dosen", { search: keyword });
    if (response.success) {
      const list = response.data?.data || [];
      optionsDosen.value = list
        .map((d: any) => formatNamaDosen(d))
        .filter((name: string) => Boolean(name));
    }
  } catch (error) {
  } finally {
    loadingDosen.value = false;
  }
}, 300);

function addCustomDosen(newTag: string, id: number, field: "ketua_sidang" | "penguji_1" | "penguji_2") {
  const clean = newTag.trim();
  if (!clean) return;
  if (!optionsDosen.value.includes(clean)) {
    optionsDosen.value.push(clean);
  }
  ensurePesertaDetail(id);
  pesertaDetails[id][field] = clean;
}

function ensurePesertaDetail(id: number) {
  if (!pesertaDetails[id]) {
    pesertaDetails[id] = {
      daftar_sidang_skripsi_id: id,
      ketua_sidang: "",
      penguji_1: "",
      penguji_2: "",
      jam: "",
      tempat: "",
      ruang: "1",
    };
  }
}

const filteredMahasiswa = computed(() => {
  const kw = searchKeyword.value.trim().toLowerCase();
  if (!kw) return listMahasiswa.value;
  return listMahasiswa.value.filter((item: any) => {
    return (
      String(item.nim || "").toLowerCase().includes(kw) ||
      String(item.nama_mhs || "").toLowerCase().includes(kw) ||
      String(item.nama_prodi || "").toLowerCase().includes(kw) ||
      String(item.dosen_penasehat || "").toLowerCase().includes(kw) ||
      String(item.judul_proposal_skripsi || "").toLowerCase().includes(kw)
    );
  });
});

const selectedMahasiswaList = computed(() => {
  const byId = new Map<number, any>();
  for (const item of listMahasiswa.value) {
    byId.set(Number(item.id), item);
  }
  if (Array.isArray(props.modelValue?.mahasiswa_sidang)) {
    for (const ms of props.modelValue.mahasiswa_sidang) {
      const mhsId = Number(ms.daftar_sidang_skripsi_id ?? ms.pengajuan_judul_id);
      const src = ms.daftar_sidang_skripsi || ms.pengajuan_judul;
      if (src && !byId.has(mhsId)) {
        byId.set(mhsId, {
          id: mhsId,
          nim: src.nim,
          nama_mhs: src.nama || src.nama_mhs,
          nama_prodi: src.prodi_rel?.nama || src.prodi,
          pembimbing1: src.pembimbing1 || src.dosen_penasehat,
          pembimbing2: src.pembimbing2 || "",
          judul_proposal_skripsi: src.judul_skripsi || src.judul_proposal_skripsi,
        });
      }
    }
  }

  return form.pengajuan_judul_ids.map((id) => {
    ensurePesertaDetail(id);
    return (
      byId.get(id) || {
        id,
        nim: "-",
        nama_mhs: `Mahasiswa #${id}`,
        nama_prodi: "-",
        dosen_penasehat: "-",
        judul_proposal_skripsi: "-",
      }
    );
  });
});

const allVisibleChecked = computed(() => {
  if (filteredMahasiswa.value.length === 0) return false;
  return filteredMahasiswa.value.every((item: any) =>
    form.pengajuan_judul_ids.includes(Number(item.id))
  );
});

function isChecked(id: number | string): boolean {
  return form.pengajuan_judul_ids.includes(Number(id));
}

function toggleItem(id: number | string) {
  const numId = Number(id);
  const idx = form.pengajuan_judul_ids.indexOf(numId);
  if (idx === -1) {
    ensurePesertaDetail(numId);
    form.pengajuan_judul_ids.push(numId);
  } else {
    form.pengajuan_judul_ids.splice(idx, 1);
  }
}

function toggleAllVisible(event: Event) {
  const checked = (event.target as HTMLInputElement).checked;
  const visibleIds = filteredMahasiswa.value.map((item: any) => Number(item.id));
  if (checked) {
    visibleIds.forEach((id) => ensurePesertaDetail(id));
    const merged = new Set([...form.pengajuan_judul_ids, ...visibleIds]);
    form.pengajuan_judul_ids = Array.from(merged);
  } else {
    const visibleSet = new Set(visibleIds);
    form.pengajuan_judul_ids = form.pengajuan_judul_ids.filter(
      (id) => !visibleSet.has(id)
    );
  }
}

async function getProdi() {
  try {
    const response = await apiGet("/get-prodi");
    if (response.success) {
      const rawData = response.data?.data ?? response.data;
      listProdi.value = Array.isArray(rawData)
        ? rawData
        : rawData
          ? [rawData]
          : [];
    }
  } catch (error) {}
}

async function getMahasiswa() {
  try {
    loadingMahasiswa.value = true;
    const response = await apiGet("/jadwal-sidang/mahasiswa", {
      prodi_id: prodiFilter.value,
    });
    if (response.success) {
      listMahasiswa.value = response.data?.data || [];
    }
  } catch (error) {
  } finally {
    loadingMahasiswa.value = false;
  }
}

watch(prodiFilter, () => {
  getMahasiswa();
});

watch(
  () => props.modelValue,
  async (val) => {
    if (!props.isEdit) return;
    if (!val || !val.tgl_sidang) {
      isLoadingData.value = true;
      return;
    }

    isLoadingData.value = true;
    await new Promise((resolve) => setTimeout(resolve, 150));

    form.id = val.id ?? "";
    form.tgl_sidang = String(val.tgl_sidang).slice(0, 10);
    form.semester = val.semester ?? "";
    form.tempat = val.tempat ?? "";

    const existingIds: number[] = [];
    if (Array.isArray(val.mahasiswa_sidang)) {
      for (const ms of val.mahasiswa_sidang) {
        const mhsId = Number(ms.daftar_sidang_skripsi_id ?? ms.pengajuan_judul_id);
        if (!isNaN(mhsId) && mhsId > 0) {
          existingIds.push(mhsId);
          pesertaDetails[mhsId] = {
            daftar_sidang_skripsi_id: mhsId,
            ketua_sidang: ms.ketua_sidang ?? "",
            penguji_1: ms.penguji_1 ?? "",
            penguji_2: ms.penguji_2 ?? "",
            jam: ms.jam ?? "",
            tempat: ms.tempat ?? "",
            ruang: ms.ruang ?? "1",
          };
          [ms.ketua_sidang, ms.penguji_1, ms.penguji_2].forEach((n) => {
            if (n && !optionsDosen.value.includes(n)) {
              optionsDosen.value.push(n);
            }
          });
        }
      }
    }
    form.pengajuan_judul_ids = Array.from(new Set(existingIds));

    isLoadingData.value = false;
  },
  { immediate: true }
);

onMounted(() => {
  getProdi();
  getMahasiswa();
});

const emit = defineEmits(["submit"]);

function submitForm() {
  const peserta = form.pengajuan_judul_ids.map((id) => {
    ensurePesertaDetail(id);
    return {
      daftar_sidang_skripsi_id: id,
      ketua_sidang: pesertaDetails[id].ketua_sidang || null,
      penguji_1: pesertaDetails[id].penguji_1 || null,
      penguji_2: pesertaDetails[id].penguji_2 || null,
      jam: pesertaDetails[id].jam || null,
      tempat: pesertaDetails[id].tempat || null,
      ruang: pesertaDetails[id].ruang || null,
    };
  });

  emit("submit", {
    id: form.id,
    tgl_sidang: form.tgl_sidang,
    semester: form.semester,
    tempat: form.tempat,
    daftar_sidang_skripsi_ids: [...form.pengajuan_judul_ids],
    peserta,
  });
}
</script>

<template>
  <div class="row">
    <form @submit.prevent="submitForm">
      <div class="col-xl-12">
        <div class="card custom-card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <div class="card-title mb-0">
              {{ isEdit ? "Edit" : "Tambah" }} Jadwal Sidang
            </div>
            <span class="badge bg-primary-transparent fs-12">
              {{ form.pengajuan_judul_ids.length }} Mahasiswa Dipilih
            </span>
          </div>
          <div class="card-body">
            <div class="row gy-3">
              <div class="col-xl-3 col-md-6">
                <label class="form-label">
                  Tanggal Sidang <span class="text-danger">*</span>
                </label>
                <div v-if="isLoadingData" class="skeleton-input"></div>
                <input
                  v-else
                  type="date"
                  v-model="form.tgl_sidang"
                  class="form-control"
                  :class="{ 'is-invalid': errors?.tgl_sidang }"
                  required
                />
                <div v-if="errors?.tgl_sidang" class="invalid-feedback">
                  {{ errors.tgl_sidang[0] }}
                </div>
              </div>

              <div class="col-xl-3 col-md-6">
                <label class="form-label">Semester (untuk PDF) :</label>
                <div v-if="isLoadingData" class="skeleton-input"></div>
                <input
                  v-else
                  type="text"
                  v-model="form.semester"
                  class="form-control"
                  placeholder="Contoh: GANJIL 2026/2027"
                />
              </div>

              <div class="col-xl-3 col-md-6">
                <label class="form-label">Tempat Sidang :</label>
                <div v-if="isLoadingData" class="skeleton-input"></div>
                <input
                  v-else
                  type="text"
                  v-model="form.tempat"
                  class="form-control"
                  placeholder="Contoh: Mabna Abuya Hasan Baharun Lantai 5"
                />
              </div>

              <div class="col-xl-3 col-md-6" v-if="listProdi.length > 1">
                <label class="form-label">Filter Program Studi :</label>
                <select class="form-select" v-model="prodiFilter">
                  <option value="">Semua Program Studi</option>
                  <option v-for="p in listProdi" :key="p.id" :value="p.id">
                    {{ p.nama }}
                  </option>
                </select>
              </div>

              <div class="col-xl-3 col-md-6" v-else-if="listProdi.length === 1">
                <label class="form-label">Program Studi :</label>
                <input
                  type="text"
                  class="form-control"
                  :value="listProdi[0].nama"
                  readonly
                  disabled
                />
              </div>

              <div class="col-xl-4 ms-auto">
                <label class="form-label">Cari Mahasiswa :</label>
                <div class="input-group">
                  <input
                    type="text"
                    class="form-control"
                    v-model="searchKeyword"
                    placeholder="Cari NIM / Nama / Judul..."
                  />
                  <span class="input-group-text">
                    <i class="ri-search-line"></i>
                  </span>
                </div>
              </div>

              <div class="col-xl-12 mt-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <label class="form-label fw-semibold mb-0">
                    Daftar Mahasiswa (Daftar Sidang Skripsi) — Centang Mahasiswa yang Akan Sidang :
                  </label>
                  <small class="text-muted">
                    Menampilkan {{ filteredMahasiswa.length }} dari {{ listMahasiswa.length }} data
                  </small>
                </div>

                <div v-if="loadingMahasiswa || isLoadingData" class="text-center py-4 border rounded">
                  <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                  </div>
                </div>

                <div v-else-if="filteredMahasiswa.length === 0" class="text-center text-muted py-4 border rounded">
                  Tidak ada data mahasiswa daftar sidang skripsi yang tersedia.
                </div>

                <div v-else class="table-responsive border rounded" style="max-height: 360px; overflow-y: auto">
                  <table class="table table-hover table-bordered table-sm align-middle mb-0">
                    <thead class="table-light sticky-top" style="z-index: 1">
                      <tr>
                        <th class="text-center" style="width: 45px">
                          <input
                            class="form-check-input"
                            type="checkbox"
                            :checked="allVisibleChecked"
                            @change="toggleAllVisible"
                            title="Pilih Semua yang Tampil"
                          />
                        </th>
                        <th style="width: 45px">No</th>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <th>Program Studi</th>
                        <th>Pembimbing</th>
                        <th>Judul Skripsi</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="(mhs, idx) in filteredMahasiswa"
                        :key="mhs.id"
                        :class="{ 'table-primary': isChecked(mhs.id) }"
                        style="cursor: pointer"
                        @click="toggleItem(mhs.id)"
                      >
                        <td class="text-center" @click.stop>
                          <input
                            class="form-check-input"
                            type="checkbox"
                            :checked="isChecked(mhs.id)"
                            @change="toggleItem(mhs.id)"
                          />
                        </td>
                        <td>{{ idx + 1 }}</td>
                        <td class="text-nowrap">{{ mhs.nim }}</td>
                        <td class="fw-medium">{{ mhs.nama_mhs || mhs.nama }}</td>
                        <td>{{ mhs.nama_prodi || "-" }}</td>
                        <td>
                          <div><small><strong>P1:</strong> {{ mhs.pembimbing1 || mhs.dosen_penasehat || "-" }}</small></div>
                          <div v-if="mhs.pembimbing2"><small><strong>P2:</strong> {{ mhs.pembimbing2 }}</small></div>
                        </td>
                        <td style="min-width: 240px">{{ mhs.judul_skripsi || mhs.judul_proposal_skripsi }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <div v-if="errors?.pengajuan_judul_ids" class="text-danger small mt-1">
                  {{ errors.pengajuan_judul_ids[0] }}
                </div>
              </div>

              <!-- Input Tim Penguji & Sesi untuk Mahasiswa Terpilih -->
              <div class="col-xl-12 mt-4" v-if="selectedMahasiswaList.length > 0">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <label class="form-label fw-semibold mb-0 text-primary">
                    Pengaturan Ketua Sidang, Penguji 1, Penguji 2 & Sesi ({{ selectedMahasiswaList.length }} Mahasiswa) :
                  </label>
                  <small class="text-muted">Ketik nama dosen untuk mencari dari database dosen atau tambah manual</small>
                </div>

                <div class="border rounded penguji-table-wrap">
                  <table class="table table-bordered table-sm align-middle mb-0">
                    <thead class="table-light">
                      <tr>
                        <th style="width: 40px">No</th>
                        <th style="min-width: 170px">Mahasiswa / NIM</th>
                        <th style="width: 120px">Jam</th>
                        <th style="width: 85px">Ruang</th>
                        <th style="min-width: 220px">Ketua Sidang (KS)</th>
                        <th style="min-width: 220px">Penguji 1</th>
                        <th style="min-width: 220px">Penguji 2</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(mhs, idx) in selectedMahasiswaList" :key="mhs.id">
                        <td class="text-center">{{ idx + 1 }}</td>
                        <td>
                          <div class="fw-semibold">{{ mhs.nama_mhs }}</div>
                          <small class="text-muted">{{ mhs.nim }}</small>
                        </td>
                        <td>
                          <input
                            type="text"
                            class="form-control form-control-sm"
                            v-model="pesertaDetails[mhs.id].jam"
                            placeholder="17.00-18.00"
                          />
                        </td>
                        <td>
                          <input
                            type="text"
                            class="form-control form-control-sm"
                            v-model="pesertaDetails[mhs.id].ruang"
                            placeholder="1"
                          />
                        </td>
                        <td>
                          <Multiselect
                            v-model="pesertaDetails[mhs.id].ketua_sidang"
                            :options="optionsDosen"
                            :searchable="true"
                            :internal-search="false"
                            :taggable="true"
                            :loading="loadingDosen"
                            open-direction="bottom"
                            tag-placeholder="Gunakan nama ini"
                            placeholder="Cari / ketik Ketua Sidang"
                            @search-change="searchDosen"
                            @tag="(t: string) => addCustomDosen(t, mhs.id, 'ketua_sidang')"
                          />
                        </td>
                        <td>
                          <Multiselect
                            v-model="pesertaDetails[mhs.id].penguji_1"
                            :options="optionsDosen"
                            :searchable="true"
                            :internal-search="false"
                            :taggable="true"
                            :loading="loadingDosen"
                            open-direction="bottom"
                            tag-placeholder="Gunakan nama ini"
                            placeholder="Cari / ketik Penguji 1"
                            @search-change="searchDosen"
                            @tag="(t: string) => addCustomDosen(t, mhs.id, 'penguji_1')"
                          />
                        </td>
                        <td>
                          <Multiselect
                            v-model="pesertaDetails[mhs.id].penguji_2"
                            :options="optionsDosen"
                            :searchable="true"
                            :internal-search="false"
                            :taggable="true"
                            :loading="loadingDosen"
                            open-direction="bottom"
                            tag-placeholder="Gunakan nama ini"
                            placeholder="Cari / ketik Penguji 2"
                            @search-change="searchDosen"
                            @tag="(t: string) => addCustomDosen(t, mhs.id, 'penguji_2')"
                          />
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          <div class="card-footer d-flex justify-content-between">
            <router-link to="/jadwal-sidang" class="btn btn-secondary-light btn-wave">
              Batal
            </router-link>
            <button class="btn btn-primary-light btn-wave" :disabled="btnLoading">
              <span
                v-if="btnLoading"
                class="spinner-border spinner-border-sm me-2"
                role="status"
                aria-hidden="true"
              ></span>
              {{ btnLoading ? (isEdit ? "Mengupdate..." : "Menyimpan...") : isEdit ? "Update" : "Simpan" }}
            </button>
          </div>
        </div>
      </div>
    </form>
  </div>
</template>

<style scoped>
.penguji-table-wrap {
  overflow: visible;
}

:deep(.multiselect--active) {
  position: relative;
  z-index: 9999 !important;
}

:deep(.multiselect__content-wrapper) {
  z-index: 9999 !important;
  min-width: 260px;
}

.skeleton-input {
  height: 38px;
  background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
  background-size: 200% 100%;
  animation: skeleton-loading 1.5s infinite;
  border-radius: 5px;
}

@keyframes skeleton-loading {
  0% {
    background-position: 200% 0;
  }
  100% {
    background-position: -200% 0;
  }
}
</style>
