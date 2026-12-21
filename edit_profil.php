<?php
session_start();
require 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$error_upload = '';

// Ambil data user saat ini
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Proses Simpan Profil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prodi          = trim($_POST['prodi'] ?? '');
    $kategori_karsa = $_POST['kategori_karsa'] ?? 'Keduanya';
    $keahlian       = trim($_POST['keahlian'] ?? '');
    $deskripsi_diri = trim($_POST['deskripsi_diri'] ?? '');
    $whatsapp       = trim($_POST['whatsapp'] ?? '');
    $linkedin       = trim($_POST['linkedin'] ?? '');

    $update = $pdo->prepare("UPDATE users SET 
        prodi = ?, kategori_karsa = ?, keahlian = ?, 
        deskripsi_diri = ?, whatsapp = ?, linkedin = ? 
        WHERE id = ?");
    $update->execute([$prodi, $kategori_karsa, $keahlian, $deskripsi_diri, $whatsapp, $linkedin, $user_id]);

    // Proses Unggah Sertifikat Pendukung (jika diisi)
    if (!empty($_FILES['file_sertifikat']['name'])) {
        if (empty(trim($_POST['nama_sertifikat'] ?? ''))) {
            $error_upload = "Judul sertifikat wajib diisi jika Anda mengunggah file.";
        } else {
            $nama_sertif = trim($_POST['nama_sertifikat']);
            $max_size    = 2 * 1024 * 1024; // 2 MB dalam bytes
            $file_size   = $_FILES['file_sertifikat']['size'];
            $file_error  = $_FILES['file_sertifikat']['error'];
            $ext         = strtolower(pathinfo($_FILES['file_sertifikat']['name'], PATHINFO_EXTENSION));
            $allowed     = ['pdf', 'jpg', 'jpeg', 'png'];

            if ($file_error !== UPLOAD_ERR_OK) {
                $error_upload = "Terjadi kesalahan saat mengunggah file. Pastikan ukuran file tidak melebihi batas server.";
            } elseif (!in_array($ext, $allowed)) {
                $error_upload = "Format file tidak didukung. Gunakan PDF, JPG, JPEG, atau PNG.";
            } elseif ($file_size > $max_size) {
                $error_upload = "Ukuran file sertifikat terlalu besar! Maksimal 2 MB.";
            } else {
                $folder = "uploads/sertifikat/";
                if (!is_dir($folder)) {
                    mkdir($folder, 0777, true);
                }
                $file_name = "sertif_" . $user_id . "_" . time() . "." . $ext;
                if (move_uploaded_file($_FILES['file_sertifikat']['tmp_name'], $folder . $file_name)) {
                    $ins = $pdo->prepare("INSERT INTO sertifikat (user_id, nama_sertifikat, file_sertifikat) VALUES (?, ?, ?)");
                    $ins->execute([$user_id, $nama_sertif, $file_name]);
                } else {
                    $error_upload = "Gagal menyimpan file sertifikat ke server.";
                }
            }
        }
    }

    if (empty($error_upload)) {
        header("Location: dashboard.php?status=sukses");
        exit;
    }

    // Refresh data user agar form menampilkan input terbaru saat terjadi error upload
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
}

// Ambil sertifikat yang sudah diunggah
$stmtSertif = $pdo->prepare("SELECT * FROM sertifikat WHERE user_id = ? ORDER BY id DESC");
$stmtSertif->execute([$user_id]);
$sertifikat_user = $stmtSertif->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profil - Mahakarsa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background-color: #f8fafc; }
        .card-header-brand { background-color: #9E1538; color: #fff; }
        .btn-brand { background-color: #9E1538; color: #fff; border: none; }
        .btn-brand:hover { background-color: #F39C00; color: #fff; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header card-header-brand py-3 rounded-top-4">
                    <h5 class="mb-0 fw-bold">Edit Profil & Keahlian Mahasiswa</h5>
                    <small>Lengkapi profil dan sertifikat pendukung untuk ditampilkan di Dashboard Mahakarsa.</small>
                </div>
                <div class="card-body p-4">
                    <?php if (!empty($error_upload)): ?>
                        <div class="alert alert-danger alert-dismissible fade show rounded-3" role="alert">
                            <i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($error_upload) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Program Studi</label>
                                <input type="text" name="prodi" class="form-control" value="<?= htmlspecialchars($user['prodi'] ?? '') ?>" placeholder="Contoh: Teknik Informatika" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Kategori Kolaborasi</label>
                                <select name="kategori_karsa" class="form-select" required>
                                    <option value="Karsa Riset" <?= ($user['kategori_karsa'] ?? '') === 'Karsa Riset' ? 'selected' : '' ?>>Karsa Riset (Riset Bersama)</option>
                                    <option value="Karsa Kerja" <?= ($user['kategori_karsa'] ?? '') === 'Karsa Kerja' ? 'selected' : '' ?>>Karsa Kerja (Freelance / Tugas)</option>
                                    <option value="Keduanya" <?= ($user['kategori_karsa'] ?? '') === 'Keduanya' ? 'selected' : '' ?>>Keduanya (Riset & Kerja)</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Keahlian / Skill (Pisahkan dengan koma)</label>
                                <input type="text" name="keahlian" class="form-control" value="<?= htmlspecialchars($user['keahlian'] ?? '') ?>" placeholder="Contoh: PHP, MySQL, Desain UI/UX, Analisis Data" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Deskripsi Diri & Kebutuhan Tukar Skill</label>
                                <textarea name="deskripsi_diri" class="form-control" rows="3" placeholder="Ceritakan skill yang Anda miliki dan kolaborasi apa yang sedang dicari..."><?= htmlspecialchars($user['deskripsi_diri'] ?? '') ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nomor WhatsApp</label>
                                <input type="text" name="whatsapp" class="form-control" value="<?= htmlspecialchars($user['whatsapp'] ?? '') ?>" placeholder="Contoh: 081234567890" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Link Profil LinkedIn (Opsional)</label>
                                <input type="url" name="linkedin" class="form-control" value="<?= htmlspecialchars($user['linkedin'] ?? '') ?>" placeholder="https://linkedin.com/in/username">
                            </div>

                            <hr class="my-3">
                            <div class="col-12">
                                <h6 class="fw-bold" style="color: #9E1538;">Unggah Sertifikat Pendukung (Opsional)</h6>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Judul Sertifikat</label>
                                <input type="text" name="nama_sertifikat" class="form-control" placeholder="Contoh: Sertifikat Kompetensi Web Developer">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">File Sertifikat (PDF / JPG / PNG, Maks. 2 MB)</label>
                                <input type="file" name="file_sertifikat" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                            </div>

                            <?php if (count($sertifikat_user) > 0): ?>
                            <div class="col-12 mt-2">
                                <small class="fw-semibold d-block mb-1">Sertifikat Tersimpan:</small>
                                <ul class="list-group">
                                    <?php foreach ($sertifikat_user as $s): ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                            <span><?= htmlspecialchars($s['nama_sertifikat']) ?></span>
                                            <a href="uploads/sertifikat/<?= htmlspecialchars($s['file_sertifikat']) ?>" target="_blank" class="badge bg-dark text-decoration-none">Lihat File</a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex justify-content-between mt-4">
                            <a href="dashboard.php" class="btn btn-outline-secondary">Kembali ke Dashboard</a>
                            <button type="submit" class="btn btn-brand px-4 fw-semibold">Simpan Profil</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>