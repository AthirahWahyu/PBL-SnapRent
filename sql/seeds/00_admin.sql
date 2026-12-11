-- =====================================================================
-- SnapRent - 00_admin.sql [REVISI v2]
-- Seed akun default administrator
-- =====================================================================

-- Default Akun:
-- Username : admin
-- Password : admin (di-hash dengan BCRYPT / password_hash)

INSERT INTO admin (username, password_hash, nama_lengkap)
VALUES (
    'admin',
    '$2y$10$retcbQ56evAI9uVbar.P0uq1d73sBPnPiFI/1T/h.RPl3wb8tm/LG',
    'Administrator'
)
ON CONFLICT (username) DO UPDATE SET password_hash = EXCLUDED.password_hash;
