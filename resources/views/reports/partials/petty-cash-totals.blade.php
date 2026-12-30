{{--
    Totals on the right of a petty cash table's heading, the same figures as in its PDF download.
    Needs $ledger (ReportService::engineerCashLedger).
--}}
<div class="ledger-stats">
    <div class="ledger-stat">
        <small>Total Debit</small>
        <b class="rep-pos">AED {{ number_format($ledger['total_credited'], 2) }}</b>
    </div>
    <div class="ledger-stat">
        <small>Total Credit</small>
        <b class="rep-neg">AED {{ number_format($ledger['total_spent'], 2) }}</b>
    </div>
    <div class="ledger-stat is-balance">
        <small>Closing Balance</small>
        <b>AED {{ number_format($ledger['total_credited'] - $ledger['total_spent'], 2) }}</b>
    </div>
</div>
