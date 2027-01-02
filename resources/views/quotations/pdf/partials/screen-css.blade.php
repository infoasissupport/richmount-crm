{{-- Phone layout of quotations.pdf.standard ($onScreen): readable blocks on screen; printing keeps the A4 tables --}}
<style>
    .qd-head img { display: block; width: 100%; height: auto; }
    .qd-foot { margin-top: 18px; padding: 8px 12px; background: #941C3C; color: #fff; text-align: center; border-radius: 5px; }
    @media print { * { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
    @media screen {
        * { box-sizing: border-box; }
        body { padding: 14px; background: #fff; font-size: 13px; line-height: 1.45; }
        h1 { margin: 14px 0 12px; font-size: 18px; }

        /* client details, then quote details: one label / value pair per line */
        .grid, .grid tbody { display: block; }
        .grid tbody { display: grid; grid-template-columns: 118px minmax(0, 1fr); border: 1px solid #D9DDE3; border-radius: 5px; overflow: hidden; }
        .grid tr { display: contents; }
        .grid td, .grid .lbl, .grid .lbl-r { width: auto; padding: 8px 10px; border: 0; border-top: 1px solid #E8EBEF; font-size: 13px; }
        .grid .head { grid-column: 1 / -1; font-size: 12px; }
        .grid .head:first-child { order: 0; border-top: 0; }
        .grid td:nth-child(-n+2):not(.head) { order: 1; }
        .grid .head:last-child { order: 2; }
        .grid td:nth-child(n+3) { order: 3; }
        .grid .lbl, .grid .lbl-r { background: #fff; color: #5B6472; font-size: 12.5px; }
        .project { margin: 12px 0; padding: 10px; border-color: #D9DDE3; border-radius: 5px; font-size: 13px; }

        /* line items: number and description, with quantity, unit, rate and price underneath */
        .items, .items tbody { display: block; }
        .items tbody { border: 1px solid #D9DDE3; border-radius: 5px; overflow: hidden; }
        .items tr:has(> th) { display: none; }
        .items tr { display: flex; flex-wrap: wrap; gap: 8px 10px; padding: 10px; border-top: 1px solid #D9DDE3; }
        .items tr:has(> th) + tr { border-top: 0; }
        .items tr td { display: block; padding: 0; border: 0; background: none; font-size: 13px; }
        .items tr:has(> .sec) { background: #FAFAFB; }
        .items tr .sec { font-size: 13px; }
        .items .item > .no { flex: 0 0 20px; font-weight: bold; text-align: left; }
        .items .item > .desc { flex: 1 1 calc(100% - 30px); min-width: 0; }
        .items .item > td:not(.no, .desc) { flex: 1 1 auto; text-align: left; font-weight: bold; }
        .items .item > td:empty { display: none; }
        .items .item > .desc + td { margin-left: 30px; }
        .items .item > [data-label="Price"] { text-align: right; }
        .items [data-label]::before { content: attr(data-label); display: block; color: #5B6472; font-size: 11px; font-weight: normal; }
        .items .ref { border-top: 0; padding-top: 0; }
        .items .ref-label { display: none; }
        .photo img { max-width: 100%; height: auto; }
        .photo small { font-size: 11px; }

        /* subtotals and totals */
        .items .sub-t { background: #F7F7F7; }
        .items .total, .items .words { background: #D5EFD9; }
        .items :is(.sub-t, .total) { flex-wrap: nowrap; }
        .items :is(.sub-t, .total) td:first-child { flex: 1; text-align: left; white-space: normal; }
        .items :is(.sub-t, .total) td:not(:first-child) { white-space: nowrap; }
        .items .words td { flex: 1; font-size: 12px; }

        .box { margin-top: 12px; border: 1px solid #D9DDE3; border-radius: 5px; overflow: hidden; }
        .box .bh, .box .bb { padding: 9px 10px; border: 0; font-size: 13px; overflow-wrap: anywhere; }
        .box .bh { font-size: 12px; }
        .box .bb div { margin: 0 0 5px; }
        .poc td { padding: 8px 10px; border: 0; border-top: 1px solid #E8EBEF; font-size: 13px; overflow-wrap: anywhere; }
        .poc tr:first-child td { border-top: 0; font-size: 12px; }
        .poc .k { width: 130px; color: #5B6472; font-size: 12.5px; }
    }
</style>
