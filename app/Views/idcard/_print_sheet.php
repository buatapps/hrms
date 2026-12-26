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
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10mm;
            background-color: #f0f4f8;
            font-family: Arial, sans-serif;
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
        .id-card,
        .id-card-back {
            flex: 0 0 auto;
            width: 54mm;
            height: 85.6mm;
            transform: rotate(90deg);
            -webkit-transform: rotate(90deg);
            transform-origin: center center;
        }

        body.mirror .id-card,
        body.mirror .id-card-back {
            transform: scaleX(-1) rotate(90deg);
            -webkit-transform: scaleX(-1) rotate(90deg);
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                background: none;
                display: block;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .card-wrap {
                margin: 0;
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }
