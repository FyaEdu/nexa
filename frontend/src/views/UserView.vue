<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api, formErrors } from '@/api'
import { auth } from '@/stores/auth'
import { confirmDialog, toast } from '@/utils/feedback'
import { ROLES } from '@/utils/constants'
import BaseModal from '@/components/BaseModal.vue'
import FormField from '@/components/FormField.vue'
import LoadingBlock from '@/components/LoadingBlock.vue'
import TonePill from '@/components/TonePill.vue'

// Arti kunci hak akses (application/config/nexa.php)
const PERM_LABELS = {
  'motor.view': 'Lihat kendaraan', 'motor.edit': 'Tambah/edit kendaraan', 'motor.status': 'Ubah status kendaraan',
  inspect: 'Inspeksi', 'cost.view': 'Lihat biaya', 'cost.edit': 'Catat biaya', 'doc.edit': 'Kelola dokumen',
  'inv.view': 'Lihat inventaris', 'inv.edit': 'Kelola stok', 'sale.view': 'Lihat penjualan', 'sale.edit': 'Booking & jual',
  'report.view': 'Laporan', 'user.manage': 'Kelola pengguna'
}

const data = ref(null)
const error = ref('')
const form = ref(null) // null | { id?, name, username, email, role, password }
const errors = ref({})
const formError = ref('')
const saving = ref(false)

async function load() {
  try { data.value = await api.get('/users') } catch (e) { error.value = e.message }
}
onMounted(load)

function open(u) {
  errors.value = {}
  formError.value = ''
  form.value = reactive(u ? { id: u.id, name: u.name, username: u.username, email: u.email || '', role: u.role, password: '' } : { name: '', username: '', email: '', role: 'ops', password: '' })
}

async function submit() {
  saving.value = true
  errors.value = {}
  formError.value = ''
  const { id, ...body } = form.value
  try {
    await (id ? api.put(`/users/${id}`, body) : api.post('/users', body))
    toast(id ? 'Data pengguna disimpan.' : `Pengguna ${body.username} ditambahkan.`)
    form.value = null
    load()
  } catch (e) {
    ({ fields: errors.value, message: formError.value } = formErrors(e))
  } finally {
    saving.value = false
  }
}

async function toggle(u) {
  if (u.is_active && !(await confirmDialog({ title: 'Nonaktifkan pengguna?', text: `${u.name} (${u.username}) tidak bisa login sampai diaktifkan lagi.`, yes: 'Nonaktifkan' }))) return
  try {
    await api.post(`/users/${u.id}/toggle`)
    toast(u.is_active ? 'Pengguna dinonaktifkan.' : 'Pengguna diaktifkan.')
    load()
  } catch (e) { toast(e.message) }
}
</script>

<template>
  <div class="d-flex justify-content-end"><button class="btn btn-primary" @click="open(null)"><i class="bi bi-plus-lg me-1"></i>Tambah pengguna</button></div>

  <div v-if="error" class="alert alert-danger">{{ error }}</div>
  <LoadingBlock v-else-if="!data" />
  <template v-else>
    <section class="card nx-card">
      <div class="table-responsive">
        <table class="table nx-table align-middle mb-0">
          <thead><tr><th>Nama</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <tr v-for="u in data.users" :key="u.id">
              <td class="fw-semibold">{{ u.name }}<span v-if="u.id === auth.user?.id" class="small text-body-secondary"> (Anda)</span></td>
              <td>{{ u.username }}</td>
              <td>{{ u.email || '–' }}</td>
              <td>{{ u.role_name }}</td>
              <td><TonePill :value="u.is_active ? 'Aktif' : 'Nonaktif'" /></td>
              <td class="text-end text-nowrap">
                <button class="btn btn-sm btn-light me-1" @click="open(u)">Edit</button>
                <button v-if="u.id !== auth.user?.id" class="btn btn-sm btn-light" @click="toggle(u)">{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card nx-card">
      <div class="card-header"><h2 class="h5 mb-0">Hak akses per role</h2></div>
      <div class="table-responsive">
        <table class="table nx-table align-middle mb-0">
          <thead><tr><th>Fitur</th><th v-for="(label, key) in ROLES" :key="key" class="text-center">{{ label }}</th></tr></thead>
          <tbody>
            <tr v-for="(roles, perm) in data.permissions" :key="perm">
              <td>{{ PERM_LABELS[perm] || perm }}</td>
              <td v-for="(label, key) in ROLES" :key="key" class="text-center">
                <i v-if="roles.includes(key)" class="bi bi-check-lg text-success" aria-label="Boleh"></i><span v-else class="text-body-secondary" aria-label="Tidak">–</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </template>

  <BaseModal v-if="form" :title="form.id ? 'Edit pengguna' : 'Tambah pengguna'" @close="form = null">
    <form class="row g-3" @submit.prevent="submit">
      <div class="col-sm-6"><FormField label="Nama" :error="errors.name"><input v-model="form.name" class="form-control" required /></FormField></div>
      <div class="col-sm-6"><FormField label="Username" :error="errors.username"><input v-model="form.username" class="form-control" autocomplete="off" required /></FormField></div>
      <div class="col-sm-6"><FormField label="Email" :error="errors.email"><input v-model="form.email" type="email" class="form-control" /></FormField></div>
      <div class="col-sm-6">
        <FormField label="Role" :error="errors.role">
          <select v-model="form.role" class="form-select" :disabled="form.id === auth.user?.id"><option v-for="(label, key) in ROLES" :key="key" :value="key">{{ label }}</option></select>
        </FormField>
      </div>
      <div class="col-12">
        <FormField label="Password" :error="errors.password" :hint="form.id ? 'Kosongkan kalau tidak diganti.' : 'Minimal 6 karakter.'">
          <input v-model="form.password" type="password" class="form-control" autocomplete="new-password" :required="!form.id" />
        </FormField>
      </div>
      <div v-if="formError" class="col-12"><div class="alert alert-danger py-2 mb-0">{{ formError }}</div></div>
      <div class="col-12 d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-light" @click="form = null">Batal</button>
        <button class="btn btn-primary" :disabled="saving">Simpan</button>
      </div>
    </form>
  </BaseModal>
</template>
