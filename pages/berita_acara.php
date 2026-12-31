<?php
/** @var mysqli $koneksi */
/** @var string $jenis_ba_page */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/berita_acara_helper.php';
require_once __DIR__ . '/../config/edoc_helper.php';

ensure_berita_acara_ready($koneksi);
ensure_edoc_ready($koneksi);

$jenis_ba_page = $jenis_ba_page ?? 'sikep_hadir';
$is_admin = (($_SESSION['role'] ?? '') === 'admin');
$id_login = (int)($_SESSION['id_user'] ?? 0);

$meta_map = [
    'sikep_hadir' => [
        'title' => 'Berita Acara SIKEP Hadir',
        'short' => 'BA SIKEP Hadir',
        'page'  => 'ba_sikep_hadir',
        'icon'  => 'fa-sign-in-alt',
        'desc'  => 'Surat Keterangan lupa mengisi presensi hadir SIKEP (berdasarkan data Facescan hadir).',
        'print' => 'pages/cetak_ba_sikep.php',
        'jam_label' => 'Jam Facescan Hadir',
        'jam_default' => '07:45'
    ],
    'sikep_pulang' => [
        'title' => 'Berita Acara SIKEP Pulang',
        'short' => 'BA SIKEP Pulang',
        'page'  => 'ba_sikep_pulang',
        'icon'  => 'fa-sign-out-alt',
        'desc'  => 'Surat Keterangan lupa mengisi presensi pulang SIKEP (berdasarkan data Facescan pulang).',
        'print' => 'pages/cetak_ba_sikep.php',
        'jam_label' => 'Jam Facescan Pulang',
        'jam_default' => '16:30'
    ],
    'jeep' => [
        'title' => 'Berita Acara JEEP',
        'short' => 'BA JEEP',
        'page'  => 'ba_jeep',
        'icon'  => 'fa-mobile-alt',
        'desc'  => 'Berita Acara kendala presensi aplikasi Jogja Electronic Excellent Presence (JEEP).',
        'print' => 'pages/cetak_ba_jeep.php',
        'jam_label' => 'Jam Presensi',
        'jam_default' => '07:45'
    ]
];
$meta = $meta_map[$jenis_ba_page] ?? $meta_map['sikep_hadir'];
$current_page = $meta['page'];

// Prefill dari URL (misal dibuka dari Automasi Presensi)
$prefill_nip  = trim($_GET['nip'] ?? '');
$prefill_nama = trim($_GET['nama'] ?? '');
$prefill_tgl  = trim($_GET['tgl'] ?? date('Y-m-d'));
$prefill_jam  = trim($_GET['jam'] ?? $meta['jam_default']);
$prefill_uid  = 0;

if ($is_admin && !empty($prefill_nip)) {
    $nipClean = mysqli_real_escape_string($koneksi, preg_replace('/[^0-9A-Za-z]/', '', $prefill_nip));
    $qPref = mysqli_query($koneksi, "SELECT id_user, nama_lengkap FROM users WHERE REPLACE(REPLACE(nip, ' ', ''), '-', '') = '$nipClean' LIMIT 1");
    if ($qPref && $rP = mysqli_fetch_assoc($qPref)) {
        $prefill_uid  = (int)$rP['id_user'];
        $prefill_nama = $rP['nama_lengkap'];
    }
}

// ==========================================
// PROSES SIMPAN BERITA ACARA BARU
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_ba'])) {
    $id_user   = $is_admin ? (int)($_POST['id_user_pemohon'] ?? 0) : $id_login;
    $id_atasan = !empty($_POST['id_atasan']) ? (int)$_POST['id_atasan'] : 'NULL';
    $id_petugas = !empty($_POST['id_petugas']) ? (int)$_POST['id_petugas'] : 'NULL';
    $tgl_ba    = mysqli_real_escape_string($koneksi, trim($_POST['tgl_ba'] ?? date('Y-m-d')));
    $jam_pres  = mysqli_real_escape_string($koneksi, trim($_POST['jam_presensi'] ?? ''));

    $ket_jeep  = 'NULL';
    $alasan    = 'NULL';
    $alasan_ln = 'NULL';

    if ($jenis_ba_page === 'jeep') {
        $kj_raw = trim($_POST['keterangan_jeep'] ?? '');
        if (!in_array($kj_raw, ['Dapat', 'Tidak dapat'], true)) {
            $kj_raw = 'Tidak dapat';
        }
        $ket_jeep = "'" . mysqli_real_escape_string($koneksi, $kj_raw) . "'";

        $al_raw = trim($_POST['alasan_jeep'] ?? '');
        $alasan = "'" . mysqli_real_escape_string($koneksi, $al_raw) . "'";

        if (strtolower($al_raw) === 'lainnya') {
            $al_ln_raw = trim($_POST['alasan_lainnya'] ?? '');
            $alasan_ln = "'" . mysqli_real_escape_string($koneksi, $al_ln_raw) . "'";
        }
    }

    if ($id_user <= 0) {
        $_SESSION['swal'] = [
            'icon' => 'warning',
            'title' => 'Data Belum Lengkap',
            'text' => 'Harap pilih pegawai dari daftar.'
        ];
    } else {
        $sql_ins = "INSERT INTO tbl_berita_acara 
                        (jenis_ba, id_user, id_atasan, id_petugas, tgl_ba, jam_presensi, keterangan_jeep, alasan, alasan_lainnya, status_upload, created_by)
                    VALUES 
                        ('$jenis_ba_page', $id_user, $id_atasan, $id_petugas, '$tgl_ba', '$jam_pres', $ket_jeep, $alasan, $alasan_ln, 'belum', $id_login)";
        if (mysqli_query($koneksi, $sql_ins)) {
            $_SESSION['swal'] = [
                'icon' => 'success',
                'title' => 'Berita Acara Dibuat!',
                'text' => $meta['short'] . ' berhasil disimpan dengan status Belum Diupload. Silakan cetak lalu upload dokumennya.'
            ];
        } else {
            $_SESSION['swal'] = [
                'icon' => 'error',
                'title' => 'Gagal Menyimpan',
                'text' => 'Terjadi kesalahan: ' . mysqli_error($koneksi)
            ];
        }
    }
    echo "<script>window.location.href='index.php?page=" . $current_page . "';</script>";
    exit();
}

// ==========================================
// PROSES UPLOAD DOKUMEN BA KE E-DOC
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_ba_edoc'])) {
    $id_ba      = (int)($_POST['id_ba'] ?? 0);
    $id_user_ba = (int)($_POST['id_user_ba'] ?? 0);
    $tgl_dok    = trim($_POST['tgl_dokumen'] ?? date('Y-m-d'));
    $nomor_srt  = trim($_POST['nomor_surat'] ?? '');
    $ket_dok    = trim($_POST['keterangan_upload'] ?? '');
    $nama_dok   = $meta['short'] . ' - ' . trim($_POST['nama_pegawai_ba'] ?? 'Pegawai') . ' (' . date('d-m-Y', strtotime($tgl_dok)) . ')';

    $res = upload_file_ke_edoc(
        $koneksi,
        'ba_sikep',
        $id_user_ba,
        $nomor_srt,
        $nama_dok,
        $tgl_dok,
        $_FILES['file_ba'] ?? null,
        $ket_dok ?: ($meta['short'] . ' ID #' . $id_ba),
        $id_ba,
        $id_login
    );

    if ($res['status']) {
        $id_edoc_new = (int)$res['id_edoc'];
        mysqli_query($koneksi, "UPDATE tbl_berita_acara SET status_upload='sudah', id_edoc=$id_edoc_new WHERE id_ba=$id_ba");
        $_SESSION['swal'] = [
            'icon' => 'success',
            'title' => 'Upload Berhasil!',
            'text' => 'Dokumen ' . $meta['short'] . ' berhasil diunggah dan status berubah menjadi Sudah Diupload.'
        ];
    } else {
        $_SESSION['swal'] = [
            'icon' => 'error',
            'title' => 'Gagal Upload',
            'text' => $res['pesan']
        ];
    }
    echo "<script>window.location.href='index.php?page=" . $current_page . "';</script>";
    exit();
}

// ==========================================
// PROSES HAPUS BERITA ACARA
// ==========================================
if (isset($_GET['hapus_ba']) && (int)$_GET['hapus_ba'] > 0) {
    $id_hapus = (int)$_GET['hapus_ba'];
    $where_owner = $is_admin ? "" : " AND id_user = $id_login";
    mysqli_query($koneksi, "DELETE FROM tbl_berita_acara WHERE id_ba = $id_hapus $where_owner");
    $_SESSION['swal'] = [
        'icon' => 'success',
        'title' => 'Dihapus!',
        'text' => 'Data ' . $meta['short'] . ' berhasil dihapus.'
    ];
    echo "<script>window.location.href='index.php?page=" . $current_page . "';</script>";
    exit();
}

// Query daftar BA
$where_sql = "b.jenis_ba = '$jenis_ba_page'";
if (!$is_admin) {
    $where_sql .= " AND b.id_user = $id_login";
}
$keyword = trim($_GET['cari'] ?? '');
if ($keyword !== '') {
    $kw_esc = mysqli_real_escape_string($koneksi, $keyword);
    $where_sql .= " AND (u.nama_lengkap LIKE '%$kw_esc%' OR u.nip LIKE '%$kw_esc%' OR b.tgl_ba LIKE '%$kw_esc%' OR b.alasan LIKE '%$kw_esc%')";
}

$sql_list = "SELECT b.*,
                    u.nama_lengkap AS nama_pemohon, u.nip AS nip_pemohon, u.jabatan AS jab_pemohon,
                    a.nama_lengkap AS nama_atasan,
                    e.file_dokumen
             FROM tbl_berita_acara b
             JOIN users u ON b.id_user = u.id_user
             LEFT JOIN users a ON b.id_atasan = a.id_user
             LEFT JOIN tbl_edoc e ON b.id_edoc = e.id_edoc
             WHERE $where_sql
             ORDER BY b.id_ba DESC";
$q_list = mysqli_query($koneksi, $sql_list);

// Ambil default petugas presensi
$defPetugas = ba_default_petugas($koneksi);
$hariIni = ba_tgl_indo(date('Y-m-d'));
?>

<style>
    :root { --pn-green: #004d00; --pn-dark-green: #003300; --pn-gold: #F9A825; }
    .page-header-title {
        border-left: 5px solid var(--pn-gold);
        padding-left: 15px;
        color: var(--pn-green);
        font-weight: 700;
        font-size: 1.55rem;
    }
    .card-header-pn {
        background-color: var(--pn-green);
        color: #fff;
        border-bottom: 4px solid var(--pn-gold);
        padding: 14px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-radius: 10px 10px 0 0;
    }
    .card-clean { border: none; border-radius: 12px; box-shadow: 0 4px 18px rgba(0,0,0,0.06); overflow: hidden; }
    .form-label-pn { font-size: 0.85rem; font-weight: 600; color: var(--pn-green); margin-bottom: 6px; display: block; }
    .btn-pn-solid {
        background: linear-gradient(45deg, var(--pn-green), var(--pn-dark-green));
        color: #fff; border: none; font-weight: 600; padding: 11px 18px; border-radius: 8px;
    }
    .btn-pn-solid:hover { color: var(--pn-gold); }
    .table-pn-head { background-color: var(--pn-green); color: #fff; }
    .table-pn-head th { border-bottom: 3px solid var(--pn-gold) !important; font-size: 0.8rem; text-transform: uppercase; vertical-align: middle; text-align: center; }
    .btn-circle-action { width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; border: none; cursor: pointer; margin: 0 2px; transition: .2s; }
    .btn-print { background: #e3f2fd; color: #0d47a1; }
    .btn-upload { background: #e0f2f1; color: #00695c; }
    .btn-del { background: #ffebee; color: #c62828; }
    .btn-circle-action:hover { transform: scale(1.1); }
    .badge-belum { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; font-weight: 700; font-size: 0.72rem; padding: 4px 9px; border-radius: 50px; }
    .badge-sudah { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; font-weight: 700; font-size: 0.72rem; padding: 4px 9px; border-radius: 50px; }
</style>

<div class="container-fluid mb-5 mt-4">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="page-header-title mb-1"><i class="fas <?= $meta['icon'] ?> mr-2 text-warning"></i><?= htmlspecialchars($meta['title']) ?></h1>
            <small class="text-muted ml-3"><?= htmlspecialchars($meta['desc']) ?></small>
        </div>
        <div class="bg-white py-2 px-3 rounded shadow-sm" style="border-left: 4px solid var(--pn-gold);">
            <span class="small font-weight-bold" style="color: var(--pn-green);">
                <i class="far fa-calendar-alt mr-2"></i><?= $hariIni ?>
            </span>
        </div>
    </div>

    <div class="row">
        <!-- FORM INPUT BA -->
        <div class="col-lg-5 mb-4">
            <div class="card card-clean">
                <div class="card-header-pn">
                    <div class="font-weight-bold"><i class="fas fa-plus-circle mr-2"></i> Buat <?= htmlspecialchars($meta['short']) ?></div>
                </div>
                <div class="card-body p-4">
                    <form action="index.php?page=<?= $current_page ?>" method="POST" autocomplete="off">
                        <?php if ($is_admin): ?>
                            <div class="form-group">
                                <label class="form-label-pn">Nama Pegawai <span class="text-danger">*</span></label>
                                <input class="form-control" list="list_pegawai_ba" id="input_pegawai_ba" placeholder="Cari nama pegawai..." value="<?= htmlspecialchars($prefill_nama) ?>" required>
                                <datalist id="list_pegawai_ba">
                                    <?php
                                    $q_all = mysqli_query($koneksi, "SELECT id_user, nama_lengkap, nip FROM users ORDER BY nama_lengkap ASC");
                                    while ($p = mysqli_fetch_assoc($q_all)) {
                                        echo '<option data-id="' . (int)$p['id_user'] . '" value="' . htmlspecialchars($p['nama_lengkap']) . '">';
                                    }
                                    ?>
                                </datalist>
                                <input type="hidden" name="id_user_pemohon" id="id_user_ba_hidden" value="<?= $prefill_uid > 0 ? $prefill_uid : '' ?>">
                            </div>
                        <?php else: ?>
                            <input type="hidden" name="id_user_pemohon" value="<?= $id_login ?>">
                            <div class="p-2 px-3 mb-3 rounded" style="background:#f0fdf4; border:1px solid #bbf7d0;">
                                <small class="text-muted d-block">Pegawai Pembuat:</small>
                                <div class="font-weight-bold text-dark"><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? '-') ?></div>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label class="form-label-pn">Atasan Langsung <span class="text-danger">*</span></label>
                            <select name="id_atasan" class="form-control" required>
                                <option value="">-- Pilih Atasan Langsung --</option>
                                <?php
                                $q_at = mysqli_query($koneksi, "SELECT id_user, nama_lengkap, jabatan FROM users WHERE is_atasan='1' ORDER BY nama_lengkap ASC");
                                while ($at = mysqli_fetch_assoc($q_at)) {
                                    echo '<option value="' . (int)$at['id_user'] . '">' . htmlspecialchars($at['nama_lengkap']) . ' (' . htmlspecialchars($at['jabatan']) . ')</option>';
                                }
                                ?>
                            </select>
                        </div>

                        <?php if ($jenis_ba_page !== 'jeep'): ?>
                            <div class="form-group">
                                <label class="form-label-pn">Petugas Presensi</label>
                                <select name="id_petugas" class="form-control">
                                    <?php if ($defPetugas['id_user'] > 0): ?>
                                        <option value="<?= (int)$defPetugas['id_user'] ?>" selected><?= htmlspecialchars($defPetugas['nama_lengkap']) ?> (Default)</option>
                                    <?php else: ?>
                                        <option value="" selected><?= htmlspecialchars($defPetugas['nama_lengkap']) ?> (Default)</option>
                                    <?php endif; ?>
                                    <?php
                                    $q_pt = mysqli_query($koneksi, "SELECT id_user, nama_lengkap, jabatan FROM users ORDER BY nama_lengkap ASC");
                                    while ($pt = mysqli_fetch_assoc($q_pt)) {
                                        if ((int)$pt['id_user'] === (int)$defPetugas['id_user']) continue;
                                        echo '<option value="' . (int)$pt['id_user'] . '">' . htmlspecialchars($pt['nama_lengkap']) . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label class="form-label-pn">Tanggal Presensi <span class="text-danger">*</span></label>
                                <input type="date" name="tgl_ba" class="form-control" value="<?= htmlspecialchars($prefill_tgl) ?>" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="form-label-pn"><?= htmlspecialchars($meta['jam_label']) ?> <span class="text-danger">*</span></label>
                                <input type="time" name="jam_presensi" class="form-control" value="<?= htmlspecialchars(substr($prefill_jam, 0, 5)) ?>" required>
                            </div>
                        </div>

                        <?php if ($jenis_ba_page === 'jeep'): ?>
                            <div class="form-group">
                                <label class="form-label-pn">Keterangan <span class="text-danger">*</span></label>
                                <select name="keterangan_jeep" class="form-control font-weight-bold" required>
                                    <option value="Dapat">Dapat</option>
                                    <option value="Tidak dapat" selected>Tidak dapat</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label-pn">Alasan <span class="text-danger">*</span></label>
                                <select name="alasan_jeep" id="alasan_jeep_select" class="form-control" required onchange="toggleAlasanLainnya()">
                                    <option value="HP rusak">HP rusak</option>
                                    <option value="Terkendala jaringan">Terkendala jaringan</option>
                                    <option value="Lainnya">Lainnya (Isi Sendiri)</option>
                                </select>
                            </div>

                            <div class="form-group" id="box_alasan_lainnya" style="display: none;">
                                <label class="form-label-pn">Sebutkan Alasan Lainnya <span class="text-danger">*</span></label>
                                <input type="text" name="alasan_lainnya" id="input_alasan_lainnya" class="form-control" placeholder="Tuliskan alasan lainnya...">
                            </div>
                        <?php endif; ?>

                        <button type="submit" name="simpan_ba" class="btn btn-pn-solid btn-block mt-3">
                            <i class="fas fa-save mr-2"></i> Simpan <?= htmlspecialchars($meta['short']) ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- TABEL RIWAYAT BA -->
        <div class="col-lg-7">
            <div class="card card-clean">
                <div class="card-header-pn">
                    <div class="font-weight-bold"><i class="fas fa-history mr-2"></i> Riwayat <?= htmlspecialchars($meta['short']) ?></div>
                    <form method="GET" action="index.php" class="d-flex align-items-center mb-0">
                        <input type="hidden" name="page" value="<?= $current_page ?>">
                        <input type="text" name="cari" class="form-control form-control-sm" style="height: 32px; border-radius: 20px; width: 190px;" placeholder="Cari nama / NIP / tgl..." value="<?= htmlspecialchars($keyword) ?>">
                    </form>
                </div>
                <div class="card-body">
                    <div class="alert alert-warning py-2 px-3 small mb-3" style="border-left: 4px solid #F9A825;">
                        <i class="fas fa-info-circle mr-1"></i> Setelah membuat <b><?= htmlspecialchars($meta['short']) ?></b>, silakan klik ikon <b>Cetak</b> untuk mencetak surat (terisi otomatis), lalu klik ikon <b>Upload</b> agar status berubah menjadi <b>Sudah Diupload</b>.
                    </div>

                    <?php if (!$q_list || mysqli_num_rows($q_list) === 0): ?>
                        <div class="text-center text-muted py-4 border rounded">
                            <i class="fas fa-folder-open fa-2x mb-2"></i>
                            <div class="small">Belum ada data <?= htmlspecialchars($meta['short']) ?>.</div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover table-sm mb-0">
                                <thead class="table-pn-head">
                                    <tr>
                                        <th width="5%">No</th>
                                        <th>Pegawai</th>
                                        <th>Tanggal & Jam</th>
                                        <?php if ($jenis_ba_page === 'jeep'): ?>
                                            <th>Ket. / Alasan</th>
                                        <?php endif; ?>
                                        <th>Status Upload</th>
                                        <th width="18%">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = 1; while ($r = mysqli_fetch_assoc($q_list)): ?>
                                        <tr>
                                            <td class="text-center align-middle font-weight-bold"><?= $no++ ?></td>
                                            <td class="align-middle">
                                                <div class="font-weight-bold text-dark" style="font-size: 0.85rem;"><?= htmlspecialchars($r['nama_pemohon']) ?></div>
                                                <small class="text-muted">NIP. <?= htmlspecialchars($r['nip_pemohon']) ?></small>
                                            </td>
                                            <td class="align-middle text-center">
                                                <div class="font-weight-bold text-primary" style="font-size: 0.82rem;"><?= date('d/m/Y', strtotime($r['tgl_ba'])) ?></div>
                                                <small class="text-dark"><?= htmlspecialchars(substr($r['jam_presensi'] ?? '-', 0, 5)) ?> WIB</small>
                                            </td>
                                            <?php if ($jenis_ba_page === 'jeep'): ?>
                                                <td class="align-middle" style="font-size: 0.8rem;">
                                                    <span class="badge <?= ($r['keterangan_jeep'] === 'Dapat') ? 'badge-success' : 'badge-danger' ?>"><?= htmlspecialchars($r['keterangan_jeep'] ?? '-') ?></span>
                                                    <div class="text-muted mt-1">
                                                        <?php
                                                        $alText = $r['alasan'] ?? '-';
                                                        if (strtolower($alText) === 'lainnya' && !empty($r['alasan_lainnya'])) {
                                                            $alText = $r['alasan_lainnya'];
                                                        }
                                                        echo htmlspecialchars($alText);
                                                        ?>
                                                    </div>
                                                </td>
                                            <?php endif; ?>
                                            <td class="align-middle text-center">
                                                <?php if ($r['status_upload'] === 'sudah' && !empty($r['file_dokumen'])): ?>
                                                    <span class="badge-sudah"><i class="fas fa-check-circle mr-1"></i>Sudah Diupload</span>
                                                    <div class="mt-1">
                                                        <a href="uploads/edoc/<?= urlencode($r['file_dokumen']) ?>" target="_blank" class="small font-weight-bold text-success"><u>Lihat File</u></a>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge-belum"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Diupload</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="align-middle text-center">
                                                <div class="d-flex justify-content-center align-items-center">
                                                    <a href="<?= $meta['print'] ?>?id=<?= (int)$r['id_ba'] ?>" target="_blank" class="btn-circle-action btn-print" title="Cetak <?= htmlspecialchars($meta['short']) ?>">
                                                        <i class="fas fa-print fa-sm"></i>
                                                    </a>
                                                    <button type="button" class="btn-circle-action btn-upload"
                                                            title="Upload Dokumen <?= htmlspecialchars($meta['short']) ?>"
                                                            onclick="bukaModalUploadBA(<?= (int)$r['id_ba'] ?>, <?= (int)$r['id_user'] ?>, '<?= htmlspecialchars(addslashes($r['nama_pemohon'])) ?>', '<?= htmlspecialchars($r['tgl_ba']) ?>')">
                                                        <i class="fas fa-cloud-upload-alt fa-sm"></i>
                                                    </button>
                                                    <a href="index.php?page=<?= $current_page ?>&hapus_ba=<?= (int)$r['id_ba'] ?>"
                                                       onclick="return confirm('Yakin ingin menghapus data ini?')"
                                                       class="btn-circle-action btn-del" title="Hapus">
                                                        <i class="fas fa-trash fa-sm"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL UPLOAD BA -->
<div class="modal fade" id="modalUploadBA" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #004d00 0%, #003300 100%); border-bottom: 3px solid #F9A825;">
                <h5 class="modal-title font-weight-bold"><i class="fas fa-cloud-upload-alt mr-2 text-warning"></i> Upload <?= htmlspecialchars($meta['short']) ?></h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form action="index.php?page=<?= $current_page ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="upload_ba_edoc" value="1">
                <input type="hidden" name="id_ba" id="up_ba_id">
                <input type="hidden" name="id_user_ba" id="up_ba_uid">
                <input type="hidden" name="nama_pegawai_ba" id="up_ba_nama_input">
                <input type="hidden" name="tgl_dokumen" id="up_ba_tgl">
                <div class="modal-body p-4">
                    <div class="p-2 px-3 bg-light rounded border mb-3">
                        <small class="text-muted d-block">Pegawai:</small>
                        <div class="font-weight-bold text-dark" id="up_ba_nama_text">-</div>
                        <small class="text-success font-weight-bold" id="up_ba_tgl_text">-</small>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Nomor Surat (Opsional)</label>
                        <input type="text" name="nomor_surat" class="form-control" placeholder="Contoh: BA.W13.U1/Presensi/<?= date('m/Y') ?>">
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Pilih File Scan BA <span class="text-danger">*</span></label>
                        <input type="file" name="file_ba" class="form-control-file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                        <small class="text-muted">PDF, JPG, PNG, DOC, DOCX (maks 10 MB).</small>
                    </div>
                    <div class="form-group mb-0">
                        <label class="font-weight-bold small">Keterangan (Opsional)</label>
                        <textarea name="keterangan_upload" class="form-control" rows="2" placeholder="Catatan tambahan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm font-weight-bold"><i class="fas fa-upload mr-1"></i> Upload & Arsipkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleAlasanLainnya() {
    var sel = document.getElementById('alasan_jeep_select');
    var box = document.getElementById('box_alasan_lainnya');
    var inp = document.getElementById('input_alasan_lainnya');
    if (!sel || !box || !inp) return;
    if (sel.value === 'Lainnya') {
        box.style.display = 'block';
        inp.setAttribute('required', 'required');
    } else {
        box.style.display = 'none';
        inp.removeAttribute('required');
        inp.value = '';
    }
}

function bukaModalUploadBA(id, uid, nama, tgl) {
    document.getElementById('up_ba_id').value = id;
    document.getElementById('up_ba_uid').value = uid;
    document.getElementById('up_ba_nama_input').value = nama;
    document.getElementById('up_ba_tgl').value = tgl;
    document.getElementById('up_ba_nama_text').textContent = nama;
    document.getElementById('up_ba_tgl_text').textContent = 'Tanggal: ' + tgl;
    $('#modalUploadBA').modal('show');
}

document.addEventListener('DOMContentLoaded', function() {
    var inputPeg = document.getElementById('input_pegawai_ba');
    var hiddenPeg = document.getElementById('id_user_ba_hidden');
    if (inputPeg && hiddenPeg) {
        inputPeg.addEventListener('input', function() {
            var val = this.value;
            var opts = document.querySelectorAll('#list_pegawai_ba option');
            hiddenPeg.value = '';
            for (var i = 0; i < opts.length; i++) {
                if (opts[i].value === val) {
                    hiddenPeg.value = opts[i].getAttribute('data-id');
                    break;
                }
            }
        });
    }
});
</script>
