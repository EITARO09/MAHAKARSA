<?php
session_start();
require 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$pesan_notif = '';

// 1. Proses Pengajuan Kesepakatan Baru (Menerima POST dari Modal di dashboard.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_kesepakatan'])) {
    $penerima_id      = (int) ($_POST['penerima_id'] ?? 0);
    $jenis_karsa      = $_POST['jenis_karsa'] ?? 'Karsa Riset';
    $judul_proyek     = trim($_POST['judul_proyek'] ?? '');
    $skill_ditawarkan = trim($_POST['skill_ditawarkan'] ?? '');
    $catatan          = trim($_POST['catatan'] ?? '');

    if ($penerima_id > 0 && $penerima_id !== $user_id && !empty($judul_proyek)) {
        $stmt = $pdo->prepare("INSERT INTO kolaborasi (pengirim_id, penerima_id, jenis_karsa, judul_proyek, skill_ditawarkan, catatan) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $penerima_id, $jenis_karsa, $judul_proyek, $skill_ditawarkan, $catatan]);
        header("Location: kolaborasi.php?notif=terkirim");
        exit;
    }
}

// 2. Proses Update Status (Sesuai Percabangan Flowchart: Kesepakatan Terjalin? Ya/Tidak -> Selesai)
if (isset($_GET['aksi']) && isset($_GET['id'])) {
    $kolab_id = (int) $_GET['id'];
    $aksi     = $_GET['aksi'];

    // Pastikan user yang login terlibat dalam kolaborasi ini
    $cek = $pdo->prepare("SELECT * FROM kolaborasi WHERE id = ? AND (pengirim_id = ? OR penerima_id = ?)");
    $cek->execute([$kolab_id, $user_id, $user_id]);
    $data_kolab = $cek->fetch();

    if ($data_kolab) {
        if ($aksi === 'terima' && $data_kolab['penerima_id'] == $user_id) {
            // Kesepakatan Terjalin = Ya -> Jalankan Riset / Freelance Bersama
            $pdo->prepare("UPDATE kolaborasi SET status = 'Berjalan' WHERE id = ?")->execute([$kolab_id]);
            header("Location: kolaborasi.php?notif=diterima");
            exit;
        } elseif ($aksi === 'tolak' && $data_kolab['penerima_id'] == $user_id) {
            // Kesepakatan Terjalin = Tidak -> Kembali mencari partner di Dashboard
            $pdo->prepare("UPDATE kolaborasi SET status = 'Ditolak' WHERE id = ?")->execute([$kolab_id]);
            header("Location: dashboard.php?status=kesepakatan_batal");
            exit;
        } elseif ($aksi === 'selesai' && $data_kolab['status'] === 'Berjalan') {
            // Tahap Akhir Flowchart: Selesai
            $pdo->prepare("UPDATE kolaborasi SET status = 'Selesai' WHERE id = ?")->execute([$kolab_id]);
            header("Location: kolaborasi.php?notif=selesai");
            exit;
        }
    }
}

// Ambil semua data kolaborasi yang melibatkan user ini
$sql = "SELECT k.*, 
               u_pengirim.nama AS nama_pengirim, u_pengirim.prodi AS prodi_pengirim, u_pengirim.whatsapp AS wa_pengirim,
               u_penerima.nama AS nama_penerima, u_penerima.prodi AS prodi_penerima, u_penerima.whatsapp AS wa_penerima
        FROM kolaborasi k
        JOIN users u_pengirim ON k.pengirim_id = u_pengirim.id
        JOIN users u_penerima ON k.penerima_id = u_penerima.id
        WHERE k.pengirim_id = ? OR k.penerima_id = ?
        ORDER BY k.updated_at DESC";
$stmtList = $pdo->prepare($sql);
$stmtList->execute([$user_id, $user_id]);
$daftar_kolaborasi = $stmtList->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kolaborasi - Mahakarsa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background-color: #f8fafc; }
        .navbar-mahakarsa { background-color: #9E1538; }
        .btn-brand { background-color: #9E1538; color: #fff; border: none; }
        .btn-brand:hover { background-color: #F39C00; color: #fff; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark navbar-mahakarsa shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="dashboard.php">
            <img src="assets/logo 1.png" alt="Logo" height="36" onerror="this.style.display='none'">
            <span>MAHAKARSA</span>
        </a>
        <div class="d-flex gap-2">
            <a href="dashboard.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Status Kesepakatan & Kolaborasi</h4>
            <p class="text-muted small mb-0">Kelola kesepakatan tukar skill, pantau proyek yang sedang berjalan, hingga selesai.</p>
        </div>
    </div>

    <?php if (isset($_GET['notif'])): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>
            <?php
            if ($_GET['notif'] === 'terkirim') echo "Ajakan kolaborasi berhasil dikirim! Menunggu konfirmasi kesepakatan dari partner.";
            elseif ($_GET['notif'] === 'diterima') echo "Kesepakatan terjalin! Status proyek kini aktif berjalan bersama.";
            elseif ($_GET['notif'] === 'selesai') echo "Selamat! Kolaborasi riset/freelance telah ditandai Selesai.";
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php if (count($daftar_kolaborasi) > 0): ?>
            <?php foreach ($daftar_kolaborasi as $k): ?>
                <?php
                $is_penerima   = ($k['penerima_id'] == $user_id);
                $nama_partner  = $is_penerima ? $k['nama_pengirim'] : $k['nama_penerima'];
                $prodi_partner = $is_penerima ? $k['prodi_pengirim'] : $k['prodi_penerima'];
                $wa_partner    = preg_replace('/[^0-9]/', '', $is_penerima ? ($k['wa_pengirim'] ?? '') : ($k['wa_penerima'] ?? ''));
                if (str_starts_with($wa_partner, '0')) $wa_partner = '62' . substr($wa_partner, 1);
                ?>
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm rounded-4 h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <!-- Status Badge -->
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="badge bg-secondary-subtle text-dark rounded-pill px-3 py-2">
                                    <?= htmlspecialchars($k['jenis_karsa']) ?>
                                </span>

                                <?php if ($k['status'] === 'Menunggu Kesepakatan'): ?>
                                    <span class="badge bg-warning text-dark px-3 py-2"><i class="bi bi-hourglass-split me-1"></i> Menunggu Kesepakatan</span>
                                <?php elseif ($k['status'] === 'Berjalan'): ?>
                                    <span class="badge bg-primary px-3 py-2"><i class="bi bi-rocket-takeoff me-1"></i> Sedang Berjalan</span>
                                <?php elseif ($k['status'] === 'Selesai'): ?>
                                    <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i> Selesai</span>
                                <?php else: ?>
                                    <span class="badge bg-danger px-3 py-2">Tidak Sepakat</span>
                                <?php endif; ?>
                            </div>

                            <h5 class="fw-bold mb-1"><?= htmlspecialchars($k['judul_proyek']) ?></h5>
                            <p class="text-muted small mb-3">
                                Partner: <strong><?= htmlspecialchars($nama_partner) ?></strong> (<?= htmlspecialchars($prodi_partner ?: '-') ?>)
                                • <span class="fst-italic"><?= $is_penerima ? 'Ajakan Masuk' : 'Ajakan Terkirim' ?></span>
                            </p>

                            <div class="bg-light p-3 rounded-3 mb-3 small">
                                <div class="mb-1"><strong>Tukar Skill yang Ditawarkan:</strong> <?= htmlspecialchars($k['skill_ditawarkan']) ?></div>
                                <div><strong>Catatan Kesepakatan:</strong> <?= nl2br(htmlspecialchars($k['catatan'] ?: '-')) ?></div>
                            </div>

                            <!-- Tombol Aksi Sesuai Tahap Flowchart -->
                            <div class="mt-auto pt-3 border-top d-flex flex-wrap gap-2 justify-content-between align-items-center">
                                <?php if ($k['status'] === 'Menunggu Kesepakatan' && $is_penerima): ?>
                                    <div class="d-flex gap-2">
                                        <a href="kolaborasi.php?aksi=terima&id=<?= $k['id'] ?>" class="btn btn-success btn-sm fw-semibold">
                                            <i class="bi bi-check-lg me-1"></i> Sepakat & Jalankan
                                        </a>
                                        <a href="kolaborasi.php?aksi=tolak&id=<?= $k['id'] ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Tolak ajakan kolaborasi ini?')">
                                            Tidak Sepakat
                                        </a>
                                    </div>
                                <?php elseif ($k['status'] === 'Berjalan'): ?>
                                    <div class="d-flex gap-2">
                                        <?php if ($wa_partner): ?>
                                            <a href="https://wa.me/<?= $wa_partner ?>" target="_blank" class="btn btn-outline-success btn-sm">
                                                <i class="bi bi-whatsapp me-1"></i> Koordinasi WA
                                            </a>
                                        <?php endif; ?>
                                        <a href="kolaborasi.php?aksi=selesai&id=<?= $k['id'] ?>" class="btn btn-brand btn-sm fw-semibold" onclick="return confirm('Tandai riset/freelance bersama ini sudah selesai?')">
                                            <i class="bi bi-flag-fill me-1"></i> Tandai Selesai
                                        </a>
                                    </div>
                                <?php elseif ($k['status'] === 'Selesai'): ?>
                                    <span class="text-success small fw-semibold"><i class="bi bi-award-fill me-1"></i> Kolaborasi telah selesai dilaksanakan.</span>
                                <?php elseif ($k['status'] === 'Ditolak'): ?>
                                    <span class="text-danger small">Kesepakatan tidak terjalin.</span>
                                <?php else: ?>
                                    <span class="text-muted small">Menunggu konfirmasi kesepakatan dari partner...</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12 text-center py-5">
                <i class="bi bi-people display-4 text-muted"></i>
                <h5 class="mt-3">Belum ada riwayat kesepakatan kolaborasi</h5>
                <p class="text-muted small">Cari mahasiswa di Dashboard, hubungi kontaknya, lalu ajukan kesepakatan kolaborasi.</p>
                <a href="dashboard.php" class="btn btn-brand btn-sm">Cari Partner di Dashboard</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>