<?php
session_start();
include '../config/database.php';
require_once '../config/berita_acara_helper.php';
/** @var mysqli $koneksi */

ensure_berita_acara_ready($koneksi);

$data = null;

if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
    $id_ba = (int)$_GET['id'];
    $sql = "SELECT b.*,
                   u.nama_lengkap AS nama_pemohon, u.nip AS nip_pemohon, u.jabatan AS jab_pemohon, u.unit_kerja AS unit_pemohon,
                   a.nama_lengkap AS nama_atasan, a.nip AS nip_atasan, a.jabatan AS jab_atasan
            FROM tbl_berita_acara b
            JOIN users u ON b.id_user = u.id_user
            LEFT JOIN users a ON b.id_atasan = a.id_user
            WHERE b.id_ba = $id_ba
            LIMIT 1";
    $res = mysqli_query($koneksi, $sql);
    if ($res) {
        $data = mysqli_fetch_assoc($res);
    }
    if (!$data) {
        die("Data Berita Acara JEEP tidak ditemukan.");
    }
} else {
    $nip_param  = trim($_GET['nip'] ?? '');
    $nama_param = trim($_GET['nama'] ?? '');
    $tgl_param  = trim($_GET['tgl'] ?? date('Y-m-d'));
    $jam_param  = trim($_GET['jam'] ?? date('H:i'));
    $ket_param  = trim($_GET['keterangan'] ?? 'Tidak dapat');
    $als_param  = trim($_GET['alasan'] ?? 'Terkendala jaringan');
    $lain_param = trim($_GET['alasan_lainnya'] ?? '');

    $userRow = null;
    if (!empty($nip_param)) {
        $nipClean = mysqli_real_escape_string($koneksi, preg_replace('/[^0-9A-Za-z]/', '', $nip_param));
        $qU = mysqli_query($koneksi, "SELECT * FROM users WHERE REPLACE(REPLACE(nip, ' ', ''), '-', '') = '$nipClean' LIMIT 1");
        if ($qU) $userRow = mysqli_fetch_assoc($qU);
    }

    $data = [
        'jenis_ba'        => 'jeep',
        'tgl_ba'          => $tgl_param ?: date('Y-m-d'),
        'jam_presensi'    => $jam_param,
        'keterangan_jeep' => $ket_param,
        'alasan'          => $als_param,
        'alasan_lainnya'  => $lain_param,
        'nama_pemohon'    => $userRow['nama_lengkap'] ?? ($nama_param ?: '-'),
        'nip_pemohon'     => $userRow['nip'] ?? ($nip_param ?: '-'),
        'jab_pemohon'     => $userRow['jabatan'] ?? '-',
        'unit_pemohon'    => !empty($userRow['unit_kerja']) ? $userRow['unit_kerja'] : 'Pengadilan Negeri Yogyakarta',
        'nama_atasan'     => '',
        'nip_atasan'      => '',
        'jab_atasan'      => 'Panitera / Atasan Langsung'
    ];
}

$hari_ba  = ba_hari_indo($data['tgl_ba']);
$tgl_ba   = ba_tgl_indo($data['tgl_ba']);
$tglAngka = (int)date('d', strtotime($data['tgl_ba']));
$bulanArr = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$blnIndo  = $bulanArr[(int)date('m', strtotime($data['tgl_ba']))] ?? '';
$thnAngka = date('Y', strtotime($data['tgl_ba']));
$jam_disp = !empty($data['jam_presensi']) ? str_replace(':', '.', substr($data['jam_presensi'], 0, 5)) . ' WIB' : '-';

$ket_jeep = $data['keterangan_jeep'] ?: 'Tidak dapat';
$alasan_final = $data['alasan'] ?: '-';
if (strtolower($alasan_final) === 'lainnya' && !empty($data['alasan_lainnya'])) {
    $alasan_final = $data['alasan_lainnya'];
}
$jab_atasan = !empty($data['jab_atasan']) ? $data['jab_atasan'] : 'Atasan Langsung';
$unit_kerja = !empty($data['unit_pemohon']) ? $data['unit_pemohon'] : 'Pengadilan Negeri Yogyakarta';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak BA JEEP - <?= htmlspecialchars($data['nama_pemohon']) ?></title>
    <style>
        @page {
            size: 215mm 330mm;
            margin: 0;
        }
        body {
            margin: 0;
            padding: 0;
            background-color: #d9d9d9;
            font-family: "Times New Roman", Times, serif;
            font-size: 12pt;
            color: #000;
        }
        .page {
            width: 215mm;
            min-height: 297mm;
            padding: 22mm 24mm 20mm 24mm;
            margin: 10mm auto;
            background: #fff;
            box-sizing: border-box;
            box-shadow: 0 2px 12px rgba(0,0,0,0.18);
            line-height: 1.65;
        }
        .kop {
            text-align: center;
            border-bottom: 3px double #000;
            padding-bottom: 10px;
            margin-bottom: 24px;
        }
        .kop h2 {
            margin: 0;
            font-size: 13pt;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .kop h3 {
            margin: 4px 0 0 0;
            font-size: 12pt;
            font-weight: bold;
        }
        .kop p {
            margin: 3px 0 0 0;
            font-size: 11pt;
            font-weight: bold;
        }
        table.data-pegawai {
            width: 100%;
            border-collapse: collapse;
            margin: 14px 0 20px 25px;
        }
        table.data-pegawai td {
            padding: 4px 0;
            vertical-align: top;
        }
        table.data-pegawai td.label {
            width: 160px;
            font-weight: bold;
        }
        table.data-pegawai td.sep {
            width: 20px;
            text-align: center;
        }
        .paragraf {
            text-align: justify;
            margin: 0 0 14px 0;
        }
        .ket-box {
            border: 1px solid #333;
            padding: 12px 16px;
            margin: 16px 0 20px 0;
            background: #fafafa;
        }
        .ket-box table {
            width: 100%;
            border-collapse: collapse;
        }
        .ket-box td {
            padding: 4px 0;
            vertical-align: top;
        }
        table.ttd-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 40px;
        }
        table.ttd-grid td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 10px;
        }
        .ttd-space { height: 75px; }
        .ttd-nama {
            font-weight: bold;
            text-decoration: underline;
        }
        .no-print {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            display: flex;
            gap: 8px;
        }
        .btn-print {
            padding: 10px 18px;
            font-weight: bold;
            cursor: pointer;
            background: #004d00;
            color: #fff;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-family: Arial, sans-serif;
        }
        .btn-close-tab {
            padding: 10px 16px;
            font-weight: bold;
            cursor: pointer;
            background: #6c757d;
            color: #fff;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-family: Arial, sans-serif;
        }
        @media print {
            body { background: #fff; }
            .page { margin: 0; box-shadow: none; width: 215mm; min-height: auto; }
            .ket-box { background: #fff; }
            .no-print { display: none; }
        }
    </style>
</head>
<body onload="window.print()">

    <div class="no-print">
        <button class="btn-print" onclick="window.print()">&#128424; CETAK BA JEEP</button>
        <button class="btn-close-tab" onclick="window.close()">Tutup</button>
    </div>

    <div class="page">
        <div class="kop">
            <h2>PENGADILAN NEGERI YOGYAKARTA KELAS I A</h2>
            <h3>BERITA ACARA</h3>
            <p>APLIKASI JOGJA ELECTRONIC EXCELLENT PRESENCE (JEEP)</p>
        </div>

        <p class="paragraf">
            Bahwa pada hari ini <b><?= htmlspecialchars($hari_ba) ?></b> tanggal <b><?= $tglAngka ?></b> bulan <b><?= htmlspecialchars($blnIndo) ?></b> tahun <b><?= $thnAngka ?></b>
            pukul <b><?= htmlspecialchars($jam_disp) ?></b>, <?= htmlspecialchars($jab_atasan) ?> Pengadilan Negeri Yogyakarta menerangkan bahwa saudara:
        </p>

        <table class="data-pegawai">
            <tr>
                <td class="label">Nama</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars($data['nama_pemohon']) ?></td>
            </tr>
            <tr>
                <td class="label">NIP</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars($data['nip_pemohon']) ?></td>
            </tr>
            <tr>
                <td class="label">Jabatan</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars($data['jab_pemohon']) ?></td>
            </tr>
            <tr>
                <td class="label">Satuan Kerja</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars($unit_kerja) ?></td>
            </tr>
        </table>

        <div class="ket-box">
            <table>
                <tr>
                    <td style="width: 170px; font-weight: bold;">Keterangan Presensi</td>
                    <td style="width: 15px;">:</td>
                    <td><b><?= htmlspecialchars($ket_jeep) ?></b> melakukan presensi menggunakan aplikasi JEEP</td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Alasan</td>
                    <td>:</td>
                    <td><b><?= htmlspecialchars($alasan_final) ?></b></td>
                </tr>
            </table>
        </div>

        <p class="paragraf">
            Demikian Berita Acara ini dibuat dengan sesungguhnya dan sebenar-benarnya untuk dapat dipergunakan sebagaimana mestinya.
        </p>

        <table class="ttd-grid">
            <tr>
                <td>
                    Mengetahui,<br>
                    <?= htmlspecialchars($jab_atasan) ?>
                    <div class="ttd-space"></div>
                    <div class="ttd-nama"><?= !empty($data['nama_atasan']) ? htmlspecialchars($data['nama_atasan']) : '........................................' ?></div>
                    <div>NIP. <?= !empty($data['nip_atasan']) ? htmlspecialchars($data['nip_atasan']) : '................................' ?></div>
                </td>
                <td>
                    Yogyakarta, <?= htmlspecialchars($tgl_ba) ?><br>
                    Pengguna / Yang Bersangkutan
                    <div class="ttd-space"></div>
                    <div class="ttd-nama"><?= htmlspecialchars($data['nama_pemohon']) ?></div>
                    <div>NIP. <?= htmlspecialchars($data['nip_pemohon']) ?></div>
                </td>
            </tr>
        </table>
    </div>

</body>
</html>
