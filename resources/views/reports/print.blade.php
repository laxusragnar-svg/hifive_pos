<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="{{ asset('img/hifive.png') }}">
    <title>Print {{ $title }}</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; background: #f3f4f6; }
        .toolbar { padding: 10px 16px; background: #111827; color: #ffffff; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .toolbar-brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .toolbar img { width: 28px; height: 28px; object-fit: contain; background: #ffffff; border-radius: 6px; }
        .toolbar strong { font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .toolbar button { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border: 0; border-radius: 4px; background: #fde68a; color: #92400e; font-weight: 700; cursor: pointer; }
        .toolbar button svg { width: 15px; height: 15px; }
        iframe { display: block; width: 100%; height: calc(100vh - 52px); border: 0; }
        @media print {
            body { background: #ffffff; }
            .toolbar { display: none; }
            iframe { height: 100vh; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div class="toolbar-brand">
            <img src="{{ asset('img/hifive.png') }}" alt="HIFIVE Hardware & Construction Supplies">
            <strong>{{ $title }}</strong>
        </div>
        <button type="button" id="printButton">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 8V3h10v5"/><rect x="4" y="8" width="16" height="8" rx="2"/><path d="M7 14h10v7H7z"/></svg>
            Print again
        </button>
    </div>
    <iframe id="pdfFrame" title="{{ $title }}" src="data:application/pdf;base64,{{ $pdf }}"></iframe>

    <script>
        const pdfFrame = document.getElementById('pdfFrame');

        function printPdf() {
            try {
                pdfFrame.contentWindow.focus();
                pdfFrame.contentWindow.print();
            } catch (error) {
                window.print();
            }
        }

        document.getElementById('printButton').addEventListener('click', printPdf);
        pdfFrame.addEventListener('load', () => setTimeout(printPdf, 300));
    </script>
</body>
</html>
