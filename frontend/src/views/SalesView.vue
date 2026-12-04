<script setup>
import { computed, onMounted, ref } from 'vue'
import { api } from '@/api'
import { can } from '@/stores/auth'
import { rupiah, tanggal } from '@/utils/format'
import { cancelSale, markPaid } from '@/utils/sales'
import TonePill from '@/components/TonePill.vue'
import EmptyState from '@/components/EmptyState.vue'
import LoadingBlock from '@/components/LoadingBlock.vue'
import HealthBadge from '@/components/HealthBadge.vue'
import SaleForm from '@/components/forms/SaleForm.vue'
import SaleCompleteForm from '@/components/forms/SaleCompleteForm.vue'

const data = ref(null)
const customers = ref([])
const error = ref('')
const tab = ref('transaksi')
const modal = ref(null) // { type: 'sale', motor? } | { type: 'complete', sale }

async function load() {
  error.value = ''
  try {
    const [s, c] = await Promise.all([api.get('/sales'), api.get('/customers')])
    data.value = s
    customers.value = c.customers
  } catch (e) {
    error.value = e.message
  }
}
onMounted(load)

const active = computed(() => (data.value ? data.value.sales.filter((s) => s.payment_status !== 'Batal') : []))
const sold = computed(() => active.value.filter((s) => s.sale_date))
const totals = computed(() => ({
  omzet: sold.value.reduce((a, s) => a + s.price, 0),
  laba: sold.value.reduce((a, s) => a + s.profit, 0),
  piutang: active.value.filter((s) => s.payment_status !== 'Lunas').reduce((a, s) => a + s.price - s.dp, 0)
}))
function done() { modal.value = null; load() }
async function act(fn, s) { if (await fn(s)) load() }
</script>

<template>
  <div v-if="data" class="nx-strip" :style="{ '--n': 4 }">
    <div><div class="v">{{ sold.length }}</div><div class="l">Motor terjual</div></div>
    <div><div class="v money">{{ rupiah(totals.omzet) }}</div><div class="l">Total penjualan</div></div>
    <div><div class="v money text-success">{{ rupiah(totals.laba) }}</div><div class="l">Laba</div></div>
    <div><div class="v money">{{ rupiah(totals.piutang) }}</div><div class="l">Belum dibayar (booking & piutang)</div></div>
  </div>

  <div class="d-flex flex-wrap gap-2 align-items-center">
    <div class="d-flex gap-2 flex-grow-1">
      <button v-for="t in [['transaksi', 'Transaksi'], ['siap', 'Siap dijual'], ['customer', 'Customer']]" :key="t[0]" class="nx-chip" :class="{ on: tab === t[0] }" @click="tab = t[0]">{{ t[1] }}</button>
    </div>
    <button v-if="can('sale.edit')" class="btn btn-primary" @click="modal = { type: 'sale' }"><i class="bi bi-plus-lg me-1"></i>Booking / jual</button>
  </div>

  <div v-if="error" class="alert alert-danger">{{ error }}</div>
  <section v-else class="card nx-card">
    <LoadingBlock v-if="!data" />
    <template v-else-if="tab === 'transaksi'">
      <EmptyState v-if="!data.sales.length" text="Belum ada transaksi." />
      <div v-else class="table-responsive">
        <table class="table nx-table align-middle mb-0">
          <thead><tr><th>Tanggal</th><th>Motor</th><th>Customer</th><th>Status</th><th class="text-end">Harga</th><th class="text-end">Dibayar</th><th class="text-end">Laba</th><th v-if="can('sale.edit')"></th></tr></thead>
          <tbody>
            <tr v-for="s in data.sales" :key="s.id" :class="{ 'opacity-50': s.payment_status === 'Batal' }">
              <td class="text-nowrap">{{ tanggal(s.sale_date || s.booking_date) }}</td>
              <td><router-link :to="`/kendaraan/${s.motor_id}/penjualan`">{{ s.motor_code }} {{ s.model }}</router-link></td>
              <td>{{ s.customer_name }}</td>
              <td><TonePill :value="s.payment_status" /></td>
              <td class="text-end text-nowrap">{{ rupiah(s.price) }}</td>
              <td class="text-end text-nowrap">{{ rupiah(s.payment_status === 'Lunas' ? s.price : s.dp) }}</td>
              <td class="text-end text-nowrap" :class="s.profit >= 0 ? 'text-success' : 'text-danger'">{{ s.sale_date ? rupiah(s.profit) : '–' }}</td>
              <td v-if="can('sale.edit')" class="text-end text-nowrap">
                <template v-if="s.payment_status === 'Booking'">
                  <button class="btn btn-sm btn-primary me-1" @click="modal = { type: 'complete', sale: s }">Selesaikan</button>
                  <button class="btn btn-sm btn-light" @click="act(cancelSale, s)">Batalkan</button>
                </template>
                <button v-else-if="s.payment_status === 'Belum lunas'" class="btn btn-sm btn-light" @click="act(markPaid, s)">Tandai lunas</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
    <template v-else-if="tab === 'siap'">
      <EmptyState v-if="!data.ready.length" text="Tidak ada motor yang siap dijual." />
      <div v-else class="table-responsive">
        <table class="table nx-table align-middle mb-0">
          <thead><tr><th>Motor</th><th>Health</th><th class="text-end">Modal</th><th class="text-end">Harga target</th><th class="text-end">Perkiraan laba</th><th v-if="can('sale.edit')"></th></tr></thead>
          <tbody>
            <tr v-for="m in data.ready" :key="m.id">
              <td><router-link :to="`/kendaraan/${m.id}`">{{ m.code }} {{ m.brand }} {{ m.model }} {{ m.year }}</router-link></td>
              <td><HealthBadge :score="m.health_score" /></td>
              <td class="text-end text-nowrap">{{ rupiah(m.total_modal) }}</td>
              <td class="text-end text-nowrap">{{ rupiah(m.target_price) }}</td>
              <td class="text-end text-nowrap">{{ rupiah(m.target_price - m.total_modal) }}</td>
              <td v-if="can('sale.edit')" class="text-end"><button class="btn btn-sm btn-primary" @click="modal = { type: 'sale', motor: m }">Booking / jual</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
    <template v-else>
      <EmptyState v-if="!customers.length" text="Belum ada customer." />
      <div v-else class="table-responsive">
        <table class="table nx-table align-middle mb-0">
          <thead><tr><th>Nama</th><th>Telepon</th><th>Email</th><th>Alamat</th><th class="text-end">Transaksi</th></tr></thead>
          <tbody>
            <tr v-for="c in customers" :key="c.id"><td class="fw-semibold">{{ c.name }}</td><td>{{ c.phone || '–' }}</td><td>{{ c.email || '–' }}</td><td>{{ c.address || '–' }}</td><td class="text-end">{{ c.sale_count }}</td></tr>
          </tbody>
        </table>
      </div>
    </template>
  </section>

  <SaleForm v-if="modal?.type === 'sale'" :motor="modal.motor" @close="modal = null" @saved="done" />
  <SaleCompleteForm v-if="modal?.type === 'complete'" :sale="modal.sale" @close="modal = null" @saved="done" />
</template>
