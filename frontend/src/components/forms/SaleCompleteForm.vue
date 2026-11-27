<script setup>
import { reactive, ref } from 'vue'
import { api, formErrors } from '@/api'
import { toast } from '@/utils/feedback'
import { rupiah, today } from '@/utils/format'
import BaseModal from '@/components/BaseModal.vue'
import FormField from '@/components/FormField.vue'

// Selesaikan booking menjadi penjualan
const props = defineProps({ sale: { type: Object, required: true } })
const emit = defineEmits(['close', 'saved'])

const f = reactive({ price: props.sale.price, sale_date: today(), payment_status: 'Lunas' })
const errors = ref({})
const error = ref('')
const saving = ref(false)

async function submit() {
  saving.value = true
  errors.value = {}
  error.value = ''
  try {
    const r = await api.post(`/sales/${props.sale.id}/complete`, { ...f, price: Number(f.price) })
    toast(`Penjualan selesai. Laba ${rupiah(r.profit)}.`)
    emit('saved', r)
  } catch (e) {
    ({ fields: errors.value, message: error.value } = formErrors(e))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal title="Selesaikan penjualan" @close="emit('close')">
    <form class="row g-3" @submit.prevent="submit">
      <p class="col-12 mb-0 small">Booking oleh <b>{{ sale.customer_name }}</b>, DP {{ rupiah(sale.dp) }}.</p>
      <div class="col-sm-6"><FormField label="Harga final (Rp)" :error="errors.price"><input v-model="f.price" type="number" min="1" class="form-control" required /></FormField></div>
      <div class="col-sm-6"><FormField label="Tanggal terjual" :error="errors.sale_date"><input v-model="f.sale_date" type="date" class="form-control" required /></FormField></div>
      <div class="col-12">
        <FormField label="Status pembayaran" :error="errors.payment_status">
          <select v-model="f.payment_status" class="form-select"><option>Lunas</option><option>Belum lunas</option></select>
        </FormField>
      </div>
      <div v-if="error" class="col-12"><div class="alert alert-danger py-2 mb-0">{{ error }}</div></div>
      <div class="col-12 d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-light" @click="emit('close')">Batal</button>
        <button class="btn btn-primary" :disabled="saving">Simpan</button>
      </div>
    </form>
  </BaseModal>
</template>
