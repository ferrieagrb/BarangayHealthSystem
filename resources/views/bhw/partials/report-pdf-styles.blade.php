<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    @page { margin: 12mm; }
    body { margin: 0; color: #172033; font-family: DejaVu Sans, sans-serif; font-size: 9pt; }
    .report-meta { margin-bottom: 8px; }
    h1 { margin: 0; color: #173b82; font-size: 12pt; }
    .report-meta p { margin: 3px 0 0; color: #64748b; }
    .report-section { margin-top: 10px; page-break-inside: auto; }
    h3 { margin: 0 0 5px; padding-bottom: 4px; border-bottom: 2px solid #1d4ed8; color: #173b82; font-size: 10pt; }
    .report-table { width: 100%; border-collapse: collapse; font-size: 9pt; line-height: 1.25; }
    .report-table th, .report-table td { padding: 4px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; overflow-wrap: break-word; }
    .report-table th { color: #64748b; background: #f8fafc; }
    .report-table thead { display: table-header-group; }
    .report-table tr { page-break-inside: avoid; }
    .report-empty { padding: 18px; color: #64748b; text-align: center; }
    .report-graphic { margin: 12px 0 4px; padding: 12px; border: 1px solid #e2e8f0; background: #f8fafc; }
    .graphic-row { margin-bottom: 8px; font-size: 8pt; }
    .graphic-track { height: 9px; background: #dbeafe; }
    .graphic-fill { height: 100%; background: #2563eb; }
    .graphic-fill.green { background: #16a34a; }
    .graphic-fill.orange { background: #f97316; }
    .graphic-fill.red { background: #dc2626; }
</style>
