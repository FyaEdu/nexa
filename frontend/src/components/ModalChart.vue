<script setup>
import { computed } from 'vue'
import { rupiah } from '@/utils/format'

// Grafik batang modal vs harga jual/target per motor (SVG, tanpa library)
const props = defineProps({ items: { type: Array, required: true } })
const H = 160
const max = computed(() => Math.max(1, ...props.items.flatMap((m) => [m.modal, m.price || 0])))
const h = (v) => Math.round(((v || 0) / max.value) * H)
const W = computed(() => props.items.length * 56)
</script>

<template>
  <div>
    <div class="d-flex gap-3 small mb-2">
      <span><i class="bi bi-square-fill" style="color: var(--nx-mute)"></i> Modal</span>
      <span><i class="bi bi-square-fill text-primary"></i> Harga jual / target</span>
    </div>
    <svg :viewBox="`0 0 ${W} ${H + 34}`" width="100%" role="img" aria-label="Grafik modal dan harga jual per motor" style="max-height: 240px">
      <g v-for="(m, i) in items" :key="m.id" :transform="`translate(${i * 56 + 8}, 0)`">
        <rect :y="H - h(m.modal)" width="18" :height="h(m.modal)" rx="2" fill="var(--nx-mute)" opacity=".55"><title>{{ m.code }} modal {{ rupiah(m.modal) }}</title></rect>
        <rect x="20" :y="H - h(m.price)" width="18" :height="h(m.price)" rx="2" fill="var(--bs-primary)"><title>{{ m.code }} harga {{ m.price ? rupiah(m.price) : 'belum ada' }}</title></rect>
        <text x="19" :y="H + 14" text-anchor="middle" font-size="10" fill="currentColor">{{ m.code }}</text>
        <text x="19" :y="H + 27" text-anchor="middle" font-size="9" fill="var(--nx-mute)">{{ m.model.slice(0, 9) }}</text>
      </g>
    </svg>
  </div>
</template>
