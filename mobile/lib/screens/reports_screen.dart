import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  String _type = 'profitability';
  bool _loading = true;
  String? _error;
  dynamic _data;
  String _search = '';
  final _searchCtrl = TextEditingController();
  String _expProjectId = '';
  List<Map<String, dynamic>> _projectFilterOptions = const [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.instance.getJson('/reports', query: {
        'type': _type,
        if (_search.isNotEmpty) 'search': _search,
        if (_type == 'work' && _expProjectId.isNotEmpty) 'exp_project_id': _expProjectId,
      });
      List<Map<String, dynamic>> projOpts = _projectFilterOptions;
      if (_type == 'work' && projOpts.isEmpty) {
        try {
          final prRes = await ApiClient.instance.getJson('/projects', query: {'per_page': 100});
          final raw = prRes['data'] is Map ? (prRes['data']['data'] as List? ?? const []) : const [];
          projOpts = raw.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
        } catch (_) {}
      }
      if (mounted) {
        setState(() {
          _data = res['data'];
          _projectFilterOptions = projOpts;
          _loading = false;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e.toString();
          _loading = false;
        });
      }
    }
  }

  Future<void> _openProjectReport(int projectId, String title) async {
    try {
      final res = await ApiClient.instance.getJson('/reports/projects/$projectId');
      final detail = Map<String, dynamic>.from(res['detail'] as Map);
      if (!mounted) return;
      showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        backgroundColor: Colors.white,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        ),
        builder: (_) => _ProjectReportSheet(title: title, detail: detail),
      );
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Reports & Analytics'),
        actions: [
          if (widget.auth.can('reports.export'))
            IconButton(
              icon: const Icon(Icons.picture_as_pdf_outlined),
              tooltip: 'Export PDF',
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => PdfViewerScreen(
                    title: 'Project Financial Report',
                    apiPath: '/reports/pdf',
                    query: {'type': _type, if (_search.isNotEmpty) 'search': _search},
                  ),
                ),
              ),
            ),
        ],
      ),
      body: RefreshIndicator(
        color: RmColors.crimson,
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  _tabChip('Work Flow', 'work'),
                  _tabChip('Petty Cash', 'cash'),
                  _tabChip('Project Profitability', 'profitability'),
                  _tabChip('VAT Summary', 'vat'),
                ],
              ),
            ),
            if (_type == 'profitability') ...[
              const SizedBox(height: 12),
              TextField(
                controller: _searchCtrl,
                decoration: InputDecoration(
                  hintText: 'Search project no, name, client...',
                  prefixIcon: const Icon(Icons.search, size: 18),
                  suffixIcon: _search.isNotEmpty
                      ? IconButton(
                          icon: const Icon(Icons.close, size: 16),
                          onPressed: () {
                            _searchCtrl.clear();
                            _search = '';
                            _load();
                          },
                        )
                      : null,
                ),
                onSubmitted: (v) {
                  _search = v.trim();
                  _load();
                },
              ),
            ],
            const SizedBox(height: 14),
            if (_loading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 40),
                child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
              )
            else if (_error != null)
              EmptyStateCard(icon: Icons.error_outline, title: 'Failed to load reports', subtitle: _error)
            else if (_type == 'work')
              _buildWorkFlow()
            else if (_type == 'profitability')
              _buildProfitabilityList()
            else if (_type == 'vat')
              _buildVatSummary()
            else
              _buildCashLedgers(),
          ],
        ),
      ),
    );
  }

  Widget _tabChip(String label, String val) {
    final selected = _type == val;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) {
          _type = val;
          _load();
        },
        selectedColor: RmColors.crimsonSoft,
        labelStyle: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: selected ? RmColors.crimson : RmColors.textMuted,
        ),
      ),
    );
  }

  Widget _buildProfitabilityList() {
    final rows = (_data is List ? _data as List : const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    if (rows.isEmpty) {
      return const EmptyStateCard(icon: Icons.analytics_outlined, title: 'No project report data');
    }
    return Column(
      children: rows.map((r) {
        final profit = asDouble(r['net_profit']);
        final margin = asDouble(r['profit_margin']);
        return Card(
          margin: const EdgeInsets.only(bottom: 10),
          child: InkWell(
            borderRadius: BorderRadius.circular(16),
            onTap: () => _openProjectReport(asInt(r['id']), '${r['project_number']} · ${r['name']}'),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${r['project_number']} · ${r['name']}',
                          style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14),
                        ),
                      ),
                      StatusPill(
                        label: '${margin.toStringAsFixed(1)}%',
                        tone: profit >= 0 ? 'green' : 'red',
                        compact: true,
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${r['client'] ?? ''} · ${r['branch'] ?? ''}',
                    style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                  ),
                  const Divider(height: 18),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      _statCol('Contract', formatAed(asDouble(r['contract_value']))),
                      _statCol('Invoiced', formatAed(asDouble(r['total_invoiced']))),
                      _statCol('Expenses', formatAed(asDouble(r['total_expenses']))),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text('Received: ${formatAed(asDouble(r['total_received']))}', style: const TextStyle(fontSize: 12)),
                      Text(
                        'Net Profit: ${formatAed(profit)}',
                        style: TextStyle(
                          fontWeight: FontWeight.w800,
                          color: profit >= 0 ? RmColors.green : RmColors.red,
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        );
      }).toList(),
    );
  }

  Widget _statCol(String label, String val) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: const TextStyle(fontSize: 11, color: RmColors.textMuted)),
        Text(val, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
      ],
    );
  }

  Widget _buildVatSummary() {
    if (_data is! Map) {
      return const EmptyStateCard(icon: Icons.percent, title: 'No VAT data available');
    }
    final vat = Map<String, dynamic>.from(_data as Map);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('UAE 5% VAT Summary', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            const Divider(height: 20),
            ...vat.entries.where((e) => e.value is num || e.value is String).map(
                  (e) => Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(
                          e.key.replaceAll('_', ' ').toUpperCase(),
                          style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                        ),
                        Text(
                          e.value is num ? formatAed(e.value as num) : e.value.toString(),
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                      ],
                    ),
                  ),
                ),
          ],
        ),
      ),
    );
  }

  Widget _buildCashLedgers() {
    final list = (_data is List ? _data as List : const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    if (list.isEmpty) {
      return const EmptyStateCard(icon: Icons.account_balance_wallet_outlined, title: 'No cash ledger records');
    }
    return Column(
      children: list.map((ledger) {
        final eng = ledger['engineer'] is Map ? ledger['engineer'] as Map : const {};
        final roleLabel = (ledger['role_label'] ?? eng['role_label'] ?? '').toString();
        final branchLabel = (ledger['branch'] ?? '').toString();
        final subtitle = [roleLabel, branchLabel].where((s) => s.isNotEmpty).join(' · ');
        return Card(
          margin: const EdgeInsets.only(bottom: 10),
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            (ledger['engineer_name'] ?? eng['name'] ?? 'Staff').toString(),
                            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15),
                          ),
                          if (subtitle.isNotEmpty)
                            Text(subtitle, style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                        ],
                      ),
                    ),
                    Text(
                      formatAed(asDouble(ledger['current_cash_balance'] ?? ledger['current_balance'] ?? eng['cash_balance'])),
                      style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.crimson),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text('Received: ${formatAed(asDouble(ledger['total_credited'] ?? ledger['total_received']))}', style: const TextStyle(fontSize: 12)),
                    Text('Spent: ${formatAed(asDouble(ledger['total_spent']))}', style: const TextStyle(fontSize: 12)),
                  ],
                ),
              ],
            ),
          ),
        );
      }).toList(),
    );
  }

  Widget _buildWorkFlow() {
    if (_data is! Map) {
      return const EmptyStateCard(icon: Icons.assignment_outlined, title: 'No work flow data available');
    }
    final wf = Map<String, dynamic>.from(_data as Map);
    final vat = wf['vat'] is Map ? Map<String, dynamic>.from(wf['vat'] as Map) : const <String, dynamic>{};
    final awarded = (wf['awarded_quotations'] as List? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final payments = wf['payments'] is Map ? Map<String, dynamic>.from(wf['payments'] as Map) : const <String, dynamic>{};
    final paySummary = payments['summary'] is Map ? Map<String, dynamic>.from(payments['summary'] as Map) : const <String, dynamic>{};
    final payRows = (payments['rows'] as List? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final leads = (wf['leads'] as List? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final projExpWrap = wf['project_expenses'] is Map ? Map<String, dynamic>.from(wf['project_expenses'] as Map) : const <String, dynamic>{};
    final expTotals = projExpWrap['totals'] is Map ? Map<String, dynamic>.from(projExpWrap['totals'] as Map) : const <String, dynamic>{};
    final expItems = (projExpWrap['items'] as List? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final transfers = (wf['pending_transfers'] as List? ?? const []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('VAT Report (FTA 201)', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                const Divider(height: 16),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    _statCol('Output VAT', formatAed(asDouble(vat['output_vat']))),
                    _statCol('Input VAT', formatAed(asDouble(vat['input_vat']))),
                    _statCol('Net VAT Payable', formatAed(asDouble(vat['net_vat_payable']))),
                  ],
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Payments — To Receive & To Send', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                const Divider(height: 16),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    _statCol('To Receive', formatAed(asDouble(paySummary['total_receivable']))),
                    _statCol('Received', formatAed(asDouble(paySummary['total_received']))),
                    _statCol('To Send', formatAed(asDouble(paySummary['total_payable']))),
                  ],
                ),
                if (payRows.isNotEmpty) ...[
                  const Divider(height: 18),
                  ...payRows.take(10).map((r) => Padding(
                        padding: const EdgeInsets.only(bottom: 8),
                        child: Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text('${r['reference']} · ${r['kind']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5)),
                                  Text('${r['party']} · ${r['direction_label']}', style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                                ],
                              ),
                            ),
                            Text(formatAed(asDouble(r['balance'])), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 12.5)),
                          ],
                        ),
                      )),
                ],
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        SectionHeader(title: 'Awarded Quotations (${awarded.length})'),
        const SizedBox(height: 6),
        if (awarded.isEmpty)
          const EmptyStateCard(icon: Icons.emoji_events_outlined, title: 'No awarded quotations')
        else
          ...awarded.take(10).map((q) => Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  title: Text('${q['quote_number'] ?? 'Quote #${q['id']}'} · ${q['customer_name'] ?? '—'}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                  subtitle: Text(q['subject']?.toString() ?? '—', style: const TextStyle(fontSize: 12)),
                  trailing: Text(formatAed(asDouble(q['grand_total'])), style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.crimson)),
                ),
              )),
        const SizedBox(height: 12),
        SectionHeader(title: 'Lead Report (${leads.length})'),
        const SizedBox(height: 6),
        if (leads.isEmpty)
          const EmptyStateCard(icon: Icons.leaderboard_outlined, title: 'No leads found')
        else
          ...leads.take(10).map((l) => Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  title: Text('${l['lead_number']} · ${l['customer_name'] ?? l['company_name'] ?? '—'}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                  subtitle: Text('${l['subject'] ?? '—'} · ${l['status'] ?? ''}', style: const TextStyle(fontSize: 12)),
                ),
              )),
        const SizedBox(height: 12),
        SectionHeader(title: 'Project Expense Report (${expItems.length})'),
        const SizedBox(height: 6),
        DropdownButtonFormField<String>(
          initialValue: _expProjectId,
          decoration: const InputDecoration(labelText: 'Filter by Project'),
          items: [
            const DropdownMenuItem(value: '', child: Text('All Projects')),
            const DropdownMenuItem(value: 'overhead', child: Text('General / Overhead')),
            ..._projectFilterOptions.map((p) => DropdownMenuItem(
                  value: p['id'].toString(),
                  child: Text('${p['project_number']} · ${p['name']}', overflow: TextOverflow.ellipsis),
                )),
          ],
          onChanged: (val) {
            _expProjectId = val ?? '';
            _load();
          },
        ),
        const SizedBox(height: 8),
        Text(
          'Subtotal: ${formatAed(asDouble(expTotals['subtotal']))} · VAT: ${formatAed(asDouble(expTotals['vat_amount']))} · Total: ${formatAed(asDouble(expTotals['grand_total']))}',
          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: RmColors.navy),
        ),
        const SizedBox(height: 8),
        if (expItems.isEmpty)
          const EmptyStateCard(icon: Icons.receipt_long_outlined, title: 'No project expenses found')
        else
          ...expItems.take(15).map((e) => Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  title: Text('${e['expense_number']} · ${e['vendor_name'] ?? '—'}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                  subtitle: Text('${e['category']} · ${formatDateOnly(e['date']?.toString())} · ${e['status']}', style: const TextStyle(fontSize: 12)),
                  trailing: Text(formatAed(asDouble(e['grand_total'])), style: const TextStyle(fontWeight: FontWeight.w800)),
                ),
              )),
        const SizedBox(height: 12),
        SectionHeader(title: 'Transfers Pending (${transfers.length})'),
        const SizedBox(height: 6),
        if (transfers.isEmpty)
          const EmptyStateCard(icon: Icons.swap_horiz, title: 'No transfers waiting')
        else
          ...transfers.map((t) => Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  title: Text('${t['transfer_number']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                  subtitle: Text(
                    '${t['from_user']?['name'] ?? 'Main Float / Company'} → ${t['to_user']?['name'] ?? '—'}',
                    style: const TextStyle(fontSize: 12),
                  ),
                  trailing: Text(formatAed(asDouble(t['amount'])), style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.crimson)),
                ),
              )),
      ],
    );
  }
}

class _ProjectReportSheet extends StatelessWidget {
  const _ProjectReportSheet({required this.title, required this.detail});

  final String title;
  final Map<String, dynamic> detail;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(18),
      children: [
        Text(title, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              children: detail.entries
                  .where((e) => e.value is num || e.value is String)
                  .map((e) => Padding(
                        padding: const EdgeInsets.only(bottom: 6),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(e.key.replaceAll('_', ' '), style: const TextStyle(color: RmColors.textMuted)),
                            Text(
                              e.value is num ? formatAed(e.value as num) : e.value.toString(),
                              style: const TextStyle(fontWeight: FontWeight.w700),
                            ),
                          ],
                        ),
                      ))
                  .toList(),
            ),
          ),
        ),
      ],
    );
  }
}
