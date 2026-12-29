<?php
/**
 * Export & Generator Berita Acara (BA) Rekonsiliasi Presensi & Cuti Pegawai ke Excel
 * Pengadilan Negeri Yogyakarta - SI-APIC
 */

require_once __DIR__ . '/../../vendor/autoload.php';
include_once __DIR__ . '/../../config/database.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

if (!function_exists('generate_ba_spreadsheet')) {
    function generate_ba_spreadsheet($analisis, $koneksi = null) {
        $items    = $analisis['items'] ?? [];
        $stats    = $analisis['stats'] ?? [];
        $periode  = $analisis['periode_label'] ?? date('F Y');

        // Ambil info instansi jika ada
        $nama_instansi = "Pengadilan Negeri Yogyakarta";
        $ketua_nama    = "SYAFRIZAL, S.H.";
        $ketua_nip     = "196804141996031002";

        if ($koneksi) {
            $qInst = @mysqli_query($koneksi, "SELECT * FROM tbl_setting_instansi LIMIT 1");
            if ($qInst && mysqli_num_rows($qInst) > 0) {
                $dInst = mysqli_fetch_assoc($qInst);
                if (!empty($dInst['nama_instansi'])) $nama_instansi = $dInst['nama_instansi'];
                if (!empty($dInst['ketua_nama']))    $ketua_nama    = $dInst['ketua_nama'];
                if (!empty($dInst['ketua_nip']))     $ketua_nip     = $dInst['ketua_nip'];
            }
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('BA Rekap Presensi');

        // Setup Halaman
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_FOLIO);
        $sheet->getPageMargins()->setTop(0.5)->setRight(0.5)->setLeft(0.5)->setBottom(0.5);

        // ==========================================
        // 1. KOP BERITA ACARA
        // ==========================================
        $sheet->mergeCells("A1:K1");
        $sheet->setCellValue("A1", strtoupper($nama_instansi) . " KELAS I A");
        $sheet->getStyle("A1")->getFont()->setBold(true)->setSize(14)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('004d00'));
        $sheet->getStyle("A1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells("A2:K2");
        $sheet->setCellValue("A2", "BERITA ACARA REKONSILIASI PRESENSI DAN CUTI PEGAWAI (BA SIKEP)");
        $sheet->getStyle("A2")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells("A3:K3");
        $sheet->setCellValue("A3", "Nomor: W13.U1/BA-PRESENSI/" . date('m/Y') . " - Periode: " . $periode);
        $sheet->getStyle("A3")->getFont()->setSize(10)->setItalic(true);
        $sheet->getStyle("A3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Garis Pembatas Kop
        $sheet->getStyle("A3:K3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

        // ==========================================
        // 2. RESUME REKONSILIASI
        // ==========================================
        $sheet->setCellValue("A5", "RINGKASAN HASIL AUDIT / PENGECEKAN:");
        $sheet->getStyle("A5")->getFont()->setBold(true)->setSize(10);

        $sheet->setCellValue("A6", "• Total Data Presensi Diperiksa");
        $sheet->setCellValue("C6", ": " . ($stats['total'] ?? count($items)) . " Baris Data");

        $sheet->setCellValue("A7", "• Cuti Terverifikasi & Sesuai di SIKEP");
        $sheet->setCellValue("C7", ": " . ($stats['match_cuti'] ?? 0) . " Data (Valid)");
        $sheet->getStyle("C7")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('1B5E20'))->setBold(true);

        $sheet->setCellValue("A8", "• Anomali: Cuti SI-APIC Belum Diinput di SIKEP (Alpha)");
        $sheet->setCellValue("C8", ": " . ($stats['cuti_belum_sikep'] ?? 0) . " Data (Perlu Input SIKEP)");
        $sheet->getStyle("C8")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('C62828'))->setBold(true);

        $sheet->setCellValue("A9", "• Anomali: Presensi Mesin Face Terdeteksi Saat Cuti");
        $sheet->setCellValue("C9", ": " . ($stats['face_saat_cuti'] ?? 0) . " Data (Perlu Klarifikasi Kehadiran)");
        $sheet->getStyle("C9")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('E65100'))->setBold(true);

        $sheet->setCellValue("A10", "• Selisih: Hadir di Mesin Face tapi Tidak Ada / Alpa di SIKEP");
        $sheet->setCellValue("C10", ": " . ($stats['selisih_face'] ?? 0) . " Data (Perlu Sinkronisasi ke SIKEP)");
        $sheet->getStyle("C10")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('D84315'))->setBold(true);

        $sheet->setCellValue("A11", "• Anomali: Cuti di SIKEP Tanpa Pengajuan di SI-APIC");
        $sheet->setCellValue("C11", ": " . ($stats['sikep_tanpa_apic'] ?? 0) . " Data (Perlu Cek Berkas Cuti)");
        $sheet->getStyle("C11")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('6A1B9A'))->setBold(true);

        $sheet->setCellValue("A12", "• Hadir Normal / Valid");
        $sheet->setCellValue("C12", ": " . ($stats['match_hadir'] ?? 0) . " Data");

        // ==========================================
        // 3. TABEL DETAIL KOMPARASI
        // ==========================================
        $tableStartRow = 14;
        $headers = [
            'NO',
            'NIP',
            'NAMA PEGAWAI',
            'JABATAN',
            'TANGGAL',
            'STATUS SI-APIC',
            'NO. SURAT CUTI',
            'STATUS SIKEP',
            'LOG PRESENSI FACE',
            'HASIL KOMPARASI',
            'CATATAN & TINDAK LANJUT'
        ];

        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue($col . $tableStartRow, $h);
            $col++;
        }

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004d00']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
        ];
        $sheet->getStyle("A{$tableStartRow}:K{$tableStartRow}")->applyFromArray($headerStyle);
        $sheet->getRowDimension($tableStartRow)->setRowHeight(30);

        $rowNum = $tableStartRow + 1;
        $no = 1;

        foreach ($items as $item) {
            $sheet->setCellValue('A' . $rowNum, $no);
            $sheet->setCellValueExplicit('B' . $rowNum, $item['nip'] ?? '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $rowNum, $item['nama'] ?? '-');
            $sheet->setCellValue('D' . $rowNum, $item['jabatan'] ?? '-');
            $sheet->setCellValue('E' . $rowNum, !empty($item['tanggal']) ? date('d-m-Y', strtotime($item['tanggal'])) : '-');
            $sheet->setCellValue('F' . $rowNum, $item['status_apic'] ?? 'Tidak Cuti');
            $sheet->setCellValue('G' . $rowNum, $item['no_surat'] ?? '-');
            $sheet->setCellValue('H' . $rowNum, $item['status_sikep'] ?? '-');
            $sheet->setCellValue('I' . $rowNum, $item['presensi_face'] ?? '-');
            $sheet->setCellValue('J' . $rowNum, $item['label_status'] ?? '-');
            $sheet->setCellValue('K' . $rowNum, $item['keterangan'] ?? '-');

            $fillColor = 'FFFFFF';
            $statusType = $item['tipe_status'] ?? '';
            if ($statusType === 'cuti_belum_sikep') {
                $fillColor = 'FFEBEE';
            } elseif ($statusType === 'face_saat_cuti') {
                $fillColor = 'FFF8E1';
            } elseif ($statusType === 'selisih_face') {
                $fillColor = 'FFF3E0';
            } elseif ($statusType === 'sikep_tanpa_apic') {
                $fillColor = 'F3E5F5';
            } elseif ($statusType === 'match_cuti') {
                $fillColor = 'E8F5E9';
            }

            $rowStyle = [
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D0D0D0']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]]
            ];
            $sheet->getStyle("A{$rowNum}:K{$rowNum}")->applyFromArray($rowStyle);

            $sheet->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("E{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$rowNum}:J{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $no++;
            $rowNum++;
        }

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(22);
        $sheet->getColumnDimension('C')->setWidth(26);
        $sheet->getColumnDimension('D')->setWidth(20);
        $sheet->getColumnDimension('E')->setWidth(14);
        $sheet->getColumnDimension('F')->setWidth(20);
        $sheet->getColumnDimension('G')->setWidth(30);
        $sheet->getColumnDimension('H')->setWidth(18);
        $sheet->getColumnDimension('I')->setWidth(22);
        $sheet->getColumnDimension('J')->setWidth(25);
        $sheet->getColumnDimension('K')->setWidth(40);

        // ==========================================
        // 4. BAGIAN TANDA TANGAN (LEGALITAS BA)
        // ==========================================
        $ttdRow = $rowNum + 2;

        $sheet->setCellValue("B{$ttdRow}", "Mengetahui,");
        $sheet->setCellValue("B" . ($ttdRow + 1), "Ketua " . $nama_instansi);
        $sheet->setCellValue("B" . ($ttdRow + 5), $ketua_nama);
        $sheet->setCellValue("B" . ($ttdRow + 6), "NIP. " . $ketua_nip);
        $sheet->getStyle("B{$ttdRow}:B" . ($ttdRow + 6))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B" . ($ttdRow + 5))->getFont()->setBold(true)->setUnderline(true);

        $sheet->setCellValue("I{$ttdRow}", "Yogyakarta, " . date('d F Y'));
        $sheet->setCellValue("I" . ($ttdRow + 1), "Kasubbag Kepegawaian & Ortala");
        $sheet->setCellValue("I" . ($ttdRow + 5), "ADMINISTRATOR KEPEGAWAIAN");
        $sheet->setCellValue("I" . ($ttdRow + 6), "NIP. 198501012010011001");
        $sheet->getStyle("I{$ttdRow}:I" . ($ttdRow + 6))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("I" . ($ttdRow + 5))->getFont()->setBold(true)->setUnderline(true);

        return $spreadsheet;
    }
}

// Jika dijalankan langsung sebagai download file HTTP
if (!isset($save_to_file) || !$save_to_file) {
    ob_start();
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('memory_limit', '512M');

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['hasil_automasi_presensi']) || empty($_SESSION['hasil_automasi_presensi']['items'])) {
        die("Tidak ada data presensi yang siap diekspor. Silakan lakukan proses komparasi presensi terlebih dahulu.");
    }

    $analisis = $_SESSION['hasil_automasi_presensi'];
    $spreadsheet = generate_ba_spreadsheet($analisis, $koneksi ?? null);
    $filename = "Berita_Acara_Rekap_Presensi_SIKEP_" . date('Ymd_His') . ".xlsx";

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');
    header('Expires: 0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit();
}
