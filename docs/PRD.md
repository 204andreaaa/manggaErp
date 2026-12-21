# PRD — Mangga ERP (Mandau)

| | |
|---|---|
| **Dokumen** | Product Requirements Document (as-built) |
| **Sistem** | Mangga ERP — ERP multi-project untuk procurement, budget project, kasbon, pembayaran supplier, gudang dan HR |
| **Repo** | `204andreaaa/manggaErp` (branch utama `master`) |
| **Versi kode** | Laravel 13, PHP 8.2+ (server: PHP 8.4) |
| **Versi PRD** | 1.43 |
| **Terakhir diperbarui** | 2026-12-21 |
| **Status** | Belum production (masih tahap uji internal) |

> **Cara dokumen ini dirawat.** PRD ini ditulis dari kode yang berjalan, bukan dari rencana. Setiap perubahan perilaku sistem (function, aturan, field, status, hak akses, halaman) menghasilkan **PRD versi baru**: versi yang lama disalin dulu ke `docs/prd-history/PRD-v<versi>.md`, lalu dokumen ini diperbarui, nomor versinya dinaikkan, dan satu baris ditambahkan di [Changelog](#14-changelog) — semuanya di commit yang sama dengan perubahan kodenya. Di repo ini ada hook Claude Code (`.claude/settings.json` → `.claude/hooks/prd-reminder.cjs`) yang mengingatkan hal ini setiap kali file di `app/`, `routes/`, `database/`, `config/` atau `resources/views/` diubah.

## Daftar isi

1. [Ringkasan produk](#1-ringkasan-produk)
2. [Pengguna dan peran](#2-pengguna-dan-peran)
3. [Arsitektur dan teknologi](#3-arsitektur-dan-teknologi)
4. [Alur bisnis utama](#4-alur-bisnis-utama)
5. [Modul Procurement](#5-modul-procurement) — RF, PR, PO, GR, Stok, Pengeluaran Departemen, Kendaraan
6. [Modul Keuangan](#6-modul-keuangan) — Payment Advice, Payment Terms, Invoice (tagihan ke customer)
7. [Modul Budget Project dan Kasbon](#7-modul-budget-project-dan-kasbon)
8. [Mesin Approval](#8-mesin-approval)
9. [Modul Orang dan Organisasi](#9-modul-orang-dan-organisasi) — User, Role, Departemen, Karyawan, ADVEXNPJ, Pengajuan Akun
10. [Master Data](#10-master-data)
11. [Fitur pendukung](#11-fitur-pendukung) — Login, Project, Dashboard, Notifikasi, Laporan, Tampilan, Log Aktivitas
12. [Hak akses](#12-hak-akses)
13. [Data, penomoran, operasional dan pengujian](#13-data-penomoran-operasional-dan-pengujian)
14. [Changelog](#14-changelog)
15. [Lampiran: celah dan pekerjaan terbuka](#15-lampiran-celah-dan-pekerjaan-terbuka)

---

## 1. Ringkasan produk

### 1.1 Masalah yang diselesaikan
Grup menjalankan beberapa PT (mis. PT Mandiri Daya Utama Nusantara / Mandau dan PT Intertel Media Prima / Imprima). Tiap PT punya datanya sendiri dan butuh:
- pengajuan barang/jasa yang tercatat dan disetujui berjenjang,
- pembelian ke supplier yang terkontrol terhadap budget project,
- penerimaan barang ke gudang dan stok,
- pembayaran supplier per termin,
- kasbon karyawan untuk kebutuhan lapangan beserta pertanggungjawabannya,
- catatan pengeluaran per departemen untuk kebutuhan non-project.

Sebelumnya proses ini mengikuti pola Salesforce. Mangga ERP menggantikannya dengan satu aplikasi web.

### 1.2 Tujuan
- Satu alur dokumen yang saling terhubung: **RF → PR → PO → GR → Payment Advice**.
- Budget project terkendali dari atas ke bawah: **Budget Parent → Sub Project → WID → Annual Plan → Monthly Plan → Detail per jenis biaya**.
- Approval berjenjang yang bisa dikonfigurasi (per user/role, per nominal, project/non-project), dengan riwayat per putaran.
- Data tiap project terpisah (database sendiri), user dan HR terpusat.

### 1.3 Di luar cakupan saat ini
- Absensi, cuti dan payroll (halaman "coming soon").
- Rental mobil GA (hanya pesan "dalam pengembangan").
- Akuntansi/jurnal umum.
- Penyesuaian stok manual (stock opname) dan transfer antar gudang.

---

## 2. Pengguna dan peran

Role disimpan di database master (`roles`), satu user bisa punya beberapa role. `superadmin` dan `admin` selalu lolos semua cek permission.

| Role (slug) | Siapa | Pekerjaan utama di sistem |
|---|---|---|
| `superadmin` | Pengelola sistem | Semua akses; satu-satunya yang bisa hapus RF/PO/GR/PA, unlock dokumen, kelola project dan konfigurasi approval |
| `admin` | Admin pusat | Semua permission (kecuali aksi khusus superadmin) |
| `admin_project` | Admin project | Budget (Budget Parent, Sub Project, WID, Budget Plan), kasbon dan expense, membuat RF |
| `procurement` | Tim purchasing | Membuat PO dari RF, supplier, payment terms, katalog produk |
| `logistik` | Logistik & gudang | Membuat PR dari RF, GR, stok, gudang |
| `general_affair` | GA | Membuat RF, mencatat dan memverifikasi GR |
| `finance` | Finance | Invoice, Payment Advice dan termin, membayar dan menutup kasbon |
| `ceo` | CEO | Approval RF/PO/termin, melihat semua |
| `hrd` | HR | Departemen, data karyawan |

**Role jabatan** (ditambahkan `UserRosterSeeder`). Setiap orang cukup punya **satu role**. Role jabatan dihitung sebagai anggota divisinya (`Role::DIVISION_MEMBERS`): semua cek role divisi di kode (`hasRole('procurement')`, middleware `role:`, notifikasi ke Finance) juga meloloskan role jabatannya. Yang membedakan head dan staff adalah **permission** masing-masing role, diatur oleh `RolePermissionSeeder` (lihat [§12.3](#123-hak-akses-default-per-role)): staff mendapat semua permission head divisinya **kecuali** approve, reject, delete, verify dan delete_pr. Project Manager dan Project Coordinator mengikuti aturan staff.

| Role (slug) | Anggota divisi | Dipakai untuk |
|---|---|---|
| `head_project` | `admin_project` | Head of Project |
| `project_manager` | `admin_project` | Project Manager |
| `project_coordinator` | `admin_project` | Project Coordinator (belum ada orangnya) |
| `staff_project` | `admin_project` | Staff Project |
| `head_procurement` | `procurement` | Head of Procurement (staff memakai `procurement`) |
| `head_logistic` | `logistik` | Head of Logistic (staff memakai `logistik`) |
| `head_finance` | `finance` | Head of Finance (staff memakai `finance`) |
| `head_hr` | `hrd` | Head of HR (staff memakai `hrd`) |

Tim IT (Head dan Staff IT) memakai `superadmin`. GA belum punya head.

Hak akses default per role ada di [§12.3](#123-hak-akses-default-per-role).

---

## 3. Arsitektur dan teknologi

### 3.1 Multi-perusahaan (multi-tenant)
- **Satu tenant = satu PT** (Mandau, Imprima). Di kode dan database tenant disebut *project* (tabel `projects`); di layar disebut **Perusahaan** supaya tidak tertukar dengan Project (Sub Project) di modul budget.
- **Database master** (`master`): users, roles, role_user, projects, project_user, employees, departments, notifications, custom_reports, activity_logs, companies (tidak dipakai lagi).
- **Database tenant** (`tenant`, satu per project): seluruh data operasional (RF, PR, PO, GR, stok, PA, budget, kasbon, master produk/supplier/gudang, ADVEXNPJ).
- Setelah login user memilih perusahaan (halaman "MANGGA ERP"). `project_id` disimpan di session. Di halaman ini superadmin punya tombol tambah (+), edit dan hapus perusahaan yang membuka dialog; ketiganya jalan walaupun belum ada perusahaan yang dibuka di session (halaman ERP lain tetap minta pilih perusahaan dulu). Logo perusahaan: PNG/JPG/WEBP maks 2 MB (SVG belum didukung); bila simpan ditolak (mis. logo terlalu besar), alasannya tampil di halaman dan di dialog edit yang terbuka lagi.
- **Pindah perusahaan:** navbar selalu menampilkan badge perusahaan yang sedang dibuka. Bila user punya akses ke lebih dari satu perusahaan (superadmin: semua yang aktif), badge itu berisi daftar untuk langsung pindah plus link "Lihat semua perusahaan", dan menu user punya item **Ganti Perusahaan**. Pindah perusahaan membuka Dashboard perusahaan tujuan. Middleware `SetTenantConnection` mengarahkan koneksi `tenant` ke database project itu di setiap request.
- User non-superadmin hanya bisa masuk ke project yang terhubung lewat `project_user`.
- Akibatnya: data karyawan dan user sama di semua perusahaan, tetapi RF, PO, budget, master produk, supplier, gudang, invoice, kendaraan dan ADVEXNPJ **berbeda per perusahaan**.
- **Satu orang bekerja di dua perusahaan** (umum untuk HRD, IT, Procurement, GA, Logistik, Finance, CEO, kadang tim project): satu akun dan satu data karyawan, akunnya diberi akses ke kedua perusahaan, lalu pindah lewat badge perusahaan di navbar. Role berlaku sama di semua perusahaan (jabatannya sama di kedua PT); approver diatur per perusahaan di Approval Config. Field Perusahaan di data karyawan = PT tempat kontrak & gaji (satu); halaman karyawan menampilkan "Juga bekerja di" dari akses akunnya.
- Halaman yang datanya di database master (Users, Roles, Pengajuan Akun, Data Karyawan) menampilkan catatan **"Berlaku untuk semua perusahaan"**; dibuka dari perusahaan mana pun isinya sama.
- **Identitas PT** disimpan di tenant itu sendiri: nama legal, logo, alamat, telepon, fax, email, website, NPWP. Identitas ini menjadi **kop surat** cetakan PO dan GR, default *Invoice To / Attention* di PO, dan PT penagih invoice. Diubah superadmin lewat tombol Edit di halaman pilih perusahaan atau menu System & Security → Perusahaan (Tenant). Logo PNG/JPG/WEBP maks 2 MB disimpan di `public/uploads/logos`. Saat fitur ini dipasang, perusahaan yang sudah ada diisi identitas Mandau (yang sebelumnya tertulis langsung di cetakan), kecuali yang namanya mengandung "imprima" (diisi nama legal PT Intertel Media Prima saja).

### 3.2 Teknologi
| Lapisan | Teknologi |
|---|---|
| Backend | Laravel 13, PHP ^8.2 |
| Database | MySQL 8 |
| Realtime | Laravel Reverb (websocket), laravel-echo + pusher-js |
| UI | Blade + template admin Sneat (Bootstrap 5), jQuery DataTables, Select2, SweetAlert2, Boxicons |
| Ekspor | maatwebsite/excel (export user), CSV (produk, custom report), dompdf terpasang (cetak PO/GR pakai view print) |
| Build aset | Vite 5 (`npm run build` → `public/build`) |
| Tes | PHPUnit 12, feature test di database `mangga_test_*` |

### 3.3 Lingkungan
- **Lokal:** Laragon (PHP 8.3, MySQL 8), `php artisan serve`.
- **Server:** Mac Mini, Docker Compose (container `mangga-app`, `mangga-reverb`, `mysql`), Cloudflare Tunnel ke `mangga.ndrexit.my.id`. Langkah deploy di [§13.5](#135-deploy).

### 3.4 Penyimpanan file
| Isi | Lokasi |
|---|---|
| Gambar produk | `public/uploads/products/` |
| Invoice termin | `public/uploads/invoices/` |
| Bukti bayar termin | `public/uploads/receipts/` |
| Lampiran RF, PO, supplier | disk `public` → `storage/app/public/erp/attachments` |
| Tanda tangan user | path di `users.signature_path` |

---

## 4. Alur bisnis utama

### 4.1 Pembelian (project dan non-project)
```
RF (Draft) ──submit──► approval berjenjang ──► RF Approved
   │                                              │
   │                                    PR (oleh Logistik)
   │                                              │
   │                              PO Draft (oleh Procurement)
   │                       [verifikasi PO bila dikonfigurasi]
   │       submit ──► booking Budget Plan Detail (RF project) ──► approval berjenjang
   │                                              │
   │                       PO Approved ──► booking jadi realisasi Budget Plan Detail
   │                                   ──► Payment Advice + termin dibuat otomatis
   │                                   ──► harga beli produk diperbarui
   │                                              │
   │                   GR Recorded ──verifikasi──► GR Received ──► stok bertambah
   │                                              │
   │             Termin: submit ──► approval ──► Paid ──► PA closed
   │                                              │
   └──────────── PO Completed bila barang diterima penuh DAN pembayaran lunas
```

- **RF Project**: dibebankan ke **Budget Plan Detail** (WID + area / jenis pekerjaan tiap line, bulan tanggal PO, jenis biaya RF). RF sendiri tidak memotong apa-apa; **PO** memesan (booking) budget saat di-submit dan ditolak bila sisa tidak cukup.
- **RF Non Project**: dibebankan ke **departemen**. Tidak memotong budget apa pun, hanya tercatat di halaman Pengeluaran Departemen.

### 4.2 Kasbon project
```
Annual Plan → Monthly Plan → Detail (jenis biaya)
        Kasbon (Advance Request) Draft ──submit (budget di-booking)──► approval ──► Approved
                 └─► Finance tandai Paid
                        └─► Expense Declaration "with advance" (langsung Approved)
                               → sisa kasbon (outstanding) berkurang
                        └─► Finance Settle: sisa dicatat dikembalikan, kasbon Closed, budget dilepas
Expense Declaration "without advance": Draft ──submit (budget di-booking)──► approval ──► Approved
```

### 4.3 Non project per karyawan (ADVEXNPJ)
Pinjaman/klaim karyawan di luar project dicatat di halaman karyawan, tanpa approval.

---

## 5. Modul Procurement

### 5.1 Request Form (RF)
**Tujuan:** user mengajukan kebutuhan barang/jasa.

**Halaman**
- **Daftar RF**: kolom no RF, jenis, kode project, requestor, tanggal, status, total, remark, jumlah item. Tombol buat RF menampilkan pilihan *Project Based* / *Non Project Based*.
- **Buat/Ubah RF**: tab General, Line Items, Approval. Tiap baris item punya tombol **Edit** (modal terisi nilai baris itu; Simpan mengganti baris itu, baris lama tetap memakai id-nya) dan **Hapus**. Ubah RF hanya saat Draft atau Rejected.
- **Detail RF**: header, item, catatan/lampiran, riwayat approval per putaran, daftar PR, daftar PO, modal buat PR, modal hapus.
- **Clone RF**: membuka form baru berisi salinan RF lain (status item kembali *Requested*, tanggal hari ini).

**Jenis RF**
| | Project | Non Project |
|---|---|---|
| Kode project | Wajib (kode Sub Project) | Kosong |
| WID per item | **Wajib** di setiap item | Tidak dipakai |
| Departemen | Kosong | **Wajib** (lihat aturan di bawah) |
| Area / Jenis Pekerjaan / Sub Jenis per item | **Wajib** (salah satu Annual Plan WID itu) | Tidak dipakai |
| Potong budget | Ya, Budget Plan Detail, oleh PO (booking saat submit) | Tidak (Anggaran Departemen menyusul) |

**Aturan departemen (RF Non Project)**
- Admin/superadmin **memilih** departemen (harus departemen aktif). Default: departemen mereka sendiri.
- User lain otomatis memakai departemen dari data karyawannya. Saat mengedit RF lama, departemen yang sudah tersimpan dipertahankan.
- Bila data departemen pembuat belum lengkap, RF **ditolak** dengan pesan: *"Data departemen pembuat RF belum lengkap… Minta admin melengkapi departemen di data user/karyawan sebelum membuat RF Non Project."*

**Field header**
| Field | Aturan |
|---|---|
| Jenis RF | Wajib: project / non_project |
| Kode project | Wajib bila project, maks 80 |
| Requestor, Owner | Opsional, default nama user login |
| Prioritas | Wajib (Normal, High, Urgent, Low) |
| Tanggal RF | Wajib |
| Remark, Long remark, Rekomendasi supplier | Opsional |
| Jenis Biaya | **Wajib, satu** jenis aktif dari master Jenis Biaya ([§10.1](#101-jenis-biaya)), dipilih lewat radio button (susunan seperti centang lama), berlaku untuk semua item. Saat edit, jenis yang sudah tersimpan tetap boleh walau sudah dinonaktifkan. (Sebelumnya 7 centang "Expense Categories" tanpa efek; data lama dipindah ke jenis centang pertama, Material-Equipment → Materials.) |
| Catatan | Tiap baris catatan jadi satu note |
| Lampiran | jpg/png/pdf maks 10 MB |
| Departemen | Lihat aturan departemen |
| Status | Hanya tampil (tidak bisa diubah siapa pun, termasuk superadmin): RF baru selalu Draft, sesudahnya berubah lewat submit / approval / unlock. (Sebelumnya superadmin melihat dropdown status yang tidak pernah disimpan.) |

**Field item**
| Field | Aturan |
|---|---|
| Nama produk | Wajib, dipilih dari katalog |
| Kode produk | Opsional |
| WID | Wajib untuk RF project (disaring sesuai Sub Project) |
| Area / Jenis Pekerjaan / Sub Jenis | Wajib untuk RF project. Pilihan hanya kombinasi Annual Budget Plan WID itu di **tahun tanggal RF**; terisi otomatis bila hanya ada satu. Disimpan di item dan dipakai PO untuk mencari Budget Plan Detail |
| Mata uang | Wajib (IDR, USD, SGD) |
| Harga satuan | Wajib ≥ 0 (default harga beli produk) |
| Harga aktual | Opsional; bila > 0 dipakai sebagai harga efektif |
| Qty | Wajib ≥ 0,01 |
| Total | qty × harga efektif |
| Tanggal dibutuhkan, PIC, Within budget, Remark | Opsional |
| Status item | Requested / Ordered / Completed / Cancelled |
| Kendaraan (plat) | Opsional, dipilih dari kendaraan aktif (lihat [5.7](#57-kendaraan-ga)). Kosongkan untuk item yang bukan urusan kendaraan |
| Jenis biaya kendaraan | **Wajib bila plat diisi**: Sewa / Servis / Lainnya. **Sewa hanya untuk kendaraan Rent** |
| Periode sewa (mulai, selesai) | **Wajib untuk Sewa**, selesai tidak boleh sebelum mulai. Untuk jenis lain dikosongkan |

**Status RF**
| Dari → Ke | Aksi | Siapa | Syarat dan efek |
|---|---|---|---|
| — → Draft | Simpan / Clone | Permission `request_forms.create` (diberikan ke **semua role** secara default) | — |
| Draft/Rejected → Submitted | Submit / Ajukan Ulang | Pembuat RF atau admin/superadmin | Juga RF Draft hasil unlock (tombol "Ajukan Ulang"). Minimal 1 item; harus ada konfigurasi approval `request_form` yang cocok (jenis project dan nominal), bila tidak: *"Approval flow is not configured"*. Membuka putaran approval baru. |
| Submitted → Approved | Approve level terakhir | Approver yang ditunjuk / anggota role / superadmin | Pembuat RF tidak boleh approve RF sendiri (kecuali superadmin) |
| Submitted → Rejected | Reject | Sama dengan approve | Alasan wajib. Bisa diedit dan diajukan ulang |
| Selain Draft → Draft | Unlock (Revisi) | Superadmin | **Alasan wajib** (modal). **Riwayat approval tetap disimpan**: langkah yang belum jalan di putaran itu → Cancelled, ajukan ulang membuka **putaran baru dari level 1**. Dicatat sebagai **Revisi N** (lihat di bawah). **Ditolak bila PO aktif RF ini sudah punya GR atau pembayaran** (termin dibayar / diajukan / approved) — ubah lewat Revisi PO / Retur ke Supplier. RF tanpa PO: PR aktifnya **dibatalkan** (status Cancelled, tetap tercatat, qty terpenuhi dikembalikan). RF dengan PO aktif (tanpa GR/pembayaran): PR dan PO tetap berjalan. |
| → dihapus | Hapus RF | Superadmin | **Ditolak bila masih ada PO yang belum Cancelled** (tombol abu-abu dengan alasan). PO yang sudah Cancelled, PR, item dan approval ikut dihapus. |

- RF hanya bisa diedit saat Draft atau Rejected, dan **hanya oleh pembuatnya atau admin/superadmin**. Tombol Edit dan Submit tidak muncul untuk orang lain.
- **Baris RF yang sudah ada di PR atau PO tidak bisa dihapus** saat edit (database akan ikut menghapus baris PR/PO-nya); ubah status barisnya jadi Cancelled. Qty baris RF **tidak boleh di bawah qty PO aktif** baris itu ("… Revisi PO-nya dulu").

**Revisi RF (unlock)**
- Setiap unlock membuat **Revisi 1, 2, …** (tabel `request_form_revisions`): alasan, siapa, status sebelum unlock, isi RF saat dibuka (baris, qty, harga, total) dan isi yang diajukan ulang. Halaman RF menampilkan banner "Revisi N" selama RF dibuka, dan kotak **Riwayat Revisi RF** (total sebelum → sesudah, barang ditambah / dihapus / qty-harga-status yang berubah, status Dalam revisi / Approved).
- Revisi ditutup (Approved) saat RF di-approve lagi sampai level terakhir.
- Selama RF dibuka (Draft) **PO tidak bisa dibuat** dari RF itu (form Create PO dan simpan PO menolak RF yang tidak Approved).
- Setelah disetujui lagi: RF yang PR-nya dibatalkan dibuatkan **PR baru** seperti biasa. RF yang PO-nya tetap berjalan boleh dibuatkan **PR tambahan** berisi qty RF yang belum ada di PR aktif (barang baru dan tambahan qty); tambahan qty barang yang sudah di-PO masuk lewat **Revisi PO** PO itu (satu barang RF hanya di satu PO aktif); barang baru boleh **ditambahkan ke PO lama** lewat Revisi PO ("+ Tambah Barang", approval ulang bila total naik di atas yang di-approve) **atau dibuatkan PO baru** (mis. supplier lain). Jadi satu RF bisa punya lebih dari satu PO.
- Semua role mendapat `request_forms.view/create/submit` secara default (RoleSeeder + migrasi master `2026_11_12_000001`). Akibatnya tab Request Form di halaman karyawan juga terlihat oleh siapa pun yang boleh membuka halaman karyawan itu.
- Status item berubah otomatis: PR dibuat → Ordered/Completed sesuai qty terpenuhi; PO dibuat → Ordered; PO cancel/hapus → Requested; GR diterima penuh → Completed.

### 5.2 Purchase Request (PR)
- **Dibuat oleh:** logistik, superadmin, atau permission `request_forms.create_pr`, dari RF yang **Approved**.
- **Satu RF hanya satu PR (aktif).** Setelah RF punya PR, tombol Create PR hilang dan server menolak PR kedua. Untuk mengganti PR, hapus PR yang ada dulu. **Pengecualian:** RF yang direvisi (unlock) dan di-approve lagi setelah PR terakhir boleh dibuatkan **PR tambahan** selama masih ada qty RF yang belum masuk PR aktif; modalnya hanya menampilkan baris itu dengan qty maksimal sisa tersebut.
- **PR Cancelled:** PR yang dibatalkan oleh unlock RF tetap tampil di RF (badge Cancelled + alasan + waktu), tidak dihitung sebagai PR (qty PR, syarat Create PO) dan tidak bisa dihapus.
- **Isi:** pilih item RF dan qty yang diminta (default sisa qty yang belum terpenuhi). Jenis biaya PR mengikuti RF (tidak dipilih lagi).
- **Batas qty:** qty PR per baris lebih dari 0 dan **maksimal qty RF**. Di modal, qty di atas qty RF membuat isian merah ("Melebihi qty RF (maks …)") dan tombol Buat PR mati; server juga menolak ("Qty PR tidak boleh melebihi qty RF: …").
- **Kurang dari RF:** boleh. Sisanya **tidak diajukan dan tidak dibeli** (tidak ada PR susulan). Modal menampilkan catatan "Sisa X tidak diajukan / tidak dibeli" per baris dan "Tidak diajukan, tidak dibeli" untuk baris yang tidak dicentang; halaman detail PR menampilkan "dari N di RF; sisa X tidak diajukan / tidak dibeli".
- **Efek:** `qty_fulfilled` item RF bertambah, status item jadi Ordered/Completed. Status PR selalu *Submitted* (PR tidak punya approval).
- **Hapus PR:** logistik/superadmin/`request_forms.delete_pr`. Qty terpenuhi dikembalikan. **Ditolak bila RF masih punya PO yang belum Cancelled** (tombol Del tidak tampil); cancel PO-nya dulu.
- RF baru muncul di dashboard Procurement ("PO Request") setelah punya PR.
- RF lama yang terlanjur punya lebih dari satu PR tidak diubah; batas qty PO-nya memakai total semua PR.

### 5.3 Purchase Order (PO)
**Halaman**
- **PO Request (dashboard procurement):** RF Approved yang punya PR, dengan tombol Buat PO.
- **Daftar PO:** no PO, tanggal, supplier, gudang tujuan, total + pajak, status, GR, pembayaran lunas. Filter Draft/Approved/Completed.
- **Detail PO**, **Edit**, **Cetak**. Kop cetakan (logo, nama PT), alamat pengiriman bila gudang tidak punya alamat, serta alamat dan NPWP di Invoice Details diambil dari identitas PT perusahaan aktif.
- **Pajak di cetakan PO:** tabel barang punya kolom **TAX** (nominal tax per baris) dan TOTAL PRICE = qty × unit price (tanpa tax); ringkasan menampilkan **SUB TOTAL**, **TAX** (jumlah tax semua baris) dan **TOTAL** (= sub total + tax).

**Membuat PO**
- Oleh procurement, superadmin, atau `purchase_orders.create`.
- **PO dibuat dari PR (aktif) dan RF yang Approved:** RF tanpa PR aktif tidak punya tombol Create PO, tidak muncul sebagai "RF Siap Diproses PO" di lonceng procurement, dan membuka form PO-nya dikembalikan dengan pesan "Buat PR dulu…".
- Hanya item RF yang **ada di PR** dan belum ada di PO aktif (non-Cancelled) yang bisa dipilih.
- **Qty PO bebas:** kolom Qty PO terisi qty PR (kolom "Qty PR") dan **boleh diubah**, lebih kecil atau lebih besar dari PR/RF (yang menjaga tetap budget: PO Project ditolak saat submit bila Budget Plan Detail tidak cukup). Server menolak baris yang tidak ada di PR ("… belum ada di PR"). Minimal satu baris dengan qty > 0.
- Field: supplier (wajib; alamat, rekening, transfer to, payment terms terisi otomatis), gudang tujuan, contact person, tanggal (wajib), ETA, metode bayar (Bank Transfer/Cash/COD), payment terms, invoice to / attention to (default nama legal PT perusahaan tempat PO dibuat, dan "Finance <nama PT>"), tanda tangan (user role CEO), deskripsi, lampiran.
- **Form bertab:** tombol Simpan ada di tab terakhir. Bila ada isian wajib / tidak valid di tab lain (mis. Supplier kosong), Simpan tidak diam: sistem pindah ke tab itu, tab ditandai merah dengan "!", isian merah, dan alert "PO belum bisa disimpan…" menyebut tab dan isiannya. Error dari server juga menandai dan membuka tab yang bermasalah. Berlaku di Create dan Edit PO.
- Item: qty, harga satuan, **PPN % per baris** (default 11, boleh 0; nominal PPN = qty × harga × PPN%, dibulatkan ke rupiah, dihitung server), remark. Baris qty 0 diabaikan. Baris PO lama yang hanya punya nominal pajak tampil di form edit sebagai persen (nominal ÷ qty × harga).
- Total: `total_po_amount` = Σ qty × harga; `tax` = Σ pajak; `total_po_amount_with_tax` = jumlah keduanya.
- Jenis biaya PO disalin dari RF.

**Status PO:** Draft → Submitted → Approved → Completed, serta Rejected dan Cancelled.

| Aksi | Siapa | Syarat dan efek |
|---|---|---|
| Edit | Procurement/superadmin/`purchase_orders.update` | **Draft, Rejected, Submitted, Approved, Completed** (bukan Cancelled). Draft/Rejected: status kembali Draft, verifikasi direset. Submitted/Approved/Completed: lihat **Revisi PO** di bawah. Baris harus dari RF PO itu sendiri dan tidak boleh sudah ada di PO aktif lain; barang bisa dihapus dan **ditambah lagi** (tombol "+ Tambah Barang": barang RF yang ada di PR dan tidak ada di PO aktif mana pun). Baris diperbarui di tempat (GR dan booking budget tetap menunjuk baris yang sama). Item RF yang dibuang dari PO kembali *Requested*, yang ada di PO jadi *Ordered* |
| Verifikasi | User di konfigurasi `po_verification`, atau superadmin. Tanpa konfigurasi: role procurement atau permission `purchase_orders.verify` | Bila konfigurasi ini ada, **PO wajib diverifikasi sebelum submit** |
| Submit | Procurement/admin/superadmin | Draft/Rejected. **PO Project: sisa Budget Plan Detail dicek dan dipesan (booking); bila tidak cukup atau Plan Detail belum ada, submit ditolak dengan pesannya.** Membuat putaran approval dari konfigurasi `purchase_order` (cocok jenis RF dan total + pajak). Bila tidak ada konfigurasi: ≤ Rp1.000.000 di-approve procurement, di atasnya CEO |
| Approve | Approver yang ditunjuk / role / superadmin | Pembuat PO tidak boleh approve sendiri. Approve terakhir → sisa Budget Plan Detail dicek ulang (bila plan diturunkan sementara itu, approve ditolak) → **Approved**: booking jadi realisasi, buat Payment Advice otomatis, perbarui harga beli produk |
| Reject | Sama | Alasan wajib. Booking budget lepas. Bisa diedit dan diajukan ulang |
| Cancel | Superadmin | Ditolak bila sudah ada GR atau ada termin yang sudah diproses/dibayar. Efek: PA dan termin → Cancelled, **budget Plan Detail kembali**, item RF → Requested |
| Unlock | Superadmin | Ditolak bila ada GR Received atau pembayaran. Efek: budget Plan Detail kembali, approval dan PA dihapus, status → Draft |
| Hapus | Superadmin | **Hanya PO Draft yang belum pernah diajukan** (belum ada approval, GR, atau Payment Advice). PO lain harus di-Cancel; tombol Delete tidak muncul. Efek: PO dan itemnya dihapus, item RF → Requested |

**Revisi PO (edit setelah diajukan)**
- Berlaku untuk PO **Submitted, Approved, Completed**; tombol "Edit / Revisi" di halaman PO. Setiap simpan yang mengubah sesuatu dicatat sebagai **Rev 1, Rev 2, …** (siapa, kapan, total sebelum → sesudah, perubahan header dan per barang) di kotak **Riwayat Revisi PO**; nomor Rev tampil di halaman PO dan di cetakan ("PO-… (Rev N)"). Simpan tanpa perubahan tidak membuat revisi.
- **Patokan:** total PO termasuk PPN dibanding total **terakhir yang di-approve** (`approved_total`, diisi saat approve terakhir) untuk PO Approved/Completed, atau total **yang sedang diajukan** (`submitted_total`, diisi saat submit) untuk PO Submitted. Form edit menampilkan patokan ini dan langsung memberi tahu apakah total baru perlu approval ulang.
- **Total tidak naik:** status tetap. PO Submitted: approval yang sudah diberikan tetap sah, langkah berikutnya lanjut. PO Approved/Completed: budget, harga beli produk dan termin pembayaran mengikuti angka baru (lihat §6.2), tanpa approval ulang. Patokan tetap total yang di-approve (turun lalu naik lagi masih tanpa approval selama ≤ patokan).
- **Total naik:** PO langsung diajukan ulang: **putaran approval baru dari level 1** (baris "Revisi Rev N: total PO naik dari X ke Y" di riwayat), langkah yang masih terbuka di putaran lama → Cancelled, **approval lama tetap tersimpan** sebagai putaran sebelumnya. Status → Submitted. Selama menunggu: GR baru tidak bisa dibuat (GR hanya dari PO Approved/Completed) dan termin PO itu tidak bisa diajukan, di-approve atau ditandai dibayar. Setelah approve terakhir: `approved_total` = total baru dan termin mengikuti.
- **Batas karena barang sudah diterima:** qty tidak boleh di bawah qty yang sudah diterima di GR (bersih setelah retur), dan barang yang sudah ada GR-nya tidak bisa dihapus dari PO ("…buat Retur dulu"). Supplier tidak bisa diganti bila PO sudah punya GR atau termin yang diproses.
- **Budget:** PO Project memesan ulang Budget Plan Detail sesuai baris baru; bila tidak cukup, revisi ditolak. PO yang dari awal tidak memegang Plan Detail (di-approve sebelum aturan budget, atau baris tanpa WID) direvisi tanpa cek budget.

**Budget PO Project (Budget Plan Detail)**
- Tiap baris PO memotong satu **Budget Plan Detail**: WID + Area / Jenis Pekerjaan / Sub Jenis dari item RF → Annual Plan; **bulan tanggal PO** → Monthly Plan; **jenis biaya RF** → detail (direct diutamakan, indirect bila jenis itu hanya ada indirect). Item RF lama tanpa area memakai Annual Plan WID itu bila di tahun tersebut hanya ada satu.
- Biaya baris = total baris (qty × harga + pajak), dalam IDR.
- **Booking:** PO **Submitted** memesan budget; **Approved** (dan sesudahnya) = realisasi; **Draft / Rejected / Cancelled** tidak memegang apa-apa. Jadi reject, cancel dan unlock otomatis mengembalikan budget, tidak bisa dobel.
- **Halaman PO** menampilkan kotak **Budget** per Budget Plan Detail: sisa, PO ini, sisa setelah PO; baris merah "Budget kurang" bila tidak cukup, dan pesan bila Plan Detail belum ada. Terlihat sebelum submit.
- Sisa WID **tidak lagi dipotong PO** (sisa WID sudah dikurangi saat Annual Plan dibuat; dulu PO memotongnya lagi sehingga terhitung dua kali, dan PO tidak pernah ditolak bila budget kurang).
- RF Non Project tidak memotong budget project.

**Aturan Completed:** PO Approved otomatis menjadi **Completed** saat semua item sudah diterima penuh (GR) **dan** Payment Advice sudah lunas, urutan mana pun yang terjadi duluan. Perintah `erp:sync-stocks` memakai aturan yang sama.

**Sudah dibayar / sisa tagihan:** setiap kali termin ditandai dibayar, `amount_paid` PO = Σ termin yang sudah dibayar (semua Payment Advice PO itu) dan `balance_amount` = total PO dengan pajak − yang sudah dibayar.

**Harga beli produk:** setiap PO approved/cancel/unlock/hapus, harga beli produk disinkronkan ke harga satuan PO Approved terbaru.

### 5.4 Goods Receipt (GR / DO)
- **Dibuat oleh:** logistik, GA, superadmin, atau `goods_receipts.create`, dari PO **Approved/Completed** yang belum diterima penuh.
- **Field:** tanggal (wajib), no DO supplier, pengirim, penerima, remark, dan per item qty dikirim / qty diterima (tidak boleh melebihi sisa qty PO = belum pernah dikirim + pengganti retur yang masih ditunggu). Kolom **Belum Dikirim** dan **Pengganti Ditunggu** ditampilkan terpisah.
- **Satu kiriman berisi pengganti dan barang baru (sejak v1.41):** qty yang diisi di form GR **mengisi pengganti retur dulu** (retur yang paling lama di-approve dulu) dan dicatat sebagai penerimaan pengganti di dalam GR asal retur itu (§5.5.2); sisanya menjadi GR baru. Contoh: pengganti ditunggu 3, belum dikirim 5, datang 6 → 3 pengganti di GR asal + GR baru 3; datang 2 → 2 pengganti saja, tidak ada GR baru. Semua penerimaan dari satu simpan memakai tanggal dan no surat jalan yang sama, status Recorded, lalu "Terima Barang" seperti biasa. Pesan setelah simpan menyebut bagian mana yang dicatat sebagai pengganti.
- **Penerimaan sebagian** didukung; satu PO bisa punya banyak GR.
- **Status:** Recorded → Received.
- **Verifikasi (Receive):** user di konfigurasi `gr_verification`; bila tidak ada konfigurasi, role logistik/GA/superadmin atau `goods_receipts.verify`.
- **Efek Received:** stok bertambah (hanya produk fisik), item RF yang sudah penuh → Completed, flag GR di PO diperbarui, cek aturan Completed PO.
- **Hapus GR:** superadmin, **hanya GR yang masih Recorded** (belum diverifikasi). GR Received tetap tercatat dan tidak bisa dihapus (tombol tidak muncul). Setelah GR Recorded dihapus: flag GR PO dihitung ulang; PO Completed hanya turun ke Approved bila tidak lagi diterima penuh dan lunas.
- **Cetak GR** tersedia; kopnya dari identitas PT perusahaan aktif.
- **Retur:** GR Received punya tombol **Retur ke Supplier** (`supplier_returns.create`); tabel barang GR menampilkan kolom **Diretur**, **pengganti** (yang sudah diterima) dan qty bersih = diterima − diretur + pengganti (lihat §5.5.2). Qty diterima PO = diterima di semua GR (termasuk penerimaan pengganti) − retur yang sudah di-approve.
- **Daftar GR di PO (tab Goods Receipts) dan di kotak Kelengkapan Dokumen halaman termin (SID, §6.2):** nomor GR adalah link ke halaman GR (tidak ada kolom tombol View). Penerimaan pengganti ditampilkan menjorok di bawah GR asalnya ("↳ GR-… Pengganti retur RS-…"), bukan sebagai GR terpisah.

### 5.5 Stok
- Stok disimpan per **produk + gudang + supplier**.
- Halaman stok: filter gudang (nama + kode gudang) dan jenis (Fisik / Jasa / semua), kolom kode, nama, part no, jenis, gudang, supplier, qty + UOM produk, status stok.
- **Status stok** memakai **Min. Stok** dari master Produk dan dicek **per baris** (produk + gudang + supplier), jadi terlihat stok dari supplier mana yang kurang: *Out of Stock* bila qty ≤ 0, *Low Stock* bila qty ≤ Min. Stok, selain itu *In Stock*. Produk tanpa Min. Stok hanya bisa *In Stock* / *Out of Stock*. Angka minimum ditampilkan di bawah status.
- UOM yang tampil adalah UOM di master Produk (bukan UOM PO); mengganti UOM produk tidak mengonversi qty yang sudah ada.
- Penerimaan bertahap: setiap GR punya status sendiri; stok bertambah per GR saat GR itu diverifikasi. GR yang masih Recorded sudah mengurangi sisa qty PO tetapi belum menambah stok.
- Stok bertambah dari GR Received dan Pengembalian yang diverifikasi, berkurang dari Barang Keluar yang diverifikasi dan **Retur ke Supplier yang di-approve**. Perintah `erp:sync-stocks` membangun ulang stok dari GR Received lalu memutar ulang Barang Keluar, Pengembalian dan Retur ke Supplier yang sudah diverifikasi / di-approve. **Belum ada penyesuaian manual / stock opname** (direncanakan).

#### 5.5.1 Barang Keluar & Pengembalian
**Tujuan:** mencatat barang yang dikirim dari gudang ke lapangan (WID, lokasi), sisa yang dikembalikan, dan pemakaian per WID.
- **Menu:** Logistik & Gudang → **Barang Keluar** (`goods_issues.view`). Nomor `BK-YYYY-MM-NNNNN`, pengembalian `PB-YYYY-MM-NNNNN`.
- **Field Barang Keluar:** tanggal, **gudang asal**, **WID tujuan** (wajib), **lokasi / site** (wajib, teks bebas), alamat/catatan lokasi (opsional, bisa koordinat), **penerima / teknisi** (wajib), keterangan; per baris: barang (baris stok gudang itu = produk + supplier, hanya produk fisik) dan qty (> 0), catatan.
- **Status:** **Recorded** (dibuat, `goods_issues.create`) → **Issued** (diverifikasi, `goods_issues.verify`): stok baris supplier itu berkurang.
- **Batas qty:** saat dibuat, qty ≤ stok baris itu dikurangi qty Barang Keluar lain yang masih Recorded di gudang yang sama; saat verifikasi dicek lagi terhadap stok saat itu (ditolak bila stok sudah tidak cukup, tidak ada yang berubah).
- **Hapus:** hanya Recorded, `goods_issues.delete`. Barang Keluar Issued tidak bisa dihapus; barang yang kembali dicatat lewat Pengembalian.
- **Pengembalian:** dari halaman Barang Keluar yang sudah Issued: tanggal, dikembalikan oleh (wajib, default penerima), keterangan, qty per baris. Qty ≤ qty keluar − total pengembalian sebelumnya (termasuk yang masih Recorded). Recorded → **Received** saat diverifikasi (`goods_issues.verify`): stok baris supplier yang sama bertambah. Hapus hanya selagi Recorded.
- **Pemakaian:** terpakai = qty keluar − qty kembali yang sudah diverifikasi; barang yang tidak kembali dianggap terpakai di lokasi itu. Ditampilkan di halaman Barang Keluar dan di daftar terkait **Material Gudang** pada halaman WID, Sub Project dan Budget Parent.
- Tidak memotong budget lagi (budget sudah terpotong saat PO).
- **Akses default:** Head of Logistic view/create/verify/delete; Logistik view/create; keduanya mendapat menunya. Role lain bisa diberi `goods_issues.*` dari menu Role.

#### 5.5.2 Retur ke Supplier
**Tujuan:** mencatat barang dari GR yang dikembalikan ke supplier (rusak, salah spek, kelebihan, dll.) sehingga stok, GR dan PO ikut benar.
- **Menu:** Logistik & Gudang → **Retur ke Supplier** (`supplier_returns.view`). Dibuat dari halaman **GR Received** (tombol Retur ke Supplier, `supplier_returns.create`). Nomor `RS-YYYY-MM-NNNNN`.
- **Field:** tanggal, **alasan** (Rusak / Salah spesifikasi / Kelebihan kirim / Kualitas tidak sesuai / Lainnya), **tindak lanjut**, catatan, foto/lampiran; per barang GR: qty retur (≤ diterima di GR **+ barang pengganti yang sudah diterima di dalam GR itu** − retur lain yang sudah di-approve atau masih menunggu; kolom Diterima di GR menampilkan "+ N pengganti"), keterangan. **Retur selalu dibuat dari GR asal**: halaman penerimaan pengganti tidak punya tombol Retur ke Supplier (keterangan "buat returnya dari GR asal") dan URL retur dari penerimaan pengganti ditolak. Pengganti yang masih Recorded (belum Terima Barang) belum bisa diretur.
- **Tindak lanjut:** **Ganti barang** (qty PO tetap; barang pengganti dicatat **di dalam GR asal**, lihat "Barang pengganti" di bawah) atau **Kurangi PO** (qty baris PO turun sebanyak yang diretur, PPN dihitung ulang, total PO turun; dicatat sebagai revisi PO dengan sumber "Retur RS-…", tanpa approval ulang; termin menyesuaikan dan lebih bayar menjadi Saldo Supplier, §6.2.1).
- **Status:** **Recorded** (menunggu approval) → **Returned** (di-approve) atau **Rejected** (ditolak, alasan wajib). Hapus hanya selagi Recorded (pembuat atau `supplier_returns.delete`).
- **Approval (satu langkah):** user/role di Approval Config jenis `supplier_return_approval`; bila tidak dikonfigurasi, yang punya `supplier_returns.approve` (Head of Logistic); superadmin selalu bisa.
- **Efek approve:** stok baris produk + gudang GR + supplier PO berkurang (hanya produk fisik; ditolak bila stok tinggal kurang, misalnya barangnya sudah dikeluarkan lewat Barang Keluar); qty diterima baris PO turun; flag GR PO dihitung ulang (PO Completed bisa kembali Approved); item RF yang belum terpenuhi → Ordered.
- **Akses default:** Head of Logistic view/create/approve/delete; Logistik view/create; Procurement, Finance, CEO view.
- **Barang pengganti (Ganti barang, sejak v1.38):** halaman GR asal punya bagian **Retur & Barang Pengganti** yang menampilkan semua retur dari GR itu (status, tindak lanjut, barang) dan, untuk retur Ganti barang yang sudah di-approve, "Pengganti dicatat X / Y".
  - Tombol **Catat Barang Pengganti** (`goods_receipts.create`, PO Approved/Completed): tanggal datang (wajib), no surat jalan supplier, catatan, qty per barang (≤ yang masih ditunggu; **boleh sebagian**, sisanya dicatat saat datang berikutnya). Tersimpan sebagai penerimaan pengganti berstatus **Recorded** (nomor GR sendiri, terhubung ke retur dan GR asal); stok belum berubah.
  - **Terima Barang** untuk penerimaan pengganti dilakukan dari bagian yang sama oleh verifikator GR (aturan sama dengan GR biasa: `gr_verification` / `goods_receipts.verify`, Head of Logistic); stok bertambah dan qty diterima PO naik seperti GR biasa.
  - Yang masih ditunggu = qty retur − qty pengganti yang sudah dicatat (Recorded maupun Received), jadi tidak bisa dicatat dobel. Pengganti bisa dicatat lewat tombol Catat Barang Pengganti di GR asal atau lewat form GR dari PO (diisi duluan, lihat §5.4).
  - Penerimaan pengganti yang dibuka langsung menampilkan keterangan "barang pengganti untuk retur RS-…, tercatat di dalam GR asal …". Halaman detail retur menampilkan "Barang pengganti belum lengkap / sudah dicatat" dengan link ke GR asal.
  - Retur Ganti barang yang sudah di-approve sebelum v1.38 ditandai `replacement_legacy` oleh migrasi (penggantinya dulu diterima lewat GR biasa): tidak menahan qty dan tertulis "Pengganti diterima lewat GR biasa (sebelum v1.38)".
- Setelah disimpan, user diarahkan ke **halaman detail retur** (nomor, status, lampiran, barang; tombol Approve / Reject / Hapus sesuai hak). Sampai v1.36 halaman ini error (salah tulis Blade), jadi simpan retur tampak gagal walau datanya tersimpan.

### 5.6 Pengeluaran Departemen
**Tujuan:** mencatat (bukan membatasi) pengeluaran RF/PO Non Project per departemen.
- **Akses:** permission `department_spending.view` (bisa dicentang di menu Role; `budgets.view` lama tetap berlaku). Admin/superadmin selalu bisa.
- **Filter tahun:** default tahun berjalan, atau "semua".
- **Ringkasan per departemen:** jumlah dan nilai RF Approved, jumlah PO dan nilai terpakai (PO Approved/Completed, total + pajak), baris total.
- **Peringatan:** jumlah RF Non Project tanpa departemen (tidak ikut dihitung).
- **Detail departemen:** semua RF Non Project departemen itu (semua status) dan PO-nya.
- Bila tahun dipilih (bukan "semua"), tabel ringkasan juga menampilkan **Anggaran** (Anggaran Departemen tahun itu, semua jenis biaya) dan **Sisa** (anggaran − terpakai PO).

### 5.6.1 Anggaran Departemen
**Tujuan:** batas belanja RF Non Project per departemen, per tahun, per jenis biaya, diisi head divisi masing-masing. Lewat anggaran hanya **peringatan**, tidak pernah memblokir.
- Menu **Anggaran Departemen** di bagian Pengajuan Umum (di bawah Request Form).
- **Mengisi:** pemegang permission `department_budgets.manage` (default role head_project, head_procurement, head_logistic, head_finance, head_hr; migrasi master `2026_12_06_000002`), **hanya untuk departemennya sendiri** (departemen dari data karyawannya). Superadmin dan admin mengisi semua departemen. Role lain bisa diberi lewat menu Roles.
- **Melihat semua departemen (tanpa mengubah):** pemegang `department_spending.view` (Finance, CEO).
- Isian per jenis biaya aktif (jenis nonaktif tetap tampil bila sudah punya anggaran/belanja). Kosongkan untuk menghapus anggaran jenis itu. Disimpan per perusahaan (tabel tenant `erp_department_budgets`).
- **Terpakai** = PO Non Project berstatus Approved / Completed dari RF departemen itu, menurut tahun **tanggal PO** dan **jenis biaya RF**. Sisa = anggaran − terpakai.
- **Peringatan di RF Non Project** (halaman RF dan pesan saat submit), bila anggaran jenis biaya RF di tahun tanggal RF tidak cukup untuk nilai RF ("… sisa Rp X; RF ini Rp Y sehingga melebihi anggaran") atau **belum ada anggaran** untuk jenis itu. RF tetap bisa disimpan, diajukan dan disetujui. Tidak muncul untuk RF Project, RF tanpa departemen/jenis biaya, atau RF Cancelled/Completed.

### 5.7 Kendaraan (GA)
**Tujuan:** buku induk mobil/motor kantor, milik sendiri (**Own**) atau sewa (**Rent**), beserta biayanya. Mengikuti objek "Vehicle" di Salesforce.

**Halaman**
- **Daftar kendaraan:** kotak ringkasan (kendaraan aktif Own/Rent, sewa habis, STNK/pajak yang lewat atau habis ≤ 30 hari; kotak bisa diklik sebagai filter), cari plat/merk/lokasi/PIC, filter Own/Rent dan aktif. Kolom: plat, jenis, merk/model, lokasi, status sewa + akhir sewa, tanggal STNK dan pajak (merah = lewat, kuning = ≤ 30 hari).
- **Kendaraan baru:** pilih dulu Own atau Rent (tidak bisa diubah setelah disimpan), lalu isi form. Ada **Simpan & Tambah Lagi**.
- **Detail kendaraan:** kotak ringkasan (Rent: total sewa, total servis, masa sewa; Own: harga beli, total servis, total biaya), **Riwayat Biaya**, **Pengajuan Dalam Proses**, dan data kendaraan.

**Field**
| Field | Own | Rent |
|---|---|---|
| Plat nomor | Wajib, unik, disimpan huruf besar | Wajib, unik |
| Merk, kondisi, region, lokasi, area sekarang, STNK habis | Opsional | **Wajib** |
| Jenis (Mobil/Motor), tahun produksi | Wajib | Wajib |
| Harga beli, tanggal beli | Harga beli **wajib** | Tidak dipakai |
| Vendor rental (dari master Supplier), harga sewa per **Bulan / Tahun** (harga kontrak, biaya tetap dihitung dari PO), mulai dan akhir sewa | Tidak dipakai | **Wajib**; akhir ≥ mulai |
| Model, tipe, warna, kilometer, status pemakaian, project (Sub Project), PIC, nama/alamat STNK, nomor rangka/mesin, pajak habis, plat yang digantikan, keterangan | Opsional | Opsional |
| Aktif | Centang; dihilangkan bila mobil dijual / sewa dikembalikan | Sama |

Merk, model, tipe, warna, kondisi, status pemakaian, region, lokasi dan area menawarkan isian yang pernah dipakai (teks bebas).

**Biaya kendaraan lewat RF (tanpa form terpisah)**
- Sewa, servis dan biaya lain diajukan lewat **RF biasa**: di item RF pilih plat, jenis biaya dan (untuk Sewa) periode sewa. Item lain di RF yang sama boleh tanpa plat. Plat ikut tampil di detail RF, detail PO dan cetakan PO.
- Approval-nya **sama dengan RF dan PO lain** (Approval Config yang sudah ada), tidak ada jalur khusus kendaraan.
- **Riwayat Biaya** = baris PO yang item RF-nya menunjuk kendaraan itu dan PO-nya **Approved/Completed**; nilainya total baris PO termasuk pajak. RF yang belum punya PO approved tampil di **Pengajuan Dalam Proses**. PO yang di-cancel otomatis tidak dihitung lagi.
- **Akhir sewa yang berlaku** = yang lebih akhir antara akhir sewa yang diisi di kendaraan dan akhir periode Sewa dari PO yang approved. **Status sewa** *Expired* bila tanggal itu sudah lewat, selain itu *Not Yet* (dihitung saat dibuka, tidak disimpan).

**Hapus:** permission `vehicles.delete`, **ditolak bila kendaraan sudah dipakai di RF** (nonaktifkan saja). Penghapusan bersifat soft delete.

**Hak akses:** `vehicles.view/create/update/delete`. General Affair mendapat semuanya dan menu GA → Kendaraan, CEO `vehicles.view` (migrasi master `2026_11_26_000001`). Memilih plat di RF tidak butuh permission kendaraan.

---

## 6. Modul Keuangan

### 6.1 Payment Terms (TOP)
- Field: nama (unik), aktif, jadwal termin (daftar nama + persentase, **total harus 100%**).
- Contoh: "DP 50% - Pelunasan 50%".
- **Edit:** modal edit menampilkan jadwal termin yang tersimpan (bisa ubah/tambah/hapus termin; tombol simpan mati bila total ≠ 100%) dan centang **Active** untuk mengaktifkan/menonaktifkan TOP.
- Dipakai PO untuk membuat termin Payment Advice.

### 6.2 Payment Advice (PA) dan termin
**Pembuatan otomatis (saat PO Approved, bila PO belum punya PA)**
- Header: total = outstanding = total PO + pajak; jatuh tempo = tanggal PO + N hari (diambil dari nama payment terms, default 30); status Draft.
- Satu termin per baris jadwal payment terms (default satu termin "100% Payment").

**Pembuatan manual:** finance/superadmin/`payment_advices.update`, dari PO (bisa dibuka dari GR, PO-nya diambil dari GR itu), dengan no invoice, total invoice, pembayaran awal, metode, jenis.

**Operasi termin**
| Aksi | Siapa | Aturan |
|---|---|---|
| Tambah termin | Finance/superadmin | Nominal tidak boleh melebihi sisa yang belum dialokasikan (total PA − termin yang tidak Cancelled) |
| Edit termin | Finance/superadmin/`payment_advices.update` | **Hanya termin Draft atau Rejected yang belum dibayar** (PA tidak Cancelled). Bisa ubah nominal, jenis/nama termin, metode bayar, remark. Nominal maksimal = total PA − termin lain yang tidak Cancelled (isian merah + tombol simpan mati bila lewat; server menolak). Nomor SID dan urutan antrean termin tetap (beda dengan hapus + tambah, yang membuat termin pindah ke belakang). Tombol **Edit Termin** di halaman termin, ikon edit di tabel termin PA. |
| Hapus termin | Finance/superadmin | **Hanya termin Draft atau Rejected** (bukan yang sedang diajukan, Approved, dibayar atau Cancelled) |
| Update invoice | Finance/superadmin | No invoice wajib; lampiran pdf/jpg/png maks 10 MB |
| Submit termin | Finance/superadmin | No invoice wajib (bukan "-"); **termin sebelumnya harus sudah Approved** (termin Cancelled dilewati, tidak mengunci antrean); approval dari konfigurasi `payment_advice` sesuai nominal; bila tidak ada konfigurasi, Finance atau CEO yang approve. **Tidak memilih GR dan tidak butuh GR** (DP bisa diajukan sebelum barang datang) |
| Approve / Reject | Approver yang ditunjuk, role, atau superadmin | Pemilik PA tidak boleh approve sendiri |
| Tandai dibayar | Yang punya `payment_advice_details.mark_paid` (Finance, Head of Finance, CEO, superadmin; tombol mengikuti izin ini) | Termin harus Approved; **bukti pembayaran (slip transfer, pdf/jpg/png maks 10 MB) wajib**: tombol konfirmasi baru aktif setelah file dipilih dan server menolak tanpa file ("Bukti pembayaran (slip transfer) wajib diupload…"). Pengecualian: potongan Saldo Supplier menutup seluruh nominal termin (tidak ada transfer). Opsional **Potong dari Saldo Supplier**: pilih saldo terbuka supplier yang sama dan nominal (≤ sisa saldo dan ≤ nominal termin); termin mencatat potongan dan nominal yang ditransfer, saldo berkurang (§6.2.1) |

**Status termin:** Draft → Submitted → Approved → **Paid** (tanggal bayar), atau Rejected (bisa diajukan ulang) / Cancelled. Tabel termin di halaman PA dan di tab Payments halaman PO menampilkan **Paid** + tanggal (dan potongan saldo supplier bila ada), **Approved / belum dibayar**, Submitted, Rejected, **Cancelled** (sebelumnya termin dibayar hanya tertulis Approved dan termin Cancelled tertulis Draft).

**Termin dan GR:** termin **tidak terikat ke satu GR**. Finance membayar dari berkas fisik (PO, invoice/faktur vendor, GR yang dicetak), jadi halaman termin menampilkan kotak **Kelengkapan Dokumen** yang **hanya informasi** dan tidak pernah menahan pengajuan:
- **PO approved**: nomor PO (link) + status + tombol **Print PO**.
- **Invoice vendor**: nomor invoice vendor, ada/belum ada lampiran, tombol **Lihat** lampiran.
- **Barang diterima (GR)**: qty diterima bersih (setelah retur) / qty PO dan persen; lalu setiap GR PO itu (link, status, DO supplier, qty) dengan tombol **Print GR**; penerimaan pengganti retur menjorok di bawah GR asalnya. Belum ada GR → "Belum ada GR (wajar untuk DP / sebelum barang datang)".
- Tombol Print hanya muncul bagi yang punya izin lihat/cetak PO atau GR.
- Kolom lama `erp_payment_advice_details.erp_goods_receipt_id` / `gr_date` tetap ada beserta datanya, tetapi tidak lagi diisi (pembuatan PA, tambah/edit/submit termin) dan tidak ditampilkan. Dropdown "Referensi Dokumen GR" (modal Ajukan Approval), pilihan "GR terkait" (Edit Termin) dan label "Linked Termin" dihapus.
- Belum ada aturan per TOP (mis. termin tertentu wajib GR) dan belum ada isian faktur pajak; keduanya menunggu kebutuhan Finance.

**Penutupan:** PA **closed/Completed** saat outstanding = 0 dan semua termin aktif sudah dibayar. Saat itu `payment_closed` PO = true dan aturan Completed PO dicek.

**Hapus PA:** superadmin.

**Termin mengikuti revisi PO** (PO Approved/Completed yang direvisi tanpa approval ulang, atau setelah approval ulang selesai):
- Termin yang sudah dibayar atau sedang diproses (Submitted/Approved belum dibayar) **tetap**. Sisa total PO dibagi ke termin yang belum diproses (Draft/Rejected) sebanding nominalnya; bila tidak ada lagi termin seperti itu dan total naik, dibuat termin **"Penyesuaian Rev N"** untuk selisihnya. Total PA ikut total PO.
- Total turun di bawah termin yang sedang diproses: revisi ditolak ("selesaikan atau tolak dulu termin yang sedang diproses").
- Total turun di bawah yang **sudah dibayar**: termin yang belum diproses dibatalkan (Cancelled) dan selisih lebih bayar menjadi **Saldo Supplier** (§6.2.1). Bila kemudian total naik lagi, saldo yang masih terbuka dikurangi dulu (saldo yang sudah di-refund/dipotong tidak bisa diambil kembali; kenaikan sebesar itu ditolak).
- PA yang sudah Completed dibuka lagi (Approved) dan `payment_closed` PO kembali false bila masih ada yang harus dibayar.

### 6.2.1 Saldo Supplier (lebih bayar)
- **Muncul otomatis** saat total PO turun (revisi atau retur "Kurangi PO") di bawah yang sudah dibayar ke supplier. Satu saldo per kejadian: supplier, PO asal, sumber ("Lebih bayar PO … (Rev N)"), nominal, sisa, status **Open/Closed**.
- **Menu:** Finance → **Saldo Supplier** (`supplier_credits.view`): daftar (filter status/supplier, total saldo terbuka) dan detail dengan riwayat penyelesaian.
- **Refund** (`supplier_credits.manage`): supplier transfer balik; dicatat nominal (≤ sisa), tanggal, rekening/referensi, bukti, catatan.
- **Potong ke PO berikutnya** (`supplier_credits.manage`): saat Mark as Paid termin PO lain dari supplier yang sama (lihat tabel termin).
- Sisa 0 → **Closed**.
- **Akses default:** Head of Finance dan Finance view/manage; Procurement dan CEO view.


### 6.3 Invoice (tagihan ke customer)
**Tujuan:** mencatat tagihan perusahaan (PT tenant yang sedang dibuka — tidak dipilih per invoice) ke customer (piutang, uang masuk) beserta pembayarannya, dengan rincian per WID. Meniru objek "Invoice" di Salesforce. Tanpa approval.

> **Asumsi tahap 1 (dibuat tanpa konfirmasi tim Finance, 2026-11-16).** Form rincian sudah disamakan dengan form "New Invoice Detail" Salesforce. Pajak (PPN/PPh) ditambahkan di versi 1.7 sesuai keputusan user. Customer dipilih dari master Customer sejak v1.19. Belum dibuat: upload bukti bayar, pelunasan invoice USD, tautan ke Revenue Plan WID. Lihat [Lampiran](#15-lampiran-celah-dan-pekerjaan-terbuka).

**Invoice**
| Field | Aturan |
|---|---|
| Invoice Id | Otomatis `INV-00001` |
| Invoice Number | Wajib, maks 120, unik (mis. `MDU04871/IJE-MANDAU/XI/2026`) |
| Invoice Date | Wajib |
| Invoice Due Date | Opsional, tidak boleh sebelum Invoice Date. Lewat jatuh tempo dan belum lunas ditandai merah |
| Customer | **Wajib** untuk invoice baru: pilih customer aktif dari master Customer ([§10.2](#102-customer)); NPWP dan alamatnya tampil di bawah pilihan dan di halaman invoice. Tombol **+ Customer Baru** (bagi pemegang `customers.create`) membuka form singkat (kode, nama, NPWP, KAM, alamat) yang langsung menyimpan dan memilih customer itu. Nama customer saat itu ikut disimpan di invoice (dipakai pencarian). Invoice lama tanpa customer tetap menampilkan nama yang dulu diketik dan boleh disimpan tanpa customer sampai dipilihkan |
| TOP | Teks bebas (mis. "DP 30%", "TERMIN 1 - 95%", "FP 100%") |
| Remarks | Opsional |
| Invoice Amount (Nilai Invoice) | **Otomatis** = Σ rincian bermata uang IDR; nilai **sebelum pajak** (DPP) |
| PPN % | Wajib, 0–100. Invoice baru terisi tarif default dari admin, bisa diubah per invoice |
| PPh % | Wajib, 0–100. Sama seperti PPN |
| PPN | **Otomatis** = Invoice Amount × PPN % |
| Nilai Invoice + PPN | **Otomatis** = Invoice Amount + PPN (total yang ditagih) |
| PPh | **Otomatis** = Invoice Amount × PPh %; dipotong customer (bukti potong) dan **langsung dianggap terbayar**. Invoice yang tidak kena PPh (mis. material saja) diisi PPh 0% |
| Harus Dibayar Customer | **Otomatis** = Nilai Invoice + PPN − PPh. Contoh: 100 jt, PPN 11%, PPh 2% → 111 jt − 2 jt = 109 jt |
| Invoice Amount USD | **Otomatis** = Σ rincian bermata uang USD (ditampilkan terpisah, tidak ikut hitungan pembayaran) |
| Amount Payment Detail | **Otomatis** = Σ pembayaran |
| Belum Dibayar | **Otomatis** = (Nilai Invoice + PPN − PPh) − Amount Payment Detail |
| Invoice Status | **Otomatis**: New (belum ada bayar) → Partial Paid → Paid (lunas = pembayaran mencapai Harus Dibayar Customer) |
| Partial Payment Date | **Otomatis** = tanggal pembayaran pertama |
| Final Payment Date | **Otomatis** = tanggal pembayaran terakhir saat lunas |

**Invoice Detail** (rincian per WID; satu invoice bisa menagih beberapa WID sekaligus). Field mengikuti form Salesforce:
| Field | Aturan |
|---|---|
| Invoice Detail Id | Otomatis `INVDET-00001` |
| Account | **Wajib** (Budget Parent) |
| Project Code | **Wajib** (Sub Project) |
| Work Id | **Wajib**. Pilihan Account → Project → Work Id saling menyaring; memilih Work Id langsung mengisi Account dan Project-nya. Server selalu mengambil Account/Project dari WID dan menolak pasangan yang tidak cocok |
| Terms | **Wajib**, teks dengan saran (DP I, DP II, Termin I, Termin II, Final Payment) sampai daftar pilihan Salesforce yang sebenarnya diketahui |
| Currency | **Wajib**: IDR atau USD |
| Amount | Wajib, > 0 |
| Received Doc | Tanggal, opsional |

Tombol **Simpan & Tambah Lagi** (seperti "Save & New") langsung membuka form rincian berikutnya. Rincian bisa dihapus; penghapusan rincian IDR ditolak bila nilai invoice jadi lebih kecil dari yang sudah dibayar.

**Payment Detail** (pembayaran masuk): tanggal bayar, amount, metode (Bank Transfer / Cash / Giro / Cek / Lainnya), referensi, catatan. Tidak bisa dicatat sebelum ada rincian, dan tidak boleh melebihi sisa tagihan (setelah pajak). Menghapus pembayaran menghitung ulang status.

**Pajak.** Mengubah PPN/PPh di Edit Invoice menghitung ulang semua nilai; ditolak bila hasilnya lebih kecil dari yang sudah dibayar customer. Menghapus rincian juga ditolak bila nilai setelah pajak jadi lebih kecil dari yang sudah dibayar. Invoice yang dibuat sebelum versi 1.7 mulai dengan PPN dan PPh 0% (nilainya tidak berubah) sampai Finance mengisinya.

**Tarif default** (halaman Invoice → *Tarif Pajak Default*, hanya superadmin/admin): PPN % dan PPh % yang otomatis terisi di invoice baru (awal: PPN 11%, PPh 2%). Disimpan di tabel master `app_settings`. Mengubahnya tidak mengubah invoice yang sudah ada.

**Halaman:** daftar invoice (ringkasan total ditagih termasuk PPN / sudah dibayar / belum dibayar, filter status, cari nomor/customer/TOP), form invoice (dengan bagian Pajak), detail invoice dengan lima kotak: **Nilai Invoice**, **Nilai Invoice + PPN**, **Harus Dibayar Customer** (Nilai Invoice + PPN − PPh), **Sudah Dibayar**, **Belum Dibayar**; tabel rincian menampilkan total sebelum pajak, PPN, PPh dan yang harus dibayar customer.

**Hapus invoice:** permission `invoices.delete`, hanya bila belum ada pembayaran.

**Hak akses:** `invoices.view/create/update/delete`. Finance mendapat semuanya, CEO `invoices.view` (migrasi master `2026_11_16_000001`). Menu: Finance → Invoice (Tagihan Customer).

---

## 7. Modul Budget Project dan Kasbon

### 7.1 Hirarki budget
```
Perusahaan (tenant = satu PT, database sendiri; mis. Mandau, Imprima)   ← kop surat
 └─ Budget Parent (Account)      total_budget + tahun; budget project satu tahun, mis. "Budget 2027"
     └─ Budget Customer          jatah satu customer (master Customer) di tahun itu, mis. IFT 10 M
         └─ Sub Project (Project)    code project, mis. IFT1, IFT2
             └─ Work Item / WID      allocated_budget, remaining_budget
             └─ Annual Budget Plan   per tahun + area + jenis pekerjaan
                 └─ Monthly Plan     per bulan (qty, revenue plan)
                     └─ Budget Plan Detail   per jenis biaya (direct/indirect)
```
- "Project" di layar budget (mis. kotak Projects di detail Account) = **Sub Project**, bukan perusahaan/tenant.
- Skema dari Finance (2026-12-06): Budget tahunan → Customer → Code project → WID → jenis biaya. Sisa mengalir berjenjang: Budget Parent dipotong jatah customer, jatah customer dipotong alokasi WID, WID dipotong Annual Plan.
- **PO Project, Kasbon dan Expense Declaration** memotong **Budget Plan Detail**. WID hanya dipotong saat Annual Plan dibuat.

### 7.2 Budget Parent
- Field: kode (unik, manual), nama, **tahun** (wajib), total budget, status. KAM tidak lagi di sini, pindah ke Customer ([§10.2](#102-customer)).
- **Budget per Customer** (di halaman detail Budget Parent, permission `budget_parents.update`): tambah jatah customer (customer aktif, satu jatah per customer per Budget Parent), ubah nominal, hapus. Tabelnya menampilkan customer, KAM, jatah, dialokasikan ke WID, sisa dan jumlah Sub Project.
- **Menu Budget Customer** (Admin Project, di bawah Budget Parents; tampil untuk yang boleh melihat Budget Parents): daftar semua jatah customer dari semua Budget Parent, filter per Budget Parent dan customer. Tombol **Tambah Jatah Customer** memilih Budget Parent (aktif, sisa yang bisa dibagi ditampilkan) + customer + jatah langsung dari sini, tanpa membuka detail Budget Parent; ubah nominal dan hapus juga bisa dari daftar. Aturan dan permission sama dengan kartu di detail Budget Parent (lihat `budget_parents.view` / `budget_parents.update`).
  - Σ jatah customer ≤ total budget (pesan "Jatah melebihi sisa …").
  - Jatah tidak boleh diturunkan di bawah yang sudah dialokasikan ke WID-nya; jatah yang masih dipakai Sub Project tidak bisa dihapus. Jatah yang dihapus kembali ke Budget Parent.
- Sisa = total − Σ jatah customer − Σ alokasi WID Sub Project lama yang belum punya customer. Total tidak boleh lebih kecil dari itu.
- Budget Parent yang masih punya jatah customer atau Sub Project tidak bisa dihapus.
- Halaman detail bergaya dashboard: kartu angka (Budget Parent: total, dibagi ke customer, ke WID, sisa; Sub Project: jatah customer, ke WID, terpakai, sisa; WID: alokasi, terpakai, sisa) dengan bar pemakaian, kartu info, lalu daftar terkait sebagai **tab** (Budget per Customer, Projects, WID, Annual Plan, RF, PO, Kasbon, Expense Declaration). Tab yang dibuka tersimpan di alamat (#rel-…) sehingga reload/link membuka tab yang sama. Tabel di tiap tab punya kotak cari, pilihan 10/25/50 baris per halaman (default 10) dan tombol Previous / nomor halaman / Next; header tabel menempel saat di-scroll. Penyaringan dan halaman dikerjakan di browser (semua baris tetap dimuat). Gaya yang sama dipakai Budget Plans, Kasbon, Expense Declaration dan Pengeluaran Departemen.

### 7.3 Sub Project
- Field: **Budget Customer** (wajib, pilih "Budget Parent / customer"; Budget Parent ikut otomatis), kode (unik), nama. Daftar dan halaman detail menampilkan customer dan KAM-nya.
- Pindah ke jatah customer lain → alokasi WID ikut pindah; ditolak bila sisa jatah tujuan tidak cukup untuk WID-nya.
- Sub Project lama tanpa customer tetap jalan dan WID-nya langsung mengambil dari Budget Parent sampai diedit (saat diedit wajib memilih Budget Customer).

### 7.4 Work Item (WID)
- Field: Sub Project, kode WID (otomatis bila kosong: `WID-{kode sub project tanpa SP-}-001`), nama (diisi **area**, mis. Sumatra, Jabodetabek), alokasi (> 0).
- **Form WID:** setelah Sub Project dipilih tampil sisa jatahnya (saat edit, alokasi WID itu sendiri ikut dihitung tersedia). Jatah **habis (Rp 0)** → info merah dan tombol Save mati. Nominal **melebihi sisa jatah** → pesan "Melebihi sisa jatah. Maksimal Rp …" dan Save mati; nominal **tidak lagi dipotong otomatis** ke sisa jatah. Tombol "Gunakan Sisa Maksimal" tetap ada. Server tetap menolak alokasi di atas jatah.
- **Batas pagu:** Σ alokasi WID di satu jatah customer ≤ jatah itu (pesan *"Alokasi Anggaran Melebihi Batas Pagu!"* dengan total, sudah teralokasi dan sisa jatah). Sub Project lama tanpa customer: dibatasi sisa Budget Parent. Hapus WID → alokasinya kembali ke jatah customer.
- Alokasi tidak boleh diturunkan di bawah yang sudah terpakai.
- **Hapus WID ditolak** bila sudah dipakai Annual Plan, Kasbon, Expense Declaration atau RF.
- **Yang mengubah sisa WID:** dibuat (= alokasi), alokasi diubah, Annual Plan dibuat/diubah (dikurangi nominal plan). PO tidak lagi mengubah sisa WID.

### 7.5 Annual Budget Plan
- Halaman detail menampilkan Customer dan Owner (KAM) dari customer code project WID-nya.
- Field: WID, tahun, **area** dan **jenis pekerjaan (Work Type)** (dipilih dari master Area & Work Type, [§10.3](#103-area--work-type); hanya yang aktif, plan lama boleh mempertahankan nilainya walau sudah dinonaktifkan), sub jenis (teks bebas), mata uang, nominal budget.
- Kode: `{tahun}-{NNNN}`.
- Kombinasi WID + tahun + area + jenis + sub jenis harus unik.
- Nominal ≤ sisa WID; tidak boleh diturunkan di bawah Σ Monthly Plan.
- Kolom "Belum Dibagi ke Bulan" = nominal − Σ budget bulanan.
- Tidak ada hapus.

### 7.6 Monthly Budget Plan
- Field: bulan (1–12, satu per annual plan), unit, qty, revenue plan per unit, nominal budget, deskripsi.
- Kode: `BP-{YYYY-MM}-{NNNNN}`.
- Nominal ≤ sisa annual plan.
- Total expense plan = (Σ detail direct + indirect) × qty; total revenue plan = revenue × qty.
- Ditandai merah "Over Budget" bila aktual > rencana.

### 7.7 Budget Plan Detail
- Jenis biaya: dipilih dari **master Jenis Biaya** ([§10.1](#101-jenis-biaya)), hanya yang aktif (jenis yang sudah dipakai detail itu tetap bisa disimpan walau sudah dinonaktifkan); masing-masing direct atau indirect (unik per bulan).
- Kode: `BPD-{YYYY-MM}-{NNNNN}`.
- Total expense plan = nominal × qty bulan; harus muat di budget bulan.
- **Sisa detail** = total expense plan − Σ Expense Declaration Approved − Σ outstanding Kasbon Approved − Σ baris **PO Project** yang Submitted atau Approved/Completed − **booking** (Σ kasbon yang sedang Submitted + Σ deklarasi tanpa kasbon yang sedang Submitted). Kasbon yang sudah di-settle outstanding-nya 0.
- **Booking:** budget dipesan begitu kasbon/deklarasi tanpa kasbon/PO Project di-submit, jadi dua pengajuan yang menunggu approval tidak bisa bersama-sama melewati budget. Booking lepas sendiri bila pengajuan Rejected. Pengecekan dilakukan saat simpan, saat submit, dan sekali lagi di approval terakhir (kalau budget line-nya diturunkan sementara itu).
- Kolom aktual: total kasbon approved, deklarasi dengan kasbon, deklarasi tanpa kasbon, **Actual PO** (PO Project Approved), total aktual (= deklarasi + Actual PO).
- Plan detail tidak boleh diturunkan di bawah yang sudah terpakai kasbon/deklarasi/PO.

### 7.8 Kasbon (Advance Request)
- **Form:** tanggal, WID, area, jenis pekerjaan, sub jenis (hanya kombinasi yang punya Annual Plan di tahun itu), pemohon, jumlah site (opsional), dan baris per jenis biaya aktif dari master Jenis Biaya (nominal + deskripsi). Sebelumnya Materials-Subcon tidak ada di form kasbon; sekarang daftarnya sama dengan Plan Detail dan Expense Declaration.
- **Satu kasbon dibuat per jenis biaya** yang diisi. Total = nominal × jumlah site.
- Nominal harus muat di sisa Budget Plan Detail (dicek saat simpan dan saat submit).
- Kode: `ADVREQ-{NNNNN}`.
- **Status:** Draft → Submitted (budget di-booking) → Approved / Rejected (booking dilepas, bisa diajukan ulang).
- **Approval:** konfigurasi `advance_request` yang rentang nominalnya mencakup total kasbon (min/maks opsional); yang boleh approve/reject hanya orang yang ditunjuk di langkah itu (atau superadmin), tanpa perlu permission `advance_requests.approve`; pemohon tidak boleh approve sendiri; di level terakhir sisa budget dicek ulang.
- **Melihat:** halaman detail bisa dibuka oleh pemegang `advance_requests.view`, pemohonnya, dan orang yang ditunjuk di salah satu langkah approval-nya.
- **Approved:** booking berubah jadi outstanding (nominal sama), Finance dapat notifikasi "Kasbon Siap Dibayar".
- **Bayar:** pemegang `advance_requests.pay` (Finance) menandai **Paid** (tanggal dan pembayar tercatat).
- **Outstanding** = nominal approved − Σ Expense Declaration with advance yang Approved (0 setelah di-settle).
- **Settle / Tutup Kasbon:** pemegang `advance_requests.pay` menutup kasbon Approved + Paid. Sisa yang belum dideklarasikan dicatat **dikembalikan** karyawan (nominal otomatis = outstanding), dengan tanggal pengembalian dan catatan. Setelah itu outstanding = 0, budget-nya dilepas, kasbon berlabel **Closed**, dan tidak bisa dibuat Expense Declaration lagi. Karyawan pemohon dapat notifikasi. (Karyawan tidak bisa "nombok" lewat kasbon karena deklarasi dibatasi sebesar kasbon; kelebihan biaya dibuat sebagai deklarasi tanpa kasbon.)
- Detail kasbon menampilkan daftar Expense Declaration-nya dan tombol buat deklarasi (bila Approved + Paid dan belum di-settle).

### 7.9 Expense Declaration
| | With advance | Without advance |
|---|---|---|
| Sumber | Kasbon Approved + Paid yang belum di-settle | Langsung ke budget |
| Budget | Mengikuti kasbon | Dicari dari WID + area + jenis + tanggal |
| Jenis biaya | Sama dengan kasbon (kasbon jenis berkode `OTHER`, "Other Expense", boleh dipecah ke jenis lain) | Bebas (jenis aktif) |
| Batas | Σ deklarasi ≤ nominal kasbon | Sisa Budget Plan Detail |
| Status awal | **Langsung Approved** (tanpa approval) | Draft → approval `expense_declaration` (sesuai rentang nominal) |
| Efek | Outstanding kasbon berkurang, aktual naik, sisa budget tetap | Budget di-booking saat submit, terpakai saat Approved, dilepas bila Rejected |

- Field: tanggal, pemohon, info kendaraan, nama site, no PO (tanpa kasbon), baris per jenis biaya.
- Kode: `EXP{yymm}-{NNNNNNN}`.
- Approve/reject dan melihat detail mengikuti aturan kasbon (§7.8): orang yang ditunjuk di approval, pemohon, atau pemegang `expense_declarations.view`.

### 7.10 Rekap Budget
- Menu **Rekap Budget** (di grup budget Admin Project, atau Finance bagi orang Finance), untuk pemegang `budget_parents.view`. Hanya tampilan.
- Pohon sesuai skema Finance: **Budget Parent → Customer → Code project (Sub Project) → WID → Jenis Biaya**, bisa dibuka/ditutup per baris (awal: jenis biaya tertutup), tombol Buka / Tutup semua.
- Kolom: **Budget** (total / jatah customer / alokasi WID), **Dibagi** (yang sudah turun ke level bawah), **Belum dibagi** (sisa Budget Parent / jatah / WID), **Plan** (Σ Budget Plan Detail), **Terpakai** (plan − sisa: kasbon, deklarasi dan PO, termasuk yang sedang diajukan), **Sisa Plan**. Kolom KAM di baris customer.
- Filter **Tahun** (default tahun Budget Parent terbaru; "Semua") dan Budget Parent. Jatah customer tanpa code project dan Sub Project lama tanpa customer ("Tanpa customer") tetap tampil.

---

## 8. Mesin Approval

### 8.1 Konfigurasi (superadmin)
| Jenis | Tipe |
|---|---|
| `request_form`, `purchase_order`, `payment_advice`, `advance_request`, `expense_declaration` | Bertingkat (level 1, 2, 3…) |
| `po_verification`, `gr_verification`, `supplier_return_approval` (approval Retur ke Supplier) | Satu langkah, satu konfigurasi per jenis |

- Field: jenis, level, nama langkah, **approver**: user tertentu (wajib, satu orang) **atau "KAM Customer"**, nominal min/maks (opsional), project/non-project/semua.
- **KAM Customer** (hanya RF, PO, Kasbon, Expense Declaration): langkah itu otomatis ditujukan ke **KAM customer** dokumennya — RF lewat Sub Project di header (RF lama: WID baris), PO lewat RF-nya, kasbon/deklarasi lewat WID → Sub Project → Customer. Customer belum punya KAM (atau code project belum punya customer) → langkah ditujukan ke **role admin** (superadmin tetap bisa override). Dokumen **Non Project** melewati langkah KAM. Notifikasi dikirim ke KAM-nya.
- Perintah `php artisan erp:approval-kam-defaults` memasang langkah KAM Customer di **level 1** RF, PO (Project only), Kasbon dan Expense Declaration semua perusahaan: level 1 bernama "KAM…" diubah jadi KAM Customer, selain itu langkah lama turun satu level. Alur yang sudah punya langkah KAM atau belum punya langkah sama sekali dilewati. Tanpa `--execute` hanya pratinjau.
- Penugasan ke role sudah tidak bisa dipilih. Konfigurasi lama yang masih ke role ditandai merah "Ganti ke user"; begitu disimpan ulang dengan user, role-nya dihapus.
- Konfigurasi di level yang sama tidak boleh tumpang tindih (rentang nominal dan jenis project).
- Halaman konfigurasi menampilkan rentang nominal yang belum tertutup level 1.

**Filter yang benar-benar dipakai saat submit**
| Dokumen | Filter |
|---|---|
| RF | Jenis project + nominal total RF |
| PO | Jenis project RF + total PO dengan pajak |
| Termin PA | Nominal termin |
| Kasbon | Nominal total kasbon |
| Expense Declaration | Nominal deklarasi |

### 8.2 Aturan putaran (round)
- Submit membuat satu set langkah baru: level 1 *Pending*, sisanya *Waiting*.
- Approve: langkah → Approved, langkah berikutnya → Pending; langkah terakhir menyetujui dokumen.
- Reject: langkah → Rejected, sisa langkah putaran itu → Cancelled, dokumen → Rejected. Di riwayat approval, putaran yang ditolak **berhenti di langkah yang menolak**: langkah sesudahnya (Cancelled / Waiting) tidak ditampilkan (tetap tersimpan di database). Berlaku untuk semua dokumen yang memakai riwayat putaran (RF, PO, PA, termin).
- Ajukan ulang membuka **putaran baru dari level 1**. Riwayat putaran lama disimpan dan ditampilkan ("Approval Request Submitted (Round N)").
- **Pemisahan tugas:** pembuat/pemohon/pemilik dokumen tidak boleh approve dokumennya sendiri, kecuali superadmin.
- **Override:** superadmin boleh approve langkah siapa pun; langkah ditandai "Override".
- Notifikasi dikirim ke user yang ditunjuk di langkah berikutnya.

---

## 9. Modul Orang dan Organisasi

### 9.1 User
- **Tambah user langsung (Add User) hanya superadmin, untuk keadaan darurat.** Jalur normal adalah Pengajuan Akun dari HRD (§9.5); admin melihat tombol Pengajuan Akun, bukan Add User. Add User wajib memilih **karyawan** yang sudah didata HRD, aktif, dan belum punya akun; nama dan jabatan akun diambil dari data karyawan (tidak diisi di form), akun langsung tersambung ke karyawan itu (email perusahaan dan tanda tangan ikut tersimpan di karyawan), dan pengajuan akun HRD yang masih menunggu untuk karyawan itu otomatis Selesai.
- **Field (edit user):** nama, username (unik), email (unik), telepon (unik), jabatan, departemen (harus departemen aktif), tanda tangan (gambar maks 2 MB), password (min 6), role (minimal 1), status aktif/nonaktif, **Akses Project** (centang project yang boleh dibuka).
- **Akses Project:** superadmin bisa memberi akses ke semua project; admin lain hanya ke project yang dia sendiri punya, dan akses user ke project lain tidak diubah. Saat membuat user tanpa centang, user otomatis dapat akses ke project yang sedang aktif.
- **Efek simpan (edit):** bila user lama belum punya data karyawan, dibuatkan (NIK nomor berikutnya di seri `EMP-0001`, departemen = pilihan atau tebakan dari role, PT = perusahaan yang dia punya aksesnya bila hanya satu). Bila sudah ada, data karyawan **tidak ditimpa** (data milik HRD); hanya field yang masih kosong (nama, telepon, jabatan, departemen) yang diisi dari akun; **email perusahaan dan tanda tangan selalu ikut akun** (email milik IT, jadi bila IT mengganti email akun, email karyawan ikut berubah).
- **Aturan:** hanya superadmin yang boleh memberi/mencabut role superadmin dan mengubah akun superadmin; user tidak bisa menghapus dirinya sendiri.
- **Fitur:** export Excel, export CSV seeder, hapus massal.
- Daftar user menandai merah bila departemen kosong atau tidak ada di master.
- User nonaktif otomatis di-logout ("Akun kamu nonaktif").

### 9.2 Role dan permission
- Field: slug, nama, halaman awal, menu yang terlihat, daftar permission.
- Permission dipilih lewat checkbox per grup menu (sumber: `config/menu.php`).
- Sub-master produk (Product Family/Type/Model, Brand, UOM, Currency) tidak punya permission sendiri: menunya tetap bisa dicentang, tapi izin ubah datanya mengikuti `products.*` (tertulis di bawah menunya).
- Daftar lengkap di [§12.1](#121-daftar-permission).
- **Setiap halaman dicek di server**, bukan hanya disembunyikan dari menu: membuka URL langsung (mis. `/erp/purchase-orders/5`) tanpa haknya → **403**. Aturan buka dokumen = permission `.view` modulnya **atau** orang yang terlibat di dokumen itu:
  - **Request Form, PR, item RF/PR, catatan & lampiran RF:** `request_forms.view` (default semua role), atau pembuat RF / approver RF.
  - **PO:** daftar dan Procurement Dashboard `purchase_orders.view` (dashboard juga `.create`); detail dan cetak `purchase_orders.view` / `.verify` (cetak juga `.print`), atau owner PO, pembuat RF-nya, approver PO, verifikator PO di Approval Config. **Submit PO:** `purchase_orders.submit` atau owner PO.
  - **GR:** detail dan cetak `goods_receipts.view` / `.verify` (cetak juga `.print`), atau owner GR, verifikator GR di Approval Config.
  - **Payment Advice:** daftar `payment_advices.view` atau `payment_advice_details.view`; detail PA dan termin: itu, atau owner PA dan approver PA / termin. Buat PA manual: `payment_advices.update`.
  - **Stok:** `stocks.view`. **WID:** nomor WID berikutnya `work_items.create` / `budgets.create`; daftar WID per project `work_items.view` / `budgets.view` / `request_forms.create`. **Absensi / Payroll** (halaman "segera hadir"): `hr_attendances.view` / `hr_payroll.view`.
  - **Dashboard utama** tetap terbuka untuk semua user (halaman awal); angka di dalamnya disaring per role.
- "Terlibat" untuk approver = ditugaskan langsung, lewat role-nya, atau yang benar-benar menyetujui (override).
- ID di URL tetap angka; yang menjaga data adalah pengecekan di atas.

### 9.3 Departemen
- Field: kode (unik, huruf besar), nama, deskripsi, status.
- Rename departemen ikut mengubah nama departemen di data karyawan.
- Tidak bisa dihapus selama masih dipakai karyawan.
- **Daftar master:** Project Management (PROJ), Procurement & Purchasing (PROC), General Affair (GA), Logistik & Gudang (LOG), Finance & Accounting (FIN), Human Resource (HRD), Information Technology (IT), Health, Safety & Environment (HSE), Executive & Management (EXEC).
- **Tebakan departemen dari role:** admin_project → PROJ, procurement → PROC, general_affair → GA, logistik → LOG, finance → FIN, hrd → HRD, ceo/superadmin/admin → EXEC.

### 9.4 Data karyawan
- **Daftar karyawan:** foto, NIK, nama (klik ke detail), perusahaan (PT), departemen & jabatan, kontak, akun login, status; urut nama. Kartu jumlah departemen menghitung departemen aktif; kartu statistik selalu menghitung semua karyawan.
  - **Cari & filter:** cari nama / NIK / jabatan / departemen; filter perusahaan (termasuk "Belum diisi") dan status (Aktif, Resign, Diberhentikan, Semua status). **Default hanya karyawan Aktif.**
- **Tambah / Edit karyawan (HRD):** tombol **Tambah Karyawan** di daftar (permission `employees.create`) dan **Edit Data** di halaman detail (`employees.update`). Karyawan tidak wajib punya akun login.
  - Data kepegawaian: NIK (kosong = nomor otomatis berikutnya di seri `EMP-0001`, harus unik), nama (wajib), **Perusahaan (kontrak & gaji)** (wajib, satu PT, default perusahaan yang sedang dibuka), departemen (daftar master aktif), jabatan, status kepegawaian (Tetap / Kontrak / Probation / Magang / Freelance), tanggal bergabung, akhir kontrak (tidak boleh sebelum tanggal bergabung), no. HP, catatan. **Email perusahaan tidak diisi HRD:** di form hanya tampil (terkunci) dan diisi IT lewat Pengajuan Akun (§9.5).
  - **Data pribadi & sensitif:** jenis kelamin, tempat & tanggal lahir, KTP, NPWP, BPJS TK, BPJS Kesehatan, bank, no. rekening, atas nama, gaji pokok, kontak darurat, alamat. Bagian ini hanya tampil dan hanya disimpan bila yang mengisi HRD (`hrd`, `head_hr`) atau superadmin (CEO hanya melihat di halaman detail). Admin bisa mengedit data kepegawaian tetapi tidak melihat dan tidak bisa mengubah data sensitif (isian dari admin diabaikan).
  - **Foto** (JPG/PNG/WEBP, maks 2 MB, disimpan di disk public; bisa dihapus lewat centang "Hapus foto"), tampil di daftar dan halaman detail. Foto bukan data sensitif.
  - **No. KTP tidak boleh dobel:** bila KTP (spasi, titik, strip diabaikan) sudah dipakai karyawan lain, simpan ditolak dengan nama, NIK dan status pemiliknya; bila pemiliknya sudah keluar, HRD diarahkan mengaktifkan kembali data lama. Dicek di aplikasi, bukan indeks unik database.
  - **Departemen** (harus dari daftar master aktif) dan **jabatan wajib diisi**, karena RF Non Project menolak user yang departemennya kosong.
  - Karyawan baru berstatus Aktif. Kolom master baru `employees.project_id`; karyawan lama yang akunnya hanya punya akses ke satu perusahaan otomatis diisi perusahaan itu.
- **Status karyawan:** Aktif, Resign, Diberhentikan (label di daftar dan halaman detail).
- **Resign / Keluar** (tombol di halaman detail; pemegang `employees.create` atau `employees.update`, hanya untuk karyawan aktif): isi jenis (Resign / Diberhentikan), tanggal terakhir kerja (wajib) dan alasan.
  - Punya akun login aktif: dikirim ke IT sebagai pengajuan **Nonaktifkan Akun** (§9.5). Status karyawan **belum berubah** sampai IT memprosesnya; selama menunggu tertulis "Menunggu IT menonaktifkan akun" dan tidak bisa diajukan lagi.
  - Tidak punya akun aktif: status langsung berubah, dan pengajuan pembuatan akun yang masih menunggu untuk karyawan itu otomatis Ditolak ("Karyawan keluar sebelum akun dibuat").
  - Tersimpan di karyawan: `exit_date` dan `exit_reason` (kolom master baru); halaman detail menampilkan "Resign per <tanggal> · <alasan>".
- **Aktifkan Kembali** (karyawan yang keluar lalu bekerja lagi; tombol di halaman detail karyawan Resign/Diberhentikan, pemegang `employees.create` atau `employees.update`): **data lama dipakai lagi** (NIK, dokumen, RF/kasbon/ADVEXNPJ lama tetap tersambung), bukan karyawan baru.
  - Isian: tanggal mulai kerja lagi, status kepegawaian, departemen, jabatan (wajib), akhir kontrak.
  - Masa kerja sebelumnya (tanggal masuk, tanggal keluar, jenis keluar, alasan, jabatan, departemen, status kepegawaian) disimpan di **Riwayat Masa Kerja** (tampil di Ringkasan; tabel master baru `employee_employment_periods`), lalu karyawan jadi Aktif dengan tanggal masuk baru dan data keluar dikosongkan.
  - Centang "ajukan akun ke IT": bila punya akun lama, dibuat pengajuan **Aktifkan Kembali Akun** (§9.5); bila belum pernah punya akun, pengajuan buat akun biasa. Karyawan aktif yang akunnya masih nonaktif juga punya tombol **Ajukan Aktifkan Akun**.
- **Dokumen karyawan** (blok "Dokumen Karyawan" di Ringkasan): jenis KTP, NPWP, Kartu Keluarga, Ijazah, CV, Kontrak Kerja, Kartu BPJS, Lainnya + keterangan; file PDF atau gambar maks 5 MB.
  - Disimpan **private** (`storage/app/employee-documents/<id karyawan>`, disk local), tidak punya link publik; dibuka lewat aplikasi.
  - Melihat/membuka: sama dengan data sensitif (HRD, head_hr, CEO, superadmin, karyawan itu sendiri). Admin tidak melihatnya.
  - Unggah dan hapus: yang punya `employees.update` **dan** termasuk peran data sensitif (hrd, head_hr, superadmin). Tabel master baru `employee_documents`.
  - Menghapus karyawan ikut menghapus foto dan file dokumennya.
- **Hapus karyawan** (permission `employees.delete`: Head of HR, admin, superadmin; HRD staff tidak) hanya untuk **data yang salah input**: tombol Hapus muncul untuk karyawan aktif tanpa akun login, dan penghapusan ditolak bila karyawan punya akun login atau punya ADVEXNPJ di perusahaan mana pun (database tiap perusahaan dicek; bila salah satu tidak bisa dicek, penghapusan juga ditolak). Karyawan yang sudah pernah memakai sistem keluar lewat Resign, sehingga dokumennya tetap punya pemilik.
- **Halaman detail karyawan** berisi tab:

| Tab | Isi | Terlihat oleh |
|---|---|---|
| Ringkasan | Info perusahaan, kontak, masa kerja, rekening\*\*; blok **Data Pribadi & Sensitif**\*\* (KTP, NPWP, BPJS, gaji, lahir, alamat, kontak darurat); kartu statistik RF tahun ini, kasbon, ADVEXNPJ, sisa cuti (soon); 8 aktivitas terbaru | Semua yang boleh membuka halaman |
| Request Form | RF yang **dibuat** karyawan ini | Lihat semua*, atau `request_forms.view` |
| Kasbon Project | Satu baris per kasbon (jumlah deklarasi di bawah nominal), plus deklarasi tanpa kasbon | Lihat semua*, atau `advance_requests.view` / `expense_declarations.view` |
| ADVEXNPJ Non Project | Daftar ADVEXNPJ karyawan | Lihat semua*, atau `employees.view` |
| Cuti | Segera hadir | Semua |

\* **Lihat semua** = karyawan itu sendiri, HRD, CEO, admin, superadmin.
\*\* Rekening dan data sensitif hanya untuk HRD (`hrd`, `head_hr`), CEO, superadmin, dan karyawan itu sendiri (hanya lihat). Admin tidak melihatnya.

- **Siapa yang boleh membuka halaman:** "lihat semua" atau permission `employees.view`.
- Tab terakhir yang dibuka diingat lewat URL (`#kasbon` dst.).
- Menu user di navbar punya link **Profil Saya** ke halaman karyawan sendiri.

### 9.5 Pengajuan akun (HRD → IT)
**Tujuan:** HRD tidak membuat akun login sendiri. HRD mendata karyawan, lalu meminta IT membuatkan akun login dan email perusahaan; akunnya otomatis tersambung ke data karyawan.

- **Cara HRD mengajukan** (yang punya `employees.create` atau `employees.update`):
  - saat **Tambah Karyawan**, centang "Ajukan akun login & email perusahaan ke IT" + **"Butuh akses ke perusahaan"** (centang perusahaan lain bila ia juga bekerja di sana) + catatan untuk IT; atau
  - di halaman detail karyawan, tombol **Ajukan Akun ke IT** (modal dengan catatan).
  - Hanya bisa bila karyawan aktif, belum punya akun, dan tidak ada pengajuan yang masih menunggu. Setelah ditolak boleh mengajukan lagi.
- **Notifikasi ke IT:** semua superadmin dan admin mendapat notifikasi "Pengajuan akun baru" (real-time) yang membuka halaman pengajuan.
- **Menu Pengajuan Akun** (User Management / System, hanya pemegang `users.create`): daftar per status Menunggu / Selesai / Ditolak / Semua, badge jumlah yang menunggu di menu.
- **IT memproses:** email perusahaan dibuat dulu di layanan email kantor (di luar aplikasi). Form berisi data dari HRD (karyawan, PT, departemen, jabatan, HP, mulai kerja, catatan) dan isian:
  - username (usulan: nama depan, ditambah angka bila sudah dipakai), email perusahaan, no. HP (dari karyawan), password + ulangi (min 6);
  - role (usulan dari departemen karyawan, lihat §9.3; departemen Executive tanpa usulan). Hanya superadmin yang boleh memberi role superadmin;
  - akses perusahaan (default = perusahaan yang diminta HRD, yang selalu memuat PT kontrak karyawan; tertulis "Akses diminta HRD"; IT tetap yang memutuskan; admin hanya bisa memberi perusahaan yang dia sendiri punya, superadmin semua).
- **Saat disimpan:** akun aktif dibuat dengan nama dan jabatan dari data karyawan, disambungkan ke karyawan (`employees.user_id`), email perusahaan ikut tersimpan di data karyawan, pengajuan jadi **Selesai** (tercatat siapa dan kapan). Data karyawan lain tidak berubah dan tidak dibuat karyawan baru. HRD pengaju mendapat notifikasi berisi username dan email (**password tidak dikirim**; IT menyampaikannya langsung).
- **Tolak:** wajib alasan; pengajuan jadi **Ditolak** dan HRD mendapat notifikasi berisi alasannya.
- Pengajuan yang sudah Selesai/Ditolak tidak bisa diproses lagi. Pengajuan buat akun untuk karyawan yang sudah tidak aktif ditolak sistem.
- **Pengajuan Nonaktifkan Akun (karyawan keluar):** dibuat dari tombol Resign / Keluar di halaman karyawan yang punya akun aktif (§9.4). IT mendapat notifikasi "Pengajuan nonaktif akun" dan melihatnya di menu yang sama (kolom Jenis). Di halaman pengajuan tampil akun, jenis keluar, tanggal dan catatan HRD, plus pengingat menutup email perusahaannya di layanan email kantor. **Nonaktifkan & Selesaikan:** akun jadi nonaktif (langsung tidak bisa login, yang sedang login keluar), karyawan mendapat status, tanggal dan alasan keluar dari HRD, pengajuan Selesai, HRD mendapat notifikasi. **Tolak** (wajib alasan): akun dan karyawan tetap aktif, HRD mendapat notifikasi berisi alasannya. Akun dinonaktifkan saat IT memproses, jadi IT memprosesnya pada/setelah tanggal terakhir kerja.
- **Di halaman karyawan:** Akun Login tertulis "Menunggu dibuatkan IT" selama ada pengajuan yang menunggu, dan riwayat pengajuan (tanggal, pengaju, status, pemroses, catatan, alasan tolak) tampil di Ringkasan.
- **Pengajuan Aktifkan Kembali Akun:** dari Aktifkan Kembali atau tombol Ajukan Aktifkan Akun. IT mendapat notifikasi "Pengajuan aktifkan akun". Form IT: email perusahaan (terisi email lama, bisa diganti bila email lama sudah ditutup; harus unik) dan password baru (opsional, kosong = tetap). **Aktifkan & Selesaikan:** akun aktif lagi dengan role dan akses perusahaan seperti sebelumnya, email ikut tersimpan di karyawan, HRD mendapat notifikasi (tanpa password). Bisa ditolak dengan alasan.
- Tabel master baru `account_requests` (employee_id, type create/deactivate/reactivate, status pending/done/rejected, notes, exit_status, exit_date, requested_by, processed_by, processed_at, reject_reason, user_id).

### 9.6 ADVEXNPJ — Advance-Expense Declaration Non Project
**Tujuan:** mencatat uang yang diberikan ke karyawan di luar project (pinjaman, tunjangan, klaim, denda, acara kantor) beserta pertanggungjawabannya. **Tanpa approval.**

| Field | Aturan |
|---|---|
| Kode | Otomatis `ADVEXNPJ-00001` (nomor terhapus tidak dipakai ulang) |
| Karyawan | Wajib |
| Departemen | Otomatis dari karyawan |
| Status | Draft / Completed / Cancelled (bebas diubah) |
| Mata uang | IDR / USD |
| Pengajuan | Tanggal, nominal, deskripsi, jenis biaya |
| Jenis biaya | Pinjaman Karyawan, Beasiswa / Tunjangan, Klaim Asuransi / Reimburse, Own Risk / Denda, Acara Kantor, Lainnya |
| Pembayaran | Unpaid / Paid, tanggal bayar |
| Deklarasi | Tanggal, nominal, deskripsi |
| Selisih | Nominal pengajuan − nominal deklarasi |

- Tambah/ubah/hapus: permission `employees.update`. Lihat: yang boleh melihat karyawan tersebut.
- Tersimpan per project (database tenant).

---

## 10. Master Data
Semua master data di tabel bawah ini **per perusahaan**. Jenis Biaya ([§10.1](#101-jenis-biaya)) dan Area & Work Type ([§10.3](#103-area--work-type)) satu daftar untuk semua perusahaan.

| Master | Field utama | Aturan |
|---|---|---|
| Produk | Kode (**selalu dibuat sistem** `EPRD-001`, tidak bisa diketik atau diubah, karena baris RF/PO, GR, stok dan retur menunjuk kode ini), part number (nomor barang dari pabrik / supplier, opsional, boleh diubah), nama, gambar (maks 3 MB), deskripsi, UOM, family, type, brand, model, mata uang, harga beli, fisik/jasa, **Min. Stok** (opsional, ≥ 0, dalam UOM produk; dipakai status *Low Stock* di halaman stok), aktif | Kode unik di antara produk aktif dan tidak pernah memakai ulang kode produk yang dihapus; hapus = soft delete. Ada riwayat harga dari PO Approved (grafik, min/max, tren) dan export CSV |
| Product Family / Type / Brand / Model | Nama (unik), deskripsi | Hapus permanen; produk terkait menjadi kosong. Izin ikut `products.*` |
| UOM | Nama (unik), deskripsi | Sama |
| Mata uang | Kode (unik), nama, simbol | Sama |
| Payment Terms | Lihat [§6.1](#61-payment-terms-top) | |
| Supplier | Kode (otomatis `SUP-001`), nama, klasifikasi, industri, produk/jasa, payment terms, alamat, telepon, fax, website, bank, rekening, catatan; kontak (nama, jabatan, email, telepon; satu contact person bisa langsung diisi di form **Add Supplier** (opsional, nama wajib bila jabatan/email/telepon diisi), kontak lain ditambah di halaman detail); lampiran (jpg/png/pdf maks 10 MB) | Halaman detail menampilkan jumlah PO |
| Gudang | Kode (otomatis `WH001`), nama, tipe, alamat, telepon, tanggal stock take, koordinat, kapasitas, nilai, aktif | Hanya gudang aktif yang muncul di PO dan filter stok |
| Customer | Lihat [§10.2](#102-customer) | |

- Produk **fisik** menambah stok saat GR; produk **jasa** tidak.

### 10.1 Jenis Biaya
**Tujuan:** satu daftar jenis biaya yang seragam untuk Budget Plan Detail, Kasbon, Expense Declaration, RF, PR dan PO.
- **Satu daftar untuk semua perusahaan** (tabel master `expense_types`). Menu Master Data → **Jenis Biaya**, **hanya superadmin**.
- **Field:** kode (unik, huruf besar otomatis; huruf, angka, `_`, `-`), nama (unik), status Aktif / Nonaktif.
- **Isi awal:** PERSONNEL Personnel, MATERIALS Materials, MATERIALS_SUBCON Materials-Subcon, TRANSPORT Transportation & Telecommunication, OFFICE Office, UTILITIES Utilities, OTHER Other Expense.
- Data menyimpan **ID** jenis biaya, jadi **ganti nama aman**: semua data lama ikut tampil dengan nama baru.
- **Hapus hanya bila belum dipakai** di perusahaan mana pun (Budget Plan Detail, Expense Declaration, RF, PR atau PO, termasuk yang sudah dihapus). Yang sudah dipakai cukup **dinonaktifkan**: tidak muncul di form baru, data lama tetap. Bila salah satu database perusahaan tidak bisa dicek, hapus ditolak.
- **Kode `OTHER` dikunci:** kasbon jenis ini boleh dideklarasikan ke jenis lain (§7.9), jadi kodenya tidak bisa diganti, tidak bisa dinonaktifkan dan tidak bisa dihapus; namanya boleh diganti.
- Data lama (teks jenis biaya di Plan Detail dan Expense Declaration) dipindah ke ID saat migrasi; nama yang belum ada di daftar ditambahkan otomatis.

### 10.2 Customer
**Tujuan:** daftar customer yang membayar perusahaan (mis. IFT, Surge, Aria, IOH) beserta KAM-nya. Customer mendapat jatah budget per tahun di Budget Parent ([§7.2](#72-budget-parent)); pilihan customer di Invoice menyusul (lihat Lampiran).
- **Per perusahaan** (tabel tenant `erp_customers`). Menu Finance → **Customer**.
- **Field:** kode (wajib, unik, huruf besar otomatis; huruf, angka, `_`, `-`), nama (wajib), NPWP, alamat, nama / telepon / email kontak (email harus valid), **KAM** (Key Account Manager, **wajib**, pilih user aktif; KAM yang sudah terpasang tetap tampil walau usernya nonaktif; tujuan langkah approval KAM Customer), status Aktif / Nonaktif.
- Daftar default menampilkan customer **Aktif**; filter status (Aktif / Nonaktif / Semua) dan pencarian kode, nama, NPWP, nama kontak.
- **Hapus hanya bila belum dipakai** (punya jatah di Budget Parent mana pun, atau dipakai Invoice, termasuk yang sudah dihapus). Yang sudah dipakai cukup **dinonaktifkan**: tidak muncul di pilihan baru, data lama tetap.
- KAM hanya ada di Customer (kolom KAM Budget Parent dihapus).

### 10.3 Area & Work Type
**Tujuan:** pilihan Area dan Work Type yang seragam di Annual Budget Plan (sebelumnya diketik bebas, jadi "ITC" dan "itc" terhitung beda).
- **Satu daftar untuk semua perusahaan** (tabel master `budget_lookups`, kolom `kind` = area / work_type). Menu Master Data → **Area & Work Type** (tab Area dan Work Type), **hanya superadmin**.
- **Field:** nama (unik per daftar), status Aktif / Nonaktif.
- **Isi awal:** Work Type CME, FO, ITC; ditambah semua Area dan Work Type yang sudah pernah diketik di Annual Budget Plan tiap perusahaan (migrasi tenant), jadi plan lama tetap cocok.
- Plan (dan baris RF yang menunjuk plan) menyimpan **nama**, jadi nilai yang **sudah dipakai** di perusahaan mana pun tidak bisa diganti namanya dan tidak bisa dihapus, cukup **dinonaktifkan** (tidak muncul di plan baru, data lama tetap). Bila database perusahaan tidak bisa dicek, ganti nama/hapus ditolak.
- Kasbon, Expense Declaration dan RF tidak berubah: pilihan area/jenisnya tetap dari Annual Budget Plan WID-nya.

---

## 11. Fitur pendukung

### 11.1 Login
- Login dengan **username atau email** + password, opsi "ingat saya".
- Belum ada registrasi atau reset password mandiri.

### 11.2 Pilih project
- Setelah login user memilih project (kartu project dengan logo, nama database, status). User dengan satu project langsung masuk.
- Superadmin bisa menambah project (database baru dibuat, dimigrasi dan diisi data awal otomatis), mengubah nama/status, dan menghapus (database tidak ikut dihapus).

### 11.3 Dashboard
- Filter tahun, bulan, Budget Parent.
- Angka: PO (total, approved, draft, submitted, rejected, nilai belanja), Payment Advice (total, outstanding, dibayar), GR, RF, budget WID (alokasi, sisa, terpakai, utilisasi %).
- Action center: PO dan termin yang menunggu approval user.
- Grafik tren bulanan, top 5 supplier, PO/GR/PA terbaru, jumlah produk dan stok.

### 11.4 Notifikasi dan pembaruan langsung
- **Notifikasi tersimpan** (lonceng di navbar): submit/approve/reject RF, PO, kasbon, deklarasi, termin; kasbon siap dibayar; dll.
- **Daftar tugas otomatis** di lonceng: PO/RF menunggu approval, PO perlu verifikasi, RF approved belum PR/PO, termin perlu diproses, PO approved belum GR, GR perlu verifikasi (sesuai role). "RF menunggu approval" hanya muncul untuk user yang langkah *Pending*-nya ditujukan ke dia (atau role-nya), **termasuk superadmin** (sebelumnya superadmin melihat semua RF Submitted); superadmin tetap bisa override dari halaman RF.
- **RF:** membuka halaman RF menandai dibaca semua notifikasi tersimpan user itu tentang RF tersebut. Saat sebuah langkah di-approve / di-reject, notifikasi pelakunya tentang RF itu dan semua "Request Form Menunggu Persetujuan" untuk RF itu (mis. milik approver yang di-override superadmin) ikut ditandai dibaca; notifikasi berikutnya (langkah selanjutnya, RF disetujui/ditolak) tetap baru.
- **Live update:** setiap perubahan data disiarkan lewat Reverb; halaman yang terbuka memuat ulang datanya sendiri.
- Tombol **Tandai semua dibaca** menandai semua notifikasi tersimpan sebagai dibaca. Daftar tugas otomatis tetap tampil sampai tugasnya selesai.
- Notifikasi yang sudah dibaca dihapus otomatis setelah 7 hari.
- **Per PT (perusahaan):** notifikasi tersimpan mencatat PT tempat ia dibuat. Lonceng hanya menampilkan notifikasi PT yang sedang dibuka (daftar tugas otomatis memang sudah per PT karena dibaca dari database PT itu). Tandai dibaca, tandai semua dibaca dan "dibaca saat dokumen dibuka" hanya mengenai notifikasi PT itu (nomor dokumen di PT lain bisa sama tetapi dokumennya lain). Bunyi notifikasi dan pembaruan langsung dari PT lain diabaikan. Notifikasi lama (sebelum v1.34) tidak punya PT dan tetap tampil di semua PT sampai terhapus otomatis.

### 11.5 Custom Reports
- Jenis laporan: alur procurement (PO + RF + WID + supplier + GR + PA), PO, RF, GR, Payment Advice, WID, stok, karyawan.
- Pilih kolom, filter tanggal dan status, preview (300 baris) dengan total, export CSV (5.000 baris).
- Template laporan bisa disimpan. Defaultnya **pribadi** (hanya terlihat oleh pembuatnya); bisa dicentang **Bagikan ke semua user**. Template hanya bisa dihapus oleh pembuatnya atau superadmin. Template yang dibuat sebelum 2026-11-12 dijadikan "dibagikan" supaya tidak hilang dari user lain.

### 11.6 Tampilan
- Menu samping atau menu atas (bisa dipilih user).
- **Isi menu ikut divisi.** Grup divisi (Admin Project, GA, Procurement, Finance, Logistik, HR) hanya muncul untuk orang yang memegang pekerjaan divisi itu (menu modul utamanya dicentang di role). Modul divisi lain yang hanya perlu dilihat tidak punya menu; dokumennya dibuka dari tautan (mis. supplier dari PO/PA). Kasbon dan Expense Declaration ada di **Pengajuan Umum**. Budget Plans dan Pengeluaran Departemen ada di grup Admin Project, atau di grup Finance untuk orang Finance. Penerimaan Barang ada di grup GA untuk GA, dan di grup Logistik untuk orang Logistik.
- **Tombol ikut permission.** Tombol tambah/ubah/hapus/ajukan/bayar hanya tampil bila user memegang permission aksinya; pemegang `.view` saja hanya melihat data.
- Mode terang / gelap / otomatis, warna aksen bisa diganti; tersimpan di browser.
- **Isian nominal (seluruh aplikasi) tampil sebagai Rupiah** saat diketik: `Rp 1.250.000` (titik ribuan; koma desimal maksimal 2 angka bila kolomnya boleh desimal). Isian dikenali dari namanya (amount, budget, price, cost, salary, total, nominal, value, plan, tax); kurs/persen/qty/tahun/level tidak. Yang dikirim ke server tetap angka biasa, jadi aturan validasi tidak berubah. Untuk sekarang semua nominal dianggap **IDR** (lihat Lampiran soal mata uang asing).
- **Isian angka lain hanya menerima digit** (titik desimal hanya bila kolomnya desimal, tanda minus hanya bila boleh negatif); huruf, `e`, `+` ditolak, termasuk saat paste. Scroll mouse tidak lagi mengubah angka tanpa sengaja.
- **Dropdown dengan 8 pilihan atau lebih punya kotak cari** (Select2, juga di dalam modal dan untuk pilihan yang dimuat belakangan). Script global `public/js/erp-inputs.js`.
- Halaman error ramah dalam Bahasa Indonesia untuk 403, 404, 405, 419, 429, 500, 503.

### 11.7 Log Aktivitas (audit trail)
**Tujuan:** jejak siapa mengubah data apa, kapan, di perusahaan mana. **Hanya superadmin** yang bisa melihat (menu User Management / System → Log Aktivitas). Log tidak bisa diubah atau dihapus dari aplikasi.

- **Yang dicatat otomatis:** setiap data **dibuat, diubah, dihapus, dipulihkan** di semua modul, baik data master (user, role, karyawan, perusahaan, pengajuan akun, ...) maupun data tiap perusahaan (RF, PO, GR, PA, kasbon, deklarasi, invoice, budget, supplier, produk, kendaraan, approval, ...). Juga **perubahan role** dan **akses perusahaan** user (daftar lama → baru), serta **login, logout dan gagal login** (gagal login mencatat nama/email yang dicoba, tanpa password).
- **Isi tiap catatan:** waktu, user (nama tetap tersimpan walau akunnya dihapus), perusahaan yang sedang dibuka, alamat IP, aksi, jenis data + nomor/nama data + ID, dan **perubahan per field** (nilai lama → baru; saat dibuat/dihapus: isi datanya). Field yang tidak berubah tidak dicatat; ubah tanpa perubahan nilai tidak menghasilkan catatan.
- **Tidak pernah dicatat nilainya:** password, token, password database perusahaan, dan data sensitif HR (gaji, KTP, NPWP, BPJS, rekening, data pribadi) — tertulis "[disembunyikan]".
- **Tidak dicatat:** membuka/melihat halaman; pekerjaan dari konsol (migrasi, seeder, perintah artisan); perubahan turunan yang ditulis langsung ke database tanpa model (mis. status item RF yang ikut berubah saat PO disimpan, stok, dan status approval lain yang ikut ditutup) — aksi utamanya tetap tercatat.
- Catatan ditulis setelah transaksi berhasil; aksi yang gagal/dibatalkan tidak meninggalkan catatan. Bila penulisan log gagal, aksinya tetap jalan (kegagalan masuk log teknis).
- **Halaman:** filter user, perusahaan, jenis data, aksi, rentang tanggal, dan cari (nomor/nama data, user, ID); 50 baris per halaman, terbaru di atas; perubahan per field dibuka dengan klik.
- **Masa simpan:** 5 tahun (mengikuti batas pemeriksaan pajak); perintah `php artisan activity-logs:prune` (lihat §13.3). Tanpa perintah itu dijalankan, log tidak pernah terhapus.
- Tabel master `activity_logs` (sudah ada sejak awal tetapi belum pernah dipakai) dilengkapi: user_name, project_id, project_name, entity_label, changes (JSON), ip_address; user yang dihapus tidak lagi ikut menghapus lognya.

---

## 12. Hak akses

### 12.1 Daftar permission
Permission disimpan sebagai daftar di setiap role. `superadmin` dan `admin` selalu lolos. Aksi tulis (tambah, ubah, hapus, ajukan, verifikasi, bayar, buat PR/PO, buat GR) dicek **hanya dari permission**, tidak lagi dari nama role divisi; jadi role yang hanya punya `.view` tidak bisa mengubah data walaupun membuka halamannya. Approve/reject dokumen yang memakai Approval Config ditentukan oleh orang yang ditunjuk di langkahnya.

| Grup | Permission |
|---|---|
| Budget | `budget_parents.*`, `sub_projects.*`, `work_items.*` (view/create/update/delete); `annual_budget_plans.view/create`; `department_spending.view`; legacy `budgets.view/create/update/delete` (masih berlaku untuk ketiga layar budget dan Pengeluaran Departemen) |
| Kasbon | `advance_requests.view/create/approve/pay`; `expense_declarations.view/create/approve` |
| Request Form | `request_forms.view/create/update/delete/submit/approve/reject/create_pr/delete_pr` |
| Purchase Order | `purchase_orders.view/create/update/delete/verify/submit/approve/reject/print` (`po.verify` lama tetap berlaku sebagai `purchase_orders.verify`) |
| Goods Receipt | `goods_receipts.view/create/update/delete/verify/print` |
| Payment | `payment_advices.view/update/delete`; `payment_advice_details.view/update_invoice/submit/approve/reject/mark_paid`; `payment_terms.*`; `invoices.view/create/update/delete` (tagihan ke customer); `supplier_credits.view/manage` (Saldo Supplier) |
| Gudang | `stocks.view/adjust`; `goods_issues.view/create/verify/delete` (Barang Keluar & Pengembalian); `supplier_returns.view/create/approve/delete` (Retur ke Supplier); `warehouses.*` |
| Kendaraan | `vehicles.view/create/update/delete` |
| Customer | `customers.view/create/update/delete` |
| Anggaran Departemen | `department_budgets.manage` (isi anggaran departemen sendiri) |
| Master | `products.view/create/update/delete/export` (juga berlaku untuk Family, Type, Brand, Model, UOM, Currency); `suppliers.*` |
| HR | `departments.*`, `employees.*`, `hr_attendances.view/manage`, `hr_payroll.view/manage` |
| Sistem | `users.view/create/update/delete/bulk_delete/export/export_seeder`, `roles.*`, `projects.*`, `approval_configs.view/create/delete`, `custom_reports.view/create/export/delete` |

### 12.2 Aksi khusus role
| Aksi | Hanya untuk |
|---|---|
| Hapus/unlock RF, cancel/unlock PO, hapus PO Draft, hapus GR Recorded, hapus PA | superadmin |
| Edit dan submit RF | pembuat RF, admin, superadmin |
| Melihat Log Aktivitas | superadmin |
| Kelola master Jenis Biaya | superadmin |
| Kelola perusahaan (tenant) beserta identitas PT/kop surat, dan konfigurasi approval | superadmin (menu Perusahaan (Tenant) hanya tampil untuk superadmin, tidak untuk admin) |
| Atur tarif pajak default invoice customer | superadmin, admin |
| Tandai kasbon dibayar, settle kasbon | `advance_requests.pay` |
| Kelola termin PA (tambah/hapus termin, input invoice, ajukan, tandai lunas) | `payment_advices.update`, `payment_advice_details.update_invoice` / `.submit` / `.mark_paid` |
| Buat PR / hapus PR | `request_forms.create_pr` / `request_forms.delete_pr` (pembuat PR boleh menghapus PR-nya sendiri) |
| Buat PO | `purchase_orders.create` |
| Verifikasi PO / GR tanpa Approval Config | `purchase_orders.verify` / `goods_receipts.verify` |
| Melihat semua tab karyawan | karyawan itu sendiri, hrd, ceo, admin, superadmin |
| Mengaktifkan kembali karyawan yang sudah keluar (akun lama: lewat IT) | pemegang `employees.create` atau `employees.update` (hrd, head_hr, admin, superadmin) |
| Menandai karyawan Resign / Keluar (dengan akun: lewat IT) | pemegang `employees.create` atau `employees.update` (hrd, head_hr, admin, superadmin) |
| Membuka dokumen karyawan (scan KTP, kontrak, ...) | hrd, head_hr, ceo, superadmin, dan karyawan itu sendiri |
| Mengunggah / menghapus dokumen karyawan | hrd, head_hr, superadmin |
| Menghapus data karyawan yang salah input | pemegang `employees.delete` (head_hr, admin, superadmin) |
| Tambah user langsung di menu Users (darurat) | superadmin saja |
| Mengajukan akun login karyawan ke IT | pemegang `employees.create` atau `employees.update` (hrd, head_hr, admin, superadmin) |
| Memproses / menolak pengajuan akun (menu Pengajuan Akun) | pemegang `users.create` (admin, superadmin) |
| Melihat gaji, KTP, NPWP, BPJS, rekening dan data pribadi karyawan | hrd, head_hr, ceo, superadmin, dan karyawan itu sendiri (lihat saja); mengisi/mengubahnya: hrd, head_hr, superadmin (yang punya `employees.create/update`) |

### 12.3 Hak akses default per role
Sumbernya satu: `Database\Seeders\Launch\RolePermissionSeeder` (dipakai `LaunchSeeder` dan `RoleSeeder`). Aturannya: pekerjaan divisi sendiri penuh; modul divisi lain yang perlu dipantau hanya `.view` **tanpa menu**; sisanya tidak ada. Staff = head tanpa approve/reject/delete/verify/delete_pr. Semua role juga mendapat `request_forms.view/create/submit` dan menu Request Form. Menjalankan seeder ini mengembalikan role di bawah ke standar (perubahan lewat menu Roles pada role ini tertimpa); superadmin dan admin tidak disentuh.

| Role | Permission (head) | Menu |
|---|---|---|
| superadmin, admin | Semua | Semua |
| head_project, admin_project (staff: project_manager, project_coordinator, staff_project) | Budget Parent / Sub Project / WID penuh; Budget Plan view/create; kasbon dan expense view/create; RF update; lihat PO, GR, invoice, produk, customer | WID, Sub Project, Budget Parent, Budget Plans, Kasbon, Expense, PO, Produk |
| head_procurement (staff: procurement) | RF update/approve/reject; PO penuh; GR view/print; supplier dan payment terms penuh; produk penuh + export; stocks.view; lihat Retur ke Supplier dan Saldo Supplier | PO, Supplier, Payment Terms, Produk dan atributnya |
| head_logistic (staff: logistik) | Buat/hapus PR; PO view/print; GR penuh; stok view/adjust; Barang Keluar penuh (staff: view/create); Retur ke Supplier penuh (staff: view/create); gudang penuh; lihat supplier dan produk | PO, GR, Stok, Barang Keluar, Retur ke Supplier, Gudang, Produk, UOM |
| general_affair | RF update; PO view/print; GR view/create/update/verify/print; products.view; kendaraan penuh | PO, GR, Produk, Kendaraan |
| head_finance (staff: finance) | PO view/print; PA view/update/delete; semua permission termin; invoice penuh; customer penuh (staff tanpa hapus); kasbon view/approve/pay; expense view/approve; Budget Plan view; Pengeluaran Departemen; lihat GR, supplier, payment terms, budget project; Saldo Supplier view/manage; lihat Retur ke Supplier | PO, Invoice, Customer, PA, Saldo Supplier, Kasbon, Expense, Budget Plans, Pengeluaran Departemen |
| head_hr (staff: hrd) | Departemen, karyawan, absensi, payroll penuh | Departemen, Karyawan, Absensi, Payroll |
| ceo | Lihat semua modul bisnis (termasuk customer); approve/reject RF, PO, termin, kasbon, expense; tandai termin lunas; approval_configs.view | Semua modul bisnis (tanpa absensi, payroll, sistem selain Approval Config) |

---

## 13. Data, penomoran, operasional dan pengujian

### 13.1 Format nomor dokumen
| Dokumen | Format | Reset |
|---|---|---|
| Request Form | `RF-YYYY-MM-NNNNN` | Bulanan |
| Item RF | `RFIN-YYYY-MM-NNNNN-SSS` | — |
| Purchase Request | `PR-YYYY-MM-NNNNN` | Bulanan |
| Purchase Order | `PO-YYYY-NNNNN` | Tahunan |
| Goods Receipt | `GR-YYYY-MM-NNNNN` (mulai 35150) | Bulanan |
| Barang Keluar / Pengembalian | `BK-YYYY-MM-NNNNN` / `PB-YYYY-MM-NNNNN` | Bulanan |
| Retur ke Supplier | `RS-YYYY-MM-NNNNN` | Bulanan |
| Payment Advice otomatis | `PA-YYYY-MM-DD-{acak 5 digit}`; termin `SID-YYYY-MM-DD-{acak}` | — |
| Payment Advice manual | `SI{YYYY-MM}-NNNNN`; termin `SID-{YYYY-MM}-NNNNN` | Bulanan |
| WID | `WID-{kode sub project}-NNN` | Per sub project |
| Annual Plan | `{tahun}-NNNN` | Tahunan |
| Monthly Plan / Detail | `BP-YYYY-MM-NNNNN` / `BPD-YYYY-MM-NNNNN` | — |
| Kasbon | `ADVREQ-NNNNN` | Tidak reset |
| Invoice customer / rinciannya | `INV-NNNNN` / `INVDET-NNNNN` | Tidak reset |
| Expense Declaration | `EXP{yymm}-NNNNNNN` | Bulanan |
| ADVEXNPJ | `ADVEXNPJ-NNNNN` | Tidak reset |
| Produk / Supplier / Gudang | `EPRD-NNN` / `SUP-NNN` / `WHNNN` | — |
| Karyawan | `EMP-NNNN` (nomor berikutnya di seri; NIK boleh diisi manual oleh HRD) | — |

Nomor dokumen yang sudah dihapus tidak dipakai ulang.

### 13.2 Tabel utama
- **Master:** users, roles, role_user, projects, project_user, companies, departments, employees, notifications, custom_reports, activity_logs, app_settings, expense_types, budget_lookups.
- **Tenant:** request_forms, request_form_items, erp_notes_attachments, erp_purchase_requests (+items), erp_purchase_orders (+items), erp_goods_receipts (+items), erp_stocks, erp_goods_issues (+items), erp_goods_returns (+items), erp_payment_advices, erp_payment_advice_details, erp_payment_terms, erp_approvals, erp_approval_configs, erp_budget_parents, erp_budget_customers, erp_sub_projects, erp_work_items, erp_annual_budget_plans, erp_monthly_budget_plans, erp_budget_plan_details, erp_advance_requests, erp_expense_declarations, erp_employee_advances, erp_invoices, erp_invoice_details, erp_invoice_payments, erp_customers, erp_department_budgets, erp_vehicles, erp_products, product_families, product_types, brands, product_models, uoms, currencies, erp_suppliers (+contacts, attachments), erp_warehouses.

### 13.3 Perintah operasional
| Perintah | Fungsi |
|---|---|
| `php artisan master:migrate` | Pratinjau migrasi master; `--execute` (+ `--force` di production) untuk menjalankan |
| `php artisan tenants:migrate-all --execute` | Migrasi semua database project aktif |
| `php artisan tenant:migrate {project_id} --execute` | Migrasi satu project |
| `php artisan erp:sync-stocks` | Bangun ulang stok dari GR Received lalu kurangi Barang Keluar Issued dan tambah Pengembalian Received (**mengosongkan stok dulu**) |
| `php artisan db:seed --class="Database\Seeders\LaunchSeeder" --force` | Data acuan untuk server sungguhan, aman diulang: 9 departemen, role jabatan, dan daftar user tim Mandau (`UserRosterSeeder`). User baru diberi password awal `123456` (superadmin `password123`), email `<username>@mandau.id`, dan akses ke semua project aktif. User yang sudah ada tidak diganti password/nama/email-nya; role, jabatan dan departemennya disamakan dengan daftar. Akun demo lama (budi, siti, procurement, ceo, Chenthia_Budiharto, admin_project, ga_budi) dinonaktifkan, tidak dihapus; `admin` tetap aktif sebagai cadangan. Permission dan menu role divisi, role jabatan dan CEO **dikembalikan ke standar** §12.3 (`RolePermissionSeeder`) |
| `php artisan db:seed --class="Database\Seeders\Launch\RolePermissionSeeder" --force` | Hanya menyamakan permission dan menu role divisi, role jabatan dan CEO dengan standar §12.3 |
| `php artisan users:transfer {lama} {pengganti} --delete` | Memindahkan semua data milik satu user (dokumen yang dibuat, approval dan langkah approval, kasbon, notifikasi, data ADVEXNPJ, akses project) ke user lain di database master dan semua database project, lalu menghapus user lama. Tanpa `--execute` hanya pratinjau |
| `php artisan db:seed --class="Database\Seeders\ErpVehicleSeeder"` | 12 kendaraan contoh (7 Rent, 5 Own; sebagian STNK/pajak/sewa sudah lewat atau hampir habis) plus 2 supplier rental contoh (`SUP-RENT-DEMO1/2`), di database tenant dari `.env`. Aman diulang (dicocokkan lewat plat). Data contoh — untuk lokal/demo |
| `php artisan db:seed --class="Database\Seeders\Launch\ImprimaCompanySeeder" --force` | Perusahaan kedua **Imprima** (PT Intertel Media Prima) dengan database tenant `imprima_db` di server database yang sama dengan perusahaan pertama (dibuat dan dimigrasi sekali), lalu akses Imprima untuk semua user aktif yang departemennya bukan Project Management (HRD, IT, Procurement, GA, Logistik, Finance, Executive/CEO) plus superadmin. Aman diulang: perusahaan tidak dibuat ulang, akses hanya ditambah; bila pembuatan database gagal, data perusahaannya dibatalkan, dan bila perusahaan sudah tercatat tetapi databasenya belum siap, database dibuat saat dijalankan lagi. **User MySQL aplikasi harus boleh membuat database** `imprima_db` (lihat §13.5). Tim project diberi akses per orang belakangan. Logo dan identitas lengkap diisi lewat Edit perusahaan. |
| `php artisan db:seed` (DatabaseSeeder) | Data demo: **mengosongkan** budget, produk dan approval config, menimpa permission role. Hanya lokal, **jangan di production** |
| `php artisan activity-logs:prune` | Pratinjau jumlah log yang lebih tua dari 5 tahun; `--execute` menghapusnya, `--years=N` mengganti masa simpan |
| `php artisan app:fresh --seed` | Reset total (hanya lokal, **jangan di production**) |
| `php artisan erp:approval-kam-defaults` | Pratinjau pemasangan langkah approval **KAM Customer** di level 1 RF, PO (Project only), Kasbon dan Expense Declaration semua perusahaan; `--execute` menyimpan (lihat §8.1). Aman diulang |
| `php artisan erp:reset-test-data` | Menghitung data testing yang akan dihapus di **semua perusahaan aktif** (tidak menghapus apa pun). Dengan `--execute` (+ pertanyaan konfirmasi; `--force` melewatinya) mengosongkan: RF, PR, PO, GR, stok, Barang Keluar + Pengembalian, PA/SID, invoice (+ rincian, pembayaran), Budget Parent, jatah customer, Sub Project, WID, Annual/Monthly Plan, Budget Plan Detail, kasbon, expense declaration, ADVEXNPJ, putaran approval, **customer, kendaraan**, notifikasi dan log aktivitas per perusahaan; di master: notifikasi, log aktivitas, pengajuan akun. Nomor urut mulai lagi dari 1. **Tetap:** user, role & permission, akses perusahaan, perusahaan, karyawan, departemen, jenis biaya, setting, approval config, supplier, produk (+ family/type/brand/model/UOM/mata uang), gudang, payment terms. File upload lama tidak dihapus. **Backup database dulu.** |

### 13.4 Pengujian
- Feature test di `tests/Feature` (Budget, Kasbon, MasterData, Payment, PurchaseOrder, RequestForm, dll.).
- Jalan di database khusus `mangga_test_master` / `mangga_test_tenant`; test menolak jalan di database lain.
- Perintah: `php artisan test`. Kondisi per 2026-12-21: **535 lolos, 0 dilewati**.

### 13.5 Deploy
Di server (`/Users/mac/apps/mangga`), satu per satu:
1. Backup database.
2. `cd src` lalu `git pull origin master`.
3. `docker exec mangga-app composer install --no-dev --optimize-autoloader`.
4. `docker exec mangga-app php artisan tenants:migrate-all --execute`.
5. `docker exec mangga-app php artisan master:migrate` (pratinjau), lalu `... --execute --force`.
6. `docker exec mangga-app php artisan view:clear` dan `config:clear`.
7. `docker exec mangga-app php artisan db:seed --class="Database\Seeders\LaunchSeeder" --force`. Sekali saja untuk perusahaan kedua: `... --class="Database\Seeders\Launch\ImprimaCompanySeeder" --force` (setelah `master:migrate`). User MySQL aplikasi di server (`manggaErp`) tidak punya hak membuat database, jadi sebelumnya root MySQL memberi hak: `GRANT ALL PRIVILEGES ON imprima_db.* TO 'manggaErp'@'%'` (berlaku sama untuk setiap perusahaan baru).
8. `docker compose restart app reverb`.
9. `npm run build` hanya bila file JS/CSS atau `VITE_*` berubah.

---

## 14. Changelog
Riwayat versi lengkap ada di `docs/prd-history/`.

| Tanggal | Versi | Perubahan |
|---|---|---|
| 2026-12-21 | 1.43 | **Perbaikan tampilan:** tab Payments di halaman PO menampilkan termin Cancelled sebagai **Cancelled** (kolom Date Paid "Dibatalkan"); sebelumnya tertulis Draft dengan nominal 0, misalnya termin Pelunasan yang dibatalkan karena revisi PO membuat lebih bayar. |
| 2026-12-21 | 1.42 | **Termin tidak lagi memilih GR.** Dropdown "Referensi Dokumen GR" di modal Ajukan Approval, pilihan "GR terkait" di Edit Termin dan label "Linked Termin" dihapus; termin baru/diajukan tidak lagi otomatis dihubungkan ke GR pertama (kolom lama dibiarkan). Halaman termin mendapat kotak **Kelengkapan Dokumen** (info saja): PO + Print PO, invoice vendor + lampiran, barang diterima qty/% + setiap GR dengan Print GR (pengganti retur menjorok). DP tetap bisa diajukan tanpa GR. |
| 2026-12-18 | 1.41 | **Pengganti dan barang baru dalam satu kiriman.** Form Create Goods Receipt menerima pengganti retur lagi: qty mengisi pengganti dulu (masuk ke GR asal sebagai penerimaan pengganti), sisanya GR baru; kolom Belum Dikirim dan Pengganti Ditunggu. Tombol Create/New Goods Receipt muncul lagi selama PO belum lengkap. Halaman termin: penerimaan pengganti menjorok di bawah GR asal; Status Fisik PO memakai qty PO dan qty bersih (sebelumnya "Parsial (18/0 unit)" karena kolom qty salah). |
| 2026-12-18 | 1.40 | **Retur lewat GR asal saja.** Bisa diretur di GR asal = diterima + barang pengganti yang sudah diterima di dalamnya − retur yang ada (sebelumnya pengganti hanya bisa diretur dari halaman penerimaan pengganti). Tombol Retur ke Supplier di penerimaan pengganti dihapus. |
| 2026-12-18 | 1.39 | Tab Goods Receipts di halaman PO: kolom tombol View dihapus, nomor GR langsung bisa diklik untuk membuka GR. |
| 2026-12-18 | 1.38 | **Barang pengganti retur dicatat di GR asal.** Retur Ganti barang yang di-approve tidak lagi diterima lewat GR baru: di halaman GR asal ada bagian Retur & Barang Pengganti dengan tombol Catat Barang Pengganti (tanggal, surat jalan, qty, boleh sebagian) dan Terima Barang oleh verifikator GR (stok masuk). GR baru dari PO hanya untuk barang yang belum pernah dikirim; sisa yang berupa pengganti tidak bisa diambil di sana. Daftar GR di PO menampilkan penerimaan pengganti di bawah GR asalnya; kolom Diretur di GR menampilkan pengganti dan qty bersih. Migrasi tenant: kolom `parent_gr_id`, `erp_supplier_return_id` di GR dan `replacement_legacy` di retur (retur Ganti barang lama ditandai selesai). |
| 2026-12-15 | 1.37 | **Temuan checklist.** Halaman detail Retur ke Supplier tidak lagi error (simpan retur tampak gagal padahal tersimpan). Kode produk selalu dibuat sistem dan tidak bisa diubah (form Add/Edit hanya menampilkannya); part number untuk nomor dari pabrik/supplier. Form Add Supplier punya isian Contact Person (opsional). |
| 2026-12-14 | 1.36 | **Revisi RF (unlock) dan form PO bertab.** Unlock RF wajib alasan dan tidak lagi menghapus approval: riwayat tetap, ajukan ulang = putaran baru dari level 1, dicatat sebagai Revisi N (isi sebelum/sesudah, riwayat di halaman RF). Unlock ditolak bila PO RF itu sudah ada GR/pembayaran; RF tanpa PO: PR dibatalkan (status Cancelled, tetap tercatat) lalu PR baru setelah approve; RF dengan PO aktif: PO jalan terus, PR tambahan untuk qty yang belum masuk PR. Baris RF yang sudah di PR/PO tidak bisa dihapus (sebelumnya ikut menghapus baris PR/PO), qty tidak boleh di bawah qty PO aktif. PO hanya dari RF Approved dan PR aktif. Form PO: Simpan menunjukkan tab dan isian yang belum lengkap. |
| 2026-12-13 | 1.35 | **Edit termin:** termin Draft/Rejected yang belum dibayar bisa diedit di tempat (nominal, jenis, metode, GR, remark), nominal dibatasi total PA dikurangi termin lain; nomor dan urutan termin tetap. Halaman termin kini menampilkan pesan validasi (mis. bukti bayar wajib) yang sebelumnya tidak terlihat. |
| 2026-12-13 | 1.34 | **Notifikasi per PT dan perbaikan termin.** Notifikasi tersimpan mencatat PT-nya (kolom `project_id`, migrasi master); lonceng, tandai dibaca dan pembaruan langsung hanya untuk PT yang dibuka (sebelumnya notifikasi PT lain ikut tampil, dan "tandai dibaca" berdasarkan nomor dokumen bisa mengenai dokumen PT lain). Termin: **bukti pembayaran wajib** saat Mark as Paid (kecuali seluruhnya ditutup Saldo Supplier); tombol Mark as Paid mengikuti izin `mark_paid` (sebelumnya hanya role finance, CEO tidak melihatnya); termin Cancelled tidak lagi mengunci antrean termin berikutnya dan tidak dihitung sebagai teralokasi; termin yang sedang diajukan tidak bisa dihapus; tabel termin menampilkan Paid dan Cancelled; tambah termin / PA manual tanpa remark tidak lagi gagal; Unlock PO memeriksa termin dibayar lewat tanggal bayar (sebelumnya memakai kolom yang tidak ada). |
| 2026-12-10 | 1.33 | **Revisi PO, Retur ke Supplier, Saldo Supplier.** Qty PO bebas lagi (kunci qty v1.32 dicabut), PPN % per baris (nominal dihitung server). PO bisa diedit saat Submitted/Approved/Completed sebagai revisi (Rev N, riwayat perubahan, "Rev N" di cetakan): total ≤ total terakhir yang di-approve/diajukan = status tetap, total naik = putaran approval baru dari level 1 dengan approval lama tetap di riwayat; termin dan GR ditahan selama approval ulang; barang bisa dihapus dan ditambah lagi; qty tidak boleh di bawah yang sudah diterima. Termin yang belum diproses mengikuti total baru, termin "Penyesuaian" bila perlu. **Retur ke Supplier** (§5.5.2, RS-, dari GR Received, satu approval `supplier_return_approval`/`supplier_returns.approve`): stok keluar, qty diterima PO turun, pilihan Ganti barang atau Kurangi PO. **Saldo Supplier** (§6.2.1): lebih bayar karena PO turun di bawah yang sudah dibayar, ditutup dengan refund atau dipotong saat Mark as Paid termin PO lain. Permission `supplier_returns.*` dan `supplier_credits.*` lewat migrasi master; `erp:sync-stocks` dan `erp:reset-test-data` ikut tabel baru. |
| 2026-12-09 | 1.32 | **PO dan TOP:** qty PO sekarang terkunci = qty PR (readonly di buat/edit PO, server menolak qty berbeda; sebelumnya boleh lebih kecil). Cetakan PO menampilkan kolom TAX per baris dan baris TAX di ringkasan (sebelumnya tax tidak tertulis; TOTAL PRICE per baris diam-diam sudah termasuk tax sehingga tidak cocok dengan SUB TOTAL). Edit TOP diperbaiki: modal edit ada di dalam tabel sehingga browser memindahkan form-nya, jadwal termin tidak tampil, dan menyimpan dengan Active tercentang ditolak validasi (terkirim "on"). Kini modal di luar tabel dan Active mengirim 0/1. |
| 2026-12-09 | 1.31 | **PR dan PO:** satu RF hanya satu PR (PR kedua ditolak; tombol Create PR hilang). Qty PR maksimal qty RF (isian merah + tombol mati, server menolak); bila kurang, sisanya tidak diajukan/tidak dibeli dan ditandai di modal PR dan detail PR. PR tidak bisa dihapus selama ada PO aktif. PO hanya bisa dibuat dari RF yang punya PR, hanya untuk baris di PR, qty awal = qty PR dan maksimal qty PR (create dan edit; baris PO lama tanpa PR tidak dibatasi). Sebelumnya qty PR/PO tidak dibatasi dan form PO hanya membaca PR pertama. |
| 2026-12-09 | 1.30 | **RF:** tombol **Edit** per baris item di halaman Buat/Ubah RF (sebelumnya hanya hapus, jadi RF yang ditolak tidak bisa dikoreksi per baris). Riwayat approval: putaran yang ditolak berhenti di langkah yang menolak, langkah sesudahnya tidak ditampilkan (semua dokumen dengan riwayat putaran). Notifikasi approval RF: membuka RF menandai dibaca notifikasinya; approve/reject menandai dibaca notifikasi pelaku dan "menunggu persetujuan" RF itu; daftar tugas "RF menunggu approval" superadmin kini hanya RF yang menunggu dia. |
| 2026-12-09 | 1.29 | **Hak akses halaman dicek di server** (§9.2): halaman yang sebelumnya terbuka untuk siapa pun yang login kini 403 tanpa haknya — daftar/detail/form/catatan RF, detail PR & item, daftar/detail/cetak/submit PO, Procurement Dashboard, detail/cetak GR, daftar/detail/buat Payment Advice dan termin, Stok, nomor WID berikutnya, daftar WID per project, Absensi/Payroll. Pembuat, owner, approver dan verifikator dokumen tetap bisa membuka dokumennya walau tanpa `.view`. Celah "halaman tanpa cek permission" di Lampiran dihapus. |
| 2026-12-09 | 1.28 | **Master Area & Work Type** (§10.3, tabel master `budget_lookups`, superadmin): Area dan Work Type di Annual Budget Plan dipilih dari dropdown (sebelumnya teks bebas); isi awal Work Type CME/FO/ITC + nilai yang sudah dipakai tiap perusahaan; nilai terpakai hanya bisa dinonaktifkan. **Form WID** (§7.4): placeholder nama = area (Sumatra, Jabodetabek); jatah habis → info + Save mati; nominal di atas sisa jatah → pesan dan Save mati, tidak lagi dipotong otomatis ke sisa jatah; saat edit alokasi WID itu sendiri ikut dihitung. |
| 2026-12-08 | 1.27 | **Barang Keluar & Pengembalian** (§5.5.1): kirim barang dari gudang ke WID di lokasi tertentu (lokasi teks bebas, penerima wajib), Recorded → Issued (verifikasi mengurangi stok baris supplier), sisa dikembalikan lewat Pengembalian (Recorded → Received menambah stok baris yang sama); pemakaian = keluar − kembali, tampil di Barang Keluar dan tab **Material Gudang** di WID/Sub Project/Budget Parent. Permission `goods_issues.*` (Head of Logistic penuh, Logistik view/create, lewat migrasi master). `erp:sync-stocks` memutar ulang dokumen ini, `erp:reset-test-data` ikut mengosongkannya. |
| 2026-12-08 | 1.26 | **Stok:** field baru **Min. Stok** di master Produk; status *Low Stock* di halaman stok kini mengikuti Min. Stok (dicek per baris supplier) menggantikan batas tetap 10; produk tanpa minimum hanya *In Stock* / *Out of Stock*. Filter gudang di halaman stok kini menampilkan kode gudang (sebelumnya kurung kosong). Migrasi tenant `min_stock` di `erp_products`. |
| 2026-12-07 | 1.25 | **Isian di seluruh aplikasi:** nominal tampil sebagai Rupiah saat diketik (`Rp 1.250.000`) tapi terkirim sebagai angka biasa; isian angka lain hanya menerima digit; dropdown 8+ pilihan punya kotak cari (Select2, tema Bootstrap 5, termasuk di modal). Script global `public/js/erp-inputs.js`. Semua nominal IDR untuk sekarang. |
| 2026-12-07 | 1.24 | Tabel di tab halaman budget (Budget Parent, Sub Project, WID, Pengeluaran Departemen) kini berhalaman: kotak cari, 10/25/50 baris per halaman, Previous / Next, header tabel menempel. |
| 2026-12-07 | 1.23 | **Tampilan halaman budget diganti** dari gaya Salesforce ke gaya dashboard: header berwarna, kartu angka + bar pemakaian di Budget Parent, Sub Project, WID dan Pengeluaran Departemen; info dalam grid; daftar terkait jadi tab (bukan daftar panjang dengan baris lompatan); tabel dan kartu mengikuti tema gelap/terang. Label "Account" diganti "Budget Parent". Tanpa perubahan data atau aturan. |
| 2026-12-06 | 1.22 | **Menu Budget Customer** di Admin Project (sidebar dan menu atas): daftar semua jatah customer lintas Budget Parent dengan filter, tambah jatah dengan memilih Budget Parent langsung (tanpa masuk detail Budget Parent), ubah dan hapus jatah. Aturan sama dengan kartu Budget per Customer. |
| 2026-12-06 | 1.21 | **Approval KAM Customer:** di Approval Config sebuah langkah RF/PO/Kasbon/Expense Declaration bisa ditujukan ke "KAM Customer" — otomatis ke KAM customer dokumen (lewat Sub Project/WID), ke role admin bila customer belum punya KAM, dan dilewati untuk dokumen Non Project. KAM kini wajib di Customer (juga di form cepat Invoice). Perintah `erp:approval-kam-defaults` memasang langkah itu di level 1. **Anggaran Departemen:** head divisi (`department_budgets.manage`) mengisi anggaran departemennya sendiri per tahun dan jenis biaya; superadmin/admin semua departemen, Finance/CEO melihat. Terpakai = PO Non Project Approved/Completed. RF Non Project yang melewati anggaran atau belum punya anggaran mendapat peringatan (halaman RF dan pesan submit), tidak diblokir. Pengeluaran Departemen menampilkan anggaran dan sisa. |
| 2026-12-06 | 1.20 | Perintah baru **`erp:reset-test-data`** untuk mulai testing dari nol di server: tanpa `--execute` hanya menghitung; dengan `--execute` mengosongkan semua transaksi, struktur budget, customer dan kendaraan di semua perusahaan, plus notifikasi, log aktivitas dan pengajuan akun. User, role & permission, perusahaan, karyawan, departemen, jenis biaya, approval config dan master data (supplier, produk, gudang, payment terms) tetap. |
| 2026-12-06 | 1.19 | **Invoice memilih Customer dari master** (wajib untuk invoice baru, customer aktif; NPWP dan alamat tampil), dengan tombol **+ Customer Baru** di form invoice yang langsung menyimpan dan memilih customer. Nama customer saat itu tetap disimpan; invoice lama tanpa customer tetap jalan. Customer yang dipakai invoice tidak bisa dihapus. **Halaman Rekap Budget** (pemegang `budget_parents.view`): pohon Budget Parent → Customer → Code project → WID → Jenis Biaya dengan budget, dibagi, belum dibagi, plan, terpakai dan sisa, filter tahun dan Budget Parent. |
| 2026-12-06 | 1.18 | **Budget per Customer** (skema Finance): Budget Parent = budget tahunan (kolom Tahun wajib; kolom KAM dihapus, KAM di Customer). Di halaman Budget Parent ada **Budget per Customer**: jatah tiap customer aktif (satu per tahun), Σ jatah ≤ total, tidak bisa diturunkan di bawah alokasi WID-nya. Sub Project wajib memilih Budget Customer (Budget Parent ikut otomatis), pindah jatah dicek sisa tujuan. **Alokasi WID dibatasi sisa jatah customer** (bukan lagi total Budget Parent); Sub Project lama tanpa customer tetap mengambil dari Budget Parent. Sisa Budget Parent = total − Σ jatah customer − WID Sub Project lama. Budget Parent yang masih punya jatah/Sub Project tidak bisa dihapus; customer yang punya jatah tidak bisa dihapus. Customer dan KAM tampil di daftar/detail Sub Project dan detail Annual Plan. |
| 2026-12-06 | 1.17 | **Master Customer** per perusahaan (menu Finance → Customer): kode, nama, NPWP, alamat, kontak, KAM, status. Permission baru `customers.view/create/update/delete`: Finance mengelola (head finance juga boleh hapus), CEO lihat + menu, role project lihat tanpa menu (untuk memilih customer code project nanti); role lain bisa diberi lewat menu Roles (migrasi master `2026_12_06_000001`). Customer yang sudah dipakai hanya bisa dinonaktifkan. Langkah pertama skema budget Finance (Budget Parent tahunan → Customer → Sub Project → WID → jenis biaya). |
| 2026-12-03 | 1.16 | **RF wajib satu Jenis Biaya dan PO Project memotong Budget Plan Detail.** RF/PR/PO memakai satu jenis dari master Jenis Biaya (menggantikan 7 centang Expense Categories; data lama → jenis centang pertama, Material-Equipment = Materials); PR dan PO mengikuti RF. Item RF Project menyimpan Area / Jenis Pekerjaan / Sub Jenis (hanya Annual Plan WID itu di tahun RF). PO Project memesan Budget Plan Detail (WID + area item, bulan tanggal PO, jenis RF) saat **submit** dan ditolak bila tidak cukup; dicek ulang di approve terakhir; Approved = realisasi (kolom Actual PO di Monthly Plan, ikut total aktual); Rejected/Cancelled/Unlock otomatis mengembalikan. Halaman PO menampilkan kotak Budget (sisa, PO ini, sisa setelah PO). Form RF: Jenis Biaya berupa radio button; dropdown Status untuk superadmin (yang tidak pernah disimpan) dihapus, status hanya tampil. PO tidak lagi memotong sisa WID (dulu terhitung dua kali dengan Annual Plan dan tak pernah ditolak). Jenis biaya yang dipakai RF/PR/PO juga tidak bisa dihapus. |
| 2026-12-02 | 1.15 | **Master Jenis Biaya** (hanya superadmin): satu daftar untuk semua perusahaan (kode, nama, status) dipakai Budget Plan Detail, Kasbon dan Expense Declaration; data menyimpan ID sehingga ganti nama aman; jenis yang sudah dipakai hanya bisa dinonaktifkan; kode `OTHER` (Other Expense) dikunci untuk aturan pecah deklarasi kasbon. Form kasbon kini juga punya Materials-Subcon. Data lama dipindah ke ID saat migrasi. Urutan menu Admin Project mengikuti hirarki budget (Budget Parents → Sub Projects → WID → Budget Plans → Pengeluaran Departemen). |
| 2026-11-30 | 1.14 | Fitur baru **Log Aktivitas** (hanya superadmin): semua data dibuat/diubah/dihapus di semua modul dan perusahaan, perubahan role dan akses perusahaan, login/logout/gagal login; nilai lama → baru per field; password dan data sensitif HR tidak pernah dicatat. Masa simpan 5 tahun lewat `activity-logs:prune`. Edit item RF kini lewat model agar tercatat (kolom yang disimpan sama). |
| 2026-11-30 | 1.13 | Perbaikan: tambah / edit / hapus perusahaan dari halaman pilih perusahaan langsung setelah login tidak tersimpan dan tanpa pesan, karena middleware perusahaan mengalihkan semua halaman ERP ke halaman pilih perusahaan selama belum ada perusahaan yang dibuka. Ketiga aksi itu sekarang dikecualikan. |
| 2026-11-30 | 1.12 | Perbaikan: edit perusahaan yang ditolak validasi (mis. logo SVG atau lebih dari 2 MB) sebelumnya tidak menampilkan apa pun sehingga tampak "tidak berubah"; sekarang alasannya tampil dalam bahasa Indonesia di halaman pilih perusahaan dan halaman Perusahaan (Tenant), dan dialog edit terbuka lagi. |
| 2026-11-30 | 1.11 | Perbaikan: tombol tambah (+), edit dan hapus perusahaan di halaman pilih perusahaan tidak membuka apa pun karena halaman itu tidak memuat JavaScript Bootstrap; sekarang dimuat. |
| 2026-11-29 | 1.10 | `ImprimaCompanySeeder` tidak meninggalkan perusahaan setengah jadi: bila database gagal dibuat, data perusahaannya dibatalkan; bila perusahaan sudah tercatat tanpa database, database dibuat saat seeder dijalankan lagi. Langkah deploy mencatat hak MySQL yang dibutuhkan untuk database perusahaan baru. |
| 2026-11-26 s.d. 2026-11-29 | 1.9 | Modul baru **Kendaraan** (GA): kendaraan Own / Rent dengan field wajib mengikuti Salesforce, status sewa (Expired / Not Yet) dan peringatan STNK/pajak. Item RF bisa memilih plat, jenis biaya (Sewa / Servis / Lainnya) dan periode sewa; biaya kendaraan diambil dari PO yang approved, dan PO sewa yang approved memajukan akhir sewa. Harga sewa kontrak per Bulan atau per Tahun. Approval memakai jalur RF/PO yang ada. Permission `vehicles.*` (GA penuh, CEO lihat). Menu "Rental Mobil GA (Soon)" diganti halaman Kendaraan. **Satu tenant = satu PT:** tenant disebut "Perusahaan" di layar dan menyimpan identitas PT (nama legal, logo, alamat, telepon, fax, email, website, NPWP) yang menjadi kop cetakan PO/GR dan default Invoice To di PO (sebelumnya Mandau tertulis langsung di cetakan). Pilihan Perusahaan di Invoice dihapus (PT penagih = tenant; data lama tidak dihapus, hanya tidak ditampilkan). Badge perusahaan aktif di navbar untuk pindah perusahaan tanpa logout, dan item "Ganti Perusahaan" di menu user. Menu Perusahaan (Tenant) tidak lagi tampil untuk admin (halamannya memang hanya untuk superadmin). Seeder kendaraan contoh `ErpVehicleSeeder`. **Data karyawan milik HRD:** form Tambah/Edit Karyawan dengan field Perusahaan (PT), email perusahaan tidak bisa diisi HRD (diisi IT, selalu ikut akun); gaji, KTP, NPWP, BPJS, rekening dan data pribadi hanya untuk HRD, CEO, superadmin dan karyawan itu sendiri (admin tidak); menyimpan user tidak lagi menimpa data karyawan, dan NIK otomatis memakai nomor berikutnya di seri (bukan id user). **Pengajuan akun HRD → IT:** HRD mengajukan akun login + email perusahaan (centang saat tambah karyawan atau tombol di halaman karyawan), IT dapat notifikasi dan menu Pengajuan Akun, lalu membuat akun yang otomatis tersambung ke karyawan atau menolak dengan alasan; HRD dapat notifikasi balik. **Resign / Keluar:** HRD menandai karyawan keluar; yang punya akun diajukan ke IT untuk dinonaktifkan (status karyawan berubah saat IT memproses), yang tidak punya akun langsung berubah. Departemen dan jabatan karyawan wajib. Hapus karyawan hanya untuk salah input (tanpa akun dan tanpa ADVEXNPJ). Add User di menu Users hanya superadmin dan wajib memilih karyawan yang sudah didata HRD. Daftar karyawan bisa dicari dan difilter (perusahaan, status; default Aktif). No. KTP tidak boleh dobel. Foto karyawan dan dokumen karyawan (private, hanya HRD/CEO/superadmin/karyawan sendiri). **Aktifkan Kembali** karyawan yang pernah keluar: data lama dipakai lagi, masa kerja lama masuk Riwayat Masa Kerja, akun lama diaktifkan IT lewat pengajuan. **Satu orang di dua PT:** HRD memilih akses perusahaan yang dibutuhkan saat mengajukan akun (PT kontrak selalu ikut), form IT terisi dari situ; halaman karyawan menampilkan "Juga bekerja di"; field PT berlabel "Perusahaan (kontrak & gaji)"; catatan "Berlaku untuk semua perusahaan" di Users, Roles, Pengajuan Akun, Data Karyawan. Kolom master baru `account_requests.requested_projects`. Seeder `ImprimaCompanySeeder`: perusahaan Imprima + database `imprima_db` + akses Imprima untuk semua divisi selain Project. |
| 2026-11-20 | 1.8 | Centang "Update WID" di form rincian invoice dihapus karena artinya tidak diketahui dan tidak berpengaruh apa pun ke WID (sebelumnya hanya disimpan sebagai tanda). Kolom lamanya di database dibiarkan, tidak dipakai lagi. |
| 2026-11-19 | 1.7 | Pajak di invoice customer: PPN % dan PPh % per invoice (default diatur admin di halaman Tarif Pajak Default, awal 11% dan 2%), keduanya dihitung dari Nilai Invoice. Nilai Invoice tetap sebelum pajak; yang harus dibayar customer = Nilai Invoice + PPN − PPh, dan PPh langsung dianggap terbayar. Detail invoice menampilkan Nilai Invoice, Nilai Invoice + PPN, Harus Dibayar Customer (Nilai Invoice + PPN − PPh), Sudah Dibayar, Belum Dibayar. Tabel master baru `app_settings`. |
| 2026-11-19 | 1.6 | Hak akses per divisi disamakan (`RolePermissionSeeder`): pekerjaan sendiri penuh, modul divisi lain hanya lihat tanpa menu, staff tanpa approve/reject/hapus/verify. Aksi tulis dicek dari permission saja, bukan nama role (sebelumnya mis. Finance bisa ubah/hapus Payment Terms walau hanya punya izin lihat). Tombol aksi disembunyikan bila tidak punya izin. Sidebar per divisi: Kasbon dan Expense pindah ke Pengajuan Umum, Budget Plans ikut Finance untuk orang Finance, GR ikut Logistik untuk orang Logistik. Approve/reject kasbon dan expense cukup ditunjuk di Approval Config (sebelumnya macet karena tidak ada role selain superadmin yang punya `advance_requests.approve`); approver dan pemohon bisa membuka detailnya. Tim project dan Finance kini mendapat akses kasbon/expense. |
| 2026-11-19 | 1.5 | Satu role per orang: role jabatan (Head of …, Project Manager, dll.) dihitung sebagai anggota divisinya dan mulai dari salinan permission divisi, jadi head tidak perlu dua role. Perintah baru `users:transfer` untuk memindahkan data user lama ke penggantinya lalu menghapusnya. |
| 2026-11-19 | 1.4 | `LaunchSeeder` untuk server: departemen, role jabatan (Head of Project, Project Manager, Project Coordinator, Staff Project, Head of Procurement/Logistic/Finance/HR) di atas role divisi, dan daftar user tim Mandau (29 orang) beserta jabatan dan departemennya. Akun demo lama dinonaktifkan. Aman dijalankan ulang. |
| 2026-11-16 | 1.3 | Form rincian invoice disamakan dengan Salesforce: Account, Project Code dan Work Id wajib (saling menyaring, diambil dari WID), Terms dan Currency (IDR/USD) wajib, centang Update WID (tanda saja), tombol Simpan & Tambah Lagi. Invoice punya total USD terpisah. Tampilan halaman invoice diperbarui. |
| 2026-11-16 | 1.2 | Modul baru **Invoice (tagihan ke customer)**: invoice, rincian per WID, pembayaran masuk; nilai dan status (New / Partial Paid / Paid) dihitung otomatis. Permission `invoices.*` (Finance penuh, CEO lihat). Dibuat dari asumsi tanpa konfirmasi Finance. |
| 2026-11-12 | 1.1 | **Keputusan bisnis:** PO hanya boleh dihapus selagi Draft dan belum pernah diajukan, sisanya Cancel. GR Received tidak bisa dihapus. Kasbon dan deklarasi tanpa kasbon mem-booking budget sejak submit. Approval kasbon dan deklarasi mengikuti rentang nominal. Kasbon bisa di-Settle (Closed). Setiap langkah approval wajib ke satu user. RF bisa dibuat semua role, tapi hanya pembuat atau admin yang bisa edit/submit. Sub-master produk ikut izin Products. Akses project diatur di form User. Template laporan pribadi kecuali dibagikan. **Perbaikan:** `erp:sync-stocks` tidak lagi memaksa PO Completed. Edit PO menolak baris yang sudah ada di PO lain dan mengembalikan status item RF. `amount_paid`/`balance_amount` PO ikut pembayaran termin. Tombol "Tandai semua dibaca" berfungsi. Permission user export/bulk delete, `purchase_orders.verify` dan `department_spending.view` bisa diberikan lewat menu Role. Perintah rusak `master:sync-users` dan test usang ProjectLogoTest dihapus. |
| 2026-11-12 | 1.0 | PRD pertama ditulis dari kode yang berjalan (as-built). |
| 2026-11-10 | — | RF yang masih punya PO non-Cancelled tidak bisa dihapus; harus cancel PO dulu (refund budget terjadi saat cancel). |
| 2026-11-10 | — | Upgrade Laravel 10 → 13 digabung ke `master`. |
| 2026-11-09 | — | Halaman karyawan dengan tab (Ringkasan, RF, Kasbon Project, ADVEXNPJ, Cuti); tab Kasbon satu baris per kasbon. |
| 2026-11-09 | — | Modul ADVEXNPJ (Advance-Expense Declaration Non Project). |
| 2026-11-09 | — | Departemen karyawan wajib dari daftar master; Procurement dan GA dipisah. |
| 2026-11-02 | — | RF Non Project dibebankan ke departemen; halaman Pengeluaran Departemen. |
| 2026-10-27 | — | Aturan approval bergaya Salesforce: reject menyimpan riwayat, ajukan ulang = putaran baru. PO Completed saat diterima penuh dan lunas. |

---

## 15. Lampiran: celah dan pekerjaan terbuka
Temuan dari pembacaan kode saat menyusun PRD ini. Belum semuanya diverifikasi dengan pengujian; perlu keputusan bisnis atau perbaikan.

Celah dari versi 1.0 yang sudah diputuskan atau diperbaiki di versi 1.1 sudah dihapus dari daftar ini (lihat Changelog).

**Data karyawan — belum dibuat**
- Penonaktifan akun terjadwal sesuai tanggal terakhir kerja (sekarang saat IT memproses).
- Daftar jenis dokumen karyawan masih usulan; perlu dicek ke HRD.
- Absensi menyusul.

**Perusahaan baru di server**
- User MySQL aplikasi (`manggaErp`) tidak punya hak `CREATE DATABASE`, jadi tombol tambah perusahaan di halaman Perusahaan (Tenant) juga akan gagal di server sampai root MySQL memberi hak untuk database barunya (atau hak membuat database secara umum). Perlu diputuskan mana yang dipakai.

**Kop surat / identitas PT**
- Cetakan PO, bila supplier tidak punya rekening, masih menampilkan "VA BCA 00112112099300 PT Badan Mandiri Daya" untuk semua perusahaan. Perlu dicek ini rekening apa dan apakah Imprima punya sendiri.
- Tabel master `companies` dan export lama yang memakainya (tidak dipanggil dari mana pun) belum dihapus.

**Invoice customer — perlu dikonfirmasi ke Finance**
- Daftar pilihan Terms yang sebenarnya (baru diketahui "Final Payment" dan "DP I").
- Rincian USD: dibayar dalam USD atau dikonversi ke IDR? Saat ini total USD hanya ditampilkan, tidak ikut status pembayaran.
- Isi Payment Detail yang sebenarnya (bukti transfer, rekening penerima, potongan).
- Bukti potong PPh dari customer belum bisa di-upload (PPh langsung dianggap terbayar).
- Status selain New / Partial Paid / Paid (mis. Cancelled).
- Siapa yang membuat dan boleh melihat invoice selain Finance.

**Kendaraan — perlu dikonfirmasi ke GA**
- Form servis khusus (KM, jenis servis, checklist komponen, bengkel, biaya aktual) yang otomatis membuat RF belum dibuat; servis sementara diajukan lewat RF dengan plat + jenis Servis.
- Servis dibayar lewat PO ke bengkel, atau kadang lewat kasbon/expense? Servis mobil sewa ditanggung vendor atau perusahaan?
- Siapa yang approve servis dan sewa (sementara jalur RF/PO biasa).
- Biaya kendaraan dibebankan ke project (WID) bila mobilnya dipakai project, atau selalu Non Project?
- Vehicle Usage Request dan Vehicle Return belum dibuat; isinya belum diketahui.
- Impor 218 kendaraan dari Salesforce (menunggu file export). Field Work Type Salesforce belum dibuat karena pilihannya belum diketahui.
- Pengingat STNK/pajak/sewa baru berupa tanda di halaman, belum notifikasi.

**Jenis biaya dan budget (dikerjakan bertahap, disepakati 2026-12-02)**
- Skema Finance (2026-12-06): Budget Parent tahunan, jatah customer, Sub Project per customer sudah dibuat (v1.18). Rekap pohon sudah ada (§7.10). Approval ke KAM customer sudah ada sebagai langkah "KAM Customer" di Approval Config (§8.1, v1.21). Budget Parent lama belum punya Tahun dan Sub Project lama belum punya customer (data tes, ikut dibersihkan).
- Item RF bisa bermata uang USD/SGD, tapi PO tidak punya kolom mata uang (ditampilkan IDR) dan nilainya langsung dibandingkan dengan Budget Plan Detail (IDR), tanpa kurs; total RF menjumlah nilai asli semua item apa pun mata uangnya, dan nilai item disimpan bulat (sen hilang). Keputusan 2026-12-07: **sementara semua transaksi IDR**. Usulan bila valas dibutuhkan (mis. tagihan AI dalam USD): satu mata uang + kurs per dokumen (RF, PO, PA, Invoice, Kasbon, Expense Declaration), simpan nilai asli dan nilai IDR, budget/laporan memakai nilai IDR. Menunggu jawaban Finance: sumber kurs, kurs mana yang memotong budget (RF/PO/bayar), dan alur tagihan langganan (RF–PO–PA atau Kasbon/Expense).
- Data transaksi di lokal dan server masih data testing; dibersihkan dengan `erp:reset-test-data` (§13.3) sebelum testing bersama.

**Hak akses**
- Permission `projects.*` (halaman Project hanya superadmin), `hr_attendances.manage`, `hr_payroll.manage`, `custom_reports.create/export/delete` ada di menu Role tapi tidak dicek di kode.
- Approver level 1 kasbon dan expense ("KAM Approval") lama masih ke Sesa (GA) sampai `erp:approval-kam-defaults --execute` dijalankan; sesudahnya ke KAM customer masing-masing. Langkah KAM yang jatuh ke role admin (customer tanpa KAM) belum mengirim notifikasi ke admin.
- Notifikasi dan tombol Approve di riwayat approval hanya untuk user yang ditunjuk. Konfigurasi lama yang masih ditujukan ke role (ditandai "Ganti ke user") perlu diganti ke user.

**Data dan perilaku**
- Field RF `rf_type`, pilihan status superadmin dan tab Approval di form RF dikirim tapi diabaikan.
- Nomor Payment Advice otomatis memakai angka acak.
- Tabel `erp_budget_ledgers` tidak dipakai.
- Belum ada stock opname / penyesuaian stok manual (GR Received dan Barang Keluar Issued tidak bisa dihapus) — tahap berikutnya. Retur ke supplier sudah ada (§5.5.2); transfer antar gudang belum (ditunda).

**Operasional**
- Upload invoice/bukti bayar ada di folder publik; perlu dipindah ke penyimpanan privat.
- Production perlu `SESSION_SECURE_COOKIE=true` dan `APP_DEBUG=false`.
- PHP server 8.4.26 perlu diperbarui ke ≥ 8.4.27 (tambalan keamanan).
