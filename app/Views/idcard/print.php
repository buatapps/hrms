<?php
$namaPerusahaan = 'PT.NAMICOH INDONESIA COMPONENT';
$logoUtama      = base_url('assets/images/logo-namicoh.png');
$logoFallback   = base_url('assets/images/logo.png');
$mirror         = !empty($mirror);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ID Card</title>
    <style>
        * {
            box-sizing: border-box;
        }

        html {
            margin: 0;
            padding: 0;
        }

        body {
            margin: 0;
            padding: 10mm 0;
            background: #f4f6f8;
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10mm;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* CR80 / ISO ID-1: 85.6mm x 54mm, satu kartu per halaman */
        @page {
            size: 85.6mm 54mm;
            margin: 0;
        }

        .card-wrap {
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 85.6mm;
            height: 53.9mm;
            overflow: hidden;
        }

        /* Desain portrait awal (54mm x 85.6mm) diputar 90 derajat agar muat di CR80 landscape */
        .id-card {
            flex: 0 0 auto;
            width: 54mm;
            height: 85.6mm;
            transform: rotate(90deg);
            transform-origin: center center;
            background-color: #EBF9FF;
            border-radius: 3mm;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            padding: 3.5mm 3mm 13.5mm;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body.mirror .id-card {
            transform: scaleX(-1) rotate(90deg);
            -webkit-transform: scaleX(-1) rotate(90deg);
        }

        .konten-utama {
            position: relative;
            z-index: 1;
        }

        .logo-perusahaan img {
            width: 10mm;
            height: 10mm;
            object-fit: contain;
            display: block;
            margin: 0 auto 1mm;
        }

        .nama-brand {
            font-size: 3.2mm;
            font-weight: 800;
            color: #0b3c6d;
            margin: 0 0 1.5mm;
            line-height: 3.6mm;
        }

        .nama-perusahaan {
            font-size: 1.95mm;
            font-weight: 800;
            color: #111111;
            letter-spacing: 0.1mm;
            margin: 0 0 2.5mm;
            line-height: 2.4mm;
            white-space: nowrap;
        }

        .foto-karyawan {
            position: relative;
            flex: 0 0 auto;
            width: 22mm;
            height: 27mm;
            margin: 0 auto 2mm;
            border-radius: 2mm;
            border: 0.6mm solid #1d4ed8;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #d9eaf7;
        }

        .foto-karyawan img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .foto-placeholder {
            font-size: 6.4mm;
            font-weight: 800;
            color: #0b3c6d;
        }

        .nama-karyawan {
            font-size: 2.4mm;
            font-weight: 800;
            color: #111111;
            margin: 0 0 2.5mm;
            line-height: 3mm;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .bagian-bawah {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.8mm;
            width: 100%;
            height: 10mm;
            text-align: center;
        }

        .qr-code {
            flex: 0 0 10mm;
            width: 10mm;
            height: 10mm;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qr-code img {
            width: 10mm;
            height: 10mm;
            object-fit: contain;
            display: block;
            background: #ffffff;
            padding: 0;
            box-sizing: border-box;
        }

        .info-karyawan {
            flex: 0 1 auto;
            width: auto;
            min-width: 0;
            text-align: center;
        }

        .info-karyawan p {
            margin: 0.2mm 0;
            font-size: 2.1mm;
            font-weight: 800;
            color: #111111;
            line-height: 2.5mm;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .dekorasi-bawah {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: auto;
            display: block;
            z-index: 0;
            pointer-events: none;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                background: none;
                display: block;
            }

            body.mirror .id-card {
                transform: scaleX(-1) rotate(90deg);
                -webkit-transform: scaleX(-1) rotate(90deg);
            }

            .card-wrap {
                margin: 0;
                page-break-inside: avoid;
                break-inside: avoid;
            }

            .id-card {
                box-shadow: none;
                border-radius: 0;
            }
        }
    </style>
    <script>
        window.addEventListener('load', function () {
            var images = Array.prototype.slice.call(document.images);
            Promise.all(images.map(function (img) {
                if (img.complete) return Promise.resolve();
                return new Promise(function (resolve) {
                    img.addEventListener('load', resolve, { once: true });
                    img.addEventListener('error', resolve, { once: true });
                });
            })).then(function () {
                window.print();
            });
        });
    </script>
</head>

<body class="<?= $mirror ? 'mirror' : ''; ?>">
    <?php foreach ($employees as $employee): ?>
        <?php
        $words    = preg_split('/\s+/', trim($employee['name']));
        $initials = strtoupper(substr($words[0] ?? '?', 0, 1) . substr($words[1] ?? '', 0, 1));
        $foto     = !empty($employee['picture']) ? base_url('employee_picture/' . $employee['picture']) : '';
        $qrData   = implode('.', [
            $employee['employee_id'],
            $employee['name'],
            $employee['division'],
            $employee['position'] ?? '-',
        ]);
        ?>
        <div class="card-wrap">
            <div class="id-card">
                <div class="konten-utama">
                    <div class="logo-perusahaan">
                        <img src="<?= esc($logoUtama) ?>" alt="Logo Namicoh" onerror="this.onerror=null;this.src='<?= $logoFallback ?>';">
                    </div>

                    <p class="nama-brand">Namicoh</p>

                    <h1 class="nama-perusahaan"><?= esc($namaPerusahaan) ?></h1>

                    <div class="foto-karyawan">
                        <span class="foto-placeholder"><?= esc($initials) ?></span>
                        <?php if ($foto !== ''): ?>
                            <img src="<?= esc($foto) ?>" alt="Foto <?= esc($employee['name']) ?>" onerror="this.style.display='none';">
                        <?php endif; ?>
                    </div>

                    <h2 class="nama-karyawan"><?= esc($employee['name']) ?></h2>

                    <div class="bagian-bawah">
                        <div class="qr-code">
                            <img src="<?= render_qrcode($qrData) ?>" alt="QR Code <?= esc($employee['employee_id']) ?>">
                        </div>
                        <div class="info-karyawan">
                            <p><?= esc($employee['position'] ?? '-') ?></p>
                            <p><?= esc($employee['division'] ?? '-') ?></p>
                            <p><?= esc($employee['employee_id']) ?></p>
                        </div>
                    </div>
                </div>

                <img class="dekorasi-bawah" src="<?= esc(base_url('assets/images/id-card-bawah.png')) ?>" alt="">
            </div>
        </div>
    <?php endforeach; ?>
</body>

</html>
