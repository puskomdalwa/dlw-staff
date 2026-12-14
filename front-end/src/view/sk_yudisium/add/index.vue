<script lang="ts">
import { ref, defineComponent } from "vue";
import FormComponent from "../../../components/sk_yudisium/index.vue";
import { apiPost } from "../../../services/api/request";
import { toast } from "vue3-toastify";
import Swal from "sweetalert2";
import router from "../../../router";

export default defineComponent({
  components: {
    FormComponent,
  },
  setup() {
    const loading = ref(false);
    const errors = ref<any>({});

    async function submit(params: any) {
      try {
        errors.value = {};
        loading.value = true;

        const isExcelMode = params instanceof FormData;
        const endpoint = isExcelMode ? "/sk-yudisium/import" : "/sk-yudisium";

        const response = await apiPost(endpoint, params);

        if (response.success == true && (response.data?.status === true || response.data?.status === undefined)) {
          if (isExcelMode) {
            const dataResult = response.data?.data;
            const successCount = dataResult?.success || 0;
            const failedCount = dataResult?.failed || 0;
            const siakadSync = dataResult?.siakad_sync;
            const siakadInfo = siakadSync
              ? `<p class="mb-0 mt-2 small text-info-emphasis">
                  Pengiriman nilai ke SIAKAD: <strong>${siakadSync.total_batches || 0}</strong> batch (${siakadSync.total_items || 0} data) berstatus <strong>${siakadSync.mode === "sync" ? (siakadSync.success ? "Success" : "Perlu Cek") : "Antrean Queue"}</strong>. Pantau detailnya di tombol <strong>Log Kirim SIAKAD</strong>.
                 </p>`
              : "";

            await Swal.fire({
              icon: "success",
              title: "Import Berhasil!",
              html: `
                <div class="text-start">
                  <p class="mb-2"><strong>${successCount}</strong> data SK Yudisium berhasil dibuat beserta dokumen PDF-nya.</p>
                  ${failedCount > 0 ? `<p class="text-danger mb-0"><strong>${failedCount}</strong> baris gagal atau dilewati.</p>` : ""}
                  ${siakadInfo}
                </div>
              `,
              confirmButtonText: "Lihat Data",
            });
          } else {
            toast.success("Data SK Yudisium Berhasil Ditambahkan", {
              theme: "auto",
              icon: true,
              hideProgressBar: true,
              autoClose: true,
              position: "top-right",
            });
          }

          router.push({ path: "/sk-yudisium" });
        } else {
          const errResp = (response.error as any)?.response;
          if (errResp?.status === 422) {
            errors.value = errResp.data?.errors || {};
            const firstFieldErr = Object.values(errors.value || {})[0] as any;
            const detailMsg =
              errResp.data?.message ||
              (Array.isArray(firstFieldErr) ? firstFieldErr[0] : firstFieldErr) ||
              "Validasi gagal, periksa kembali input Anda.";
            if (isExcelMode) {
              Swal.fire({
                icon: "error",
                title: "Import Gagal",
                text: detailMsg,
              });
            } else {
              toast.error(detailMsg);
            }
          } else {
            const errorMsg =
              errResp?.data?.message ||
              response.data?.message ||
              "Gagal menyimpan data SK Yudisium";
            Swal.fire({
              icon: "error",
              title: "Gagal",
              text: errorMsg,
            });
          }
        }
      } catch (error: any) {
        toast.error("Terjadi kesalahan saat memproses data");
      } finally {
        loading.value = false;
      }
    }

    return {
      loading,
      submit,
      errors,
    };
  },
});
</script>

<template>
  <FormComponent
    @submit="submit"
    :isEdit="false"
    :errors="errors"
    :btnLoading="loading"
  />
</template>
