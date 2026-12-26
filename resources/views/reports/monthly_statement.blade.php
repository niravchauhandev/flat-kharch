@php
    $formatMoney = static function ($amount): string {
        $value = round((float) $amount, 2);
        $prefix = $value < 0 ? '-' : '';
        return $prefix . '₹' . ind_money_format(abs($value));
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $project_name }} - Financial Statement ({{ $period['period_label'] }})</title>
    <style>
        @page {
            margin: 22px 24px 36px 24px;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9px;
            color: #1e293b;
            line-height: 1.35;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table {
            border-bottom: 2px solid #0284c7;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .brand-title {
            font-size: 18px;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }
        .brand-accent {
            color: #059669;
        }
        .doc-subtitle {
            font-size: 10px;
            color: #475569;
            margin: 2px 0 0 0;
        }
        .meta-box {
            text-align: right;
            font-size: 8.5px;
            color: #475569;
        }
        .meta-box strong {
            color: #0f172a;
        }
        .section-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            background-color: #f1f5f9;
            border-left: 3px solid #0284c7;
            padding: 5px 8px;
            margin: 12px 0 6px 0;
        }
        .kpi-table td {
            width: 25%;
            padding: 4px;
            vertical-align: top;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 7px 8px;
        }
        .kpi-card-highlight {
            border: 1px solid #6ee7b7;
            background-color: #ecfdf5;
            padding: 7px 8px;
        }
        .kpi-label {
            font-size: 7.5px;
            color: #64748b;
            text-transform: uppercase;
            font-weight: bold;
        }
        .kpi-value {
            font-size: 12.5px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 3px;
        }
        .kpi-card-highlight .kpi-value {
            color: #065f46;
        }
        .kpi-note {
            font-size: 7.5px;
            color: #64748b;
            margin-top: 2px;
        }
        .filter-strip {
            border: 1px solid #e2e8f0;
            background-color: #f8fafc;
            padding: 5px 8px;
            margin-bottom: 10px;
            font-size: 8px;
            color: #475569;
        }
        .filter-strip strong {
            color: #0f172a;
        }
        .data-table {
            border: 1px solid #cbd5e1;
            margin-bottom: 8px;
        }
        .data-table thead {
            display: table-header-group;
        }
        .data-table tr {
            page-break-inside: avoid;
        }
        .data-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 7.8px;
            font-weight: bold;
            text-align: left;
            padding: 5px 6px;
            border: 1px solid #0f172a;
        }
        .data-table td {
            padding: 4.5px 6px;
            border: 1px solid #e2e8f0;
            font-size: 8px;
            vertical-align: top;
        }
        .data-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .text-center {
            text-align: center !important;
        }
        .text-right {
            text-align: right !important;
        }
        .font-bold {
            font-weight: bold;
        }
        .text-ok {
            color: #047857;
        }
        .text-warn {
            color: #b45309;
        }
        .text-dmg {
            color: #be123c;
        }
        .text-muted {
            color: #64748b;
        }
        .bar-track {
            width: 72px;
            height: 6px;
            background-color: #e2e8f0;
            display: inline-block;
            vertical-align: middle;
        }
        .bar-fill {
            height: 6px;
            background-color: #0284c7;
            display: block;
        }
        .totals-row td {
            background-color: #e2e8f0 !important;
            font-weight: bold;
            border-top: 1.5px solid #475569;
        }
        .badge {
            display: inline-block;
            padding: 1.5px 5px;
            font-size: 7px;
            font-weight: bold;
            border: 1px solid #cbd5e1;
            background-color: #f1f5f9;
            color: #334155;
        }
        .badge-ok {
            border-color: #6ee7b7;
            background-color: #dcfce7;
            color: #166534;
        }
        .badge-warn {
            border-color: #fcd34d;
            background-color: #fef3c7;
            color: #92400e;
        }
        .badge-dmg {
            border-color: #fda4af;
            background-color: #ffe4e6;
            color: #9f1239;
        }
        .empty-state {
            text-align: center;
            color: #64748b;
            padding: 10px;
            font-style: italic;
        }
        .footer-note {
            margin-top: 10px;
            font-size: 7.5px;
            color: #64748b;
            border-top: 1px solid #cbd5e1;
            padding-top: 5px;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 58%; vertical-align: bottom; padding-bottom: 8px;">
                <p class="brand-title">Flat <span class="brand-accent">Kharch</span></p>
                <p class="doc-subtitle">Monthly Financial Statement &amp; Itemized Ledger</p>
            </td>
            <td class="meta-box" style="width: 42%; vertical-align: bottom; padding-bottom: 8px;">
                <div><strong>Statement Period:</strong> {{ $period['period_label'] }}</div>
                <div><strong>Pool Cycle:</strong> {{ $period['pool_code'] }} ({{ $period['pool_status_label'] }})</div>
                <div><strong>Generated At:</strong> {{ $generated_at_label }}</div>
                <div><strong>Generated By:</strong> {{ $generated_by_name }}</div>
            </td>
        </tr>
    </table>

    <div class="filter-strip">
        <strong>Applied Filters:</strong>
        Entry Type: {{ $applied_filters['entry_type_label'] }} &nbsp;|&nbsp;
        Category: {{ $applied_filters['category_name'] }} &nbsp;|&nbsp;
        Source: {{ $applied_filters['source_label'] }} &nbsp;|&nbsp;
        Member: {{ $applied_filters['member_name'] }} &nbsp;|&nbsp;
        Search: {{ $applied_filters['search'] }}
    </div>

    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-card-highlight">
                    <div class="kpi-label">Closing Balance</div>
                    <div class="kpi-value">{{ $formatMoney($summary['closing_balance']) }}</div>
                    <div class="kpi-note">Burn Rate: {{ $summary['burn_rate_percentage'] }}%</div>
                </div>
            </td>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Pool Inflow</div>
                    <div class="kpi-value">{{ $formatMoney($summary['total_inflow']) }}</div>
                    <div class="kpi-note">Opening {{ $formatMoney($summary['opening_balance']) }} + Collected {{ $formatMoney($summary['total_collected']) }}</div>
                </div>
            </td>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Net Pool Outflow</div>
                    <div class="kpi-value">{{ $formatMoney($summary['total_pool_outflow']) }}</div>
                    <div class="kpi-note">Direct {{ $formatMoney($summary['direct_pool_spend']) }} + Net Adv {{ $formatMoney($summary['net_advance_outflow']) }}</div>
                </div>
            </td>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Month Expenses</div>
                    <div class="kpi-value">{{ $formatMoney($summary['total_expenses']) }}</div>
                    <div class="kpi-note">{{ $summary['expense_count'] }} expense(s) recorded</div>
                </div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Personal Paid</div>
                    <div class="kpi-value">{{ $formatMoney($summary['expense_personal_spend']) }}</div>
                    <div class="kpi-note">Out-of-pocket expenses</div>
                </div>
            </td>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Fixed Bills</div>
                    <div class="kpi-value">{{ $formatMoney($summary['fixed_bills_total']) }}</div>
                    <div class="kpi-note">Due: {{ $formatMoney($summary['fixed_bills_due']) }}</div>
                </div>
            </td>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Penalties</div>
                    <div class="kpi-value">{{ $formatMoney($summary['fines_total']) }}</div>
                    <div class="kpi-note">Unpaid: {{ $formatMoney($summary['fines_unpaid']) }}</div>
                </div>
            </td>
            <td>
                <div class="kpi-card">
                    <div class="kpi-label">Common Fund Net</div>
                    <div class="kpi-value">{{ $formatMoney($summary['common_fund_net']) }}</div>
                    <div class="kpi-note">In {{ $formatMoney($summary['common_fund_inflow']) }} / Spend {{ $formatMoney($summary['common_fund_spend']) }}</div>
                </div>
            </td>
        </tr>
    </table>

    <div class="section-title">Category-Wise Expense Breakdown</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 6%;">#</th>
                <th style="width: 30%;">Category</th>
                <th style="width: 22%;">Type</th>
                <th class="text-center" style="width: 10%;">Entries</th>
                <th class="text-right" style="width: 15%;">Amount</th>
                <th class="text-right" style="width: 17%;">Share (%)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($categories as $index => $category)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="font-bold">{{ $category['category_name'] }}</td>
                    <td class="text-muted">{{ $category['category_type_label'] }}</td>
                    <td class="text-center">{{ $category['entry_count'] }}</td>
                    <td class="text-right font-bold">{{ $formatMoney($category['total_amount']) }}</td>
                    <td class="text-right">
                        <span class="bar-track">
                            <span class="bar-fill" style="width: {{ min(100, max(0, (float) $category['percentage'])) }}%;"></span>
                        </span>
                        &nbsp;{{ number_format((float) $category['percentage'], 1) }}%
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="empty-state">No categorized expenses found for this period.</td>
                </tr>
            @endforelse
            @if (count($categories) > 0)
                <tr class="totals-row">
                    <td colspan="3" class="text-right">Total</td>
                    <td class="text-center">{{ collect($categories)->sum('entry_count') }}</td>
                    <td class="text-right">{{ $formatMoney(collect($categories)->sum('total_amount')) }}</td>
                    <td class="text-right">100.0%</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="section-title">Member-Wise Financial Statement</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">#</th>
                <th style="width: 17%;">Member</th>
                <th class="text-right" style="width: 11%;">Pool Paid</th>
                <th class="text-right" style="width: 11%;">Pool Pending</th>
                <th class="text-right" style="width: 11%;">Personal Paid</th>
                <th class="text-right" style="width: 11%;">Expense Share</th>
                <th class="text-right" style="width: 11%;">Advance Reimbursement</th>
                <th class="text-right" style="width: 10%;">Unpaid Fines</th>
                <th class="text-right" style="width: 14%;">Net Position</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($member_summary as $index => $member)
                @php
                    $netClass = $member['net_position'] > 0 ? 'text-ok' : ($member['net_position'] < 0 ? 'text-dmg' : 'text-muted');
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td>
                        <div class="font-bold">{{ $member['member_name'] }}</div>
                        <div class="text-muted">{{ $member['role_label'] }}</div>
                    </td>
                    <td class="text-right text-ok">{{ $formatMoney($member['pool_paid']) }}</td>
                    <td class="text-right {{ $member['pool_pending'] > 0 ? 'text-dmg font-bold' : 'text-muted' }}">{{ $formatMoney($member['pool_pending']) }}</td>
                    <td class="text-right">{{ $formatMoney($member['personal_paid']) }}</td>
                    <td class="text-right">{{ $formatMoney($member['expense_share']) }}</td>
                    <td class="text-right">{{ $formatMoney($member['reimbursement_due']) }}</td>
                    <td class="text-right {{ $member['fines_unpaid'] > 0 ? 'text-warn font-bold' : 'text-muted' }}">{{ $formatMoney($member['fines_unpaid']) }}</td>
                    <td class="text-right font-bold {{ $netClass }}">{{ $formatMoney($member['net_position']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="empty-state">No member summary data available for this period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <div class="text-muted" style="font-size: 7.2px; margin-bottom: 8px;">
        Net Position = (Personal Paid + Advance Reimbursement Due) - (Pool Pending + Unpaid Fines). Positive indicates receivable; negative indicates payable.
    </div>

    @if (count($fixed_bills) > 0)
        <div class="section-title">Fixed Bills &amp; Rent Summary</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 5%;">#</th>
                    <th style="width: 15%;">Bill Code</th>
                    <th style="width: 24%;">Bill Name</th>
                    <th style="width: 16%;">Source</th>
                    <th class="text-center" style="width: 12%;">Due Date</th>
                    <th class="text-center" style="width: 12%;">Status</th>
                    <th class="text-right" style="width: 16%;">Total Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($fixed_bills as $index => $bill)
                    @php
                        $billBadgeClass = (int) $bill['bill_status'] === 4 ? 'badge-ok' : ((int) $bill['bill_status'] === 3 ? 'badge-warn' : 'badge-dmg');
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td>{{ $bill['bill_code'] }}</td>
                        <td class="font-bold">
                            {{ $bill['bill_name'] }}
                            @if ($bill['units_consumed'] !== null)
                                <div class="text-muted">{{ number_format((float) $bill['units_consumed'], 2) }} units</div>
                            @endif
                        </td>
                        <td>{{ $bill['payment_source_label'] }}</td>
                        <td class="text-center">{{ $bill['due_date'] }}</td>
                        <td class="text-center"><span class="badge {{ $billBadgeClass }}">{{ $bill['bill_status_label'] }}</span></td>
                        <td class="text-right font-bold">{{ $formatMoney($bill['total_amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (count($penalties) > 0)
        <div class="section-title">Chore Penalties &amp; Fines</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 5%;">#</th>
                    <th class="text-center" style="width: 13%;">Fine Date</th>
                    <th style="width: 20%;">Member</th>
                    <th style="width: 34%;">Chore / Reason</th>
                    <th class="text-center" style="width: 13%;">Status</th>
                    <th class="text-right" style="width: 15%;">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($penalties as $index => $penalty)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center">{{ $penalty['fine_date'] }}</td>
                        <td class="font-bold">{{ $penalty['member_name'] }}</td>
                        <td>
                            {{ $penalty['chore_name'] !== '-' ? $penalty['chore_name'] . ' - ' : '' }}{{ $penalty['reason'] }}
                        </td>
                        <td class="text-center">
                            <span class="badge {{ (int) $penalty['penalty_status'] === 2 ? 'badge-ok' : 'badge-warn' }}">
                                {{ $penalty['penalty_status_label'] }}
                            </span>
                        </td>
                        <td class="text-right font-bold">{{ $formatMoney($penalty['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-title">Itemized Ledger ({{ $ledger_totals['entry_count'] }} Entries)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">#</th>
                <th class="text-center" style="width: 10%;">Date</th>
                <th style="width: 12%;">Code</th>
                <th class="text-center" style="width: 10%;">Type</th>
                <th style="width: 22%;">Title / Description</th>
                <th style="width: 13%;">Member</th>
                <th style="width: 16%;">Source / Mode</th>
                <th class="text-right" style="width: 13%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($ledger as $index => $entry)
                @php
                    $badgeClass = match ($entry['entry_type']) {
                        'pool_payment' => 'badge-ok',
                        'cash_advance', 'penalty' => 'badge-warn',
                        default => 'badge-dmg',
                    };
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-center">{{ $entry['date'] }}</td>
                    <td>{{ $entry['code'] }}</td>
                    <td class="text-center"><span class="badge {{ $badgeClass }}">{{ $entry['entry_type_label'] }}</span></td>
                    <td>
                        <div class="font-bold">{{ $entry['title'] }}</div>
                        <div class="text-muted">{{ $entry['category_name'] }}</div>
                    </td>
                    <td>{{ $entry['member_name'] }}</td>
                    <td>
                        <div>{{ $entry['payment_source_label'] }}</div>
                        <div class="text-muted">{{ $entry['payment_mode_label'] }}</div>
                    </td>
                    <td class="text-right font-bold">{{ $formatMoney($entry['amount']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="empty-state">No ledger entries matched the selected filters.</td>
                </tr>
            @endforelse
            @if ($ledger_totals['entry_count'] > 0)
                <tr class="totals-row">
                    <td colspan="4">Summary Totals</td>
                    <td colspan="4" class="text-right">
                        Expenses: {{ $formatMoney($ledger_totals['expense_total']) }} &nbsp;|&nbsp;
                        Pool Paid: {{ $formatMoney($ledger_totals['pool_total']) }} &nbsp;|&nbsp;
                        Advances: {{ $formatMoney($ledger_totals['advance_total']) }} &nbsp;|&nbsp;
                        Penalties: {{ $formatMoney($ledger_totals['penalty_total']) }}
                    </td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="footer-note">
        This statement is generated automatically from {{ $project_name }} live records without double-counting direct pool expenses, linked fixed bills, and net cash advances.
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("DejaVu Sans", "normal");
            $pdf->page_text(24, 818, "{{ $project_name }} - {{ $period['period_label'] }}", $font, 7.5, array(0.39, 0.45, 0.55));
            $pdf->page_text(508, 818, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 7.5, array(0.39, 0.45, 0.55));
        }
    </script>
</body>
</html>
