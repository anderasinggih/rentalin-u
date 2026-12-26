# PRD: Rentalin

Spesifikasi teknis dashboard operasional penyewaan multi-cabang berbasis **Laravel 13**, **Relational SQL**, **DaisyUI 5 (Dark Mode Default)**, dan **PWA**.

---

## 1. Stack & Prinsip Arsitektur

- **Framework**: Laravel 13 (PHP >= 8.3), arsitektur **Modular Monolith** (`app/Modules/*`).
- **Database**: Relational SQL (MySQL 8.0+ / PostgreSQL 16+) dengan *strict foreign key constraints* (`RESTRICT` / `SET NULL`) dan *composite indexing*.
- **UI**: Blade + Tailwind CSS 4 + DaisyUI 5. Default **Dark Mode** kontras tinggi, seluruh font **Helvetica** (`Helvetica Neue, Helvetica, Arial, sans-serif`), layout terbuka minim kontainer (*borderless/hairline layout*, radius halus tidak kotak-kotak), tanpa ikon atau embel-embel dekoratif.
- **Client / Mobile**: Responsive layout + PWA (`manifest.webmanifest` & Service Worker).
- **Notifikasi**: In-web polling (`60s`) berbasis query selisih waktu `pickup_at` dan `return_at`.

---

## 2. Struktur Modular (Laravel 13)

```text
app/
├── Core/
│   ├── Scopes/BranchScope.php          # Global Eloquent scope isolasi branch_id
│   ├── Traits/BelongsToBranch.php      # Auto-bind branch_id saat select & insert
│   └── Middleware/EnsureBranchContext.php
└── Modules/
    ├── Branch/                         # CRUD cabang & context switcher Owner
    ├── Auth/                           # Login, role guard (owner, admin_toko), manajemen user
    ├── Catalog/                        # Unit HH (free text per cabang) & Promo
    ├── Booking/                        # Pesanan, Kalender matriks, WA Text Parser, Conflict Check
    ├── Notification/                   # Query pengingat jadwal pengambilan & pengembalian
    ├── Finance/                        # Money Notes (arus kas per cabang + relasi opsional ke pesanan)
    └── Recap/                          # Agregasi SQL bulanan lintas cabang / per cabang
```

---

## 3. Skema Database Relasional (SQL DDL)

```sql
CREATE TABLE branches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(16) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    branch_id BIGINT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('owner', 'admin_toko') NOT NULL DEFAULT 'admin_toko',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_users_branch FOREIGN KEY (branch_id)
        REFERENCES branches(id) ON DELETE RESTRICT
);

CREATE TABLE units (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    branch_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    daily_rate BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('ready', 'maintenance') NOT NULL DEFAULT 'ready',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_units_branch_status (branch_id, status),
    CONSTRAINT fk_units_branch FOREIGN KEY (branch_id)
        REFERENCES branches(id) ON DELETE RESTRICT
);

CREATE TABLE vouchers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    discount_type ENUM('fixed', 'percent', 'free_duration') NOT NULL,
    discount_value INT UNSIGNED NOT NULL,
    max_discount INT UNSIGNED NULL,
    min_duration_hours INT UNSIGNED NULL,
    quota INT UNSIGNED NULL,
    used_count INT UNSIGNED NOT NULL DEFAULT 0,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    apply_all_branches BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_vouchers_active_window (is_active, starts_at, ends_at)
);

CREATE TABLE branch_voucher (
    branch_id BIGINT UNSIGNED NOT NULL,
    voucher_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (branch_id, voucher_id),
    CONSTRAINT fk_bv_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
    CONSTRAINT fk_bv_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE CASCADE
);

CREATE TABLE bookings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    branch_id BIGINT UNSIGNED NOT NULL,
    unit_id BIGINT UNSIGNED NOT NULL,
    voucher_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    customer_name VARCHAR(150) NOT NULL,
    customer_phone VARCHAR(30) NULL,
    invoice_token VARCHAR(36) NOT NULL UNIQUE,
    pickup_at DATETIME NOT NULL,
    return_at DATETIME NOT NULL,
    subtotal BIGINT UNSIGNED NOT NULL DEFAULT 0,
    discount_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('booked', 'active', 'returned', 'cancelled') NOT NULL DEFAULT 'booked',
    raw_text TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_bookings_branch_schedule (branch_id, status, pickup_at, return_at),
    INDEX idx_bookings_unit_window (unit_id, status, pickup_at, return_at),
    CONSTRAINT fk_bookings_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_bookings_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE RESTRICT,
    CONSTRAINT fk_bookings_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE SET NULL,
    CONSTRAINT fk_bookings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
);

CREATE TABLE money_notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    branch_id BIGINT UNSIGNED NOT NULL,
    booking_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    payment_method ENUM('qris', 'cash', 'transfer') NOT NULL DEFAULT 'qris',
    trans_date DATE NOT NULL,
    note VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_money_branch_date (branch_id, trans_date, type),
    CONSTRAINT fk_money_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_money_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_money_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
);
```

---

## 4. Aturan Bisnis Inti

1. **Multi-Branch Isolation**: `admin_toko` terkunci penuh ke `users.branch_id`. `owner` (`branch_id = NULL`) dapat memantau seluruh cabang atau memfilter cabang spesifik.
2. **Data Unit Minimalis & Voucher Promo Lengkap**:
   - **Unit**: Per cabang, hanya `name` (free text Nama HH) dan `status` (`ready` | `maintenance`). Relasi `ON DELETE RESTRICT` mencegah penghapusan unit yang memiliki histori pesanan.
   - **Voucher Promo**: Berbentuk voucher lengkap (`code`, `name`, tipe diskon `fixed` Rp / `percent` % + `max_discount` / `free_duration` jam, `min_duration_hours`, `quota` & `used_count`, periode `starts_at`–`ends_at`, dan pengaturan cakupan **Semua Cabang** atau **Beberapa Cabang terpilih** melalui tabel relasional `branch_voucher`).
3. **Pesanan, Kalkulasi Total, Kalender Menyambung & WA Parser**: Input manual atau paste teks WhatsApp otomatis mengisi `customer_name`, `unit_id`, `pickup_at`, `return_at`, dan `voucher_id`. Form menampilkan **rincian hitungan live** (`durasi`, `subtotal`, `potongan voucher` sesuai tipe diskon & syarat min. durasi, serta `total bayar`) beserta opsi catat otomatis ke `money_notes`. Pada kalender, pesanan multi-hari tampil sebagai **1 bar menyambung (continuous Gantt span)**.
4. **In-Web Notification & Alarm Suara**: Pengingat langsung di dashboard untuk jadwal pengambilan (`status = booked`) dan pengembalian (`status = active`) yang mendekati atau melewati jam jadwal, dilengkapi **suara alarm pengingat** otomatis dan tombol **Silent / Mute** (serta tombol tes suara).
5. **Invoice Publik, Print & Kirim WhatsApp (`wa.me`)**: Setiap pesanan memiliki `invoice_token` unik dengan URL publik `GET /invoice/{token}` (tanpa login) yang bisa dicetak/disimpan PDF (`Print`) dan dikirim langsung ke WhatsApp penyewa lewat tautan `https://wa.me/{phone}?text=...` berisi ringkasan sewa + URL invoice.
6. **Money Notes**: Pencatatan pemasukan/pengeluaran terasosiasi ke `branch_id`, `created_by`, dan opsional `booking_id`.
7. **Rekap Multi-Scope (Owner vs Admin Toko)**:
   - **Owner**: Bebas beralih antara **Rekap Semua Cabang** (agregat konsolidasi seluruh toko + tabel matriks perbandingan performa antar cabang `GROUP BY branch_id`) dan **Rekap Per Cabang** (*drill-down* KPI, rincian metode bayar `QRIS`/`CASH`/`TRANSFER`, serta utilisasi unit khusus 1 cabang terpilih).
   - **Admin Toko**: Terkunci hanya pada rekap cabangnya sendiri (`WHERE branch_id = users.branch_id`); data dan perbandingan cabang lain tidak diekspos.
