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
                   a.nama_lengkap AS nama_atasan, a.nip AS nip_atasan, a.jabatan AS jab_atasan,
                   p.nama_lengkap AS nama_petugas, p.nip AS nip_petugas
            FROM tbl_berita_acara b
            JOIN users u ON b.id_user = u.id_user
            LEFT JOIN users a ON b.id_atasan = a.id_user
            LEFT JOIN users p ON b.id_petugas = p.id_user
            WHERE b.id_ba = $id_ba
            LIMIT 1";
    $res = mysqli_query($koneksi, $sql);
    if ($res) {
        $data = mysqli_fetch_assoc($res);
    }
    if (!$data) {
        die("Data Berita Acara tidak ditemukan.");
    }
} else {
    // Mode preview / cetak langsung dari parameter URL (tanpa isi manual)
    $jenis = $_GET['jenis'] ?? 'sikep_hadir';
    if (!in_array($jenis, ['sikep_hadir', 'sikep_pulang'], true)) {
        $jenis = 'sikep_hadir';
    }
    $nip_param  = trim($_GET['nip'] ?? '');
    $nama_param = trim($_GET['nama'] ?? '');
    $tgl_param  = trim($_GET['tgl'] ?? date('Y-m-d'));
    $jam_param  = trim($_GET['jam'] ?? ($jenis === 'sikep_pulang' ? '16:30' : '07:45'));
    $jab_param  = trim($_GET['jabatan'] ?? '');

    $userRow = null;
    if (!empty($nip_param)) {
        $nipClean = mysqli_real_escape_string($koneksi, preg_replace('/[^0-9A-Za-z]/', '', $nip_param));
        $qU = mysqli_query($koneksi, "SELECT * FROM users WHERE REPLACE(REPLACE(nip, ' ', ''), '-', '') = '$nipClean' LIMIT 1");
        if ($qU) $userRow = mysqli_fetch_assoc($qU);
    }

    $data = [
        'jenis_ba'     => $jenis,
        'tgl_ba'       => $tgl_param ?: date('Y-m-d'),
        'jam_presensi' => $jam_param,
        'nama_pemohon' => $userRow['nama_lengkap'] ?? ($nama_param ?: '-'),
        'nip_pemohon'  => $userRow['nip'] ?? ($nip_param ?: '-'),
        'jab_pemohon'  => $userRow['jabatan'] ?? ($jab_param ?: '-'),
        'unit_pemohon' => !empty($userRow['unit_kerja']) ? $userRow['unit_kerja'] : 'Pengadilan Negeri Yogyakarta',
        'nama_atasan'  => '',
        'nip_atasan'   => '',
        'jab_atasan'   => '',
        'nama_petugas' => '',
        'nip_petugas'  => '',
        'status_upload'=> 'belum'
    ];
}

// Default petugas presensi jika kosong
$defPetugas = ba_default_petugas($koneksi);
$nama_petugas = !empty($data['nama_petugas']) ? $data['nama_petugas'] : $defPetugas['nama_lengkap'];
$nip_petugas  = !empty($data['nip_petugas'])  ? $data['nip_petugas']  : $defPetugas['nip'];

$is_pulang   = ($data['jenis_ba'] === 'sikep_pulang');
$label_waktu = $is_pulang ? 'Pulang' : 'hadir';
$label_judul = $is_pulang ? 'BA SIKEP PULANG' : 'BA SIKEP HADIR';
$jam_raw     = trim((string)($data['jam_presensi'] ?? ''));
if (empty($jam_raw) || $jam_raw === '-') {
    $jam_display = $is_pulang ? '16.30' : '07.45';
} else {
    $jam_display = str_replace(':', '.', substr($jam_raw, 0, 5));
}

$unit_kerja = !empty($data['unit_pemohon']) ? $data['unit_pemohon'] : 'Pengadilan Negeri Yogyakarta';
$hari_ba    = ba_hari_indo($data['tgl_ba']);
$tgl_ba     = ba_tgl_indo($data['tgl_ba']);
$tgl_ttd    = ba_tgl_indo(date('Y-m-d', strtotime($data['tgl_ba'] . ' +1 day')));
if (strtotime($data['tgl_ba']) >= strtotime(date('Y-m-d'))) {
    $tgl_ttd = ba_tgl_indo(date('Y-m-d'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak <?= htmlspecialchars($label_judul) ?> - <?= htmlspecialchars($data['nama_pemohon']) ?></title>
    <style>
        @page {
            size: 215mm 330mm;
            margin: 0;
        }
        body {
            margin: 0;
            padding: 0;
            background-color: #d9d9d9;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11.5pt;
            color: #000;
        }
        .page {
            width: 215mm;
            min-height: 297mm;
            padding: 25mm 25mm 20mm 25mm;
            margin: 10mm auto;
            background: #fff;
            box-sizing: border-box;
            position: relative;
            box-shadow: 0 2px 12px rgba(0,0,0,0.18);
            line-height: 1.7;
        }
        .judul-wrapper {
            text-align: center;
            margin-bottom: 35px;
        }
        .judul-utama {
            font-size: 12pt;
            font-weight: bold;
            letter-spacing: 0.3px;
            margin: 0;
        }
        .judul-sub {
            font-size: 11.5pt;
            font-weight: bold;
            margin: 4px 0 0 0;
        }
        .badge-status-ba {
            display: inline-block;
            margin-top: 8px;
            padding: 2px 10px;
            border: 1px solid #333;
            font-size: 9pt;
            font-weight: bold;
            letter-spacing: 0.5px;
        }
        table.data-pegawai {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0 22px 0;
        }
        table.data-pegawai td {
            padding: 4px 0;
            vertical-align: top;
        }
        table.data-pegawai td.label {
            width: 155px;
        }
        table.data-pegawai td.sep {
            width: 20px;
            text-align: center;
        }
        .paragraf {
            text-align: justify;
            margin: 0 0 12px 0;
        }
        .ttd-date {
            text-align: right;
            margin-top: 40px;
            padding-right: 45px;
            margin-bottom: 6px;
        }
        table.ttd-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
        }
        table.ttd-grid td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 10px;
        }
        .ttd-space {
            height: 75px;
        }
        .ttd-nama {
            font-weight: normal;
            text-transform: uppercase;
        }
        .ttd-petugas {
            width: 50%;
            text-align: center;
            margin-top: 48px;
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
        }
        @media print {
            body { background: #fff; }
            .page {
                margin: 0;
                box-shadow: none;
                width: 215mm;
                min-height: auto;
                padding: 22mm 24mm 20mm 24mm;
            }
            .no-print { display: none; }
            .badge-status-ba { border: 1px solid #000; }
        }
    </style>
</head>
<body onload="window.print()">

    <div class="no-print">
        <button class="btn-print" onclick="window.print()">&#128424; CETAK <?= htmlspecialchars($label_judul) ?></button>
        <button class="btn-close-tab" onclick="window.close()">Tutup</button>
    </div>

    <div class="page">
        <div class="judul-wrapper">
            <p class="judul-utama">SURAT KETERANGAN</p>
            <p class="judul-sub">BAGI PEGAWAI YANG LUPA MENGISI ABSENSI SIKEP</p>
            <span class="badge-status-ba">STATUS: <?= htmlspecialchars($label_judul) ?></span>
        </div>

        <p style="margin-bottom: 10px;">Saya yang bertanda tangan di bawah ini:</p>

        <table class="data-pegawai">
            <tr>
                <td class="label">Nama</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars(strtoupper($data['nama_pemohon'])) ?></td>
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
                <td class="label">Unit Kerja</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars($unit_kerja) ?></td>
            </tr>
        </table>

        <p class="paragraf">
            Menerangkan bahwa pada hari <?= htmlspecialchars($hari_ba) ?> tanggal <?= htmlspecialchars($tgl_ba) ?> lupa tidak mengisi presensi
            <b><?= htmlspecialchars($label_waktu) ?> SIKEP (sesuai dengan absen Facescan <?= htmlspecialchars($label_waktu) ?> pukul <?= htmlspecialchars($jam_display) ?> WIB / data terlampir).</b>
        </p>

        <p class="paragraf">
            Demikian surat pernyataan ini dibuat dengan sesungguhnya dan sebenar-benarnya, untuk dapat dipergunakan sebagaimana mestinya.
            Apabila di kemudian hari isi surat pernyataan ini tidak benar, yang mengakibatkan kerugian terhadap negara, maka saya bersedia menanggung kerugian tersebut.
        </p>

        <div class="ttd-date">
            Yogyakarta, <?= htmlspecialchars($tgl_ttd) ?>
        </div>

        <table class="ttd-grid">
            <tr>
                <td>
                    Mengetahui<br>
                    Atasan Langsung
                    <div class="ttd-space"></div>
                    <div class="ttd-nama"><?= !empty($data['nama_atasan']) ? htmlspecialchars(strtoupper($data['nama_atasan'])) : '........................................' ?></div>
                    <div>NIP. <?= !empty($data['nip_atasan']) ? htmlspecialchars($data['nip_atasan']) : '................................' ?></div>
                </td>
                <td>
                    Yang menyatakan,
                    <div class="ttd-space"></div>
                    <div class="ttd-nama"><?= htmlspecialchars(strtoupper($data['nama_pemohon'])) ?></div>
                    <div>NIP. <?= htmlspecialchars($data['nip_pemohon']) ?></div>
                </td>
            </tr>
        </table>

        <div class="ttd-petugas">
            Petugas Presensi
            <div class="ttd-space"></div>
            <div class="ttd-nama"><?= htmlspecialchars(strtoupper($nama_petugas)) ?></div>
            <div>NIP. <?= htmlspecialchars($nip_petugas) ?></div>
        </div>
    </div>

</body>
</html>
