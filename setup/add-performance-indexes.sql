-- ============================================================================
-- ADD PERFORMANCE INDEXES - HRMS
-- File: setup/add-performance-indexes.sql
-- Tanggal: 2026-12-30
--
-- Fungsi:
--   Menambahkan index (non-unique) pada tabel-tabel utama yang menyebabkan
--   request lambat pada slow-requests.log:
--     - /attendance/report dan /attendance/search_report
--     - /attendance/download_all dan /attendance/download_log
--     - /employee/schedule dan /employee/save_generate_schedule
--     - /employee_late (checkEmployeeLate saat download_log)
--
-- Keamanan:
--   - TIDAK mengubah, menginsert, atau menghapus baris data apa pun.
--   - Semua index bersifat NON-UNIQUE sehingga tidak menolak data yang sudah ada.
--   - Tidak menyentuh tabel `migrations` milik CodeIgniter.
--   - Tidak ikut berjalan otomatis lewat git pull; harus dijalankan manual
--     di masing-masing database (lokal dan/atau server).
--
-- Cara menjalankan lewat phpMyAdmin:
--   1. Buka phpMyAdmin (lokal: http://localhost/phpmyadmin/ atau phpMyAdmin server).
--   2. Pilih database HRMS terlebih dahulu di panel kiri (misalnya `hrms`).
--   3. Klik tab SQL, paste isi file ini (atau gunakan menu Import untuk file ini),
--      lalu klik Go / Kirim.
--
-- Catatan penting:
--   - Jalankan saat aplikasi sedang sepi. Proses pembuatan index pada tabel
--     ratusan ribu baris memakan waktu beberapa sampai puluhan detik.
--   - Tunggu sampai selesai; jangan me-refresh atau mengklik Go berulang kali.
--   - Jangan dijalankan ulang setelah sukses. Jika dijalankan ulang, MariaDB/MySQL
--     akan memberi pesan error "Duplicate key name" (aman bagi data, artinya
--     index tersebut memang sudah terpasang).
--   - Untuk membatalkan, gunakan file: setup/rollback-performance-indexes.sql
-- ============================================================================


-- 1. Tabel attendance (~625 ribu baris di lokal)
--    idx_attendance_pin_date         : join laporan absensi (a.pin + a.date)
--                                      dan checkAttendance (pin + date).
--    idx_attendance_machine_datetime : checkData (machine_id + datetime) pada
--                                      download_all/download_log serta prefetch
--                                      rentang tanggal pada CLI AttendanceDownload.
ALTER TABLE `attendance`
  ADD INDEX `idx_attendance_pin_date` (`pin`, `date`),
  ADD INDEX `idx_attendance_machine_datetime` (`attendance_machine_id`, `datetime`);


-- 2. Tabel employee_schedule (~371 ribu baris di lokal)
--    idx_es_date_deleted   : filter WHERE es.date = ? AND es.deleted_at IS NULL
--                            pada laporan absensi dan summaryAttendance.
--    idx_es_employee_date  : query per karyawan di employee/schedule.php,
--                            getScheduleEmployee, dan join es.employee_id + es.date.
--    idx_es_pin_date       : checkSchedule (employee_pin + date) saat
--                            save_generate_schedule dan employeeSchedule.
ALTER TABLE `employee_schedule`
  ADD INDEX `idx_es_date_deleted` (`date`, `deleted_at`),
  ADD INDEX `idx_es_employee_date` (`employee_id`, `date`),
  ADD INDEX `idx_es_pin_date` (`employee_pin`, `date`);


-- 3. Tabel absent (~14 ribu baris di lokal)
--    idx_absent_emp_date   : join summaryAttendance (ab.employee_id + ab.date).
--    idx_absent_pin_range  : query employee_pin + BETWEEN date AND end_date
--                            pada report.php / report_export (covering index).
ALTER TABLE `absent`
  ADD INDEX `idx_absent_emp_date` (`employee_id`, `date`),
  ADD INDEX `idx_absent_pin_range` (`employee_pin`, `date`, `end_date`);


-- 4. Tabel employee (~1 ribu baris di lokal)
--    idx_employee_pin      : join e.employee_pin = a.pin dan filter by employee_pin.
ALTER TABLE `employee`
  ADD INDEX `idx_employee_pin` (`employee_pin`);


-- 5. Tabel employee_late (~110 ribu baris di lokal, sebelumnya hanya PRIMARY id)
--    idx_el_pin_date       : checkEmployeeLate (employee_pin + date) di dalam
--                            loop download_log.
ALTER TABLE `employee_late`
  ADD INDEX `idx_el_pin_date` (`employee_pin`, `date`);


-- ============================================================================
-- Query verifikasi (opsional, jalankan terpisah untuk mengecek hasil):
-- Harus menampilkan 9 baris index.
--
-- SELECT TABLE_NAME, INDEX_NAME,
--        GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS kolom
-- FROM information_schema.STATISTICS
-- WHERE TABLE_SCHEMA = DATABASE()
--   AND INDEX_NAME IN (
--     'idx_attendance_pin_date', 'idx_attendance_machine_datetime',
--     'idx_es_date_deleted', 'idx_es_employee_date', 'idx_es_pin_date',
--     'idx_absent_emp_date', 'idx_absent_pin_range',
--     'idx_employee_pin', 'idx_el_pin_date'
--   )
-- GROUP BY TABLE_NAME, INDEX_NAME
-- ORDER BY TABLE_NAME, INDEX_NAME;
-- ============================================================================
