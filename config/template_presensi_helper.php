<?php
/**
 * Helper Template Presensi berbasis FOLDER (tanpa database)
 * Lokasi folder: Si-Apic/assets/templates/
 *
 * Taruh file template dengan nama berikut (ekstensi bebas: .docx, .doc, .pdf, .xlsx, .xls):
 *   - BERITA_ACARA_PRESENSI.docx           -> Template Berita Acara (BA)
 *   - SURAT_KETERANGAN_LUPA_PRESENSI.docx  -> Template Surat Lupa Presensi
 *   - TEMPLATE_PRESENSI_SIKEP.xlsx         -> Template Excel Data SIKEP (opsional)
 *   - TEMPLATE_PRESENSI_FACE.xlsx          -> Template Excel Data Face (opsional)
 */

if (!defined('TEMPLATE_PRESENSI_DIR')) {
    define('TEMPLATE_PRESENSI_DIR', __DIR__ . '/../assets/templates/');
}

if (!function_exists('normalize_kode_template_presensi')) {
    function normalize_kode_template_presensi($type) {
        $t = strtolower(trim((string)$type));
        if (in_array($t, ['ba_jeep', 'jeep'], true)) return 'ba_jeep';
        if (in_array($t, ['ba', 'ba_presensi', 'lupa_absen', 'lupa', 'lupa_presensi', 'lupa_hadir', 'lupa_pulang', 'lupa_maintenance'], true)) return 'lupa_absen';
        if ($t === 'face') return 'face';
        return 'sikep';
    }
}

if (!function_exists('get_template_presensi_definitions')) {
    function get_template_presensi_definitions() {
        return [
            'ba' => [
                'label' => 'Template Berita Acara SIKEP',
                'basename' => 'SURAT_KETERANGAN_LUPA_PRESENSI',
                'icon' => 'fa-file-signature', 'color' => 'warning'
            ],
            'ba_jeep' => [
                'label' => 'Template Berita Acara JEEP',
                'basename' => 'BERITA_ACARA_PRESENSI',
                'icon' => 'fa-mobile-alt', 'color' => 'info'
            ],
            'lupa_absen' => [
                'label' => 'Template Surat Lupa Presensi',
                'basename' => 'SURAT_KETERANGAN_LUPA_PRESENSI',
                'icon' => 'fa-file-alt', 'color' => 'danger'
            ],
            'sikep' => [
                'label' => 'Template Excel Data SIKEP',
                'basename' => 'TEMPLATE_PRESENSI_SIKEP',
                'icon' => 'fa-file-excel', 'color' => 'success'
            ],
            'face' => [
                'label' => 'Template Excel Data Face',
                'basename' => 'TEMPLATE_PRESENSI_FACE',
                'icon' => 'fa-user-clock', 'color' => 'info'
            ]
        ];
    }
}

if (!function_exists('get_template_mime_by_ext')) {
    function get_template_mime_by_ext($ext) {
        $map = [
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc'  => 'application/msword',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls'  => 'application/vnd.ms-excel',
            'pdf'  => 'application/pdf'
        ];
        return $map[strtolower($ext)] ?? 'application/octet-stream';
    }
}

/**
 * Cari file template di folder assets/templates/ (case-insensitive, ekstensi bebas).
 * Return path lengkap file, atau null jika tidak ada.
 */
if (!function_exists('cari_template_presensi_folder')) {
    function cari_template_presensi_folder($type) {
        $kode = normalize_kode_template_presensi($type);
        $defs = get_template_presensi_definitions();
        if (!isset($defs[$kode]) || !is_dir(TEMPLATE_PRESENSI_DIR)) return null;

        // Pencocokan longgar: abaikan huruf besar/kecil, spasi, garis bawah, dan tanda hubung
        $normalize = function ($s) {
            return preg_replace('/[^a-z0-9]/', '', strtolower($s));
        };
        $target  = $normalize($defs[$kode]['basename']);
        $allowed = ['docx', 'doc', 'pdf', 'xlsx', 'xls'];

        foreach (scandir(TEMPLATE_PRESENSI_DIR) as $f) {
            if ($f === '.' || $f === '..' || $f[0] === '~') continue;
            $full = TEMPLATE_PRESENSI_DIR . $f;
            if (!is_file($full)) continue;
            $ext  = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            $base = $normalize(pathinfo($f, PATHINFO_FILENAME));
            if ($base === $target && in_array($ext, $allowed, true)) {
                return $full;
            }
        }
        return null;
    }
}
