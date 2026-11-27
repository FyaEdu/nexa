// Aksi transaksi yang dipakai di halaman Penjualan dan tab Penjualan detail motor.
import { api } from '@/api'
import { confirmDialog, toast } from '@/utils/feedback'
import { rupiah } from '@/utils/format'

/** @returns {Promise<boolean>} true kalau berhasil */
export async function cancelSale(s) {
  if (!(await confirmDialog({ title: 'Batalkan booking?', text: `Booking ${s.motor_code || ''} oleh ${s.customer_name} (DP ${rupiah(s.dp)}) dibatalkan dan motor kembali Siap dijual.`, yes: 'Batalkan booking' }))) return false
  try { await api.post(`/sales/${s.id}/cancel`); toast('Booking dibatalkan.'); return true } catch (e) { toast(e.message); return false }
}

export async function markPaid(s) {
  if (!(await confirmDialog({ title: 'Tandai lunas?', text: `Sisa pembayaran ${rupiah(s.price - s.dp)} dari ${s.customer_name} sudah diterima.`, yes: 'Tandai lunas' }))) return false
  try { await api.post(`/sales/${s.id}/paid`); toast('Pembayaran lunas.'); return true } catch (e) { toast(e.message); return false }
}
