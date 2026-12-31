<?php
/**
 * Generator File Template Surat BA, Surat Lupa Absen Sesuai Kategori Permasalahan Presensi,
 * Presensi SIKEP & Mesin Face Presensi - Pengadilan Negeri Yogyakarta Kelas I A
 */
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/template_presensi_helper.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

if (!function_exists('clean_nip_template')) {
    function clean_nip_template($nip) {
        if (!$nip) return '';
        return preg_replace('/[^0-9A-Za-z]/', '', (string)$nip);
    }
}

$type             = isset($_GET['type']) ? strtolower(trim($_GET['type'])) : 'sikep';
$nip_param        = isset($_GET['nip']) ? trim($_GET['nip']) : '';
$nama_param       = isset($_GET['nama']) ? trim($_GET['nama']) : '';
$jabatan_param    = isset($_GET['jabatan']) ? trim($_GET['jabatan']) : '';
$tgl_param        = isset($_GET['tgl']) ? trim($_GET['tgl']) : '';
$jam_masuk_param  = isset($_GET['jam_masuk']) ? trim($_GET['jam_masuk']) : '';
$jam_pulang_param = isset($_GET['jam_pulang']) ? trim($_GET['jam_pulang']) : '';

// Helper format hari dan tanggal Indonesia
$nama_hari = [
    'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
];
$nama_bulan = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret',
    '04' => 'April',   '05' => 'Mei',      '06' => 'Juni',
    '07' => 'Juli',    '08' => 'Agustus',  '09' => 'September',
    '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];

$timestamp = !empty($tgl_param) ? strtotime($tgl_param) : time();
$hariIndo = $nama_hari[date('l', $timestamp)] ?? date('l', $timestamp);
$tglAngka = date('d', $timestamp);
$blnAngka = date('m', $timestamp);
$blnIndo  = $nama_bulan[$blnAngka] ?? date('F', $timestamp);
$thnAngka = date('Y', $timestamp);
$tglFormatted = (int)$tglAngka . " " . $blnIndo . " " . $thnAngka;

$jam_masuk_display = (!empty($jam_masuk_param) && $jam_masuk_param !== '-') ? str_replace(':', '.', substr($jam_masuk_param, 0, 5)) : '07.45';
$jam_pulang_display = (!empty($jam_pulang_param) && $jam_pulang_param !== '-') ? str_replace(':', '.', substr($jam_pulang_param, 0, 5)) : '16.35';

// Ambil template langsung dari folder assets/templates/ (jika file tersedia)
$tplPath = cari_template_presensi_folder($type);
if ($tplPath) {
    $downloadName = basename($tplPath);
    $mimeType = get_template_mime_by_ext(pathinfo($tplPath, PATHINFO_EXTENSION));

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mimeType);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('X-Template-Source: folder');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($tplPath));
    readfile($tplPath);
    exit();
}
// Jika file tidak ada di folder, lanjut ke generator Excel otomatis di bawah

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

if ($type === 'ba_jeep' || $type === 'jeep') {
    // =========================================================================
    // 1. TEMPLATE BERITA ACARA APLIKASI JEEP (DAPAT / TIDAK DAPAT + ALASAN)
    // =========================================================================
    $sheet->setTitle('BA Aplikasi JEEP');
    $cleanNip = clean_nip_template($nip_param);
    $filename = "Berita_Acara_JEEP_" . ($cleanNip ? $cleanNip . "_" : "") . date('Ymd', $timestamp) . ".xlsx";

    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageMargins()->setTop(0.6)->setRight(0.6)->setLeft(0.6)->setBottom(0.6);

    // KOP SURAT
    $sheet->mergeCells("A1:G1");
    $sheet->setCellValue("A1", "PENGADILAN NEGERI YOGYAKARTA KELAS I A");
    $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(12)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004D00'));
    $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:G2");
    $sheet->setCellValue("A2", "BERITA ACARA");
    $sheet->getStyle("A2")->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A3:G3");
    $sheet->setCellValue("A3", "APLIKASI JOGJA ELEKTRONIC EXCELLENT PRESENCE (JEEP)");
    $sheet->getStyle("A3")->getFont()->setBold(true)->setSize(11);
    $sheet->getStyle("A3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("A3:G3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

    // ISI KETERANGAN
    $jamMasukTeks = $jam_masuk_display . " WIB";
    $sheet->mergeCells("A5:G5");
    $sheet->setCellValue("A5", "Bahwa pada hari ini " . $hariIndo . " tanggal " . (int)$tglAngka . " bulan " . $blnIndo . " tahun " . $thnAngka . " pukul " . $jamMasukTeks . " Panitera Pengadilan Negeri Yogyakarta menerangkan bahwa saudara :");
    $sheet->getStyle("A5")->getFont()->setSize(10);
    $sheet->getStyle("A5")->getAlignment()->setWrapText(true);

    $sheet->setCellValue("B7", "Nama");
    $sheet->setCellValue("C7", ": " . ($nama_param ?: ".................................................................."));
    $sheet->getStyle("B7")->getFont()->setBold(true);

    $sheet->setCellValue("B8", "NIP");
    $sheet->setCellValue("C8", ": " . ($nip_param ?: ".................................................................."));
    $sheet->getStyle("B8")->getFont()->setBold(true);

    $sheet->setCellValue("B9", "Jabatan");
    $sheet->setCellValue("C9", ": " . ($jabatan_param ?: ".................................................................."));
    $sheet->getStyle("B9")->getFont()->setBold(true);

    $sheet->setCellValue("B10", "Satuan Kerja");
    $sheet->setCellValue("C10", ": Pengadilan Negeri Yogyakarta");
    $sheet->getStyle("B10")->getFont()->setBold(true);

    $sheet->mergeCells("A12:G12");
    $sheet->setCellValue("A12", "Keterangan Presensi : Dapat / Tidak dapat melakukan presensi menggunakan aplikasi JEEP.");
    $sheet->getStyle("A12")->getFont()->setSize(10)->setBold(true);

    $sheet->mergeCells("A13:G13");
    $sheet->setCellValue("A13", "Alasan : HP rusak / Terkendala jaringan / Lainnya (coret yang tidak perlu)");
    $sheet->getStyle("A13")->getFont()->setSize(10)->setBold(true);

    $sheet->mergeCells("A14:G14");
    $sheet->setCellValue("A14", "Demikian berita acara ini dibuat dengan sebenar-benarnya.");
    $sheet->getStyle("A14")->getFont()->setSize(10);

    // TANDA TANGAN
    $sheet->setCellValue("B17", "Mengetahui,");
    $sheet->setCellValue("B18", "Panitera");
    $sheet->setCellValue("B22", "Johana Carolina Lekbila, S.IP., SH");
    $sheet->setCellValue("B23", "NIP. 19730315 199203 2 001");
    $sheet->getStyle("B22")->getFont()->setBold(true)->setUnderline(true);

    $sheet->setCellValue("E16", "Yogyakarta, " . $tglFormatted);
    $sheet->setCellValue("E18", "Pengguna / Yang Bersangkutan");
    $sheet->setCellValue("E22", ($nama_param ?: "........................................................"));
    $sheet->setCellValue("E23", "NIP. " . ($nip_param ?: "................................................"));
    $sheet->getStyle("E22")->getFont()->setBold(true)->setUnderline(true);

    $sheet->getColumnDimension('A')->setWidth(4);
    $sheet->getColumnDimension('B')->setWidth(26);
    $sheet->getColumnDimension('C')->setWidth(38);
    $sheet->getColumnDimension('D')->setWidth(8);
    $sheet->getColumnDimension('E')->setWidth(32);
    $sheet->getColumnDimension('F')->setWidth(15);
    $sheet->getColumnDimension('G')->setWidth(10);

} elseif ($type === 'ba' || $type === 'lupa_hadir') {
    // =========================================================================
    // 2. TEMPLATE BERITA ACARA / SURAT LUPA MENGISI ABSENSI SIKEP - HADIR
    // =========================================================================
    $sheet->setTitle('Surat Lupa Hadir SIKEP');
    $cleanNip = clean_nip_template($nip_param);
    $filename = "Surat_Lupa_Absensi_Hadir_SIKEP_" . ($cleanNip ? $cleanNip . "_" : "") . date('Ymd', $timestamp) . ".xlsx";

    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageMargins()->setTop(0.6)->setRight(0.6)->setLeft(0.6)->setBottom(0.6);

    // KOP
    $sheet->mergeCells("A1:G1");
    $sheet->setCellValue("A1", "PENGADILAN NEGERI YOGYAKARTA KELAS I A");
    $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(12)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004D00'));
    $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:G2");
    $sheet->setCellValue("A2", "SURAT KETERANGAN");
    $sheet->getStyle("A2")->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A3:G3");
    $sheet->setCellValue("A3", "BAGI PEGAWAI YANG LUPA MENGISI ABSENSI SIKEP");
    $sheet->getStyle("A3")->getFont()->setBold(true)->setSize(11);
    $sheet->getStyle("A3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("A3:G3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

    $sheet->mergeCells("A5:G5");
    $sheet->setCellValue("A5", "Saya yang bertanda tangan di bawah ini:");

    $sheet->setCellValue("B7", "Nama");
    $sheet->setCellValue("C7", ": " . ($nama_param ?: ".................................................................."));
    $sheet->getStyle("B7")->getFont()->setBold(true);

    $sheet->setCellValue("B8", "NIP");
    $sheet->setCellValue("C8", ": " . ($nip_param ?: ".................................................................."));
    $sheet->getStyle("B8")->getFont()->setBold(true);

    $sheet->setCellValue("B9", "Jabatan");
    $sheet->setCellValue("C9", ": " . ($jabatan_param ?: ".................................................................."));
    $sheet->getStyle("B9")->getFont()->setBold(true);

    $sheet->setCellValue("B10", "Unit Kerja");
    $sheet->setCellValue("C10", ": Pengadilan Negeri Yogyakarta");
    $sheet->getStyle("B10")->getFont()->setBold(true);

    $sheet->mergeCells("A12:G13");
    $sheet->setCellValue("A12", "Menerangkan bahwa pada hari " . $hariIndo . " tanggal " . $tglFormatted . " lupa tidak mengisi presensi hadir SIKEP (sesuai dengan absen Facescan hadir pukul " . $jam_masuk_display . " WIB / data terlampir).");
    $sheet->getStyle("A12")->getAlignment()->setWrapText(true);

    $sheet->mergeCells("A15:G17");
    $sheet->setCellValue("A15", "Demikian surat pernyataan ini dibuat dengan sesungguhnya dan sebenar-benarnya, untuk dapat dipergunakan sebagaimana mestinya. Apabila di kemudian hari isi surat pernyataan ini tidak benar, yang mengakibatkan kerugian terhadap negara, maka saya bersedia menanggung kerugian tersebut.");
    $sheet->getStyle("A15")->getAlignment()->setWrapText(true);

    // TANDA TANGAN
    $sheet->setCellValue("E19", "Yogyakarta, " . $tglFormatted);

    $sheet->setCellValue("B20", "Mengetahui");
    $sheet->setCellValue("B21", "Atasan Langsung");
    $sheet->setCellValue("B25", "JOHANA CAROLINA LEKBILA, S.IP., SH");
    $sheet->setCellValue("B26", "NIP. 19730315 199203 2 001");
    $sheet->getStyle("B25")->getFont()->setBold(true)->setUnderline(true);

    $sheet->setCellValue("E21", "Yang menyatakan,");
    $sheet->setCellValue("E25", ($nama_param ?: "........................................................"));
    $sheet->setCellValue("E26", "NIP. " . ($nip_param ?: "................................................"));
    $sheet->getStyle("E25")->getFont()->setBold(true)->setUnderline(true);

    $sheet->setCellValue("B28", "Petugas Presensi");
    $sheet->setCellValue("B32", "HARIS HERMAWAN EFFENDI, S.S., M.M.");
    $sheet->setCellValue("B33", "NIP. 19820818 201012 1 002");
    $sheet->getStyle("B32")->getFont()->setBold(true)->setUnderline(true);

    $sheet->getColumnDimension('A')->setWidth(4);
    $sheet->getColumnDimension('B')->setWidth(26);
    $sheet->getColumnDimension('C')->setWidth(38);
    $sheet->getColumnDimension('D')->setWidth(8);
    $sheet->getColumnDimension('E')->setWidth(32);
    $sheet->getColumnDimension('F')->setWidth(15);
    $sheet->getColumnDimension('G')->setWidth(10);

} elseif ($type === 'lupa_pulang') {
    // =========================================================================
    // 3. TEMPLATE SURAT LUPA MENGISI ABSENSI SIKEP - PULANG
    // =========================================================================
    $sheet->setTitle('Surat Lupa Pulang SIKEP');
    $cleanNip = clean_nip_template($nip_param);
    $filename = "Surat_Lupa_Absensi_Pulang_SIKEP_" . ($cleanNip ? $cleanNip . "_" : "") . date('Ymd', $timestamp) . ".xlsx";

    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageMargins()->setTop(0.6)->setRight(0.6)->setLeft(0.6)->setBottom(0.6);

    // KOP
    $sheet->mergeCells("A1:G1");
    $sheet->setCellValue("A1", "PENGADILAN NEGERI YOGYAKARTA KELAS I A");
    $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(12)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004D00'));
    $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:G2");
    $sheet->setCellValue("A2", "SURAT KETERANGAN");
    $sheet->getStyle("A2")->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A3:G3");
    $sheet->setCellValue("A3", "BAGI PEGAWAI YANG LUPA MENGISI ABSENSI SIKEP");
    $sheet->getStyle("A3")->getFont()->setBold(true)->setSize(11);
    $sheet->getStyle("A3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("A3:G3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

    $sheet->mergeCells("A5:G5");
    $sheet->setCellValue("A5", "Saya yang bertanda tangan di bawah ini:");

    $sheet->setCellValue("B7", "Nama");
    $sheet->setCellValue("C7", ": " . ($nama_param ?: ".................................................................."));
    $sheet->getStyle("B7")->getFont()->setBold(true);

    $sheet->setCellValue("B8", "NIP");
    $sheet->setCellValue("C8", ": " . ($nip_param ?: ".................................................................."));
    $sheet->getStyle("B8")->getFont()->setBold(true);

    $sheet->setCellValue("B9", "Jabatan");
    $sheet->setCellValue("C9", ": " . ($jabatan_param ?: ".................................................................."));
    $sheet->getStyle("B9")->getFont()->setBold(true);

    $sheet->setCellValue("B10", "Unit Kerja");
    $sheet->setCellValue("C10", ": Pengadilan Negeri Yogyakarta");
    $sheet->getStyle("B10")->getFont()->setBold(true);

    $sheet->mergeCells("A12:G13");
    $sheet->setCellValue("A12", "Menerangkan bahwa pada hari " . $hariIndo . " tanggal " . $tglFormatted . " lupa tidak mengisi presensi pulang SIKEP (sesuai dengan absen Facescan pulang pukul " . $jam_pulang_display . " WIB / data terlampir).");
    $sheet->getStyle("A12")->getAlignment()->setWrapText(true);

    $sheet->mergeCells("A15:G17");
    $sheet->setCellValue("A15", "Demikian surat pernyataan ini dibuat dengan sesungguhnya dan sebenar-benarnya, untuk dapat dipergunakan sebagaimana mestinya. Apabila di kemudian hari isi surat pernyataan ini tidak benar, yang mengakibatkan kerugian terhadap negara, maka saya bersedia menanggung kerugian tersebut.");
    $sheet->getStyle("A15")->getAlignment()->setWrapText(true);

    // TANDA TANGAN
    $sheet->setCellValue("E19", "Yogyakarta, " . $tglFormatted);

    $sheet->setCellValue("B20", "Mengetahui");
    $sheet->setCellValue("B21", "Atasan Langsung");
    $sheet->setCellValue("B25", "JOHANA CAROLINA LEKBILA, S.IP., SH");
    $sheet->setCellValue("B26", "NIP. 19730315 199203 2 001");
    $sheet->getStyle("B25")->getFont()->setBold(true)->setUnderline(true);

    $sheet->setCellValue("E21", "Yang menyatakan,");
    $sheet->setCellValue("E25", ($nama_param ?: "........................................................"));
    $sheet->setCellValue("E26", "NIP. " . ($nip_param ?: "................................................"));
    $sheet->getStyle("E25")->getFont()->setBold(true)->setUnderline(true);

    $sheet->setCellValue("B28", "Petugas Presensi");
    $sheet->setCellValue("B32", "HARIS HERMAWAN EFFENDI, S.S., M.M.");
    $sheet->setCellValue("B33", "NIP. 19820818 201012 1 002");
    $sheet->getStyle("B32")->getFont()->setBold(true)->setUnderline(true);

    $sheet->getColumnDimension('A')->setWidth(4);
    $sheet->getColumnDimension('B')->setWidth(26);
    $sheet->getColumnDimension('C')->setWidth(38);
    $sheet->getColumnDimension('D')->setWidth(8);
    $sheet->getColumnDimension('E')->setWidth(32);
    $sheet->getColumnDimension('F')->setWidth(15);
    $sheet->getColumnDimension('G')->setWidth(10);

} elseif ($type === 'lupa_absen' || $type === 'lupa_maintenance') {
    // =========================================================================
    // 4. TEMPLATE SURAT LUPA DAFTAR HADIR FACESCAN ATAU SIKEP (MAINTENANCE)
    // =========================================================================
    $sheet->setTitle('Surat Lupa Presensi');
    $cleanNip = clean_nip_template($nip_param);
    $filename = "Surat_Lupa_Daftar_Hadir_Facescan_SIKEP_" . ($cleanNip ? $cleanNip . "_" : "") . date('Ymd', $timestamp) . ".xlsx";

    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageMargins()->setTop(0.6)->setRight(0.6)->setLeft(0.6)->setBottom(0.6);

    // KOP
    $sheet->mergeCells("A1:G1");
    $sheet->setCellValue("A1", "PENGADILAN NEGERI YOGYAKARTA KELAS I A");
    $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(12)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004D00'));
    $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:G2");
    $sheet->setCellValue("A2", "SURAT KETERANGAN");
    $sheet->getStyle("A2")->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A3:G3");
    $sheet->setCellValue("A3", "BAGI PEGAWAI YANG LUPA MENGISI DAFTAR HADIR FACESCAN atau SIKEP HADIR/PULANG");
    $sheet->getStyle("A3")->getFont()->setBold(true)->setSize(10);
    $sheet->getStyle("A3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("A3:G3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

    $sheet->mergeCells("A5:G5");
    $sheet->setCellValue("A5", "Saya yang bertanda tangan di bawah ini:");

    $sheet->setCellValue("B7", "Nama");
    $sheet->setCellValue("C7", ": " . ($nama_param ?: ".................................................................."));
    $sheet->getStyle("B7")->getFont()->setBold(true);

    $sheet->setCellValue("B8", "NIP");
    $sheet->setCellValue("C8", ": " . ($nip_param ?: ".................................................................."));
    $sheet->getStyle("B8")->getFont()->setBold(true);

    $sheet->setCellValue("B9", "Jabatan");
    $sheet->setCellValue("C9", ": " . ($jabatan_param ?: ".................................................................."));
    $sheet->getStyle("B9")->getFont()->setBold(true);

    $sheet->setCellValue("B10", "Unit Kerja");
    $sheet->setCellValue("C10", ": Pengadilan Negeri Yogyakarta");
    $sheet->getStyle("B10")->getFont()->setBold(true);

    $jamTeks = $jam_masuk_display . " WIB";
    $sheet->mergeCells("A12:G14");
    $sheet->setCellValue("A12", "Menerangkan bahwa pada hari " . $hariIndo . " tanggal " . $tglFormatted . " pukul " . $jamTeks . " status WFO lupa tidak mengisi daftar hadir facescan Hadir/Pulang dan SIKEP Hadir/Pulang sedang maintenance dengan alasan: ....................................................................................................................................................");
    $sheet->getStyle("A12")->getAlignment()->setWrapText(true);

    $sheet->mergeCells("A16:G17");
    $sheet->setCellValue("A16", "Demikian surat pernyataan ini dibuat dengan sesungguhnya dan sebenar-benarnya, untuk dapat dipergunakan sebagaimana mestinya.");
    $sheet->getStyle("A16")->getAlignment()->setWrapText(true);

    // TANDA TANGAN
    $sheet->setCellValue("E19", "Yogyakarta, " . $tglFormatted);

    $sheet->setCellValue("B20", "Mengetahui");
    $sheet->setCellValue("B21", "Atasan Langsung");
    $sheet->setCellValue("B25", "(........................................................)");
    $sheet->setCellValue("B26", "NIP. ................................................");
    $sheet->getStyle("B25")->getFont()->setBold(true);

    $sheet->setCellValue("E21", "Yang menyatakan,");
    $sheet->setCellValue("E25", ($nama_param ?: "........................................................"));
    $sheet->setCellValue("E26", "NIP. " . ($nip_param ?: "................................................"));
    $sheet->getStyle("E25")->getFont()->setBold(true)->setUnderline(true);

    $sheet->setCellValue("A28", "*) coret yang tidak perlu");
    $sheet->getStyle("A28")->getFont()->setSize(9)->setItalic(true);

    $sheet->getColumnDimension('A')->setWidth(4);
    $sheet->getColumnDimension('B')->setWidth(26);
    $sheet->getColumnDimension('C')->setWidth(38);
    $sheet->getColumnDimension('D')->setWidth(8);
    $sheet->getColumnDimension('E')->setWidth(32);
    $sheet->getColumnDimension('F')->setWidth(15);
    $sheet->getColumnDimension('G')->setWidth(10);

} elseif ($type === 'face') {
    // =========================================================================
    // 5. TEMPLATE DATA MESIN FACE (PRESERVED)
    // =========================================================================
    $sheet->setTitle('Data Face Presensi');
    $filename = "Template_Presensi_Face_PN_Yogyakarta.xlsx";

    $sheet->mergeCells("A1:H1");
    $sheet->setCellValue("A1", "DATA PRESENSI BIOMETRIK FACE RECOGNITION");
    $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(14)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004d00'));
    $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:H2");
    $sheet->setCellValue("A2", "PENGADILAN NEGERI YOGYAKARTA KELAS I A - PERIODE FEBRUARI 2026");
    $sheet->getStyle("A2")->getFont()->setSize(10)->setItalic(true);
    $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $headers = [
        'NO', 'PIN / NIP', 'NAMA PEGAWAI', 'TANGGAL', 
        'JAM MASUK', 'JAM PULANG', 'METODE VERIFIKASI', 'STATUS PRESENSI'
    ];

    $col = 'A';
    foreach ($headers as $h) {
        $sheet->setCellValue($col . '4', $h);
        $col++;
    }

    $styleHeader = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004d00']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle("A4:H4")->applyFromArray($styleHeader);
    $sheet->getRowDimension(4)->setRowHeight(28);

    $data = [
        [1, '124230050', 'Nissa Aulia', '2026-02-02', '-', '-', 'None', 'Tidak Scan (Cuti)'],
        [2, '124230050', 'Nissa Aulia', '2026-02-03', '07:45:10', '16:32:05', 'Face Recognition', 'Presensi Wajah Berhasil'],
        [3, '124230050', 'Nissa Aulia', '2026-02-05', '-', '-', 'None', 'Tidak Scan'],
        [4, '124230050', 'Nissa Aulia', '2026-02-06', '-', '-', 'None', 'Tidak Scan'],
        [5, '196804141996031002', 'SYAFRIZAL, S.H.', '2026-02-09', '-', '-', 'None', 'Tidak Scan (Cuti)'],
        [6, '197809112001122002', 'MELINDA ARITONANG, S.H.', '2026-02-02', '07:35:22', '16:30:15', 'Face Recognition', 'Presensi Wajah Berhasil'],
        [7, '197809112001122002', 'MELINDA ARITONANG, S.H.', '2026-02-03', '07:40:05', '16:35:40', 'Face Recognition', 'Presensi Wajah Berhasil'],
        [8, '196905311996031001', 'SUNARYANTO, SH.,MH', '2026-02-02', '07:45:12', '16:40:22', 'Face Recognition', 'Presensi Wajah Berhasil'],
        [9, '197501272000032003', 'NI LUH SUKMARINI, SH., MH', '2026-02-04', '-', '-', 'None', 'Tidak Scan'],
        [10, '197204271993031003', 'KARSENA, S.H.,M.H.', '2026-02-02', '08:00:15', '16:30:00', 'Face Recognition', 'Presensi Wajah Berhasil']
    ];

    $rowNum = 5;
    foreach ($data as $row) {
        $sheet->setCellValue('A' . $rowNum, $row[0]);
        $sheet->setCellValueExplicit('B' . $rowNum, $row[1], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowNum, $row[2]);
        $sheet->setCellValue('D' . $rowNum, $row[3]);
        $sheet->setCellValue('E' . $rowNum, $row[4]);
        $sheet->setCellValue('F' . $rowNum, $row[5]);
        $sheet->setCellValue('G' . $rowNum, $row[6]);
        $sheet->setCellValue('H' . $rowNum, $row[7]);

        $styleRow = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D0D0D0']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
        ];
        $sheet->getStyle("A{$rowNum}:H{$rowNum}")->applyFromArray($styleRow);
        $sheet->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D{$rowNum}:G{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $rowNum++;
    }

    foreach (range('A', 'H') as $c) {
        $sheet->getColumnDimension($c)->setAutoSize(true);
    }

} else {
    // =========================================================================
    // 6. TEMPLATE DATA PRESENSI SIKEP (DEFAULT, PRESERVED)
    // =========================================================================
    $sheet->setTitle('Data Presensi SIKEP');
    $filename = "Template_Presensi_SIKEP_PN_Yogyakarta.xlsx";

    $sheet->mergeCells("A1:I1");
    $sheet->setCellValue("A1", "DATA REKAPITULASI PRESENSI & KETIDAKHADIRAN SIKEP");
    $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(14)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004d00'));
    $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:I2");
    $sheet->setCellValue("A2", "MAHKAMAH AGUNG RI - PENGADILAN NEGERI YOGYAKARTA KELAS I A");
    $sheet->getStyle("A2")->getFont()->setSize(10)->setItalic(true);
    $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $headers = [
        'NO', 'NIP', 'NAMA PEGAWAI', 'JABATAN', 'TANGGAL', 
        'JAM MASUK', 'JAM PULANG', 'STATUS KEHADIRAN', 'KETERANGAN'
    ];

    $col = 'A';
    foreach ($headers as $h) {
        $sheet->setCellValue($col . '4', $h);
        $col++;
    }

    $styleHeader = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004d00']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle("A4:I4")->applyFromArray($styleHeader);
    $sheet->getRowDimension(4)->setRowHeight(28);

    $data = [
        [1, '124230050', 'Nissa Aulia', 'Panitera', '2026-02-02', '-', '-', 'Cuti Tahunan', 'Sesuai No Surat 003/KPN/W13.U1/KP.05.3/I/2026'],
        [2, '124230050', 'Nissa Aulia', 'Panitera', '2026-02-03', '-', '-', 'Cuti Tahunan', 'Cuti Tahunan'],
        [3, '124230050', 'Nissa Aulia', 'Panitera', '2026-02-05', '-', '-', 'Tanpa Keterangan', 'TK (Belum Input Cuti)'],
        [4, '124230050', 'Nissa Aulia', 'Panitera', '2026-02-06', '-', '-', 'Tanpa Keterangan', 'TK'],
        [5, '196804141996031002', 'SYAFRIZAL, S.H.', 'Ketua', '2026-02-09', '-', '-', 'Cuti Tahunan', 'Cuti Tahunan No. 204/KPN...'],
        [6, '197809112001122002', 'MELINDA ARITONANG, S.H.', 'Wakil Ketua', '2026-02-02', '07:35', '16:30', 'Hadir', 'Presensi Lengkap'],
        [7, '197809112001122002', 'MELINDA ARITONANG, S.H.', 'Wakil Ketua', '2026-02-03', '07:40', '16:35', 'Hadir', 'Presensi Lengkap'],
        [8, '196905311996031001', 'SUNARYANTO, SH.,MH', 'Hakim Utama Muda', '2026-02-02', '07:45', '16:40', 'Hadir', 'Presensi Lengkap'],
        [9, '197501272000032003', 'NI LUH SUKMARINI, SH., MH', 'Hakim Madya Utama', '2026-02-04', '-', '-', 'Cuti Alasan Penting', 'Cuti di SIKEP (Tanpa Pengajuan di SI-APIC)'],
        [10, '197204271993031003', 'KARSENA, S.H.,M.H.', 'Hakim Madya Utama', '2026-02-02', '08:00', '16:30', 'Hadir', 'Presensi Lengkap']
    ];

    $rowNum = 5;
    foreach ($data as $row) {
        $sheet->setCellValue('A' . $rowNum, $row[0]);
        $sheet->setCellValueExplicit('B' . $rowNum, $row[1], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowNum, $row[2]);
        $sheet->setCellValue('D' . $rowNum, $row[3]);
        $sheet->setCellValue('E' . $rowNum, $row[4]);
        $sheet->setCellValue('F' . $rowNum, $row[5]);
        $sheet->setCellValue('G' . $rowNum, $row[6]);
        $sheet->setCellValue('H' . $rowNum, $row[7]);
        $sheet->setCellValue('I' . $rowNum, $row[8]);

        $styleRow = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D0D0D0']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
        ];
        $sheet->getStyle("A{$rowNum}:I{$rowNum}")->applyFromArray($styleRow);
        $sheet->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("E{$rowNum}:H{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $rowNum++;
    }

    foreach (range('A', 'I') as $c) {
        $sheet->getColumnDimension($c)->setAutoSize(true);
    }
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Template-Source: generated');
header('Cache-Control: max-age=0');
header('Pragma: public');
header('Expires: 0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit();
