CREATE DATABASE IF NOT EXISTS db_aplikasi;
USE db_aplikasi;

-- 1. Tambahkan kolom profil kolaborasi ke tabel users Anda yang sudah ada
ALTER TABLE users 
ADD COLUMN prodi VARCHAR(100) DEFAULT NULL,
ADD COLUMN kategori_karsa ENUM('Karsa Riset', 'Karsa Kerja', 'Keduanya') DEFAULT 'Keduanya',
ADD COLUMN keahlian VARCHAR(255) DEFAULT NULL,
ADD COLUMN deskripsi_diri TEXT DEFAULT NULL,
ADD COLUMN whatsapp VARCHAR(20) DEFAULT NULL,
ADD COLUMN linkedin VARCHAR(255) DEFAULT NULL;

-- 2. Buat tabel sertifikat pendukung (Sesuai flowchart: Unggah Sertifikat?)
CREATE TABLE IF NOT EXISTS sertifikat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    nama_sertifikat VARCHAR(150) NOT NULL,
    file_sertifikat VARCHAR(255) NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);