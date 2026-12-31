<?php
/**
 * Modul Automasi Presensi & Cross-Check Cuti SI-APIC
 * Pengadilan Negeri Yogyakarta Kelas I A
 * 
 * Rekonsiliasi Otomatis Data Presensi SIKEP, Mesin Face Recognition, 
 * dan Validitas Cuti SI-APIC dengan Output 4 Kolom Sederhana & Terintegrasi e-Doc.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** @var mysqli $koneksi */
if (!isset($koneksi)) {
    require_once __DIR__ . '/../../config/database.php';
}
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/edoc_helper.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

// =========================================================================
// 1. HELPER FUNCTIONS (Didefinisikan di awal agar selalu tersedia)
// =========================================================================
if (!function_exists('clean_nip')) {
    function clean_nip($nip) {
        if (!$nip) return '';
        return preg_replace('/[^0-9A-Za-z]/', '', (string)$nip);
    }
}

if (!function_exists('normalize_date')) {
    function normalize_date($rawDate) {
        if (empty($rawDate)) return '';
        $rawDate = trim((string)$rawDate);

        if (is_numeric($rawDate) && $rawDate > 25000 && $rawDate < 60000) {
            try {
                return ExcelDate::excelToDateTimeObject($rawDate)->format('Y-m-d');
            } catch (\Exception $e) {}
        }

        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $rawDate, $matches)) {
            return sprintf('%04d-%02d-%02d', $matches[3], $matches[2], $matches[1]);
        }

        if (preg_match('/^(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})/', $rawDate, $matches)) {
            return sprintf('%04d-%02d-%02d', $matches[1], $matches[2], $matches[3]);
        }

        $time = strtotime($rawDate);
        if ($time !== false && $time > 0) {
            return date('Y-m-d', $time);
        }

        return $rawDate;
    }
}

// Helper: Jadwal Jam Kerja Resmi (Senin 07:00, Selasa-Jumat 08:00, Pulang 16:30)
if (!function_exists('get_jadwal_presensi')) {
    function get_jadwal_presensi($tanggal) {
        $dow = !empty($tanggal) ? (int)date('N', strtotime($tanggal)) : 2; // 1=Senin .. 7=Minggu
        $jamMasuk  = ($dow === 1) ? '07:00:00' : '08:00:00';
        $jamPulang = '16:30:00';
        $hariLabel = ($dow === 1) ? 'Senin' : (['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][$dow] ?? 'Hari Kerja');
        return [
            'hari'              => $hariLabel,
            'jam_masuk_batas'   => $jamMasuk,
            'jam_masuk_label'   => substr($jamMasuk, 0, 5),
            'jam_pulang_batas'  => $jamPulang,
            'jam_pulang_label'  => substr($jamPulang, 0, 5)
        ];
    }
}

// Helper: Cek Pulang Awal (Sebelum 16:30 WIB)
if (!function_exists('hitung_pulang_awal')) {
    function hitung_pulang_awal($jamPulang, $jamBatas = '16:30:00') {
        if (empty($jamPulang) || $jamPulang === '-' || !preg_match('/\d{1,2}:\d{2}/', $jamPulang)) {
            return [
                'status' => 'kosong',
                'menit'  => 0,
                'label'  => 'Jam Pulang Tidak Tercatat',
                'jam'    => '-'
            ];
        }
        $parts = explode(':', trim($jamPulang));
        $jamH = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
        $jamM = str_pad($parts[1] ?? '00', 2, '0', STR_PAD_LEFT);
        $jamS = str_pad($parts[2] ?? '00', 2, '0', STR_PAD_LEFT);
        $jamNormalized = "{$jamH}:{$jamM}:{$jamS}";
        $displayJam = "{$jamH}:{$jamM}";

        $timePulang = strtotime($jamNormalized);
        $timeBatas  = strtotime($jamBatas);

        if ($timePulang < $timeBatas) {
            $menit = (int)ceil(($timeBatas - $timePulang) / 60);
            return [
                'status' => 'awal',
                'menit'  => $menit,
                'label'  => "Pulang Awal {$menit} Menit",
                'jam'    => $displayJam
            ];
        }
        return [
            'status' => 'sesuai',
            'menit'  => 0,
            'label'  => 'Sesuai Jadwal',
            'jam'    => $displayJam
        ];
    }
}

// Helper: Cek Keterlambatan Masuk Berdasarkan Jadwal Hari (Senin 07:00, Sel-Jum 08:00)
if (!function_exists('hitung_keterlambatan')) {
    function hitung_keterlambatan($jamMasuk, $jamBatas = '08:00:00') {
        if (empty($jamMasuk) || $jamMasuk === '-' || !preg_match('/\d{1,2}:\d{2}/', $jamMasuk)) {
            return [
                'status' => 'kosong',
                'menit'  => 0,
                'label'  => 'Jam Masuk Tidak Tercatat',
                'jam'    => '-'
            ];
        }

        $parts = explode(':', trim($jamMasuk));
        $jamH = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
        $jamM = str_pad($parts[1] ?? '00', 2, '0', STR_PAD_LEFT);
        $jamS = str_pad($parts[2] ?? '00', 2, '0', STR_PAD_LEFT);
        $jamNormalized = "{$jamH}:{$jamM}:{$jamS}";
        $displayJam = "{$jamH}:{$jamM}";

        $timeMasuk = strtotime($jamNormalized);
        $timeBatas = strtotime($jamBatas);

        if ($timeMasuk > $timeBatas) {
            $selisihDetik = $timeMasuk - $timeBatas;
            $menit = (int)ceil($selisihDetik / 60);
            return [
                'status' => 'terlambat',
                'menit'  => $menit,
                'label'  => "Terlambat {$menit} Menit",
                'jam'    => $displayJam
            ];
        } else {
            return [
                'status' => 'tepat',
                'menit'  => 0,
                'label'  => 'Tepat Waktu',
                'jam'    => $displayJam
            ];
        }
    }
}

// Helper: Smart Parser Excel Presensi
if (!function_exists('parse_presensi_excel')) {
    function parse_presensi_excel($filePath) {
        $rows = [];
        $prevErrorReporting = error_reporting();
        error_reporting($prevErrorReporting & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_WARNING);
        try {
            $spreadsheet = IOFactory::load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $sheetData = $sheet->toArray(null, true, true, true);
            if (empty($sheetData)) return [];

            $headerRowIdx = null;
            $colMap = [
                'nip'        => null,
                'nama'       => null,
                'tanggal'    => null,
                'status'     => null,
                'jam_masuk'  => null,
                'jam_pulang' => null,
                'jabatan'    => null
            ];

            foreach ($sheetData as $rIdx => $row) {
                $rowValues = array_map(function($v) {
                    return strtolower(trim((string)$v));
                }, $row);

                $matchCount = 0;
                foreach ($rowValues as $cKey => $val) {
                    if (preg_match('/^(nip|no_induk|nomor_induk|id_pegawai|pin|badge)/i', $val)) {
                        $matchCount++;
                    }
                    if (preg_match('/^(nama|nama_lengkap|nama\s+pegawai|name)/i', $val)) {
                        $matchCount++;
                    }
                    if (preg_match('/^(tanggal|tgl|date|waktu)/i', $val)) {
                        $matchCount++;
                    }
                }

                if ($matchCount >= 2) {
                    $headerRowIdx = $rIdx;
                    foreach ($rowValues as $cKey => $val) {
                        if (preg_match('/^(nip|no_induk|nomor_induk|id_pegawai|pin|badge)/i', $val) && !$colMap['nip']) {
                            $colMap['nip'] = $cKey;
                        } elseif (preg_match('/^(nama|nama_lengkap|nama\s+pegawai|name)/i', $val) && !$colMap['nama']) {
                            $colMap['nama'] = $cKey;
                        } elseif (preg_match('/^(tanggal|tgl|date)/i', $val) && !$colMap['tanggal']) {
                            $colMap['tanggal'] = $cKey;
                        } elseif (preg_match('/^(status|keterangan|kehadiran|status_kehadiran|ket)/i', $val) && !$colMap['status']) {
                            $colMap['status'] = $cKey;
                        } elseif (preg_match('/^(masuk|datang|check_in|in|jam_masuk)/i', $val) && !$colMap['jam_masuk']) {
                            $colMap['jam_masuk'] = $cKey;
                        } elseif (preg_match('/^(pulang|keluar|check_out|out|jam_pulang)/i', $val) && !$colMap['jam_pulang']) {
                            $colMap['jam_pulang'] = $cKey;
                        } elseif (preg_match('/^(jabatan|posisi|unit)/i', $val) && !$colMap['jabatan']) {
                            $colMap['jabatan'] = $cKey;
                        }
                    }
                    break;
                }
            }

            if (!$headerRowIdx || !$colMap['nip']) {
                $colMap['nip'] = 'B';
                $colMap['nama'] = 'C';
                $colMap['tanggal'] = 'E';
                $colMap['status'] = 'H';
                $colMap['jam_masuk'] = 'F';
                $colMap['jam_pulang'] = 'G';
                $headerRowIdx = 4;
            }

            foreach ($sheetData as $rIdx => $row) {
                if ($rIdx <= $headerRowIdx) continue;

                $nipRaw = $row[$colMap['nip']] ?? '';
                $nip = clean_nip($nipRaw);
                if (empty($nip)) continue;

                $nama = trim((string)($row[$colMap['nama']] ?? ''));
                $tglRaw = $row[$colMap['tanggal']] ?? '';
                $tanggal = normalize_date($tglRaw);
                $status = trim((string)($row[$colMap['status']] ?? 'Hadir'));
                $jamMasuk = trim((string)($row[$colMap['jam_masuk']] ?? ''));
                $jamPulang = trim((string)($row[$colMap['jam_pulang']] ?? ''));
                $jabatan = $colMap['jabatan'] ? trim((string)($row[$colMap['jabatan']] ?? '')) : '';

                $rows[] = [
                    'nip'        => $nip,
                    'nama'       => $nama,
                    'jabatan'    => $jabatan,
                    'tanggal'    => $tanggal,
                    'status'     => $status,
                    'jam_masuk'  => $jamMasuk,
                    'jam_pulang' => $jamPulang
                ];
            }
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        } finally {
            error_reporting($prevErrorReporting);
        }

        return $rows;
    }
}

// 2. Cek Autentikasi Admin
if (!isset($_SESSION['status']) || $_SESSION['status'] != "login" || $_SESSION['role'] != 'admin') {
    echo "<script>window.location.href='index.php?page=dashboard_admin';</script>";
    exit();
}

// 2. Routing Action Khusus (Template, Export & Reset)
$action = $_GET['action'] ?? '';
if ($action === 'download_template') {
    include __DIR__ . '/download_template_presensi.php';
    exit();
}
if ($action === 'export_ba') {
    include __DIR__ . '/export_ba_presensi.php';
    exit();
}
if ($action === 'reset') {
    unset($_SESSION['hasil_automasi_presensi']);
    echo "<script>window.location.href='index.php?page=automasi_presensi';</script>";
    exit();
}

$pesan_error = null;
$pesan_sukses = null;

// 3. Handler Upload Dokumen BA atau Surat Lupa Absen ke e-Doc
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_edoc']) && $_POST['action_edoc'] === 'upload_dokumen') {
    ensure_edoc_ready($koneksi);

    $kategori     = trim($_POST['kategori_dokumen'] ?? 'ba_sikep');
    $nip          = clean_nip($_POST['target_nip'] ?? '');
    $nama         = trim($_POST['target_nama'] ?? '');
    $id_user      = (int)($_POST['target_id_user'] ?? 0);
    $tgl_dokumen  = trim($_POST['tgl_dokumen'] ?? '');
    $nomor_surat  = trim($_POST['nomor_surat'] ?? '');
    $keterangan   = trim($_POST['keterangan'] ?? '');

    // Cari id_user jika belum ada / bernilai 0
    if ($id_user <= 0 && $koneksi) {
        if (!empty($nip)) {
            $nipClean = clean_nip($nip);
            $qU = mysqli_query($koneksi, "SELECT id_user FROM users WHERE REPLACE(REPLACE(nip, ' ', ''), '-', '') = '$nipClean' LIMIT 1");
            if ($qU && $rU = mysqli_fetch_assoc($qU)) {
                $id_user = (int)$rU['id_user'];
            }
        }
        if ($id_user <= 0 && !empty($nama)) {
            $namaEsc = mysqli_real_escape_string($koneksi, $nama);
            $qU2 = mysqli_query($koneksi, "SELECT id_user FROM users WHERE nama_lengkap LIKE '%$namaEsc%' LIMIT 1");
            if ($qU2 && $rU2 = mysqli_fetch_assoc($qU2)) {
                $id_user = (int)$rU2['id_user'];
            }
        }
        if ($id_user <= 0 && !empty($_SESSION['id_user'])) {
            $id_user = (int)$_SESSION['id_user'];
        }
        if ($id_user <= 0) {
            $qFirst = mysqli_query($koneksi, "SELECT id_user FROM users ORDER BY id_user ASC LIMIT 1");
            if ($qFirst && $rF = mysqli_fetch_assoc($qFirst)) {
                $id_user = (int)$rF['id_user'];
            } else {
                $id_user = 1;
            }
        }
    }

    if (empty($tgl_dokumen)) {
        if (!empty($_SESSION['hasil_automasi_presensi']['tgl_cek'])) {
            $tgl_dokumen = $_SESSION['hasil_automasi_presensi']['tgl_cek'];
        } else {
            $tgl_dokumen = date('Y-m-d');
        }
    }
    $tgl_dokumen = normalize_date($tgl_dokumen);
    if (empty($tgl_dokumen)) {
        $tgl_dokumen = date('Y-m-d');
    }

    $label_kategori = ($kategori === 'ba_sikep') ? 'Berita Acara (BA)' : 'Surat Lupa Absen';
    if (!empty($_POST['jenis_dokumen_spesifik'])) {
        $label_kategori = trim($_POST['jenis_dokumen_spesifik']);
    }
    if (empty($nomor_surat)) {
        $prefix = ($kategori === 'ba_sikep') ? 'BA.W13.U1/Presensi/' : 'SLA.W13.U1/Presensi/';
        $nomor_surat = $prefix . date('m/Y');
    }

    $nama_dokumen = $label_kategori . ' - ' . $nama . ' (' . date('d-m-Y', strtotime($tgl_dokumen)) . ')';
    if (empty($keterangan)) {
        $keterangan = "Dokumen presensi pegawai NIP: {$nip} tanggal {$tgl_dokumen}";
    }

    if (isset($_FILES['file_dokumen']) && $_FILES['file_dokumen']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../../uploads/edoc/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }

        $ext = strtolower(pathinfo($_FILES['file_dokumen']['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xlsx', 'xls'];

        if (!in_array($ext, $allowed)) {
            $pesan_error = "Format file tidak didukung. Format yang diizinkan: PDF, JPG, PNG, DOC, DOCX, XLSX.";
        } else {
            $safe_filename = 'edoc_' . $kategori . '_' . ($nip ?: $id_user) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $dest = $upload_dir . $safe_filename;

            if (move_uploaded_file($_FILES['file_dokumen']['tmp_name'], $dest)) {
                $file_size = (int)filesize($dest);
                $uploaded_by = (int)($_SESSION['id_user'] ?? 1);
                $nomor_surat_esc = mysqli_real_escape_string($koneksi, $nomor_surat);
                $nama_dokumen_esc = mysqli_real_escape_string($koneksi, $nama_dokumen);
                $keterangan_esc = mysqli_real_escape_string($koneksi, $keterangan);
                $tgl_dok_esc = mysqli_real_escape_string($koneksi, $tgl_dokumen);

                $sql_ins = "INSERT INTO tbl_edoc (kategori_edoc, id_user, nomor_surat, nama_dokumen, tgl_dokumen, file_dokumen, file_ukuran, file_tipe, keterangan, uploaded_by)
                            VALUES ('$kategori', $id_user, '$nomor_surat_esc', '$nama_dokumen_esc', '$tgl_dok_esc', '$safe_filename', $file_size, '$ext', '$keterangan_esc', $uploaded_by)";
                
                if (mysqli_query($koneksi, $sql_ins)) {
                    $_SESSION['swal'] = [
                        'icon' => 'success',
                        'title' => 'Dokumen Berhasil Diunggah!',
                        'text' => $nama_dokumen . ' berhasil disimpan ke e-Doc.'
                    ];
                    $pesan_sukses = "Dokumen <b>" . htmlspecialchars($nama_dokumen) . "</b> berhasil diunggah dan tersimpan di e-Doc! <a href='index.php?page=edoc_ba_sikep' class='btn btn-sm btn-success ml-2 font-weight-bold'><i class='fas fa-folder-open mr-1'></i> Buka e-Doc BA SIKEP</a>";
                } else {
                    $pesan_error = "Gagal menyimpan data ke database: " . mysqli_error($koneksi);
                }
            } else {
                $pesan_error = "Gagal memindahkan berkas yang diunggah.";
            }
        }
    } else {
        $pesan_error = "Harap pilih berkas dokumen yang akan diunggah.";
    }
}

// 4. Handler Hapus Dokumen dari e-Doc
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_edoc']) && $_POST['action_edoc'] === 'hapus_dokumen') {
    $id_edoc = (int)($_POST['id_edoc'] ?? 0);
    if ($id_edoc > 0 && $koneksi) {
        $qDoc = mysqli_query($koneksi, "SELECT file_dokumen, nama_dokumen FROM tbl_edoc WHERE id_edoc = $id_edoc LIMIT 1");
        if ($qDoc && $dDoc = mysqli_fetch_assoc($qDoc)) {
            $filepath = __DIR__ . '/../../uploads/edoc/' . $dDoc['file_dokumen'];
            if (file_exists($filepath)) {
                @unlink($filepath);
            }
            mysqli_query($koneksi, "DELETE FROM tbl_edoc WHERE id_edoc = $id_edoc LIMIT 1");
            $_SESSION['swal'] = [
                'icon' => 'success',
                'title' => 'Dokumen Dihapus!',
                'text' => 'Dokumen berhasil dihapus dari sistem.'
            ];
            $pesan_sukses = "Dokumen <b>" . htmlspecialchars($dDoc['nama_dokumen']) . "</b> berhasil dihapus!";
        }
    }
}

// 5. Simpan / Arsipkan ke e-Doc BA SIKEP
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['arsipkan_ke_edoc']) && isset($_SESSION['hasil_automasi_presensi'])) {
    $analisis = $_SESSION['hasil_automasi_presensi'];
    $save_to_file = true;
    $prevErrorReporting = error_reporting();
    error_reporting($prevErrorReporting & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_WARNING);
    require_once __DIR__ . '/export_ba_presensi.php';

    $upload_dir = __DIR__ . '/../../uploads/edoc/';
    if (!is_dir($upload_dir)) {
        @mkdir($upload_dir, 0777, true);
    }

    $safe_filename = 'edoc_ba_sikep_1_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.xlsx';
    $dest = $upload_dir . $safe_filename;

    try {
        $spreadsheet = generate_ba_spreadsheet($analisis, $koneksi);
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($dest);

        $file_size = (int)filesize($dest);
        $periode_label = $analisis['periode_label'] ?? date('d F Y');
        $nomor_surat = 'BA.W13.U1/Presensi/' . date('m/Y');
        $nama_dokumen = 'Berita Acara Rekapitulasi Presensi & Cuti SIKEP - ' . $periode_label;
        $keterangan = "Hasil automasi presensi SIKEP: {$analisis['stats']['total']} data diperiksa, {$analisis['stats']['absensi']} Absensi, {$analisis['stats']['cuti']} Cuti, {$analisis['stats']['ba']} BA, {$analisis['stats']['lupa_absen']} Lupa Absen.";
        $tgl_dokumen = !empty($analisis['tgl_cek']) ? $analisis['tgl_cek'] : date('Y-m-d');
        $uploaded_by = (int)($_SESSION['id_user'] ?? 1);

        ensure_edoc_ready($koneksi);

        $nomor_surat_esc  = mysqli_real_escape_string($koneksi, $nomor_surat);
        $nama_dokumen_esc = mysqli_real_escape_string($koneksi, $nama_dokumen);
        $tgl_dokumen_esc  = mysqli_real_escape_string($koneksi, $tgl_dokumen);
        $keterangan_esc   = mysqli_real_escape_string($koneksi, $keterangan);

        $sql_ins = "INSERT INTO tbl_edoc (kategori_edoc, id_user, nomor_surat, nama_dokumen, tgl_dokumen, file_dokumen, file_ukuran, file_tipe, keterangan, uploaded_by)
                    VALUES ('ba_sikep', $uploaded_by, '$nomor_surat_esc', '$nama_dokumen_esc', '$tgl_dokumen_esc', '$safe_filename', $file_size, 'xlsx', '$keterangan_esc', $uploaded_by)";
        if ($koneksi && mysqli_query($koneksi, $sql_ins)) {
            $_SESSION['swal'] = [
                'icon' => 'success',
                'title' => 'Tersimpan di e-Doc!',
                'text' => 'File Berita Acara Presensi berhasil diarsipkan ke e-Doc BA SIKEP.'
            ];
            $pesan_sukses = "Berita Acara Presensi berhasil diarsipkan ke <b>e-Doc BA SIKEP</b>! <a href='index.php?page=edoc_ba_sikep' class='btn btn-sm btn-success ml-2 font-weight-bold'><i class='fas fa-folder-open mr-1'></i> Buka e-Doc BA SIKEP</a>";
        } else {
            $pesan_error = "Gagal menyimpan arsip BA ke database e-Doc: " . ($koneksi ? mysqli_error($koneksi) : 'Koneksi tidak tersedia');
        }
    } catch (\Throwable $e) {
        $pesan_error = "Gagal mengarsipkan ke e-Doc: " . $e->getMessage();
    } finally {
        error_reporting($prevErrorReporting);
    }
}

// 6. Proses Komparasi Presensi (Form Submit File atau Simulasi Demo)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['proses_komparasi']) || isset($_POST['simulasi_demo']))) {
    $tgl_cek = !empty($_POST['tgl_cek']) ? trim($_POST['tgl_cek']) : '';

    if (empty($tgl_cek)) {
        if (isset($_POST['simulasi_demo'])) {
            $tgl_cek = '2026-02-02';
        } else {
            $pesan_error = "Harap tentukan Tanggal Pengecekan terlebih dahulu.";
        }
    }

    $nama_bulan_id = [
        '01' => 'Januari', '02' => 'Februari', '03' => 'Maret',
        '04' => 'April',   '05' => 'Mei',      '06' => 'Juni',
        '07' => 'Juli',    '08' => 'Agustus',  '09' => 'September',
        '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
    ];
    $time_cek = strtotime($tgl_cek ?: date('Y-m-d'));
    $bln_str = date('m', $time_cek);
    $periode_label = date('d', $time_cek) . " " . ($nama_bulan_id[$bln_str] ?? date('F', $time_cek)) . " " . date('Y', $time_cek);

    $data_sikep = [];
    $data_face  = [];

    if (isset($_POST['simulasi_demo'])) {
        // Mode Simulasi Cepat dengan Kasus Lengkap Sesuai 5 Kondisi Presensi
        $data_sikep = [
            // 1. Kondisi 1: SIKEP Ada + Face Ada (Tepat Waktu) -> Absensi
            ['nip' => '197809112001122002', 'nama' => 'MELINDA ARITONANG, S.H.', 'jabatan' => 'Wakil Ketua', 'tanggal' => $tgl_cek, 'status' => 'Hadir', 'jam_masuk' => '07:35', 'jam_pulang' => '16:30'],
            // 2. Kondisi 1: SIKEP Ada + Face Ada (Terlambat) -> Absensi
            ['nip' => '197204271993031003', 'nama' => 'KARSENA, S.H.,M.H.', 'jabatan' => 'Hakim Madya Utama', 'tanggal' => $tgl_cek, 'status' => 'Hadir', 'jam_masuk' => '08:18', 'jam_pulang' => '16:30'],
            // 3. Kondisi 2: SIKEP Ada + Face Tidak Ada -> Absensi
            ['nip' => '196905311996031001', 'nama' => 'SUNARYANTO, SH.,MH', 'jabatan' => 'Hakim Utama Muda', 'tanggal' => $tgl_cek, 'status' => 'Hadir', 'jam_masuk' => '07:45', 'jam_pulang' => '16:40'],
            // 4. Kondisi 3: SIKEP Tidak Ada (TK/-) + Face Ada -> BA (Wajib BA)
            ['nip' => '198503152009121003', 'nama' => 'BAGUS PRASETYO, S.Kom.', 'jabatan' => 'Pranata Komputer', 'tanggal' => $tgl_cek, 'status' => 'Tanpa Keterangan', 'jam_masuk' => '-', 'jam_pulang' => '-'],
            // 5. Kondisi 4: SIKEP Tidak Ada + Face Tidak Ada + Cuti Disetujui -> Cuti
            ['nip' => '124230050', 'nama' => 'Nissa Aulia', 'jabatan' => 'Panitera', 'tanggal' => $tgl_cek, 'status' => 'Cuti Tahunan', 'jam_masuk' => '-', 'jam_pulang' => '-'],
            ['nip' => '197501272000032003', 'nama' => 'NI LUH SUKMARINI, SH., MH', 'jabatan' => 'Hakim Madya Utama', 'tanggal' => $tgl_cek, 'status' => 'Cuti Alasan Penting', 'jam_masuk' => '-', 'jam_pulang' => '-'],
            // 6. Kondisi 5: SIKEP Tidak Ada + Face Tidak Ada + Tidak Cuti -> Lupa Absen
            ['nip' => '196804141996031002', 'nama' => 'SYAFRIZAL, S.H.', 'jabatan' => 'Ketua', 'tanggal' => $tgl_cek, 'status' => 'Tanpa Keterangan', 'jam_masuk' => '-', 'jam_pulang' => '-']
        ];

        $data_face = [
            ['nip' => '197809112001122002', 'nama' => 'MELINDA ARITONANG, S.H.', 'tanggal' => $tgl_cek, 'jam_masuk' => '07:35', 'jam_pulang' => '16:30'],
            ['nip' => '197204271993031003', 'nama' => 'KARSENA, S.H.,M.H.', 'tanggal' => $tgl_cek, 'jam_masuk' => '08:18', 'jam_pulang' => '16:30'],
            ['nip' => '196905311996031001', 'nama' => 'SUNARYANTO, SH.,MH', 'tanggal' => $tgl_cek, 'jam_masuk' => '-', 'jam_pulang' => '-'], // Face tidak ada
            ['nip' => '198503152009121003', 'nama' => 'BAGUS PRASETYO, S.Kom.', 'tanggal' => $tgl_cek, 'jam_masuk' => '07:30', 'jam_pulang' => '16:45'], // Face ada
            ['nip' => '124230050', 'nama' => 'Nissa Aulia', 'tanggal' => $tgl_cek, 'jam_masuk' => '-', 'jam_pulang' => '-'],
            ['nip' => '197501272000032003', 'nama' => 'NI LUH SUKMARINI, SH., MH', 'tanggal' => $tgl_cek, 'jam_masuk' => '-', 'jam_pulang' => '-'],
            ['nip' => '196804141996031002', 'nama' => 'SYAFRIZAL, S.H.', 'tanggal' => $tgl_cek, 'jam_masuk' => '-', 'jam_pulang' => '-']
        ];
    } else {
        // Mode Upload File SIKEP
        if (isset($_FILES['file_sikep']) && $_FILES['file_sikep']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['file_sikep']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
                $pesan_error = "Format file SIKEP harus berekstensi .xlsx, .xls, atau .csv";
            } else {
                $parsed = parse_presensi_excel($_FILES['file_sikep']['tmp_name']);
                if (isset($parsed['error'])) {
                    $pesan_error = "Gagal membaca file SIKEP: " . $parsed['error'];
                } else {
                    $data_sikep = $parsed;
                }
            }
        } else {
            $pesan_error = "Harap unggah File Excel Presensi SIKEP terlebih dahulu.";
        }

        // Mode Upload File Face
        if (!$pesan_error) {
            if (isset($_FILES['file_face']) && $_FILES['file_face']['error'] === UPLOAD_ERR_OK) {
                $extF = strtolower(pathinfo($_FILES['file_face']['name'], PATHINFO_EXTENSION));
                if (!in_array($extF, ['xlsx', 'xls', 'csv'])) {
                    $pesan_error = "Format file Face Presensi harus berekstensi .xlsx, .xls, atau .csv";
                } else {
                    $parsedFace = parse_presensi_excel($_FILES['file_face']['tmp_name']);
                    if (isset($parsedFace['error'])) {
                        $pesan_error = "Gagal membaca file Face: " . $parsedFace['error'];
                    } else {
                        $data_face = $parsedFace;
                    }
                }
            } else {
                $pesan_error = "Harap unggah File Excel Face Presensi terlebih dahulu (Wajib diisi).";
            }
        }
    }

    if (!$pesan_error && !empty($data_sikep)) {
        // Filter Tanggal Pengecekan
        $has_matching_tgl = false;
        foreach ($data_sikep as $ds) {
            if (!empty($ds['tanggal']) && $ds['tanggal'] === $tgl_cek) {
                $has_matching_tgl = true;
                break;
            }
        }

        if ($has_matching_tgl) {
            $data_sikep = array_values(array_filter($data_sikep, function($ds) use ($tgl_cek) {
                return !empty($ds['tanggal']) && $ds['tanggal'] === $tgl_cek;
            }));
        } else {
            foreach ($data_sikep as &$ds) {
                if (empty($ds['tanggal'])) {
                    $ds['tanggal'] = $tgl_cek;
                }
            }
            unset($ds);
        }

        if (!empty($data_face)) {
            $has_matching_face_tgl = false;
            foreach ($data_face as $df) {
                if (!empty($df['tanggal']) && $df['tanggal'] === $tgl_cek) {
                    $has_matching_face_tgl = true;
                    break;
                }
            }
            if ($has_matching_face_tgl) {
                $data_face = array_values(array_filter($data_face, function($df) use ($tgl_cek) {
                    return !empty($df['tanggal']) && $df['tanggal'] === $tgl_cek;
                }));
            } else {
                foreach ($data_face as &$df) {
                    if (empty($df['tanggal'])) {
                        $df['tanggal'] = $tgl_cek;
                    }
                }
                unset($df);
            }
        }

        // Query Cuti Disetujui di Database SI-APIC
        $cuti_map = [];
        $tgl_cek_esc = mysqli_real_escape_string($koneksi, $tgl_cek);
        $qCuti = "SELECT p.*, u.nama_lengkap, u.nip, u.jabatan, j.nama_jenis
                  FROM pengajuan_cuti p
                  JOIN users u ON p.id_user = u.id_user
                  JOIN jenis_cuti j ON p.id_jenis = j.id_jenis
                  WHERE p.status = 'Disetujui'
                    AND ('$tgl_cek_esc' BETWEEN p.tgl_mulai AND p.tgl_selesai)";
        $resCuti = $koneksi ? @mysqli_query($koneksi, $qCuti) : false;

        if ($resCuti && mysqli_num_rows($resCuti) > 0) {
            while ($rowC = mysqli_fetch_assoc($resCuti)) {
                $cNip = clean_nip($rowC['nip']);
                $cuti_map[$cNip][$tgl_cek] = [
                    'id_pengajuan' => $rowC['id_pengajuan'],
                    'jenis_cuti'   => $rowC['nama_jenis'],
                    'nomor_surat'  => $rowC['nomor_surat'] ?? '-',
                    'alasan'       => $rowC['alasan'],
                    'status'       => 'Disetujui'
                ];
            }
        } elseif (isset($_POST['simulasi_demo'])) {
            $cuti_map['124230050'][$tgl_cek] = [
                'id_pengajuan' => 70,
                'jenis_cuti'   => 'Cuti Tahunan',
                'nomor_surat'  => '003/KPN/W13.U1/KP.05.3/I/2026',
                'alasan'       => 'Acara Keluarga',
                'status'       => 'Disetujui'
            ];
            $cuti_map['197501272000032003'][$tgl_cek] = [
                'id_pengajuan' => 88,
                'jenis_cuti'   => 'Cuti Alasan Penting',
                'nomor_surat'  => '015/KPN/W13.U1/KP.05.3/II/2026',
                'alasan'       => 'Mendampingi Keluarga Sakit',
                'status'       => 'Disetujui'
            ];
        }

        // Query Izin Pulang Awal & Izin Keluar Kantor pada tanggal pengecekan
        $izin_pulang_map = [];
        $izin_keluar_map = [];
        $qIP = $koneksi ? @mysqli_query($koneksi, "SELECT ip.*, u.nip FROM izin_pulang ip JOIN users u ON ip.id_user = u.id_user WHERE ip.tgl_izin = '$tgl_cek_esc'") : false;
        if ($qIP) {
            while ($rip = mysqli_fetch_assoc($qIP)) {
                $izin_pulang_map[clean_nip($rip['nip'])] = $rip;
            }
        }
        $qIK = $koneksi ? @mysqli_query($koneksi, "SELECT ik.*, u.nip FROM izin_keluar ik JOIN users u ON ik.id_user = u.id_user WHERE ik.tgl_izin = '$tgl_cek_esc'") : false;
        if ($qIK) {
            while ($rik = mysqli_fetch_assoc($qIK)) {
                $izin_keluar_map[clean_nip($rik['nip'])] = $rik;
            }
        }

        $jadwal_hari = get_jadwal_presensi($tgl_cek);

        // Query Users untuk Data Lengkap
        $user_lookup = [];
        $qUsers = $koneksi ? @mysqli_query($koneksi, "SELECT id_user, nip, nama_lengkap, jabatan FROM users") : false;
        if ($qUsers) {
            while ($u = mysqli_fetch_assoc($qUsers)) {
                $user_lookup[clean_nip($u['nip'])] = $u;
            }
        }

        // Petakan Data Face: [clean_nip][tanggal]
        $face_map = [];
        foreach ($data_face as $f) {
            $fNip = clean_nip($f['nip']);
            $fTgl = $f['tanggal'];
            if ($fNip && $fTgl) {
                $face_map[$fNip][$fTgl] = $f;
            }
        }

        // ENGINE PRESENSI: 5 Kondisi Utama Sesuai Ketentuan
        $items = [];
        $stats = [
            'total'            => 0,
            'absensi'          => 0,
            'cuti'             => 0,
            'ba'               => 0,
            'lupa_absen'       => 0,
            'terlambat'        => 0,
            // Kunci backward-compatibility untuk export_ba
            'match_cuti'       => 0,
            'cuti_belum_sikep' => 0,
            'face_saat_cuti'   => 0,
            'sikep_tanpa_apic' => 0,
            'match_hadir'      => 0,
            'selisih_face'     => 0
        ];

        foreach ($data_sikep as $sRow) {
            $sNip = clean_nip($sRow['nip']);
            $sTgl = $sRow['tanggal'];
            $sNama = $sRow['nama'];
            $sJabatan = $sRow['jabatan'];
            $sStatus = $sRow['status'];
            $jamMasukSikep = trim((string)($sRow['jam_masuk'] ?? ''));
            $jamPulangSikep = trim((string)($sRow['jam_pulang'] ?? ''));

            $id_user = $user_lookup[$sNip]['id_user'] ?? 0;
            if (empty($sJabatan) && isset($user_lookup[$sNip]['jabatan'])) {
                $sJabatan = $user_lookup[$sNip]['jabatan'];
            }
            if (empty($sNama) && isset($user_lookup[$sNip]['nama_lengkap'])) {
                $sNama = $user_lookup[$sNip]['nama_lengkap'];
            }

            // 1. Cek SIKEP Ada (Dipisah parameter Masuk & Pulang)
            $isAlphaSikep = (bool)preg_match('/(tk|alpa|alpha|tanpa\s+keterangan|tidak\s+hadir|mangkir|belum\s+hadir|belum\s+absen|^-$|^$)/i', trim($sStatus));
            $isCutiSikep  = (bool)preg_match('/(cuti|sakit)/i', trim($sStatus));
            $hasSikepMasuk  = (!empty($jamMasukSikep) && $jamMasukSikep !== '-' && !$isAlphaSikep && !$isCutiSikep);
            $hasSikepPulang = (!empty($jamPulangSikep) && $jamPulangSikep !== '-' && !$isAlphaSikep && !$isCutiSikep);

            // Jika status 'hadir' tapi kolom jam kosong, anggap ada di SIKEP masuk
            if (!$hasSikepMasuk && !$hasSikepPulang && preg_match('/^(hadir|masuk|dinas|tugas)/i', trim($sStatus)) && !$isAlphaSikep && !$isCutiSikep) {
                $hasSikepMasuk = true;
            }
            $hasSikep = ($hasSikepMasuk || $hasSikepPulang);

            // 2. Cek Face Ada (Dipisah parameter Masuk & Pulang)
            $faceData = $face_map[$sNip][$sTgl] ?? null;
            $jamMasukFace  = ($faceData && !empty($faceData['jam_masuk']) && $faceData['jam_masuk'] !== '-') ? $faceData['jam_masuk'] : '';
            $jamPulangFace = ($faceData && !empty($faceData['jam_pulang']) && $faceData['jam_pulang'] !== '-') ? $faceData['jam_pulang'] : '';
            $hasFaceMasuk  = !empty($jamMasukFace);
            $hasFacePulang = !empty($jamPulangFace);
            $hasFace = ($hasFaceMasuk || $hasFacePulang);
            $presensiFaceStr = $hasFace ? (($jamMasukFace ?: '-') . ' / ' . ($jamPulangFace ?: '-')) : 'Tidak Scan';

            // 3. Cek Izin Cuti, Izin Pulang Awal & Izin Keluar Kantor
            $hasCuti = isset($cuti_map[$sNip][$sTgl]);
            $cutiData = $hasCuti ? $cuti_map[$sNip][$sTgl] : null;
            $izinPulangData = $izin_pulang_map[$sNip] ?? null;
            $izinKeluarData = $izin_keluar_map[$sNip] ?? null;

            // 4. Cek 2 Parameter BA (Masuk & Pulang)
            $baMasuk  = (!$hasSikepMasuk && $hasFaceMasuk);
            $baPulang = (!$hasSikepPulang && $hasFacePulang);
            $baScope  = 'none';
            $baLabelWaktu = '';
            if ($baMasuk && $baPulang) {
                $baScope = 'keduanya';
                $baLabelWaktu = 'BA Pagi & Sore (Hadir & Pulang)';
            } elseif ($baMasuk) {
                $baScope = 'hadir';
                $baLabelWaktu = 'BA Pagi (Hadir)';
            } elseif ($baPulang) {
                $baScope = 'pulang';
                $baLabelWaktu = 'BA Sore (Pulang)';
            }

            // 5. Cek Keterlambatan (Senin 07:00, Sel-Jum 08:00) & Pulang Awal (16:30)
            $jadwal = get_jadwal_presensi($sTgl ?: $tgl_cek);
            $jamRefMasuk  = $hasSikepMasuk ? $jamMasukSikep : $jamMasukFace;
            $jamRefPulang = $hasSikepPulang ? $jamPulangSikep : $jamPulangFace;
            $keterlambatan = hitung_keterlambatan($jamRefMasuk, $jadwal['jam_masuk_batas']);
            $pulangAwal    = hitung_pulang_awal($jamRefPulang, $jadwal['jam_pulang_batas']);
            if ($keterlambatan['status'] === 'terlambat') {
                $stats['terlambat']++;
            }

            // 6. Evaluasi Kondisi Presensi
            $statusFinal = '';
            $badgeClass = '';
            $keterangan = '';
            $rekomendasi = '';
            $tipeStatusCompat = '';

            if ($baMasuk || $baPulang) {
                // Butuh BA Masuk, BA Pulang, atau Keduanya
                $statusFinal = 'BA';
                $badgeClass = 'badge-warning';
                $detBagian = [];
                if ($baMasuk)  $detBagian[] = "Masuk: Face {$jamMasukFace} / SIKEP kosong (Wajib BA Hadir)";
                if ($baPulang) $detBagian[] = "Pulang: Face {$jamPulangFace} / SIKEP kosong (Wajib BA Pulang)";
                $keterangan = $baLabelWaktu . " — " . implode('; ', $detBagian) . ".";
                $rekomendasi = "Wajib buat & upload " . $baLabelWaktu . ".";
                $tipeStatusCompat = 'selisih_face';
                $stats['ba']++;
                $stats['selisih_face']++;
            } elseif ($hasSikep) {
                // Tercatat di SIKEP (dengan atau tanpa Face)
                $statusFinal = 'Absensi';
                $badgeClass = 'badge-success';
                $ketTelat = ($keterlambatan['status'] === 'terlambat') ? "Terlambat {$keterlambatan['menit']} mnt (batas {$jadwal['jam_masuk_label']})." : "Masuk tepat waktu.";
                $ketPulang = ($pulangAwal['status'] === 'awal') ? " Pulang awal {$pulangAwal['menit']} mnt (batas 16:30)." : "";
                $keterangan = ($hasFace ? "Hadir di SIKEP & Face." : "Tercatat di SIKEP, tanpa scan Face.") . " {$ketTelat}{$ketPulang}";
                $rekomendasi = ($keterlambatan['status'] === 'terlambat' || $pulangAwal['status'] === 'awal') ? "Perlu evaluasi jam masuk/pulang." : "Data kehadiran valid.";
                $tipeStatusCompat = 'match_hadir';
                $stats['absensi']++;
                $stats['match_hadir']++;
            } elseif ($hasCuti) {
                $statusFinal = 'Cuti';
                $badgeClass = 'badge-info';
                $keterangan = "Tidak hadir karena sedang Izin Cuti Disetujui ({$cutiData['jenis_cuti']} - No. {$cutiData['nomor_surat']}).";
                $rekomendasi = "Status Cuti Sah.";
                $tipeStatusCompat = 'match_cuti';
                $stats['cuti']++;
                $stats['match_cuti']++;
            } else {
                // Tidak ada SIKEP & tidak ada Face & tidak ada Cuti => Tidak Absen Masuk (Hukuman Kedisiplinan)
                $statusFinal = 'Lupa Absen';
                $badgeClass = 'badge-danger';
                $keterangan = "Tidak ada data di SIKEP maupun mesin Face (dan tidak cuti). Dianggap Tidak Absen Masuk (Hukuman Kedisiplinan).";
                $rekomendasi = "Tidak Absen Masuk — Proses sesuai ketentuan Hukuman Kedisiplinan.";
                $tipeStatusCompat = 'sikep_tanpa_apic';
                $stats['lupa_absen']++;
                $stats['cuti_belum_sikep']++;
            }

            $stats['total']++;

            $items[] = [
                'id_user'         => $id_user,
                'nip'             => $sNip,
                'nama'            => $sNama ?: '-',
                'jabatan'         => $sJabatan ?: '-',
                'tanggal'         => $sTgl,
                'jadwal'          => $jadwal,
                'status_final'    => $statusFinal,
                'badge_class'     => $badgeClass,
                'keterlambatan'   => $keterlambatan,
                'pulang_awal'     => $pulangAwal,
                'has_sikep'       => $hasSikep,
                'has_sikep_masuk' => $hasSikepMasuk,
                'has_sikep_pulang'=> $hasSikepPulang,
                'has_face'        => $hasFace,
                'has_face_masuk'  => $hasFaceMasuk,
                'has_face_pulang' => $hasFacePulang,
                'ba_masuk'        => $baMasuk,
                'ba_pulang'       => $baPulang,
                'ba_scope'        => $baScope,
                'ba_label_waktu'  => $baLabelWaktu,
                'has_cuti'        => $hasCuti,
                'has_izin_pulang' => (bool)$izinPulangData,
                'izin_pulang_info'=> $izinPulangData ? (substr($izinPulangData['jam_pulang'], 0, 5) . ' - ' . $izinPulangData['keperluan']) : '',
                'has_izin_keluar' => (bool)$izinKeluarData,
                'izin_keluar_info'=> $izinKeluarData ? (substr($izinKeluarData['jam_keluar'], 0, 5) . '-' . substr($izinKeluarData['jam_kembali'], 0, 5) . ' - ' . $izinKeluarData['keperluan']) : '',
                'status_sikep'    => $sStatus ?: '-',
                'jam_masuk'       => $jamMasukSikep ?: '-',
                'jam_pulang'      => $jamPulangSikep ?: '-',
                'jam_masuk_face'  => $jamMasukFace ?: '',
                'jam_pulang_face' => $jamPulangFace ?: '',
                'presensi_face'   => $presensiFaceStr,
                'status_apic'     => $hasCuti ? $cutiData['jenis_cuti'] : 'Tidak Cuti',
                'no_surat'        => $hasCuti ? $cutiData['nomor_surat'] : '-',
                'tipe_status'     => $tipeStatusCompat,
                'label_status'    => ($statusFinal === 'Lupa Absen') ? 'Tidak Absen Masuk (Hukuman Kedisiplinan)' : ($statusFinal === 'BA' ? $baLabelWaktu : $statusFinal),
                'keterangan'      => $keterangan,
                'rekomendasi'     => $rekomendasi
            ];
        }

        // Tangani jika ada pegawai di Face yang belum ada di daftar SIKEP
        $processed_sNips = [];
        foreach ($data_sikep as $ds) {
            $processed_sNips[clean_nip($ds['nip'])][$ds['tanggal']] = true;
        }

        foreach ($data_face as $fRow) {
            $fNip = clean_nip($fRow['nip']);
            $fTgl = $fRow['tanggal'] ?: $tgl_cek;
            if (isset($processed_sNips[$fNip][$fTgl])) {
                continue;
            }

            $jamMasukF = (!empty($fRow['jam_masuk']) && $fRow['jam_masuk'] !== '-') ? $fRow['jam_masuk'] : '';
            $jamPulangF = (!empty($fRow['jam_pulang']) && $fRow['jam_pulang'] !== '-') ? $fRow['jam_pulang'] : '';
            $hasFaceMasukF  = !empty($jamMasukF);
            $hasFacePulangF = !empty($jamPulangF);
            $hasFaceScan = ($hasFaceMasukF || $hasFacePulangF);

            $fNama = $fRow['nama'] ?? '';
            $fJabatan = '';
            $id_user = $user_lookup[$fNip]['id_user'] ?? 0;
            if (isset($user_lookup[$fNip])) {
                if (empty($fNama)) $fNama = $user_lookup[$fNip]['nama_lengkap'];
                $fJabatan = $user_lookup[$fNip]['jabatan'];
            }

            $hasCuti = isset($cuti_map[$fNip][$fTgl]);
            $cutiData = $hasCuti ? $cuti_map[$fNip][$fTgl] : null;
            $izinPulangData = $izin_pulang_map[$fNip] ?? null;
            $izinKeluarData = $izin_keluar_map[$fNip] ?? null;
            $presensiFaceStr = $hasFaceScan ? (($jamMasukF ?: '-') . ' / ' . ($jamPulangF ?: '-')) : 'Tidak Scan';
            $jadwalF = get_jadwal_presensi($fTgl);
            $baScopeF = 'none';
            $baLabelF = '';
            if ($hasFaceMasukF && $hasFacePulangF) {
                $baScopeF = 'keduanya';
                $baLabelF = 'BA Pagi & Sore (Hadir & Pulang)';
            } elseif ($hasFaceMasukF) {
                $baScopeF = 'hadir';
                $baLabelF = 'BA Pagi (Hadir)';
            } elseif ($hasFacePulangF) {
                $baScopeF = 'pulang';
                $baLabelF = 'BA Sore (Pulang)';
            }

            if ($hasFaceScan) {
                $statusFinal = 'BA';
                $badgeClass = 'badge-warning';
                $keterangan = "{$baLabelF} — Terdeteksi di mesin Face ({$presensiFaceStr}), tetapi tidak ada data di SIKEP.";
                $rekomendasi = "Wajib buat & upload {$baLabelF}.";
                $stats['ba']++;
                $stats['selisih_face']++;
            } elseif ($hasCuti) {
                $statusFinal = 'Cuti';
                $badgeClass = 'badge-info';
                $keterangan = "Izin Cuti disetujui di SI-APIC ({$cutiData['jenis_cuti']} - No. {$cutiData['nomor_surat']}).";
                $rekomendasi = "Status Cuti Sah.";
                $stats['cuti']++;
                $stats['match_cuti']++;
            } else {
                $statusFinal = 'Lupa Absen';
                $badgeClass = 'badge-danger';
                $keterangan = "Tidak ada data di SIKEP maupun mesin Face (dan tidak cuti). Dianggap Tidak Absen Masuk (Hukuman Kedisiplinan).";
                $rekomendasi = "Tidak Absen Masuk — Proses sesuai ketentuan Hukuman Kedisiplinan.";
                $stats['lupa_absen']++;
                $stats['cuti_belum_sikep']++;
            }

            $stats['total']++;

            $items[] = [
                'id_user'         => $id_user,
                'nip'             => $fNip,
                'nama'            => $fNama ?: '-',
                'jabatan'         => $fJabatan ?: '-',
                'tanggal'         => $fTgl,
                'jadwal'          => $jadwalF,
                'status_final'    => $statusFinal,
                'badge_class'     => $badgeClass,
                'keterlambatan'   => hitung_keterlambatan($jamMasukF, $jadwalF['jam_masuk_batas']),
                'pulang_awal'     => hitung_pulang_awal($jamPulangF, $jadwalF['jam_pulang_batas']),
                'has_sikep'       => false,
                'has_sikep_masuk' => false,
                'has_sikep_pulang'=> false,
                'has_face'        => $hasFaceScan,
                'has_face_masuk'  => $hasFaceMasukF,
                'has_face_pulang' => $hasFacePulangF,
                'ba_masuk'        => $hasFaceMasukF,
                'ba_pulang'       => $hasFacePulangF,
                'ba_scope'        => $baScopeF,
                'ba_label_waktu'  => $baLabelF,
                'has_cuti'        => $hasCuti,
                'has_izin_pulang' => (bool)$izinPulangData,
                'izin_pulang_info'=> $izinPulangData ? (substr($izinPulangData['jam_pulang'], 0, 5) . ' - ' . $izinPulangData['keperluan']) : '',
                'has_izin_keluar' => (bool)$izinKeluarData,
                'izin_keluar_info'=> $izinKeluarData ? (substr($izinKeluarData['jam_keluar'], 0, 5) . '-' . substr($izinKeluarData['jam_kembali'], 0, 5) . ' - ' . $izinKeluarData['keperluan']) : '',
                'status_sikep'    => 'Tidak Ada di SIKEP',
                'jam_masuk'       => '-',
                'jam_pulang'      => '-',
                'jam_masuk_face'  => $jamMasukF ?: '',
                'jam_pulang_face' => $jamPulangF ?: '',
                'presensi_face'   => $presensiFaceStr,
                'status_apic'     => $hasCuti ? $cutiData['jenis_cuti'] : 'Tidak Cuti',
                'no_surat'        => $hasCuti ? $cutiData['nomor_surat'] : '-',
                'tipe_status'     => ($statusFinal === 'BA' ? 'selisih_face' : ($statusFinal === 'Cuti' ? 'match_cuti' : 'cuti_belum_sikep')),
                'label_status'    => ($statusFinal === 'Lupa Absen') ? 'Tidak Absen Masuk (Hukuman Kedisiplinan)' : ($statusFinal === 'BA' ? $baLabelF : $statusFinal),
                'keterangan'      => $keterangan,
                'rekomendasi'     => $rekomendasi
            ];
        }

        // Simpan Hasil ke Session
        $_SESSION['hasil_automasi_presensi'] = [
            'timestamp'     => date('Y-m-d H:i:s'),
            'tgl_cek'       => $tgl_cek,
            'periode_label' => $periode_label,
            'stats'         => $stats,
            'items'         => $items,
            'is_demo'       => isset($_POST['simulasi_demo'])
        ];

        $pesan_sukses = "Pengecekan presensi selesai! Total: <b>{$stats['total']}</b> data | Absensi: <b>{$stats['absensi']}</b> | Cuti: <b>{$stats['cuti']}</b> | Wajib BA: <b>{$stats['ba']}</b> | Lupa Absen: <b>{$stats['lupa_absen']}</b>";
    }
}

// 8. Ambil Hasil & Query Dokumen Terkait di e-Doc

$hasil = $_SESSION['hasil_automasi_presensi'] ?? null;
$stats = $hasil['stats'] ?? null;
$items = $hasil['items'] ?? [];
$tgl_cek_val = $_POST['tgl_cek'] ?? ($hasil['tgl_cek'] ?? '');

// Petakan dokumen yang sudah diunggah untuk tanggal pengecekan
$edoc_docs = [];
if ($koneksi && !empty($tgl_cek_val)) {
    ensure_edoc_ready($koneksi);
    $tgl_cek_norm = normalize_date($tgl_cek_val);
    $tgl_cek_esc = mysqli_real_escape_string($koneksi, $tgl_cek_norm ?: $tgl_cek_val);
    $tgl_cek_raw_esc = mysqli_real_escape_string($koneksi, $tgl_cek_val);
    $qDocs = mysqli_query($koneksi, "SELECT e.*, u.nip, u.nama_lengkap 
                                     FROM tbl_edoc e 
                                     LEFT JOIN users u ON e.id_user = u.id_user 
                                     WHERE (e.tgl_dokumen = '$tgl_cek_esc' OR e.tgl_dokumen = '$tgl_cek_raw_esc')
                                       AND e.kategori_edoc IN ('ba_sikep', 'lupa_absen', 'ba_presensi')
                                     ORDER BY e.id_edoc DESC");
    if ($qDocs) {
        while ($d = mysqli_fetch_assoc($qDocs)) {
            $dNip = clean_nip($d['nip']);
            $kat = ($d['kategori_edoc'] === 'ba_presensi') ? 'ba_sikep' : $d['kategori_edoc'];
            if ($dNip && !isset($edoc_docs[$dNip][$kat])) {
                $edoc_docs[$dNip][$kat] = $d;
            }
            if (!empty($d['id_user'])) {
                $edoc_docs['uid_' . $d['id_user']][$kat] = $d;
            }
            if (!empty($d['nama_lengkap'])) {
                $edoc_docs['nama_' . strtolower(trim($d['nama_lengkap']))][$kat] = $d;
            }
            if (preg_match('/(?:NIP|nip)[:\s]*([0-9A-Za-z]+)/', $d['keterangan'] ?? '', $mNip)) {
                $mNipClean = clean_nip($mNip[1]);
                if (!isset($edoc_docs[$mNipClean][$kat])) {
                    $edoc_docs[$mNipClean][$kat] = $d;
                }
            }
        }
    }
}
?>

<style>
    :root {
        --pn-green: #004d00;
        --pn-green-dark: #003600;
        --pn-green-light: #1b5e20;
        --pn-gold: #F9A825;
        --pn-gold-hover: #f57f17;
        --pn-bg: #F4F6F9;
        --text-dark: #2c3e50;
    }

    body { font-family: 'Poppins', sans-serif !important; background-color: var(--pn-bg); }

    .page-header-title {
        border-left: 5px solid var(--pn-gold);
        padding-left: 15px;
        color: var(--pn-green) !important;
        font-weight: 700;
        font-size: 1.5rem;
        margin-bottom: 5px;
    }
    .page-header-subtitle {
        color: #5a738e;
        font-size: 0.88rem;
        margin-left: 20px;
        margin-bottom: 25px;
    }

    .card-pn-custom {
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.05);
        background: #fff;
        overflow: hidden;
        margin-bottom: 25px;
        transition: all 0.25s ease;
    }

    .card-header-green {
        background: linear-gradient(135deg, var(--pn-green) 0%, var(--pn-green-light) 100%);
        color: white;
        padding: 15px 22px;
        border-bottom: 3px solid var(--pn-gold);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .card-header-green h6 {
        font-weight: 600;
        font-size: 1.02rem;
        letter-spacing: 0.3px;
        margin: 0;
    }

    /* Step Card */
    .step-badge {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background-color: var(--pn-gold);
        color: #000;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: 10px;
        font-size: 0.9rem;
    }

    .upload-box {
        border: 2px dashed #b7d5be;
        border-radius: 12px;
        padding: 20px 15px;
        text-align: center;
        background-color: #fafdff;
        cursor: pointer;
        transition: all 0.25s ease;
        position: relative;
    }
    .upload-box:hover {
        border-color: var(--pn-green);
        background-color: #f1f8e9;
    }
    .upload-box input[type="file"] {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
        z-index: 10;
    }
    .btn-choose-file {
        pointer-events: none;
        border-radius: 8px;
        font-size: 0.82rem;
        transition: all 0.2s ease;
    }
    .upload-box:hover .btn-choose-file {
        transform: scale(1.05);
    }
    .upload-box.has-file {
        border-color: #2e7d32;
        background-color: #e8f5e9;
    }

    /* Input Clean */
    .form-label-pn {
        font-weight: 600;
        font-size: 0.85rem;
        color: var(--text-dark);
        margin-bottom: 6px;
        display: block;
    }
    .input-group-clean {
        display: flex;
        align-items: center;
        border: 1px solid #d1d3e2;
        border-radius: 8px;
        background-color: #fff;
        transition: all 0.3s ease;
        overflow: hidden;
        height: 46px;
        width: 100%;
        position: relative;
    }
    .input-group-clean:focus-within {
        border-color: var(--pn-green);
        box-shadow: 0 0 0 3px rgba(0, 77, 0, 0.12);
    }
    .input-icon-clean {
        width: 44px;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--pn-green);
        background-color: #f8f9fc;
        border-right: 1px solid #eaecf4;
        font-size: 1.05rem;
        flex-shrink: 0;
    }
    .form-control-clean {
        flex: 1;
        border: none;
        height: 100%;
        width: 100%;
        padding: 0 14px;
        font-size: 0.92rem;
        color: #495057;
        background: transparent;
        outline: none;
        cursor: pointer;
    }

    /* Buttons */
    .btn-pn-solid {
        background-color: var(--pn-green);
        color: #fff;
        border: 2px solid var(--pn-green);
        font-weight: 600;
        border-radius: 9px;
        padding: 9px 20px;
        transition: all 0.25s ease;
    }
    .btn-pn-solid:hover {
        background-color: var(--pn-green-dark);
        border-color: var(--pn-green-dark);
        color: var(--pn-gold);
    }
    .btn-pn-gold {
        background-color: var(--pn-gold);
        color: #000;
        border: 2px solid var(--pn-gold);
        font-weight: 600;
        border-radius: 9px;
        padding: 9px 18px;
        transition: all 0.25s ease;
    }
    .btn-pn-gold:hover {
        background-color: var(--pn-gold-hover);
        color: #000;
    }

    /* KPI Cards */
    .kpi-card {
        border-radius: 12px;
        padding: 16px 18px;
        color: #fff;
        position: relative;
        overflow: hidden;
        margin-bottom: 18px;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.06);
        transition: transform 0.2s ease;
    }
    .kpi-card:hover { transform: translateY(-3px); }
    .kpi-card .kpi-num { font-size: 2rem; font-weight: 700; line-height: 1.1; }
    .kpi-card .kpi-label { font-size: 0.82rem; font-weight: 500; opacity: 0.95; margin-top: 4px; }
    .kpi-card .kpi-icon {
        position: absolute;
        right: 12px;
        bottom: 10px;
        font-size: 3.2rem;
        opacity: 0.18;
    }
    .kpi-green  { background: linear-gradient(135deg, #1b5e20 0%, #2e7d32 100%); }
    .kpi-red    { background: linear-gradient(135deg, #b71c1c 0%, #c62828 100%); }
    .kpi-amber  { background: linear-gradient(135deg, #e65100 0%, #ef6c00 100%); }
    .kpi-blue   { background: linear-gradient(135deg, #0277bd 0%, #0288d1 100%); }
    .kpi-dark   { background: linear-gradient(135deg, #263238 0%, #37474f 100%); }

    /* Filter Pills */
    .filter-btn-pill {
        border-radius: 20px;
        padding: 5px 14px;
        font-size: 0.82rem;
        font-weight: 600;
        margin-right: 5px;
        margin-bottom: 6px;
        border: 1px solid #d1d5db;
        background-color: #fff;
        color: var(--text-dark);
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .filter-btn-pill.active, .filter-btn-pill:hover {
        background-color: var(--pn-green);
        color: #fff;
        border-color: var(--pn-green);
    }

    /* 4-Kolom Table Minimalis & Responsif */
    .table-responsive {
        overflow-x: auto;
        overflow-y: visible !important;
    }
    .table-pn-4col {
        margin-bottom: 70px;
    }
    .table-pn-4col thead th {
        background-color: var(--pn-green);
        color: #ffffff;
        font-size: 0.84rem;
        font-weight: 600;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        border-bottom: 3px solid var(--pn-gold) !important;
        vertical-align: middle !important;
        padding: 12px 14px;
    }
    .table-pn-4col tbody td {
        vertical-align: middle !important;
        padding: 12px 14px;
        border-bottom: 1px solid #eef2f5;
    }
    .table-pn-4col tbody tr:hover {
        background-color: #f7faf7;
    }

    /* Tombol Aksi Ikon Square Rounded dengan Background Tipis (18-20px Icon) */
    .btn-icon-action {
        width: 38px;
        height: 38px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none !important;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        margin: 0 3px;
        outline: none;
    }
    .btn-icon-action i {
        font-size: 19px;
        line-height: 1;
    }

    /* 1. Upload: Ikon Hijau + Background Tipis */
    .btn-icon-green {
        color: #2e7d32;
        background-color: rgba(46, 125, 50, 0.12);
        border-color: rgba(46, 125, 50, 0.28);
    }
    .btn-icon-green:hover, .btn-icon-green:focus {
        color: #1b5e20;
        background-color: rgba(46, 125, 50, 0.24);
        border-color: #2e7d32;
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(46, 125, 50, 0.2);
    }

    /* 2. Download: Ikon Biru + Background Tipis */
    .btn-icon-blue {
        color: #0288d1;
        background-color: rgba(2, 136, 209, 0.12);
        border-color: rgba(2, 136, 209, 0.28);
    }
    .btn-icon-blue:hover, .btn-icon-blue:focus {
        color: #01579b;
        background-color: rgba(2, 136, 209, 0.24);
        border-color: #0288d1;
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(2, 136, 209, 0.2);
    }

    /* 3. Hapus: Ikon Merah + Background Tipis */
    .btn-icon-red {
        color: #d32f2f;
        background-color: rgba(211, 47, 47, 0.12);
        border-color: rgba(211, 47, 47, 0.28);
    }
    .btn-icon-red:hover, .btn-icon-red:focus {
        color: #b71c1c;
        background-color: rgba(211, 47, 47, 0.24);
        border-color: #d32f2f;
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(211, 47, 47, 0.2);
    }

    /* Disabled State untuk Hapus jika belum ada dokumen */
    .btn-icon-action.btn-icon-disabled, .btn-icon-action:disabled {
        opacity: 0.35;
        cursor: not-allowed !important;
        transform: none !important;
        box-shadow: none !important;
        pointer-events: auto;
    }
</style>

<div class="container-fluid py-3">

    <!-- Header Judul -->
    <div class="mb-3">
        <h1 class="page-header-title">
            <i class="fas fa-clipboard-check mr-2 text-warning"></i> Automasi Presensi & Cross-Check Cuti SI-APIC
        </h1>
        <div class="page-header-subtitle mb-0">
            Rekonsiliasi Otomatis Data Presensi SIKEP, Mesin Face Recognition, dan Validitas Cuti SI-APIC (BA SIKEP)
        </div>
    </div>

    <!-- Alert Notifikasi -->
    <?php if ($pesan_error): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-exclamation-triangle mr-2"></i> <?= $pesan_error ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    <?php endif; ?>

    <?php if ($pesan_sukses): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle mr-2"></i> <?= $pesan_sukses ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    <?php endif; ?>

    <!-- Card Form Upload & Parameter Pengecekan -->
    <div class="card card-pn-custom">
        <div class="card-header-green">
            <h6><i class="fas fa-file-upload mr-2 text-warning"></i> Unggah Data Presensi & Sinkronisasi Cuti</h6>
            <a href="index.php?page=edoc_ba_sikep" class="badge badge-light px-2 py-1 text-dark" style="font-weight: 600;">
                <i class="fas fa-shield-alt mr-1 text-success"></i> e-Doc BA SIKEP
            </a>
        </div>
        <div class="card-body p-4">
            <form action="index.php?page=automasi_presensi" method="POST" enctype="multipart/form-data" id="formPresensi">
                <div class="row">

                    <!-- Step 1: File SIKEP (Excel) -->
                    <div class="col-lg-4 col-md-6 mb-3">
                        <div class="d-flex align-items-center mb-2">
                            <span class="step-badge">1</span>
                            <label class="font-weight-bold mb-0">Input Data SIKEP (Excel)</label>
                            <span class="text-danger ml-1">*</span>
                        </div>
                        <div class="upload-box" id="boxSikep">
                            <i class="fas fa-file-excel fa-2x text-success mb-2"></i>
                            <div class="font-weight-bold text-dark small mb-2" id="labelSikep">Pilih / Drag File SIKEP (.xlsx, .xls, .csv)</div>
                            <div class="my-2">
                                <button type="button" class="btn btn-sm btn-outline-success font-weight-bold px-3 py-1 shadow-sm btn-choose-file" id="btnChooseSikep">
                                    <i class="fas fa-folder-open mr-1"></i> Choose File
                                </button>
                            </div>
                            <div class="text-muted" style="font-size: 0.72rem;">File rekap presensi atau absensi dari aplikasi SIKEP</div>
                            <input type="file" name="file_sikep" id="file_sikep" accept=".xlsx,.xls,.csv" required onchange="previewFilename(this, 'labelSikep', 'boxSikep', 'btnChooseSikep')">
                        </div>
                        <div class="text-right mt-2">
                            <a href="index.php?page=automasi_presensi&action=download_template&type=sikep" class="small font-weight-bold text-success">
                                <i class="fas fa-download mr-1"></i> Unduh Template Excel SIKEP
                            </a>
                        </div>
                    </div>

                    <!-- Step 2: File Face (Excel) -->
                    <div class="col-lg-4 col-md-6 mb-3">
                        <div class="d-flex align-items-center mb-2">
                            <span class="step-badge" style="background-color: #81d4fa; color: #01579b;">2</span>
                            <label class="font-weight-bold mb-0">Input Data Face (Excel)</label>
                            <span class="text-danger ml-1">*</span>
                        </div>
                        <div class="upload-box" id="boxFace">
                            <i class="fas fa-user-clock fa-2x text-info mb-2"></i>
                            <div class="font-weight-bold text-dark small mb-2" id="labelFace">Pilih / Drag File Face Presensi (.xlsx, .xls, .csv)</div>
                            <div class="my-2">
                                <button type="button" class="btn btn-sm btn-outline-info font-weight-bold px-3 py-1 shadow-sm btn-choose-file" id="btnChooseFace">
                                    <i class="fas fa-folder-open mr-1"></i> Choose File
                                </button>
                            </div>
                            <div class="text-muted" style="font-size: 0.72rem;">Log mesin biometric / scan presensi wajah pegawai</div>
                            <input type="file" name="file_face" id="file_face" accept=".xlsx,.xls,.csv" required onchange="previewFilename(this, 'labelFace', 'boxFace', 'btnChooseFace')">
                        </div>
                        <div class="text-right mt-2">
                            <a href="index.php?page=automasi_presensi&action=download_template&type=face" class="small font-weight-bold text-info">
                                <i class="fas fa-download mr-1"></i> Unduh Template Excel Face
                            </a>
                        </div>
                    </div>

                    <!-- Step 3: Periode & Sinkronisasi SI-APIC -->
                    <div class="col-lg-4 col-md-12 mb-3">
                        <div class="d-flex align-items-center mb-2">
                            <span class="step-badge" style="background-color: #c8e6c9; color: #1b5e20;">3</span>
                            <label class="font-weight-bold mb-0">Periode & Sinkronisasi SI-APIC</label>
                        </div>
                        
                        <div class="p-3 bg-light rounded-lg border">
                            <div class="form-group mb-2">
                                <label class="form-label-pn small font-weight-bold text-muted mb-1">
                                    Tanggal Pengecekan <span class="text-danger">*</span>
                                </label>
                                <div class="input-group-clean">
                                    <div class="input-icon-clean"><i class="far fa-calendar-alt"></i></div>
                                    <input type="date" name="tgl_cek" id="tgl_cek" class="form-control-clean"
                                           value="<?= htmlspecialchars($tgl_cek_val ?? '') ?>"
                                           required
                                           onclick="this.showPicker()" onfocus="this.showPicker()">
                                </div>
                                <small class="text-muted mt-1 d-block" style="font-size: 0.72rem;">
                                    <i class="fas fa-info-circle mr-1 text-info"></i> Tanggal presensi yang akan dicross-check dengan cuti SI-APIC
                                </small>
                            </div>

                            <div class="mt-3">
                                <button type="submit" name="proses_komparasi" class="btn btn-pn-solid btn-block btn-sm py-2">
                                    <i class="fas fa-sync-alt mr-1"></i> Mulai Komparasi Presensi
                                </button>
                                <button type="submit" name="simulasi_demo" formnovalidate class="btn btn-pn-gold btn-block btn-sm py-2 mt-2" title="Uji coba langsung dengan data demo PN Yogyakarta">
                                    <i class="fas fa-bolt mr-1"></i> Uji Coba Cepat (Data Demo)
                                </button>
                            </div>
                        </div>
                    </div>

                </div>
            </form>
        </div>
    </div>

    <!-- HASIL ANALISIS / OUTPUT AUTOMATED PRESENSI -->
    <?php if ($hasil && !empty($items)): ?>
        
        <!-- Baris Info Periode & Aksi Export / Arsip -->
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 p-3 bg-white rounded-lg shadow-sm">
            <div class="d-flex align-items-center mb-2 mb-md-0">
                <span class="badge badge-success px-3 py-2 mr-2" style="font-size: 0.88rem; border-radius: 8px;">
                    <i class="fas fa-calendar-check mr-1"></i> Tanggal Pengecekan: <?= htmlspecialchars($hasil['periode_label']) ?>
                </span>
                <?php if (!empty($hasil['is_demo'])): ?>
                    <span class="badge badge-warning px-2 py-2 text-dark font-weight-bold" style="border-radius: 8px;">
                        <i class="fas fa-flask mr-1"></i> Data Demo
                    </span>
                <?php endif; ?>
                <span class="text-muted small ml-2 d-none d-md-inline">
                    Diperiksa: <?= date('d M Y H:i', strtotime($hasil['timestamp'])) ?> WIB
                </span>
            </div>

            <div class="d-flex flex-wrap align-items-center">
                <form action="index.php?page=automasi_presensi" method="POST" class="d-inline mr-2 mb-1">
                    <button type="submit" name="arsipkan_ke_edoc" class="btn btn-sm btn-success font-weight-bold shadow-sm" title="Arsipkan Berita Acara ini ke menu e-Doc BA SIKEP">
                        <i class="fas fa-archive mr-1"></i> Simpan ke e-Doc
                    </button>
                </form>
                <a href="index.php?page=automasi_presensi&action=export_ba" class="btn btn-sm btn-pn-solid mr-2 mb-1" title="Unduh Berita Acara Rekapitulasi Presensi (.xlsx)">
                    <i class="fas fa-file-excel mr-1 text-warning"></i> Unduh BA (.xlsx)
                </a>
                <a href="index.php?page=automasi_presensi&action=reset" class="btn btn-sm btn-light border text-danger mb-1" title="Hapus Hasil & Mulai Baru">
                    <i class="fas fa-redo-alt mr-1"></i> Reset
                </a>
            </div>
        </div>

        <!-- 5 KPI Cards: Total, Absensi, Cuti, Wajib BA, Lupa Absen -->
        <div class="row">
            <div class="col-xl col-md-4 col-sm-6 mb-2">
                <div class="kpi-card kpi-dark">
                    <div class="kpi-num"><?= $stats['total'] ?></div>
                    <div class="kpi-label">Total Pegawai</div>
                    <i class="fas fa-users kpi-icon"></i>
                </div>
            </div>
            <div class="col-xl col-md-4 col-sm-6 mb-2">
                <div class="kpi-card kpi-green">
                    <div class="kpi-num"><?= $stats['absensi'] ?></div>
                    <div class="kpi-label">Absensi (Hadir)</div>
                    <i class="fas fa-user-check kpi-icon"></i>
                </div>
            </div>
            <div class="col-xl col-md-4 col-sm-6 mb-2">
                <div class="kpi-card kpi-blue">
                    <div class="kpi-num"><?= $stats['cuti'] ?></div>
                    <div class="kpi-label">Cuti Disetujui</div>
                    <i class="fas fa-umbrella-beach kpi-icon"></i>
                </div>
            </div>
            <div class="col-xl col-md-6 col-sm-6 mb-2">
                <div class="kpi-card kpi-amber">
                    <div class="kpi-num"><?= $stats['ba'] ?></div>
                    <div class="kpi-label">Wajib BA</div>
                    <i class="fas fa-file-signature kpi-icon"></i>
                </div>
            </div>
            <div class="col-xl col-md-6 col-sm-12 mb-2">
                <div class="kpi-card kpi-red">
                    <div class="kpi-num"><?= $stats['lupa_absen'] ?></div>
                    <div class="kpi-label">Tidak Absen Masuk</div>
                    <i class="fas fa-user-times kpi-icon"></i>
                </div>
            </div>
        </div>

        <!-- TABEL HASIL 4 KOLOM (No., Nama, Status, Aksi) -->
        <div class="card card-pn-custom">
            <div class="card-header-green">
                <h6><i class="fas fa-table mr-2 text-warning"></i> Output Rekonsiliasi & Status Presensi Pegawai</h6>
                <div class="small text-white-50">
                    Menampilkan 4 Kolom: No., Nama, Status, Aksi
                </div>
            </div>

            <div class="card-body p-4">
                <!-- Bar Filter Status & Pencarian Nama -->
                <div class="row align-items-center mb-3">
                    <div class="col-lg-7 col-md-12 mb-2">
                        <div class="d-flex flex-wrap align-items-center">
                            <span class="small font-weight-bold text-muted mr-2">Filter Status:</span>
                            <button type="button" class="filter-btn-pill active" onclick="filterTabel('all', this)">
                                Semua (<?= count($items) ?>)
                            </button>
                            <button type="button" class="filter-btn-pill text-success" onclick="filterTabel('Absensi', this)">
                                <i class="fas fa-check-circle mr-1"></i> Absensi (<?= $stats['absensi'] ?>)
                            </button>
                            <button type="button" class="filter-btn-pill text-info" onclick="filterTabel('Cuti', this)">
                                <i class="fas fa-umbrella-beach mr-1"></i> Cuti (<?= $stats['cuti'] ?>)
                            </button>
                            <button type="button" class="filter-btn-pill text-warning font-weight-bold" onclick="filterTabel('BA', this)">
                                <i class="fas fa-file-signature mr-1"></i> BA (<?= $stats['ba'] ?>)
                            </button>
                            <button type="button" class="filter-btn-pill text-danger font-weight-bold" onclick="filterTabel('Tidak Absen Masuk', this)">
                                <i class="fas fa-user-times mr-1"></i> Tidak Absen Masuk (<?= $stats['lupa_absen'] ?>)
                            </button>
                        </div>
                    </div>

                    <div class="col-lg-5 col-md-12 mb-2">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text bg-white border-right-0" style="border-radius: 8px 0 0 8px;">
                                    <i class="fas fa-search text-muted"></i>
                                </span>
                            </div>
                            <input type="text" id="cariNamaPegawai" class="form-control border-left-0" 
                                   placeholder="Cari Nama Pegawai atau NIP..." style="border-radius: 0 8px 8px 0; height: 38px;">
                        </div>
                    </div>
                </div>

                <!-- TABEL 4 KOLOM -->
                <div class="table-responsive">
                    <table class="table table-hover table-pn-4col" id="tablePresensi" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th width="5%" class="text-center">No.</th>
                                <th width="55%">Nama</th>
                                <th width="20%" class="text-center">Status</th>
                                <th width="20%" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1; 
                            foreach ($items as $row): 
                                $nipClean = clean_nip($row['nip']);
                                $uidKey   = 'uid_' . ($row['id_user'] ?? 0);
                                $namaKey  = 'nama_' . strtolower(trim($row['nama']));
                                $docBA    = $edoc_docs[$nipClean]['ba_sikep'] ?? ($edoc_docs[$uidKey]['ba_sikep'] ?? ($edoc_docs[$namaKey]['ba_sikep'] ?? null));
                                $docLupa  = $edoc_docs[$nipClean]['lupa_absen'] ?? ($edoc_docs[$uidKey]['lupa_absen'] ?? ($edoc_docs[$namaKey]['lupa_absen'] ?? null));
                                $escNama  = htmlspecialchars(addslashes($row['nama']));
                            ?>
                                <tr>
                                    <!-- 1. Kolom NO -->
                                    <td class="text-center font-weight-bold text-muted"><?= $no++ ?></td>

                                    <!-- 2. Kolom NAMA -->
                                    <td>
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div>
                                                <div class="font-weight-bold text-dark" style="font-size: 0.95rem;">
                                                    <?= htmlspecialchars($row['nama']) ?>
                                                </div>
                                                <div class="text-muted small">
                                                    NIP. <?= htmlspecialchars($row['nip']) ?> <?= (!empty($row['jabatan']) && $row['jabatan'] !== '-') ? ' &bull; ' . htmlspecialchars($row['jabatan']) : '' ?>
                                                </div>

                                                <!-- Detail Keterlambatan / Pulang Awal / Catatan Status / Izin -->
                                                <?php if ($row['status_final'] === 'Absensi'): ?>
                                                    <?php
                                                    $jadwalRow = $row['jadwal'] ?? get_jadwal_presensi($row['tanggal'] ?? '');
                                                    $pulangRow = $row['pulang_awal'] ?? ['status' => 'kosong'];
                                                    ?>
                                                    <div class="mt-1 d-flex flex-wrap" style="gap: 4px;">
                                                        <?php if ($row['keterlambatan']['status'] === 'terlambat'): ?>
                                                            <span class="badge badge-warning text-dark font-weight-bold px-2 py-1" style="font-size: 0.72rem; border-radius: 6px;">
                                                                <i class="fas fa-clock mr-1"></i> Terlambat <?= $row['keterlambatan']['menit'] ?> mnt (Masuk: <?= htmlspecialchars($row['keterlambatan']['jam']) ?> / Batas <?= htmlspecialchars($jadwalRow['jam_masuk_label']) ?>)
                                                            </span>
                                                        <?php elseif ($row['keterlambatan']['status'] === 'tepat'): ?>
                                                            <span class="badge badge-light border text-success px-2 py-1" style="font-size: 0.72rem; border-radius: 6px;">
                                                                <i class="fas fa-check-circle mr-1"></i> Masuk: <?= htmlspecialchars($row['keterlambatan']['jam']) ?> (Tepat, batas <?= htmlspecialchars($jadwalRow['jam_masuk_label']) ?>)
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if ($pulangRow['status'] === 'awal'): ?>
                                                            <span class="badge badge-danger px-2 py-1" style="font-size: 0.72rem; border-radius: 6px;">
                                                                <i class="fas fa-walking mr-1"></i> Pulang Awal <?= $pulangRow['menit'] ?> mnt (<?= htmlspecialchars($pulangRow['jam']) ?> / 16:30)
                                                            </span>
                                                        <?php elseif ($pulangRow['status'] === 'sesuai'): ?>
                                                            <span class="badge badge-light border text-primary px-2 py-1" style="font-size: 0.72rem; border-radius: 6px;">
                                                                <i class="fas fa-sign-out-alt mr-1"></i> Pulang: <?= htmlspecialchars($pulangRow['jam']) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($row['status_final'] === 'Cuti'): ?>
                                                    <div class="mt-1 small" style="color: #0277bd;">
                                                        <i class="fas fa-calendar-check mr-1"></i> Izin Cuti: <?= htmlspecialchars($row['status_apic']) ?>
                                                        <?php if (!empty($row['no_surat']) && $row['no_surat'] !== '-'): ?>
                                                            <span class="text-muted font-italic">(No. <?= htmlspecialchars($row['no_surat']) ?>)</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($row['status_final'] === 'BA'): ?>
                                                    <div class="mt-1 small font-weight-bold text-warning">
                                                        <i class="fas fa-exclamation-circle mr-1"></i> <?= htmlspecialchars($row['ba_label_waktu'] ?? 'Wajib BA') ?> — Face: <?= htmlspecialchars($row['presensi_face']) ?>
                                                    </div>
                                                <?php elseif ($row['status_final'] === 'Lupa Absen'): ?>
                                                    <div class="mt-1 small text-danger font-weight-bold">
                                                        <i class="fas fa-exclamation-triangle mr-1"></i> Tidak ada SIKEP & Face (Hukuman Kedisiplinan)
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($row['has_izin_pulang'])): ?>
                                                    <div class="mt-1">
                                                        <span class="badge badge-info px-2 py-1" style="font-size: 0.69rem; border-radius: 6px;">
                                                            <i class="fas fa-walking mr-1"></i> Izin Pulang Awal: <?= htmlspecialchars($row['izin_pulang_info']) ?>
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($row['has_izin_keluar'])): ?>
                                                    <div class="mt-1">
                                                        <span class="badge badge-secondary px-2 py-1" style="font-size: 0.69rem; border-radius: 6px;">
                                                            <i class="fas fa-door-open mr-1"></i> Izin Keluar: <?= htmlspecialchars($row['izin_keluar_info']) ?>
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <div>
                                                <button type="button" class="btn btn-sm btn-light border text-primary ml-2 shadow-sm" 
                                                        onclick='bukaDetailPegawai(<?= json_encode($row, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)'
                                                        title="Lihat Detail Lengkap Pegawai">
                                                    <i class="fas fa-info-circle mr-1"></i> Detail
                                                </button>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- 3. Kolom STATUS -->
                                    <td class="text-center align-middle">
                                        <?php if ($row['status_final'] === 'Absensi'): ?>
                                            <span class="badge badge-pill badge-success px-3 py-2" style="font-size: 0.84rem; font-weight: 600; background-color: #2e7d32;">
                                                <i class="fas fa-user-check mr-1"></i> Absensi
                                            </span>
                                        <?php elseif ($row['status_final'] === 'Cuti'): ?>
                                            <span class="badge badge-pill badge-info px-3 py-2" style="font-size: 0.84rem; font-weight: 600; background-color: #0288d1;">
                                                <i class="fas fa-umbrella-beach mr-1"></i> Cuti
                                            </span>
                                        <?php elseif ($row['status_final'] === 'BA'): ?>
                                            <span class="badge badge-pill badge-warning text-dark px-3 py-2" style="font-size: 0.80rem; font-weight: 700; background-color: #ffa000;">
                                                <i class="fas fa-file-signature mr-1"></i> BA
                                            </span>
                                            <div class="small font-weight-bold text-dark mt-1" style="font-size: 0.7rem;">
                                                <?= htmlspecialchars($row['ba_label_waktu'] ?? '') ?>
                                            </div>
                                        <?php elseif ($row['status_final'] === 'Lupa Absen'): ?>
                                            <span class="badge badge-pill badge-danger px-2 py-2" style="font-size: 0.76rem; font-weight: 600; background-color: #d32f2f;">
                                                <i class="fas fa-user-times mr-1"></i> Tidak Absen Masuk
                                            </span>
                                            <div class="small text-danger font-weight-bold mt-1" style="font-size: 0.68rem;">Hukuman Kedisiplinan</div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- 4. Kolom AKSI -->
                                    <td class="text-center align-middle">
                                        <?php if ($row['status_final'] === 'Absensi' || $row['status_final'] === 'Cuti'): ?>
                                            <!-- Status Absensi dan Cuti tampil tanda strip "-" -->
                                            <span class="text-muted font-weight-bold" style="font-size: 1.25rem;">-</span>
                                        <?php elseif ($row['status_final'] === 'BA'): ?>
                                            <?php
                                            $baScopeRow = $row['ba_scope'] ?? 'keduanya';
                                            $showBaHadir  = ($baScopeRow === 'hadir' || $baScopeRow === 'keduanya');
                                            $showBaPulang = ($baScopeRow === 'pulang' || $baScopeRow === 'keduanya');
                                            $jamMasukFaceRow  = $row['jam_masuk_face'] ?: '07:45';
                                            $jamPulangFaceRow = $row['jam_pulang_face'] ?: '16:30';
                                            ?>
                                            <!-- Tombol Cetak/Buat BA SIKEP sesuai kondisi (Hanya Hadir / Hanya Pulang / Keduanya) -->
                                            <div class="d-flex flex-wrap justify-content-center mb-1" style="gap: 4px;">
                                                <?php if ($showBaHadir): ?>
                                                    <a href="pages/cetak_ba_sikep.php?jenis=sikep_hadir&nip=<?= urlencode($row['nip']) ?>&nama=<?= urlencode($row['nama']) ?>&jabatan=<?= urlencode($row['jabatan']) ?>&tgl=<?= urlencode($row['tanggal']) ?>&jam=<?= urlencode($jamMasukFaceRow) ?>"
                                                       target="_blank"
                                                       class="btn btn-sm btn-warning text-dark font-weight-bold py-0 px-2"
                                                       style="font-size: 0.72rem; border-radius: 6px;"
                                                       title="Cetak Template BA SIKEP Hadir">
                                                        <i class="fas fa-sign-in-alt mr-1"></i> BA Hadir
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($showBaPulang): ?>
                                                    <a href="pages/cetak_ba_sikep.php?jenis=sikep_pulang&nip=<?= urlencode($row['nip']) ?>&nama=<?= urlencode($row['nama']) ?>&jabatan=<?= urlencode($row['jabatan']) ?>&tgl=<?= urlencode($row['tanggal']) ?>&jam=<?= urlencode($jamPulangFaceRow) ?>"
                                                       target="_blank"
                                                       class="btn btn-sm btn-info text-white font-weight-bold py-0 px-2"
                                                       style="font-size: 0.72rem; border-radius: 6px;"
                                                       title="Cetak Template BA SIKEP Pulang">
                                                        <i class="fas fa-sign-out-alt mr-1"></i> BA Pulang
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                            <!-- Tombol Upload (Hijau), Download (Biru), Hapus (Merah) -->
                                            <div class="d-inline-flex align-items-center justify-content-center">
                                                <button type="button" 
                                                        class="btn-icon-action btn-icon-green" 
                                                        data-toggle="tooltip" data-placement="top" 
                                                        title="Upload Surat BA yang sudah diisi pegawai"
                                                        onclick="bukaModalUpload('ba_sikep', '<?= htmlspecialchars($row['nip']) ?>', '<?= $escNama ?>', <?= (int)($row['id_user'] ?? 0) ?>, '<?= htmlspecialchars($row['tanggal']) ?>', 'Berita Acara (BA)')">
                                                    <i class="fas fa-upload"></i>
                                                </button>

                                                <a href="index.php?page=automasi_presensi&action=download_template&type=<?= $showBaHadir ? 'lupa_hadir' : 'lupa_pulang' ?>&nip=<?= urlencode($row['nip']) ?>&nama=<?= urlencode($row['nama']) ?>&tgl=<?= urlencode($row['tanggal']) ?>&jam_masuk=<?= urlencode($jamMasukFaceRow) ?>&jam_pulang=<?= urlencode($jamPulangFaceRow) ?>" 
                                                   class="btn-icon-action btn-icon-blue" 
                                                   data-toggle="tooltip" data-placement="top" 
                                                   title="Download Template BA SIKEP (.xlsx)">
                                                    <i class="fas fa-download"></i>
                                                </a>

                                                <?php if ($docBA): ?>
                                                    <button type="button" 
                                                            class="btn-icon-action btn-icon-red" 
                                                            data-toggle="tooltip" data-placement="top" 
                                                            title="Hapus Dokumen BA yang Diunggah"
                                                            onclick="konfirmasiHapusDoc(<?= (int)$docBA['id_edoc'] ?>, 'Berita Acara (BA)')">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" 
                                                            class="btn-icon-action btn-icon-red btn-icon-disabled" 
                                                            data-toggle="tooltip" data-placement="top" 
                                                            title="Belum ada dokumen BA yang diunggah" 
                                                            disabled>
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($docBA): ?>
                                                <div class="mt-1 small">
                                                    <span class="badge badge-success px-2 py-0" style="font-size: 0.68rem; border-radius: 4px;">
                                                        <i class="fas fa-check-circle mr-1"></i> Sudah Diupload: 
                                                        <a href="uploads/edoc/<?= urlencode($docBA['file_dokumen']) ?>" target="_blank" class="text-white font-weight-bold" title="Lihat Berkas Yang Diunggah">
                                                            <u>Lihat</u>
                                                        </a>
                                                    </span>
                                                </div>
                                            <?php else: ?>
                                                <div class="mt-1 small">
                                                    <span class="badge badge-warning text-dark px-2 py-0 font-weight-bold" style="font-size: 0.68rem; border-radius: 4px; border: 1px solid #d97706;">
                                                        <i class="fas fa-exclamation-triangle mr-1"></i> Belum Diupload
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($row['status_final'] === 'Lupa Absen'): ?>
                                            <!-- Status Lupa Absen: Tombol Upload (Hijau), Download (Biru), Hapus (Merah) -->
                                            <div class="d-inline-flex align-items-center justify-content-center">
                                                <!-- Upload: Ikon Hijau -->
                                                <button type="button" 
                                                        class="btn-icon-action btn-icon-green" 
                                                        data-toggle="tooltip" data-placement="top" 
                                                        title="Upload Surat Lupa Absen yang sudah diisi pegawai"
                                                        onclick="bukaModalUpload('lupa_absen', '<?= htmlspecialchars($row['nip']) ?>', '<?= $escNama ?>', <?= (int)($row['id_user'] ?? 0) ?>, '<?= htmlspecialchars($row['tanggal']) ?>', 'Surat Lupa Absen')">
                                                    <i class="fas fa-upload"></i>
                                                </button>

                                                <!-- Download: Ikon Biru (Template Surat Keterangan Lupa Presensi) -->
                                                <a href="index.php?page=automasi_presensi&action=download_template&type=lupa_absen&nip=<?= urlencode($row['nip']) ?>&nama=<?= urlencode($row['nama']) ?>&tgl=<?= urlencode($row['tanggal']) ?>" 
                                                   class="btn-icon-action btn-icon-blue" 
                                                   data-toggle="tooltip" data-placement="top" 
                                                   title="Download Template Surat Keterangan Lupa Presensi">
                                                    <i class="fas fa-download"></i>
                                                </a>

                                                <!-- Hapus: Ikon Merah -->
                                                <?php if ($docLupa): ?>
                                                    <button type="button" 
                                                            class="btn-icon-action btn-icon-red" 
                                                            data-toggle="tooltip" data-placement="top" 
                                                            title="Hapus Dokumen Surat Lupa Absen yang Diunggah"
                                                            onclick="konfirmasiHapusDoc(<?= (int)$docLupa['id_edoc'] ?>, 'Surat Lupa Absen')">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" 
                                                            class="btn-icon-action btn-icon-red btn-icon-disabled" 
                                                            data-toggle="tooltip" data-placement="top" 
                                                            title="Belum ada dokumen Surat Lupa Absen yang diunggah" 
                                                            disabled>
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($docLupa): ?>
                                                <div class="mt-1 small">
                                                    <span class="badge badge-success px-2 py-0" style="font-size: 0.68rem; border-radius: 4px;">
                                                        <i class="fas fa-check-circle mr-1"></i> Terunggah: 
                                                        <a href="uploads/edoc/<?= urlencode($docLupa['file_dokumen']) ?>" target="_blank" class="text-white font-weight-bold" title="Lihat Berkas Yang Diunggah">
                                                            <u>Lihat</u>
                                                        </a>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php else: ?>

        <!-- Banner Panduan Siap Pakai -->
        <div class="card card-pn-custom p-5 text-center">
            <div class="my-3">
                <i class="fas fa-clipboard-check fa-4x" style="color: #004d00; opacity: 0.35;"></i>
            </div>
            <h4 class="font-weight-bold text-dark">Automasi Presensi & Cross-Check Cuti SI-APIC Siap Digunakan</h4>
            <p class="text-muted mx-auto" style="max-width: 650px;">
                Unggah <b>File Excel Rekap Presensi SIKEP</b> dan berkas presensi <b>Mesin Face</b> pada formulir di atas, tentukan <b>Tanggal Pengecekan</b>, lalu klik tombol <b>"Mulai Komparasi Presensi"</b> untuk mencocokkan kehadiran dan validitas cuti dengan tabel 4 kolom sederhana.
            </p>
            <div class="mt-2">
                <form action="index.php?page=automasi_presensi" method="POST" class="d-inline">
                    <button type="submit" name="simulasi_demo" class="btn btn-pn-gold px-4 py-2 shadow-sm font-weight-bold">
                        <i class="fas fa-bolt mr-1"></i> Coba Demo Langsung (Tanpa Upload File)
                    </button>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<!-- MODAL UPLOAD DOKUMEN (BA ATAU SURAT LUPA ABSEN) -->
<div class="modal fade" id="modalUploadDoc" tabindex="-1" role="dialog" aria-labelledby="modalUploadDocLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <div class="modal-header text-white" id="modalUploadHeader" style="background: linear-gradient(135deg, #004d00 0%, #1b5e20 100%);">
                <h5 class="modal-title font-weight-bold" id="modalUploadDocLabel">
                    <i class="fas fa-file-upload mr-2 text-warning"></i> Unggah Dokumen
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="index.php?page=automasi_presensi" method="POST" enctype="multipart/form-data">
                <div class="modal-body p-4">
                    <input type="hidden" name="action_edoc" value="upload_dokumen">
                    <input type="hidden" name="kategori_dokumen" id="upload_kategori" value="ba_sikep">
                    <input type="hidden" name="target_nip" id="upload_nip" value="">
                    <input type="hidden" name="target_nama" id="upload_nama" value="">
                    <input type="hidden" name="target_id_user" id="upload_id_user" value="0">
                    <input type="hidden" name="tgl_dokumen" id="upload_tgl" value="">

                    <!-- Ringkasan Pegawai -->
                    <div class="p-3 bg-light rounded-lg border mb-3">
                        <div class="text-muted small">Target Pegawai:</div>
                        <div class="font-weight-bold text-dark" style="font-size: 1.05rem;" id="upload_display_nama">-</div>
                        <div class="text-secondary small">NIP. <span id="upload_display_nip">-</span></div>
                        <div class="text-muted small mt-1">Tanggal Presensi: <span id="upload_display_tgl" class="font-weight-bold text-success">-</span></div>
                    </div>

                    <div class="form-group">
                        <label class="font-weight-bold small text-dark">Nomor Surat / Dokumen <span class="text-muted font-weight-normal">(Opsional)</span></label>
                        <input type="text" name="nomor_surat" id="upload_nomor_surat" class="form-control" placeholder="Contoh: BA.W13.U1/Presensi/02/2026">
                    </div>

                    <div class="form-group">
                        <label class="font-weight-bold small text-dark">Pilih Berkas Dokumen <span class="text-danger">*</span></label>
                        <div class="custom-file">
                            <input type="file" name="file_dokumen" class="custom-file-input" id="file_dokumen" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required onchange="updateFileLabel(this)">
                            <label class="custom-file-label" for="file_dokumen" id="label_file_dokumen">Pilih berkas (PDF / Gambar / Doc)...</label>
                        </div>
                        <small class="form-text text-muted">Format: PDF, JPG, PNG, DOC, DOCX. Maksimal 15MB.</small>
                    </div>

                    <div class="form-group mb-0">
                        <label class="font-weight-bold small text-dark">Catatan Tambahan <span class="text-muted font-weight-normal">(Opsional)</span></label>
                        <textarea name="keterangan" class="form-control" rows="2" placeholder="Catatan singkat terkait dokumen presensi ini..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm px-4 font-weight-bold" id="btnSubmitUpload">
                        <i class="fas fa-cloud-upload-alt mr-1"></i> Simpan ke e-Doc
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL DETAIL PEGAWAI & PRESENSI -->
<div class="modal fade" id="modalDetailPegawai" tabindex="-1" role="dialog" aria-labelledby="modalDetailPegawaiLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #004d00 0%, #1b5e20 100%);">
                <h5 class="modal-title font-weight-bold" id="modalDetailPegawaiLabel">
                    <i class="fas fa-id-badge mr-2 text-warning"></i> Detail Presensi & Kehadiran Pegawai
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex align-items-center mb-3 pb-3 border-bottom">
                    <div class="mr-3">
                        <div class="rounded-circle d-flex align-items-center justify-content-center text-white" 
                             style="width: 52px; height: 52px; background-color: #004d00; font-size: 1.3rem; font-weight: 700;" id="detail_avatar">
                            P
                        </div>
                    </div>
                    <div>
                        <h5 class="font-weight-bold text-dark mb-0" id="detail_nama">-</h5>
                        <div class="text-muted small">NIP. <span id="detail_nip">-</span> &bull; <span id="detail_jabatan">-</span></div>
                        <div class="mt-1">
                            <span id="detail_status_badge" class="badge badge-pill badge-success px-3 py-1 font-weight-bold">-</span>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Rekap SIKEP -->
                    <div class="col-md-6 mb-3">
                        <div class="card h-100 border">
                            <div class="card-header bg-light py-2 font-weight-bold text-dark small">
                                <i class="fas fa-file-excel mr-1 text-success"></i> Data Presensi SIKEP
                            </div>
                            <div class="card-body p-3 small">
                                <table class="table table-borderless table-sm mb-0">
                                    <tr>
                                        <td width="42%" class="text-muted">Tanggal:</td>
                                        <td class="font-weight-bold text-dark" id="detail_sikep_tanggal">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Status SIKEP:</td>
                                        <td class="font-weight-bold" id="detail_sikep_status">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Jam Masuk:</td>
                                        <td class="font-weight-bold" id="detail_sikep_masuk">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Jam Pulang:</td>
                                        <td class="font-weight-bold" id="detail_sikep_pulang">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Keterlambatan:</td>
                                        <td id="detail_sikep_terlambat">-</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Rekap Mesin Face & Cuti SI-APIC -->
                    <div class="col-md-6 mb-3">
                        <div class="card h-100 border">
                            <div class="card-header bg-light py-2 font-weight-bold text-dark small">
                                <i class="fas fa-fingerprint mr-1 text-info"></i> Data Face & Validitas Cuti
                            </div>
                            <div class="card-body p-3 small">
                                <table class="table table-borderless table-sm mb-0">
                                    <tr>
                                        <td width="42%" class="text-muted">Log Scan Face:</td>
                                        <td class="font-weight-bold" id="detail_face_log">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Status Cuti:</td>
                                        <td class="font-weight-bold" id="detail_apic_cuti">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">No. Surat Cuti:</td>
                                        <td id="detail_apic_nosurat">-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Tindak Lanjut:</td>
                                        <td class="font-weight-bold text-primary" id="detail_tindak_lanjut">-</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-3 bg-light rounded-lg border mt-2 small">
                    <span class="font-weight-bold text-dark"><i class="fas fa-info-circle mr-1 text-info"></i> Kesimpulan Analisis:</span>
                    <div id="detail_keterangan" class="text-muted mt-1">-</div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm px-4" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- FORM GLOBAL HAPUS DOKUMEN -->
<form id="formHapusDocGlobal" action="index.php?page=automasi_presensi" method="POST" style="display:none;">
    <input type="hidden" name="action_edoc" value="hapus_dokumen">
    <input type="hidden" name="id_edoc" id="global_hapus_id_edoc" value="0">
</form>

<script>
function previewFilename(input, labelId, boxId, btnId) {
    if (input.files && input.files[0]) {
        var file = input.files[0];
        document.getElementById(labelId).innerHTML = '<span class="text-success"><i class="fas fa-check-circle mr-1"></i> ' + file.name + '</span> (' + (file.size / 1024).toFixed(1) + ' KB)';
        document.getElementById(boxId).style.borderColor = '#2e7d32';
        document.getElementById(boxId).style.backgroundColor = '#e8f5e9';
        if (btnId && document.getElementById(btnId)) {
            var shortName = file.name.length > 20 ? file.name.substring(0, 17) + '...' : file.name;
            document.getElementById(btnId).innerHTML = '<i class="fas fa-check mr-1"></i> ' + shortName;
            document.getElementById(btnId).className = 'btn btn-sm btn-success font-weight-bold px-3 py-1 shadow-sm btn-choose-file';
        }
    }
}

function updateFileLabel(input) {
    if (input.files && input.files[0]) {
        var label = document.getElementById('label_file_dokumen');
        if (label) {
            label.textContent = input.files[0].name;
        }
    }
}

function bukaModalUpload(kategori, nip, nama, id_user, tgl_cek, labelDoc) {
    document.getElementById('upload_kategori').value = kategori;
    document.getElementById('upload_nip').value = nip;
    document.getElementById('upload_nama').value = nama;
    document.getElementById('upload_id_user').value = id_user;
    document.getElementById('upload_tgl').value = tgl_cek;

    document.getElementById('upload_display_nama').textContent = nama;
    document.getElementById('upload_display_nip').textContent = nip;
    document.getElementById('upload_display_tgl').textContent = tgl_cek;

    var title = document.getElementById('modalUploadDocLabel');
    var btnSubmit = document.getElementById('btnSubmitUpload');
    if (kategori === 'ba_sikep') {
        title.innerHTML = '<i class="fas fa-file-signature mr-2 text-warning"></i> Unggah Berita Acara (BA)';
        btnSubmit.innerHTML = '<i class="fas fa-cloud-upload-alt mr-1"></i> Simpan Dokumen BA';
    } else {
        title.innerHTML = '<i class="fas fa-file-contract mr-2 text-warning"></i> Unggah Surat Keterangan Lupa Absen';
        btnSubmit.innerHTML = '<i class="fas fa-cloud-upload-alt mr-1"></i> Simpan Surat Lupa Absen';
    }

    $('#modalUploadDoc').modal('show');
}

function konfirmasiHapusDoc(id_edoc, namaDoc) {
    var pesan = 'Apakah Anda yakin ingin menghapus dokumen ' + namaDoc + ' ini? Tindakan ini tidak dapat dibatalkan.';
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Hapus Dokumen?',
            text: pesan,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('global_hapus_id_edoc').value = id_edoc;
                document.getElementById('formHapusDocGlobal').submit();
            }
        });
    } else {
        if (confirm(pesan)) {
            document.getElementById('global_hapus_id_edoc').value = id_edoc;
            document.getElementById('formHapusDocGlobal').submit();
        }
    }
}

function bukaDetailPegawai(data) {
    document.getElementById('detail_nama').textContent = data.nama || '-';
    document.getElementById('detail_nip').textContent = data.nip || '-';
    document.getElementById('detail_jabatan').textContent = data.jabatan || '-';
    document.getElementById('detail_avatar').textContent = (data.nama ? data.nama.charAt(0).toUpperCase() : 'P');

    var badge = document.getElementById('detail_status_badge');
    badge.className = 'badge badge-pill px-3 py-1 font-weight-bold ' + (data.badge_class || 'badge-success');
    badge.textContent = data.status_final || '-';

    document.getElementById('detail_sikep_tanggal').textContent = data.tanggal || '-';
    document.getElementById('detail_sikep_status').textContent = data.status_sikep || '-';
    document.getElementById('detail_sikep_masuk').textContent = data.jam_masuk || '-';
    document.getElementById('detail_sikep_pulang').textContent = data.jam_pulang || '-';

    var lateBox = document.getElementById('detail_sikep_terlambat');
    var batasMasuk = (data.jadwal && data.jadwal.jam_masuk_label) ? data.jadwal.jam_masuk_label : '08:00';
    if (data.keterlambatan && data.keterlambatan.status === 'terlambat') {
        lateBox.innerHTML = '<span class="badge badge-warning text-dark font-weight-bold px-2 py-1"><i class="fas fa-clock mr-1"></i> Terlambat ' + data.keterlambatan.menit + ' Menit (Batas: ' + batasMasuk + ')</span>';
    } else if (data.keterlambatan && data.keterlambatan.status === 'tepat') {
        lateBox.innerHTML = '<span class="text-success font-weight-bold"><i class="fas fa-check-circle mr-1"></i> Tepat Waktu (&le; ' + batasMasuk + ')</span>';
    } else {
        lateBox.innerHTML = '<span class="text-muted">-</span>';
    }

    document.getElementById('detail_face_log').textContent = data.presensi_face || '-';
    document.getElementById('detail_apic_cuti').textContent = data.status_apic || '-';
    document.getElementById('detail_apic_nosurat').textContent = data.no_surat || '-';
    document.getElementById('detail_tindak_lanjut').textContent = data.rekomendasi || '-';
    document.getElementById('detail_keterangan').textContent = data.keterangan || '-';

    $('#modalDetailPegawai').modal('show');
}

// Inisialisasi DataTable & Quick Filter (tunggu DOMContentLoaded agar jQuery di footer.php sudah termuat)
document.addEventListener('DOMContentLoaded', function() {
    if (typeof window.jQuery === 'undefined') return;
    var $ = window.jQuery;
    if ($('#tablePresensi').length > 0 && $.fn.DataTable) {
        var dataTablePresensi = $('#tablePresensi').DataTable({
            destroy: true,
            pageLength: 25,
            ordering: true,
            dom: '<"top">rt<"bottom d-flex flex-wrap justify-content-between align-items-center mt-3"ip><"clear">',
            language: {
                zeroRecords: "Data tidak ditemukan",
                info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data pegawai",
                infoEmpty: "Tidak ada data yang ditampilkan",
                paginate: {
                    first: "Awal",
                    last: "Akhir",
                    next: "<i class='fas fa-chevron-right'></i>",
                    previous: "<i class='fas fa-chevron-left'></i>"
                }
            }
        });

        // Search Input Custom Nama Pegawai / NIP
        $('#cariNamaPegawai').on('keyup', function() {
            dataTablePresensi.search(this.value).draw();
        });

        // Filter Pills Handler (Kolom Status: Index 2)
        window.filterTabel = function(status, btnEl) {
            $('.filter-btn-pill').removeClass('active');
            if (btnEl) {
                $(btnEl).addClass('active');
            }

            if (status === 'all') {
                dataTablePresensi.column(2).search('').draw();
            } else {
                dataTablePresensi.column(2).search('^\\s*' + status.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*$', true, false).draw();
            }
        };

        // Inisialisasi Bootstrap Tooltip untuk Ikon Aksi
        function initActionTooltips() {
            if ($.fn.tooltip) {
                $('[data-toggle="tooltip"]').tooltip({ container: 'body' });
            }
        }
        initActionTooltips();
        dataTablePresensi.on('draw', function() {
            initActionTooltips();
        });
    }
});
</script>
