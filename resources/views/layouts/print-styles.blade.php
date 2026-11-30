    <style>
        .screen-wrap { color: #111827; font-family: Arial, Helvetica, sans-serif; font-size: 12px; }
        .screen-wrap { max-width: 1180px; margin: 24px auto; padding: 0 16px; }
        .screen-wrap .toolbar { display: flex; flex-wrap: wrap; align-items: end; gap: 10px; margin-bottom: 18px; padding: 16px; border: 1px solid #d1d5db; border-radius: 12px; background: white; }
        .screen-wrap .toolbar h1 { width: 100%; margin: 0 0 4px; font-size: 20px; }
        .screen-wrap .toolbar p { width: 100%; margin: 0 0 8px; color: #4b5563; }
        .screen-wrap .toolbar label { display: grid; gap: 5px; font-weight: 700; }
        .screen-wrap .toolbar select { min-width: 150px; padding: 8px; border: 1px solid #9ca3af; border-radius: 6px; background: white; }
        .screen-wrap .button { display: inline-block; padding: 9px 14px; border: 0; border-radius: 6px; background: #1d4ed8; color: white; cursor: pointer; font-weight: 700; text-decoration: none; }
        .screen-wrap .button.secondary { background: #374151; }
        .screen-wrap .paper { width: 100%; margin: 0 auto 18px; padding: 16mm 13mm; background: white; box-shadow: 0 2px 12px #00000012; }
        .screen-wrap .empty-state { padding: 24px; border: 1px dashed #9ca3af; background: white; text-align: center; }
        .screen-wrap .print-page-break { break-after: page; page-break-after: always; }
        .screen-wrap .print-page-break:last-of-type { break-after: auto; page-break-after: auto; }
        .screen-wrap .school-logo { display: flex; width: 64px; height: 64px; align-items: center; justify-content: center; }
        .screen-wrap .school-logo img, .screen-wrap .signature-image { max-width: 100%; max-height: 100%; object-fit: contain; }
        .screen-wrap .tut-wuri { display: flex; width: 64px; height: 64px; flex-direction: column; align-items: center; justify-content: center; gap: 2px; color: #1d4ed8; font-size: 7px; font-weight: 700; text-align: center; }
        .screen-wrap .tut-wuri svg { width: 46px; height: 46px; }
        .screen-wrap .document-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; border-bottom: 2px solid #111827; padding-bottom: 12px; }
        .screen-wrap .document-header-title { flex: 1; text-align: center; }
        .screen-wrap .document-header-title h2 { margin: 0; font-size: 16px; text-transform: uppercase; }
        .screen-wrap .document-header-title p { margin: 4px 0 0; font-size: 11px; }
        .screen-wrap .metadata { display: grid; grid-template-columns: 1fr 1fr; gap: 5px 24px; margin: 14px 0; }
        .screen-wrap .metadata div { display: grid; grid-template-columns: 120px 1fr; gap: 6px; }
        .screen-wrap table { width: 100%; border-collapse: collapse; }
        .screen-wrap th, .screen-wrap td { border: 1px solid #374151; padding: 6px 7px; vertical-align: top; }
        .screen-wrap th { background: #f3f4f6; text-align: left; }
        .screen-wrap thead { display: table-header-group; }
        .screen-wrap tr { break-inside: avoid; page-break-inside: avoid; }
        .screen-wrap .signature-cell { width: 110px; height: 30px; }
        .screen-wrap .signature-cell.left { text-align: left; }
        .screen-wrap .signature-cell.center { text-align: center; }
        .screen-wrap .summary-boxes { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; }
        .screen-wrap .summary-box { border: 1px solid #374151; padding: 10px; text-align: center; }
        .screen-wrap .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; margin-top: 24px; text-align: center; }
        .screen-wrap .signature-space { height: 62px; }
        .screen-wrap .three-copies { margin-top: 14px; text-align: center; font-size: 10px; }
        .screen-wrap .document-footer { display: grid; grid-template-columns: repeat(3, 1fr); gap: 22px; margin-top: 14px; text-align: center; }
        .screen-wrap .document-footer div { border: 1px solid #6b7280; padding: 6px; }
        .screen-wrap .student-card { position: relative; width: 100%; max-width: 190mm; min-height: 95mm; margin: 0 auto 14px; padding: 9mm; border: 1.5px solid #111827; background: white; break-inside: avoid; page-break-inside: avoid; }
        .screen-wrap .card-header { display: flex; align-items: center; gap: 10px; border-bottom: 2px solid #111827; padding-bottom: 8px; }
        .screen-wrap .card-header .school-logo { width: 52px; height: 52px; }
        .screen-wrap .card-header-text { flex: 1; text-align: right; }
        .screen-wrap .card-header-text h2 { margin: 2px 0; font-size: 15px; text-transform: uppercase; }
        .screen-wrap .card-body { display: grid; grid-template-columns: 34mm 1fr; gap: 12px; padding-top: 12px; }
        .screen-wrap .student-photo { display: flex; width: 34mm; height: 43mm; align-items: center; justify-content: center; overflow: hidden; border: 1px solid #6b7280; background: #f9fafb; text-align: center; }
        .screen-wrap .student-photo img { width: 100%; height: 100%; object-fit: cover; }
        .screen-wrap .student-data { display: grid; grid-template-columns: 1fr 1fr; gap: 5px 10px; }
        .screen-wrap .student-data div { display: grid; grid-template-columns: 72px 1fr; gap: 4px; }
        .screen-wrap .card-signature { display: flex; min-width: 110px; flex-direction: column; align-items: center; margin: 8px 0 0 auto; text-align: center; }
        .screen-wrap .card-signature .signature-image { height: 38px; max-width: 85px; }
        .screen-wrap .card-signature-space { height: 38px; }
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            .screen-wrap { background: white; font-size: 10px; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .screen-wrap .no-print, .screen-wrap .toolbar, .screen-wrap > h1 { display: none !important; }
            .screen-wrap { width: auto; max-width: none; margin: 0; padding: 0; }
            .screen-wrap .paper { margin: 0; padding: 0; box-shadow: none; }
            .screen-wrap .print-page-break { break-after: page; page-break-after: always; }
            .screen-wrap .student-card { min-height: 90mm; margin: 0 auto 8mm; }
            .screen-wrap .student-card:nth-of-type(even) { break-after: page; page-break-after: always; }
            .screen-wrap .student-card:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
