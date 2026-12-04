<script setup>
import { ref, watch } from 'vue'
import { api, download } from '@/api'
import { rupiah } from '@/utils/format'
import EmptyState from '@/components/EmptyState.vue'
import LoadingBlock from '@/components/LoadingBlock.vue'

const TYPES = [
  { key: 'motor', label: 'Biaya & keuntungan per motor', range: 'tanggal beli' },
  { key: 'stok', label: 'Stok gudang & nilai inventaris', range: 'tanggal mutasi stok' },
  { key: 'pemakaian', label: 'Pemakaian sparepart', range: 'tanggal pemakaian' },
  { key: 'penjualan', label: 'Rekap penjualan', range: 'tanggal transaksi' }
]
const type = ref('motor')
const from = ref('')
const to = ref('')
const data = ref(null)
const error = ref('')
const busy = ref('')

const query = (format) => `/reports/${type.value}?format=${format}&from=${from.value}&to=${to.value}`
const current = () => TYPES.find((t) => t.key === type.value)

async function load() {
  data.value = null
  error.value = ''
  try { data.value = await api.get(query('json')) } catch (e) { error.value = e.message }
}
watch([type, from, to], load, { immediate: true })

async function get(format) {
  busy.value = format
  try { await download(query(format), `nexa-laporan-${type.value}${from.value || to.value ? `_${from.value || 'awal'}_sd_${to.value || 'sekarang'}` : ''}.${format}`) } catch (e) { error.value = e.message } finally { busy.value = '' }
}
const cell = (v, t) => (v === null || v === undefined || v === '' ? '–' : t === 'money' ? rupiah(v) : t === 'int' ? Number(v).toLocaleString('id-ID') : v)
</script>

<template>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <button v-for="t in TYPES" :key="t.key" class="nx-chip" :class="{ on: type === t.key }" @click="type = t.key">{{ t.label }}</button>
    </div>
    <label class="d-flex align-items-center gap-1 small" :title="'Filter ' + current().range">Dari
      <input v-model="from" type="date" class="form-control w-auto" :max="to || undefined" :aria-label="'Dari ' + current().range" /></label>
    <label class="d-flex align-items-center gap-1 small" :title="'Filter ' + current().range">s.d.
      <input v-model="to" type="date" class="form-control w-auto" :min="from || undefined" :aria-label="'Sampai ' + current().range" /></label>
    <button class="btn btn-light" :disabled="!!busy || !data" @click="get('xlsx')"><i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel</button>
    <button class="btn btn-light" :disabled="!!busy || !data" @click="get('pdf')"><i class="bi bi-file-earmark-pdf me-1"></i>Unduh PDF</button>
  </div>

  <div v-if="error" class="alert alert-danger">{{ error }}</div>
  <section v-else class="card nx-card">
    <LoadingBlock v-if="!data" />
    <template v-else>
      <div class="card-header"><h2 class="h5 mb-0">{{ data.title }}</h2><div class="small text-body-secondary">{{ data.subtitle }}</div></div>
      <EmptyState v-if="!data.rows.length" text="Tidak ada data untuk periode ini." />
      <div v-else class="table-responsive">
        <table class="table nx-table align-middle mb-0">
          <thead><tr><th v-for="c in data.columns" :key="c.key" :class="{ 'text-end': c.type !== 'text' }">{{ c.label }}</th></tr></thead>
          <tbody>
            <tr v-for="(r, i) in data.rows" :key="i">
              <td v-for="c in data.columns" :key="c.key" :class="{ 'text-end text-nowrap': c.type !== 'text' }">{{ cell(r[c.key], c.type) }}</td>
            </tr>
          </tbody>
          <tfoot v-if="data.totals">
            <tr><td v-for="(c, i) in data.columns" :key="c.key" class="fw-bold" :class="{ 'text-end text-nowrap': c.type !== 'text' }">{{ c.key in data.totals ? cell(data.totals[c.key], c.type) : i === 0 ? 'Total' : '' }}</td></tr>
          </tfoot>
        </table>
      </div>
    </template>
  </section>
</template>
