-- ============================================================================
-- ROLLBACK PERFORMANCE INDEXES - HRMS
-- File: setup/rollback-performance-indexes.sql
-- Pasangan dari: setup/add-performance-indexes.sql
--
-- Fungsi:
--   Menghapus kembali ke-9 index yang dibuat oleh add-performance-indexes.sql,
--   mengembalikan struktur tabel ke kondisi sebelumnya.
--
-- Keamanan:
--   - HANYA menghapus index (struktur pencarian). TIDAK menghapus atau mengubah
--     baris data apa pun (berbeda dengan DROP COLUMN atau DROP TABLE).
--   - Pastikan database HRMS yang benar sudah dipilih sebelum dijalankan.
--
-- Cara menjalankan lewat phpMyAdmin:
--   1. Pilih database HRMS di panel kiri.
--   2. Buka tab SQL, paste isi file ini, lalu klik Go / Kirim.
--   3. Jalankan saat aplikasi sedang sepi dan tunggu sampai selesai.
-- ============================================================================


ALTER TABLE `attendance`
  DROP INDEX `idx_attendance_pin_date`,
  DROP INDEX `idx_attendance_machine_datetime`;


ALTER TABLE `employee_schedule`
  DROP INDEX `idx_es_date_deleted`,
  DROP INDEX `idx_es_employee_date`,
  DROP INDEX `idx_es_pin_date`;


ALTER TABLE `absent`
  DROP INDEX `idx_absent_emp_date`,
  DROP INDEX `idx_absent_pin_range`;


ALTER TABLE `employee`
  DROP INDEX `idx_employee_pin`;


ALTER TABLE `employee_late`
  DROP INDEX `idx_el_pin_date`;


-- ============================================================================
-- Query verifikasi (opsional):
-- Setelah rollback berhasil, query di bawah harus menghasilkan 0 baris.
--
-- SELECT TABLE_NAME, INDEX_NAME
-- FROM information_schema.STATISTICS
-- WHERE TABLE_SCHEMA = DATABASE()
--   AND INDEX_NAME IN (
--     'idx_attendance_pin_date', 'idx_attendance_machine_datetime',
--     'idx_es_date_deleted', 'idx_es_employee_date', 'idx_es_pin_date',
--     'idx_absent_emp_date', 'idx_absent_pin_range',
--     'idx_employee_pin', 'idx_el_pin_date'
--   )
-- GROUP BY TABLE_NAME, INDEX_NAME;
-- ============================================================================
