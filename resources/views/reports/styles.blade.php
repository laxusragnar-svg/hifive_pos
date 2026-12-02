<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
    @page { margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #111827; margin: 0; }
    h1, h2, h3, p { margin: 0; }
    .report-head { border-bottom: 2px solid #111827; padding-bottom: 10px; margin-bottom: 14px; }
    .brand { display: flex; align-items: center; gap: 6px; font-size: 18px; font-weight: 700; letter-spacing: 1px; }
    .brand img { width: 30px; height: 30px; object-fit: contain; vertical-align: middle; }
    .report-brand-name { display: flex; flex-direction: column; line-height: 1.05; letter-spacing: 0; }
    .report-brand-name-main { font-size: 17px; font-weight: 800; }
    .report-brand-name-sub { color: #4b5563; font-size: 8px; font-weight: 700; letter-spacing: 1.4px; }
    .report-title { font-size: 14px; font-weight: 700; margin-top: 4px; }
    .meta { color: #4b5563; font-size: 9px; line-height: 1.6; }
    .summary { width: 100%; margin-bottom: 14px; border-collapse: separate; border-spacing: 6px 0; }
    .summary td { background: #f3f4f6; border: 1px solid #e5e7eb; padding: 8px; width: 25%; }
    .summary.five td { width: 20%; }
    .summary .label { font-size: 8px; color: #6b7280; text-transform: uppercase; }
    .summary .value { font-size: 14px; font-weight: 700; margin-top: 3px; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
    thead { display: table-header-group; }
    table.data th { background: #111827; color: #ffffff; text-align: left; font-size: 8px; text-transform: uppercase; padding: 7px 8px; border: 1px solid #111827; }
    table.data td { border: 1px solid #e5e7eb; padding: 6px 8px; font-size: 9px; vertical-align: top; }
    table.data tr:nth-child(even) td { background: #f9fafb; }
    table.totals { width: 100%; border-collapse: collapse; margin-top: 12px; }
    table.totals td { border: 1px solid #e5e7eb; padding: 5px 8px; font-size: 9px; }
    table.totals td.label-cell { background: #f3f4f6; width: 40%; color: #4b5563; }
    table.totals tr.grand td { background: #111827; color: #ffffff; font-size: 11px; font-weight: 700; }
    .right { text-align: right; }
    .center { text-align: center; }
    .muted { color: #6b7280; }
    .strong { font-weight: 700; }
    .badge { padding: 2px 6px; border: 1px solid #d1d5db; border-radius: 3px; font-size: 8px; }
    .badge-danger { background: #fee2e2; border-color: #fecaca; color: #991b1b; }
    .badge-warning { background: #fef3c7; border-color: #fde68a; color: #92400e; }
    .badge-success { background: #ede9fe; border-color: #c4b5fd; color: #5b21b6; }
    .badge-muted { background: #f3f4f6; color: #4b5563; }
    .section-title { font-size: 11px; font-weight: 700; margin: 14px 0 6px; }
    .footer { margin-top: 16px; border-top: 1px solid #e5e7eb; padding-top: 6px; color: #6b7280; font-size: 8px; }
    .empty { text-align: center; color: #6b7280; padding: 18px; border: 1px dashed #d1d5db; }
    .nowrap { white-space: nowrap; }
    .filters { margin-bottom: 10px; font-size: 9px; color: #4b5563; }
    .filter-value { font-weight: 700; color: #111827; }
    @media (max-width: 600px) {
        body { font-size: 11px; }
        .brand { font-size: 15px; }
        .report-brand-name-main { font-size: 14px; }
        .summary td { width: 50% !important; padding: 6px 4px; }
        table.data th, table.data td { padding: 5px 4px; font-size: 8px; }
        .nowrap { white-space: normal; }
    }
</style>
