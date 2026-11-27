<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api } from '@/api'
import { useRoute, useRouter } from 'vue-router'
import { auth, logout } from '@/stores/auth'
import { MENU, ROLES, DONE_STAGE } from '@/utils/constants'

const route = useRoute()
const router = useRouter()
const navOpen = ref(false)

const menu = computed(() => MENU.filter((m) => m.roles.includes(auth.user?.role)))
const initials = computed(() => (auth.user?.name || '').split(' ').map((x) => x[0]).slice(0, 2).join(''))

const notes = ref([])
const bell = ref(false)
async function loadNotes() { try { notes.value = (await api.get('/notifications')).notifications } catch { /* abaikan */ } }
onMounted(loadNotes)
watch(() => route.fullPath, () => { navOpen.value = false; bell.value = false; loadNotes() })

async function doLogout() {
  await logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="nx-shell" :class="{ 'nav-open': navOpen }">
    <aside class="nx-side" aria-label="Navigasi utama">
      <div class="nx-brand"><b>NEXA</b><span>Manajemen aset<br />jual beli motor</span></div>
      <nav class="nav flex-column gap-1">
        <router-link v-for="m in menu" :key="m.key" :to="m.path" class="nx-nav-link" :class="{ active: route.meta.menu === m.key }" active-class="active">
          <i class="bi" :class="m.icon" aria-hidden="true"></i>
          <span class="flex-grow-1">{{ m.label }}</span>
          <small v-if="m.stage > DONE_STAGE" class="nx-stage" :title="`Dikerjakan di Tahap ${m.stage}`">T{{ m.stage }}</small>
        </router-link>
        <button type="button" class="nx-nav-link btn-reset" @click="doLogout">
          <i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Keluar</span>
        </button>
      </nav>
      <div class="nx-side-foot">NEXA, Kelompok B<br />Teknik Informatika UMJ 2026</div>
    </aside>
    <div class="nx-scrim" @click="navOpen = false"></div>

    <div class="nx-main">
      <header class="nx-topbar">
        <button type="button" class="btn btn-light d-lg-none" aria-label="Buka menu" @click="navOpen = !navOpen">
          <i class="bi bi-list"></i>
        </button>
        <h1 class="nx-title">{{ route.meta.title }}</h1>
        <div class="d-flex align-items-center gap-2">
          <div class="position-relative">
            <button type="button" class="btn btn-light position-relative" :aria-label="`Notifikasi (${notes.length})`" :aria-expanded="bell" @click="bell = !bell">
              <i class="bi bi-bell"></i>
              <span v-if="notes.length" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">{{ notes.length }}</span>
            </button>
            <div v-if="bell" class="card shadow position-absolute end-0 mt-1 p-2" style="width: 320px; max-width: 90vw; z-index: 1050; max-height: 60vh; overflow: auto">
              <p v-if="!notes.length" class="small text-body-secondary m-2">Tidak ada notifikasi.</p>
              <router-link v-for="(n, i) in notes" :key="i" :to="n.link" class="d-block p-2 rounded text-decoration-none text-reset small border-bottom">
                <i class="bi me-1" :class="n.icon"></i><b>{{ n.title }}</b><div class="text-body-secondary">{{ n.detail }}</div>
              </router-link>
            </div>
          </div>
          <div class="nx-avatar" aria-hidden="true">{{ initials }}</div>
          <div class="d-none d-md-block lh-sm">
            <div class="fw-semibold small">{{ auth.user?.name }}</div>
            <div class="text-body-secondary" style="font-size: 12px">{{ ROLES[auth.user?.role] }}</div>
          </div>
        </div>
      </header>
      <main class="nx-content">
        <slot />
      </main>
    </div>
  </div>
</template>
