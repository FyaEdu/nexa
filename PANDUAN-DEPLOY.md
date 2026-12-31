# Panduan Deploy NEXA (Vercel + Supabase)

Satu container di Vercel (`Dockerfile.vercel`) berisi frontend Vue dan backend CodeIgniter 3. Database Postgres ada di Supabase.
Di komputer lokal aplikasi tetap memakai SQLite; Postgres hanya dipakai kalau `DATABASE_URL` diisi.

> Container di Vercel masih berstatus **Beta** (tersedia di semua paket, per Desember 2026). Cek batas dan biaya paket Anda dulu.

## 1. Buat database di Supabase

1. Buat project baru, region **Singapore**. Simpan password database-nya.
2. Klik **Connect**, pilih **Session pooler** (port **5432**), salin alamatnya:
   `postgresql://postgres.xxxx:[YOUR-PASSWORD]@aws-....pooler.supabase.com:5432/postgres`

Jangan pakai *Transaction pooler* (port 6543): NEXA membaca id data yang baru disimpan, dan itu bisa salah di mode tersebut.
Karakter khusus di password harus ditulis sebagai kode, misalnya `@` menjadi `%40` dan `#` menjadi `%23`.

## 2. Buat tabel dan isi data (dari komputer lokal)

Pakai **PHP 7.4** milik WAMP. PHP 7.3 di Windows tidak bisa login ke Postgres (`SCRAM authentication requires libpq version 10`).
Jalankan di PowerShell dari folder utama proyek:

```powershell
$env:DATABASE_URL = "postgresql://postgres.xxxx:PASSWORD@aws-....pooler.supabase.com:5432/postgres"
$php = "C:\wamp64\bin\php\php7.4.33"
function nexa { & "$php\php.exe" -n -d "extension_dir=$php\ext" -d extension=pdo_pgsql -d extension=sqlite3 -d extension=mbstring -d extension=openssl backend/index.php tools @args }

nexa migrate
```

Lalu pilih **salah satu**:

| Perintah | Hasil |
| --- | --- |
| `nexa impor` | Menyalin isi `backend/writable/nexa.db`. Jalankan di komputer yang menyimpan data riil. |
| `nexa seed` | Data contoh dan akun demo. |

Kalau memakai `impor`, database lokalnya harus sudah di-migrate ke versi terbaru.
`seed`, `reset`, dan `impor` menolak jalan kalau database online sudah berisi pengguna. Selesai, tutup jendela PowerShell supaya `DATABASE_URL` hilang.

## 3. Deploy di Vercel

1. Push repo ke GitHub, lalu di Vercel pilih **Add New > Project** dan impor repo ini. Root Directory: folder utama.
2. Pastikan preset yang terpilih **Container** (terdeteksi dari `Dockerfile.vercel`).
3. **Settings > Environment Variables**: isi `DATABASE_URL` dengan alamat yang sama. Jangan pernah menaruhnya di repo.
4. Deploy. Region diminta Singapore lewat `vercel.json`; cek di halaman deployment apakah sudah dipakai.

## 4. Setelah online

- [ ] **Ganti password semua akun demo** di menu Pengguna. Password bawaannya tertulis di README.
- [ ] Login, tambah satu biaya, muat ulang halaman, pastikan datanya tetap ada.
- [ ] Buka langsung alamat seperti `/kendaraan/1`, harus tampil (bukan 404).
- [ ] Unduh satu laporan Excel dan PDF.
- [ ] Di Supabase **Advisors > Security**, pastikan tidak ada tabel tanpa RLS.

## Kalau ada masalah

| Gejala | Penyebab |
| --- | --- |
| 502 | Container tidak menyala. Lihat log build dan runtime. Port bawaan 80. |
| 500 di semua `/api` | Biasanya `DATABASE_URL` kosong atau salah. Pesannya ada di **Logs**, berawalan `[NEXA]`. |
| `password authentication failed` | Password salah, atau karakter khususnya belum ditulis sebagai kode. |

## Mengubah struktur tabel

Buat migration baru seperti biasa, tetapi harus jalan di SQLite **dan** Postgres: pakai `TEXT` (bukan `VARCHAR(n)`) dan `TIMESTAMP` (bukan `DATETIME`).
Tabel baru di Postgres wajib `ENABLE ROW LEVEL SECURITY`. Setelah itu jalankan `nexa migrate` sebelum push kode yang memakainya.
