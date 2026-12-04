<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, formErrors } from '@/api'
import { toast } from '@/utils/feedback'
import { rupiah, today } from '@/utils/format'
import BaseModal from '@/components/BaseModal.vue'
import FormField from '@/components/FormField.vue'

// Booking / penjualan langsung. Kalau motor diisi, motor sudah terpilih.
const props = defineProps({ motor: { type: Object, default: null } })
const emit = defineEmits(['close', 'saved'])

const motors = ref([])
const customers = ref([])
const custMode = ref('lama')
const f = reactive({ motor_id: props.motor?.id || '', customer_id: '', price: props.motor?.target_price || '', dp: '', date: today(), mode: 'booking' })
const c = reactive({ name: '', phone: '', email: '', address: '' })
const errors = ref({})
const error = ref('')
const saving = ref(false)

const selected = computed(() => props.motor || motors.value.find((m) => m.id === Number(f.motor_id)))
const profit = computed(() => (selected.value && f.price ? Number(f.price) - selected.value.total_modal : null))

onMounted(async () => {
  try {
    const [cs, s] = await Promise.all([api.get('/customers'), props.motor ? null : api.get('/sales')])
    customers.value = cs.customers
    if (!customers.value.length) custMode.value = 'baru'
    if (s) motors.value = s.ready
  } catch (e) {
    error.value = e.message
  }
})

function pickMotor() {
  if (selected.value && !f.price) f.price = selected.value.target_price
}

async function submit() {
  saving.value = true
  errors.value = {}
  error.value = ''
  const body = { ...f, motor_id: Number(f.motor_id), price: Number(f.price), dp: Number(f.dp || 0) }
  if (custMode.value === 'baru') { delete body.customer_id; body.customer = { ...c } } else body.customer_id = Number(f.customer_id)
  try {
    const r = await api.post('/sales', body)
    toast(f.mode === 'booking' ? `Booking ${r.motor_code} dicatat.` : `${r.motor_code} terjual. Laba ${rupiah(r.profit)}.`)
    emit('saved', r)
  } catch (e) {
    ({ fields: errors.value, message: error.value } = formErrors(e))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal title="Booking / penjualan" @close="emit('close')">
    <form class="row g-3" @submit.prevent="submit">
      <div v-if="!motor" class="col-12">
        <FormField label="Motor siap dijual" :error="errors.motor_id">
          <select v-model="f.motor_id" class="form-select" required @change="pickMotor">
            <option value="" disabled>Pilih motor</option>
            <option v-for="m in motors" :key="m.id" :value="m.id">{{ m.code }}, {{ m.brand }} {{ m.model }} {{ m.year }}, target {{ rupiah(m.target_price) }}</option>
          </select>
        </FormField>
      </div>
      <div class="col-12">
        <div class="d-flex gap-2" role="radiogroup" aria-label="Jenis transaksi">
          <button v-for="o in [['booking', 'Booking (DP)'], ['lunas', 'Jual lunas'], ['belum', 'Jual belum lunas']]" :key="o[0]" type="button" class="nx-chip" :class="{ on: f.mode === o[0] }" :aria-pressed="f.mode === o[0]" @click="f.mode = o[0]">{{ o[1] }}</button>
        </div>
      </div>
      <div class="col-12">
        <div class="d-flex gap-3 mb-2">
          <label class="form-check"><input v-model="custMode" class="form-check-input" type="radio" value="lama" :disabled="!customers.length" /> Customer lama</label>
          <label class="form-check"><input v-model="custMode" class="form-check-input" type="radio" value="baru" /> Customer baru</label>
        </div>
        <FormField v-if="custMode === 'lama'" label="Customer" :error="errors.customer_id">
          <select v-model="f.customer_id" class="form-select" required>
            <option value="" disabled>Pilih customer</option>
            <option v-for="x in customers" :key="x.id" :value="x.id">{{ x.name }}{{ x.phone ? `, ${x.phone}` : '' }}</option>
          </select>
        </FormField>
        <div v-else class="row g-2">
          <div class="col-sm-6"><FormField label="Nama" :error="errors['customer.name']"><input v-model="c.name" class="form-control" required /></FormField></div>
          <div class="col-sm-6"><FormField label="Telepon" :error="errors['customer.phone']"><input v-model="c.phone" class="form-control" inputmode="tel" /></FormField></div>
          <div class="col-12"><FormField label="Email (untuk penawaran, promosi, kartu garansi)" :error="errors['customer.email']"><input v-model="c.email" type="email" class="form-control" /></FormField></div>
          <div class="col-12"><FormField label="Alamat" :error="errors['customer.address']"><input v-model="c.address" class="form-control" /></FormField></div>
        </div>
      </div>
      <div class="col-sm-6"><FormField :label="f.mode === 'booking' ? 'Harga disepakati (Rp)' : 'Harga jual (Rp)'" :error="errors.price"><input v-model="f.price" type="number" min="1" class="form-control" required /></FormField></div>
      <div class="col-sm-6"><FormField label="Tanggal" :error="errors.date"><input v-model="f.date" type="date" class="form-control" required /></FormField></div>
      <div v-if="f.mode !== 'lunas'" class="col-sm-6"><FormField :label="f.mode === 'booking' ? 'DP (Rp)' : 'Sudah dibayar (Rp)'" :error="errors.dp"><input v-model="f.dp" type="number" min="0" class="form-control" /></FormField></div>
      <p v-if="profit !== null" class="col-12 small mb-0">Modal {{ rupiah(selected.total_modal) }}, perkiraan laba <b :class="profit >= 0 ? 'text-success' : 'text-danger'">{{ rupiah(profit) }}</b>.</p>
      <div v-if="error" class="col-12"><div class="alert alert-danger py-2 mb-0">{{ error }}</div></div>
      <div class="col-12 d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-light" @click="emit('close')">Batal</button>
        <button class="btn btn-primary" :disabled="saving">Simpan</button>
      </div>
    </form>
  </BaseModal>
</template>
