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
      });
      if (mounted) {
        setState(() {
          _data = res['data'];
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
                  _tabChip('Project Profitability', 'profitability'),
                  _tabChip('VAT Summary', 'vat'),
                  _tabChip('Engineer Cash Ledgers', 'cash'),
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
                    Text(
                      (eng['name'] ?? 'Engineer').toString(),
                      style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15),
                    ),
                    Text(
                      formatAed(asDouble(ledger['current_balance'] ?? eng['cash_balance'])),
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
