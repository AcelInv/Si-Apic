<?php
/**
 * Helper Berita Acara (BA SIKEP Hadir, BA SIKEP Pulang, BA JEEP)
 * SI-APIC Pengadilan Negeri Yogyakarta
 */

if (!function_exists('ensure_berita_acara_ready')) {
    function ensure_berita_acara_ready($koneksi) {
        $sql = "CREATE TABLE IF NOT EXISTS tbl_berita_acara (
            id_ba INT AUTO_INCREMENT PRIMARY KEY,
            jenis_ba ENUM('sikep_hadir', 'sikep_pulang', 'jeep') NOT NULL,
            id_user INT NOT NULL,
            id_atasan INT NULL,
            id_petugas INT NULL,
            tgl_ba DATE NOT NULL,
            jam_presensi VARCHAR(10) NULL,
            keterangan_jeep ENUM('Dapat', 'Tidak dapat') NULL,
            alasan VARCHAR(255) NULL,
            alasan_lainnya TEXT NULL,
            status_upload ENUM('belum', 'sudah') NOT NULL DEFAULT 'belum',
            id_edoc INT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (jenis_ba),
            INDEX (id_user),
            INDEX (tgl_ba),
            INDEX (status_upload)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @mysqli_query($koneksi, $sql);
    }
}

if (!function_exists('ba_tgl_indo')) {
    function ba_tgl_indo($tanggal) {
        if (empty($tanggal) || $tanggal === '0000-00-00') return '-';
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        $ts = strtotime($tanggal);
        if (!$ts) return $tanggal;
        return (int)date('d', $ts) . ' ' . ($bulan[(int)date('m', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
    }
}

if (!function_exists('ba_hari_indo')) {
    function ba_hari_indo($tanggal) {
        if (empty($tanggal)) return '-';
        $hari = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
        ];
        $ts = strtotime($tanggal);
        if (!$ts) return '-';
        return $hari[date('l', $ts)] ?? '-';
    }
}

if (!function_exists('ba_label_jenis')) {
    function ba_label_jenis($jenis) {
        $map = [
            'sikep_hadir'  => 'BA SIKEP Hadir',
            'sikep_pulang' => 'BA SIKEP Pulang',
            'jeep'         => 'BA JEEP'
        ];
        return $map[$jenis] ?? 'Berita Acara';
    }
}

if (!function_exists('ba_default_petugas')) {
    function ba_default_petugas($koneksi) {
        $q = @mysqli_query($koneksi, "SELECT id_user, nama_lengkap, nip, jabatan FROM users WHERE nama_lengkap LIKE '%HARIS HERMAWAN%' LIMIT 1");
        if ($q && $r = mysqli_fetch_assoc($q)) {
            return $r;
        }
        return [
            'id_user'      => 0,
            'nama_lengkap' => 'HARIS HERMAWAN EFFENDI, S.S., M.M.',
            'nip'          => '19820818 201012 1 002',
            'jabatan'      => 'Petugas Presensi'
        ];
    }
}

if (!function_exists('ensure_pengajuan_cuti_viewed_col')) {
    function ensure_pengajuan_cuti_viewed_col($koneksi) {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        $q = @mysqli_query($koneksi, "SHOW COLUMNS FROM pengajuan_cuti LIKE 'dilihat_admin'");
        if ($q && mysqli_num_rows($q) === 0) {
            @mysqli_query($koneksi, "ALTER TABLE pengajuan_cuti ADD COLUMN dilihat_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        }
    }
}
