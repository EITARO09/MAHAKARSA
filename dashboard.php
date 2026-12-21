<?php
session_start();
require 'koneksi.php';

// Proteksi halaman: jika belum login, kembalikan ke login.php
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Ambil data profil user yang sedang login
$stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmtUser->execute([$user_id]);
$current_user = $stmtUser->fetch();

// Hitung jumlah ajakan kolaborasi yang menunggu konfirmasi untuk user ini (Badge Notifikasi)
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM kolaborasi WHERE penerima_id = ? AND status = 'Menunggu Kesepakatan'");
$stmtCount->execute([$user_id]);
$jumlah_ajakan_masuk = (int) $stmtCount->fetchColumn();

// Ambil parameter Filter & Search
$filter_karsa = $_GET['karsa'] ?? 'Semua';
$keyword      = trim($_GET['q'] ?? '');

// Query Daftar Mahasiswa (ADMIN DISEMBUNYIKAN)
$sql = "SELECT * FROM users WHERE role = 'user'";
$params = [];

if ($filter_karsa === 'Karsa Riset') {
    $sql .= " AND (kategori_karsa = 'Karsa Riset' OR kategori_karsa = 'Keduanya')";
} elseif ($filter_karsa === 'Karsa Kerja') {
    $sql .= " AND (kategori_karsa = 'Karsa Kerja' OR kategori_karsa = 'Keduanya')";
}

if ($keyword !== '') {
    $sql .= " AND (nama LIKE ? OR prodi LIKE ? OR keahlian LIKE ?)";
    $likeKeyword = "%$keyword%";
    $params[] = $likeKeyword;
    $params[] = $likeKeyword;
    $params[] = $likeKeyword;
}

$sql .= " ORDER BY id DESC";
$stmtMhs = $pdo->prepare($sql);
$stmtMhs->execute($params);
$daftar_mahasiswa = $stmtMhs->fetchAll();

// SISTEM REKOMENDASI PARTNER (Skor Kecocokan)
$stmtAllUsers = $pdo->prepare("SELECT * FROM users WHERE role = 'user' AND id != ?");
$stmtAllUsers->execute([$user_id]);
$kandidat_all = $stmtAllUsers->fetchAll();

$my_skills = array_filter(array_map(function($s) {
    return strtolower(trim($s));
}, explode(',', $current_user['keahlian'] ?? '')));
$my_karsa = $current_user['kategori_karsa'] ?? 'Keduanya';
$my_prodi = strtolower(trim($current_user['prodi'] ?? ''));

$rekomendasi = [];
$stmtCekSertif = $pdo->prepare("SELECT COUNT(*) FROM sertifikat WHERE user_id = ?");

foreach ($kandidat_all as $k) {
    $skor = 0;
    $alasan = [];

    // Kecocokan Kategori Karsa (+40 poin)
    if ($k['kategori_karsa'] === $my_karsa || $k['kategori_karsa'] === 'Keduanya' || $my_karsa === 'Keduanya') {
        $skor += 40;
        $alasan[] = 'Karsa cocok';
    }

    // Irisan Keahlian (+20 poin per skill yang sama)
    $k_skills = array_filter(array_map(function($s) {
        return strtolower(trim($s));
    }, explode(',', $k['keahlian'] ?? '')));
    $skill_sama = array_intersect($my_skills, $k_skills);
    if (!empty($skill_sama)) {
        $skor += count($skill_sama) * 20;
        $alasan[] = count($skill_sama) . ' skill relevan';
    }

    // Kesamaan Program Studi (+15 poin)
    if ($my_prodi !== '' && strtolower(trim($k['prodi'] ?? '')) === $my_prodi) {
        $skor += 15;
        $alasan[] = 'Satu prodi';
    }

    // Nilai Tambah Sertifikat (+10 poin)
    $stmtCekSertif->execute([$k['id']]);
    $jml_sertif = (int) $stmtCekSertif->fetchColumn();
    if ($jml_sertif > 0) {
        $skor += 10;
        $alasan[] = 'Memiliki sertifikat';
    }

    if ($skor > 0) {
        $k['skor_rekomendasi'] = $skor;
        $k['alasan_rekomendasi'] = implode(' • ', $alasan);
        $rekomendasi[] = $k;
    }
}

// Urutkan berdasarkan skor tertinggi dan ambil 3 terbaik
usort($rekomendasi, function($a, $b) {
    return $b['skor_rekomendasi'] <=> $a['skor_rekomendasi'];
});
$rekomendasi_top = array_slice($rekomendasi, 0, 3);

// Siapkan statement untuk mengambil sertifikat per mahasiswa
$stmtSertif = $pdo->prepare("SELECT * FROM sertifikat WHERE user_id = ?");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Utama Mahakarsa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --brand-primary: #9E1538;
            --brand-accent: #F39C00;
        }
        body { font-family: 'Segoe UI', sans-serif; background-color: #f8fafc; }
        .navbar-mahakarsa { background-color: var(--brand-primary); }
        .btn-brand { background-color: var(--brand-primary); color: #fff; border: none; }
        .btn-brand:hover { background-color: var(--brand-accent); color: #fff; }
        .btn-outline-brand { border: 1px solid var(--brand-primary); color: var(--brand-primary); }
        .btn-outline-brand:hover { background-color: var(--brand-primary); color: #fff; }
        .card-mahasiswa { transition: transform 0.2s, box-shadow 0.2s; }
        .card-mahasiswa:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.08) !important; }
        .badge-skill { background-color: #fdf2f4; color: var(--brand-primary); border: 1px solid #f8d7df; font-weight: 500; }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark navbar-mahakarsa shadow-sm sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="dashboard.php">
            <img src="assets/logo 1.png" alt="Logo" height="36" onerror="this.style.display='none'">
            <span>MAHAKARSA</span>
        </a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-white small d-none d-lg-inline me-2">
                Halo, <strong><?= htmlspecialchars($_SESSION['user_nama'] ?? 'Mahasiswa') ?></strong>
            </span>
            <a href="kolaborasi.php" class="btn btn-warning btn-sm fw-semibold text-dark position-relative">
                <i class="bi bi-people-fill me-1"></i> Kolaborasi Saya
                <?php if ($jumlah_ajakan_masuk > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?= $jumlah_ajakan_masuk ?>
                    </span>
                <?php endif; ?>
            </a>
            <a href="edit_profil.php" class="btn btn-light btn-sm fw-semibold text-dark">
                <i class="bi bi-person-gear me-1"></i> Edit Profil & Sertifikat
            </a>
            <a href="logout.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-box-arrow-right"></i> Keluar
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <!-- Alert Peringatan jika Profil Belum Lengkap -->
    <?php if (empty($current_user['prodi']) || empty($current_user['keahlian'])): ?>
        <div class="alert alert-warning d-flex justify-content-between align-items-center rounded-4 shadow-sm" role="alert">
            <div>
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Profil Anda belum lengkap!</strong> Lengkapi Program Studi, Keahlian, dan Kontak agar mahasiswa lain dapat mengajak Anda berkolaborasi.
            </div>
            <a href="edit_profil.php" class="btn btn-dark btn-sm ms-3 text-nowrap">Lengkapi Sekarang</a>
        </div>
    <?php endif; ?>

    <!-- Notifikasi Status -->
    <?php if (isset($_GET['status']) && $_GET['status'] === 'sukses'): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>Profil dan data keahlian Anda berhasil disimpan ke database!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (isset($_GET['status']) && $_GET['status'] === 'kesepakatan_batal'): ?>
        <div class="alert alert-secondary alert-dismissible fade show rounded-4" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i>Ajakan kolaborasi ditolak. Silakan cari partner kolaborasi lain di bawah ini.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Header Pencarian & Filter Karsa -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">
            <div class="row align-items-center g-3">
                <div class="col-lg-5">
                    <h4 class="fw-bold mb-1" style="color: #1e293b;">Dashboard Kolaborasi Mahasiswa</h4>
                    <p class="text-muted small mb-0">Temukan partner untuk tukar skill dalam Karsa Riset maupun Karsa Kerja.</p>
                </div>
                <div class="col-lg-7">
                    <form method="GET" action="dashboard.php" class="row g-2">
                        <input type="hidden" name="karsa" value="<?= htmlspecialchars($filter_karsa) ?>">
                        <div class="col-sm-9">
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($keyword) ?>" placeholder="Cari bidang, keahlian (misal: PHP, UI/UX), atau prodi...">
                            </div>
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-brand fw-semibold">Cari</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Tombol Filter Kategori Karsa -->
            <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
                <span class="text-muted small align-self-center me-2">Filter Kategori:</span>
                <a href="dashboard.php?karsa=Semua&q=<?= urlencode($keyword) ?>" 
                   class="btn btn-sm rounded-pill <?= $filter_karsa === 'Semua' ? 'btn-dark' : 'btn-outline-secondary' ?>">
                   Semua Profil (<?= count($daftar_mahasiswa) ?>)
                </a>
                <a href="dashboard.php?karsa=Karsa+Riset&q=<?= urlencode($keyword) ?>" 
                   class="btn btn-sm rounded-pill <?= $filter_karsa === 'Karsa Riset' ? 'btn-primary' : 'btn-outline-primary' ?>">
                   <i class="bi bi-journal-bookmark me-1"></i> Karsa Riset (Riset Bersama)
                </a>
                <a href="dashboard.php?karsa=Karsa+Kerja&q=<?= urlencode($keyword) ?>" 
                   class="btn btn-sm rounded-pill <?= $filter_karsa === 'Karsa Kerja' ? 'btn-success' : 'btn-outline-success' ?>">
                   <i class="bi bi-briefcase me-1"></i> Karsa Kerja (Freelance / Tugas)
                </a>
            </div>
        </div>
    </div>

    <!-- Section Sistem Rekomendasi Partner -->
    <?php if (!empty($rekomendasi_top) && empty($keyword) && $filter_karsa === 'Semua'): ?>
    <div class="mb-4">
        <div class="d-flex align-items-center mb-3">
            <i class="bi bi-stars text-warning fs-4 me-2"></i>
            <h5 class="fw-bold mb-0">Rekomendasi Partner Untuk Anda</h5>
        </div>
        <div class="row g-3">
            <?php foreach ($rekomendasi_top as $rek): ?>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 h-100" style="border-left: 4px solid #F39C00 !important;">
                        <div class="card-body p-3 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="badge bg-warning text-dark">
                                    <i class="bi bi-lightning-fill"></i> Skor <?= $rek['skor_rekomendasi'] ?>
                                </span>
                                <small class="text-muted"><?= htmlspecialchars($rek['kategori_karsa']) ?></small>
                            </div>
                            <h6 class="fw-bold mb-1"><?= htmlspecialchars($rek['nama']) ?></h6>
                            <p class="text-muted small mb-2"><?= htmlspecialchars($rek['prodi'] ?: '-') ?></p>
                            <p class="small text-success mb-3">
                                <i class="bi bi-check2-circle me-1"></i><?= htmlspecialchars($rek['alasan_rekomendasi']) ?>
                            </p>
                            <button type="button" class="btn btn-outline-brand btn-sm mt-auto w-100"
                                    data-bs-toggle="modal" data-bs-target="#modalProfil<?= $rek['id'] ?>">
                                Lihat Profil & Kontak
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <hr class="my-4">
    <?php endif; ?>

    <!-- Grid Daftar Profil Mahasiswa -->
    <div class="row g-4">
        <?php if (count($daftar_mahasiswa) > 0): ?>
            <?php foreach ($daftar_mahasiswa as $mhs): ?>
                <?php
                // Ambil daftar sertifikat mahasiswa ini
                $stmtSertif->execute([$mhs['id']]);
                $list_sertifikat = $stmtSertif->fetchAll();

                // Ubah teks keahlian menjadi array
                $skills = array_filter(array_map('trim', explode(',', $mhs['keahlian'] ?? '')));

                // Format nomor WhatsApp & pesan otomatis
                $wa_number = preg_replace('/[^0-9]/', '', $mhs['whatsapp'] ?? '');
                if (str_starts_with($wa_number, '0')) {
                    $wa_number = '62' . substr($wa_number, 1);
                }
                $pesan_wa = urlencode("Halo {$mhs['nama']}, saya melihat profil Anda di Website Mahakarsa dan tertarik untuk berkolaborasi / tukar skill.");
                $link_wa  = "https://wa.me/{$wa_number}?text={$pesan_wa}";
                ?>

                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm rounded-4 card-mahasiswa">
                        <div class="card-body d-flex flex-column p-4">
                            <!-- Badge Kategori & Sertifikat -->
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <?php if ($mhs['kategori_karsa'] === 'Karsa Riset'): ?>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">Karsa Riset</span>
                                <?php elseif ($mhs['kategori_karsa'] === 'Karsa Kerja'): ?>
                                    <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2">Karsa Kerja</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-dark rounded-pill px-3 py-2">Riset & Kerja</span>
                                <?php endif; ?>

                                <?php if (count($list_sertifikat) > 0): ?>
                                    <span class="badge bg-light text-dark border" title="Memiliki Sertifikat Pendukung">
                                        <i class="bi bi-patch-check-fill text-warning"></i> <?= count($list_sertifikat) ?> Sertifikat
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Nama & Prodi -->
                            <h5 class="fw-bold mb-1">
                                <?= htmlspecialchars($mhs['nama']) ?>
                                <?php if ($mhs['id'] == $user_id): ?>
                                    <span class="badge bg-secondary ms-1" style="font-size: 0.7rem;">Anda</span>
                                <?php endif; ?>
                            </h5>
                            <p class="text-muted small mb-3">
                                <i class="bi bi-mortarboard me-1"></i> <?= htmlspecialchars($mhs['prodi'] ?: 'Program Studi belum diisi') ?>
                            </p>

                            <!-- Deskripsi Singkat -->
                            <p class="small text-secondary mb-3">
                                <?= htmlspecialchars(mb_strimwidth($mhs['deskripsi_diri'] ?: 'Terbuka untuk diskusi dan pertukaran keahlian antar mahasiswa.', 0, 110, '...')) ?>
                            </p>

                            <!-- Daftar Keahlian -->
                            <div class="mb-4">
                                <small class="text-muted d-block mb-1 fw-semibold">Keahlian:</small>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php if (!empty($skills)): ?>
                                        <?php foreach ($skills as $skill): ?>
                                            <span class="badge badge-skill px-2 py-1"><?= htmlspecialchars($skill) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-muted small fst-italic">Belum mencantumkan keahlian</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Tombol Lihat Detail Profil -->
                            <div class="mt-auto pt-3 border-top d-grid">
                                <button type="button" class="btn btn-outline-brand btn-sm fw-semibold" 
                                        data-bs-toggle="modal" data-bs-target="#modalProfil<?= $mhs['id'] ?>">
                                    <i class="bi bi-person-lines-fill me-1"></i> Lihat Detail Profil & Kontak
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal Detail Profil Mahasiswa (Cek Keahlian, Sertifikat, Kontak & Ajukan Kesepakatan) -->
                <div class="modal fade" id="modalProfil<?= $mhs['id'] ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-lg">
                        <div class="modal-content border-0 rounded-4">
                            <div class="modal-header bg-light rounded-top-4">
                                <div>
                                    <h5 class="modal-title fw-bold"><?= htmlspecialchars($mhs['nama']) ?></h5>
                                    <small class="text-muted"><?= htmlspecialchars($mhs['prodi'] ?: '-') ?> • <?= htmlspecialchars($mhs['kategori_karsa']) ?></small>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-4">
                                <h6 class="fw-bold">Tentang & Tujuan Kolaborasi</h6>
                                <p class="text-secondary"><?= nl2br(htmlspecialchars($mhs['deskripsi_diri'] ?: 'Belum ada deskripsi diri.')) ?></p>

                                <h6 class="fw-bold mt-3">Keahlian yang Dikuasai</h6>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <?php if (!empty($skills)): ?>
                                        <?php foreach ($skills as $skill): ?>
                                            <span class="badge badge-skill px-3 py-2"><?= htmlspecialchars($skill) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum diisi</span>
                                    <?php endif; ?>
                                </div>

                                <h6 class="fw-bold">Sertifikat Pendukung</h6>
                                <?php if (count($list_sertifikat) > 0): ?>
                                    <div class="list-group mb-3">
                                        <?php foreach ($list_sertifikat as $sertif): ?>
                                            <a href="uploads/sertifikat/<?= htmlspecialchars($sertif['file_sertifikat']) ?>" target="_blank" 
                                               class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                                <span><i class="bi bi-file-earmark-check text-success me-2"></i><?= htmlspecialchars($sertif['nama_sertifikat']) ?></span>
                                                <span class="badge bg-dark">Lihat Sertifikat</span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-muted small fst-italic mb-3">Belum ada sertifikat pendukung yang diunggah.</p>
                                <?php endif; ?>

                                <!-- Kontak Tertera (WhatsApp / LinkedIn / Email) -->
                                <div class="bg-light p-3 rounded-3 border">
                                    <h6 class="fw-bold mb-2">1. Hubungi via Kontak Tertera untuk Diskusi Awal:</h6>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php if (!empty($wa_number)): ?>
                                            <a href="<?= $link_wa ?>" target="_blank" class="btn btn-success btn-sm">
                                                <i class="bi bi-whatsapp me-1"></i> WhatsApp
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($mhs['linkedin'])): ?>
                                            <a href="<?= htmlspecialchars($mhs['linkedin']) ?>" target="_blank" class="btn btn-primary btn-sm">
                                                <i class="bi bi-linkedin me-1"></i> LinkedIn
                                            </a>
                                        <?php endif; ?>

                                        <a href="mailto:<?= htmlspecialchars($mhs['email']) ?>?subject=Kolaborasi%20Mahakarsa" class="btn btn-dark btn-sm">
                                            <i class="bi bi-envelope me-1"></i> Email (<?= htmlspecialchars($mhs['email']) ?>)
                                        </a>
                                    </div>
                                </div>

                                <!-- Form Ajukan Kesepakatan Kolaborasi (POST ke kolaborasi.php) -->
                                <?php if ($mhs['id'] != $user_id): ?>
                                <div class="mt-3 p-3 rounded-3 border" style="background-color: #fdf2f4; border-color: #f8d7df !important;">
                                    <form method="POST" action="kolaborasi.php">
                                        <h6 class="fw-bold mb-2" style="color: #9E1538;">2. Sudah Berdiskusi? Ajukan Kesepakatan Kolaborasi:</h6>
                                        <input type="hidden" name="penerima_id" value="<?= $mhs['id'] ?>">
                                        <div class="row g-2">
                                            <div class="col-md-4">
                                                <select name="jenis_karsa" class="form-select form-select-sm" required>
                                                    <option value="Karsa Riset">Karsa Riset</option>
                                                    <option value="Karsa Kerja">Karsa Kerja</option>
                                                </select>
                                            </div>
                                            <div class="col-md-8">
                                                <input type="text" name="judul_proyek" class="form-control form-control-sm" placeholder="Judul Riset / Proyek Freelance" required>
                                            </div>
                                            <div class="col-12">
                                                <input type="text" name="skill_ditawarkan" class="form-control form-control-sm" placeholder="Skill yang Anda tawarkan sebagai gantinya (misal: Olah Data / Frontend)" required>
                                            </div>
                                            <div class="col-12">
                                                <textarea name="catatan" class="form-control form-control-sm" rows="2" placeholder="Pembagian tugas atau rincian kesepakatan singkat..."></textarea>
                                            </div>
                                            <div class="col-12 d-grid mt-2">
                                                <button type="submit" name="ajukan_kesepakatan" class="btn btn-brand btn-sm fw-semibold">
                                                    <i class="bi bi-send-check me-1"></i> Ajukan Kesepakatan Kolaborasi
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12 text-center py-5">
                <i class="bi bi-search display-4 text-muted"></i>
                <h5 class="mt-3">Tidak ada mahasiswa yang cocok dengan pencarian Anda</h5>
                <a href="dashboard.php" class="btn btn-outline-brand btn-sm mt-2">Tampilkan Semua Profil</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>