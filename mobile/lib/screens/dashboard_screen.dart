import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({
    super.key,
    required this.auth,
    required this.onNavigateTab,
    required this.onOpenModule,
    required this.onOpenLead,
    required this.onCreateQuotationFromLead,
    required this.onScanReceipt,
    this.refreshTick = 0,
  });

  final AuthState auth;
  final ValueChanged<int> onNavigateTab;
  final ValueChanged<String> onOpenModule;
  final ValueChanged<int> onOpenLead;
  final ValueChanged<Map<String, dynamic>> onCreateQuotationFromLead;
  final VoidCallback onScanReceipt;
  final int refreshTick;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _kpis = [];
  List<Map<String, dynamic>> _recentLeads = [];
  String _search = '';
  String _statusFilter = '';
  String _periodFilter = 'month';
  final _searchCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void didUpdateWidget(covariant DashboardScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.refreshTick != widget.refreshTick) {
      _load();
    }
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
      final res = await ApiClient.instance.getJson('/dashboard', query: {
        'period': _periodFilter,
        'status': _statusFilter,
        'search': _search,
      });
      final data = (res['data'] is Map ? res['data'] : res) as Map;
      final kpis = (data['kpis'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      final rawRecent = data['recent_leads'];
      final leadsRaw = rawRecent is Map ? (rawRecent['data'] as List? ?? []) : (rawRecent as List? ?? []);
      final leads = leadsRaw
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (mounted) {
        setState(() {
          _kpis = kpis;
          _recentLeads = leads;
          _loading = false;
        });
      }
      widget.auth.refreshMe().catchError((_) {});
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e.toString();
          _loading = false;
        });
      }
    }
  }

  void _handleKpiTap(String key) {
    switch (key) {
      case 'my_leads':
      case 'total_leads':
        widget.onNavigateTab(1);
        break;
      case 'my_quotes':
      case 'quotations':
        widget.onOpenModule('quotations');
        break;
      case 'my_projects':
      case 'active_projects':
        widget.onNavigateTab(2);
        break;
      case 'cash_in_hand':
      case 'my_expenses':
      case 'expenses':
        widget.onOpenModule('expenses');
        break;
      default:
        widget.onOpenModule('more');
    }
  }

  (IconData, Color, Color) _kpiStyle(String key, int idx) {
    switch (key) {
      case 'my_leads':
      case 'total_leads':
        return (Icons.groups_rounded, RmColors.crimson, RmColors.crimsonSoft);
      case 'my_quotes':
      case 'quotations':
        return (Icons.description_outlined, RmColors.blue, RmColors.blueSoft);
      case 'my_projects':
      case 'active_projects':
        return (Icons.work_outline_rounded, RmColors.green, RmColors.greenSoft);
      case 'cash_in_hand':
        return (Icons.monetization_on_outlined, RmColors.amber, RmColors.amberSoft);
      case 'my_expenses':
      default:
        return (
          Icons.receipt_long_outlined,
          idx == 4 ? RmColors.purple : RmColors.crimson,
          idx == 4 ? RmColors.purpleSoft : RmColors.crimsonSoft,
        );
    }
  }

  @override
  Widget build(BuildContext context) {
    final quickAction = widget.auth.can('expenses.create')
        ? ('Scan Receipt', Icons.document_scanner_outlined, widget.onScanReceipt)
        : widget.auth.can('quotes.create')
            ? ('Quotations', Icons.description_outlined, () => widget.onOpenModule('quotations'))
            : ('Leads', Icons.groups_rounded, () => widget.onNavigateTab(1));

    return RefreshIndicator(
      color: RmColors.crimson,
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Welcome back,',
                      style: TextStyle(
                        color: RmColors.textMuted,
                        fontSize: 14,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '${widget.auth.name} 👋',
                      style: const TextStyle(
                        color: RmColors.text,
                        fontSize: 22,
                        fontWeight: FontWeight.w800,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              ElevatedButton.icon(
                onPressed: quickAction.$3,
                icon: Icon(quickAction.$2, size: 17),
                label: Text(quickAction.$1),
                style: ElevatedButton.styleFrom(
                  backgroundColor: RmColors.crimson,
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          if (_loading && _kpis.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 32),
              child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
            )
          else if (_error != null && _kpis.isEmpty)
            EmptyStateCard(
              icon: Icons.cloud_off_outlined,
              title: 'Could not load dashboard',
              subtitle: _error,
            )
          else ...[
            _buildKpiGrid(),
            const SizedBox(height: 22),
            SectionHeader(
              title: 'Recent Leads',
              trailing: TextButton(
                onPressed: () => widget.onNavigateTab(1),
                child: const Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      'View All',
                      style: TextStyle(
                        color: RmColors.crimson,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    SizedBox(width: 4),
                    Icon(Icons.arrow_forward, size: 16, color: RmColors.crimson),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: RmColors.border),
              ),
              child: Column(
                children: [
                  TextField(
                    controller: _searchCtrl,
                    decoration: InputDecoration(
                      hintText: 'Search leads by name, company...',
                      prefixIcon: const Icon(Icons.search, size: 18, color: RmColors.textMuted),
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
                    onSubmitted: (val) {
                      _search = val.trim();
                      _load();
                    },
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: _statusFilter,
                          isExpanded: true,
                          decoration: const InputDecoration(
                            prefixIcon: Icon(Icons.filter_alt_outlined, size: 16),
                            contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          ),
                          items: const [
                            DropdownMenuItem(value: '', child: Text('All Status')),
                            DropdownMenuItem(value: 'new', child: Text('New')),
                            DropdownMenuItem(value: 'opened', child: Text('Opened')),
                            DropdownMenuItem(value: 'quoted', child: Text('Quoted')),
                            DropdownMenuItem(value: 'awarded', child: Text('Won / Awarded')),
                            DropdownMenuItem(value: 'lost', child: Text('Lost')),
                          ],
                          onChanged: (v) {
                            _statusFilter = v ?? '';
                            _load();
                          },
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: _periodFilter,
                          isExpanded: true,
                          decoration: const InputDecoration(
                            prefixIcon: Icon(Icons.calendar_today_outlined, size: 15),
                            contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          ),
                          items: const [
                            DropdownMenuItem(value: 'month', child: Text('This Month')),
                            DropdownMenuItem(value: '7', child: Text('Last 7 Days')),
                            DropdownMenuItem(value: '30', child: Text('Last 30 Days')),
                            DropdownMenuItem(value: 'year', child: Text('This Year')),
                            DropdownMenuItem(value: 'all', child: Text('All Time')),
                          ],
                          onChanged: (v) {
                            _periodFilter = v ?? 'month';
                            _load();
                          },
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            if (_recentLeads.isEmpty)
              const EmptyStateCard(
                icon: Icons.inbox_outlined,
                title: 'No matching leads found',
                subtitle: 'Try switching the status or date period filter.',
              )
            else
              ..._recentLeads.map(_buildLeadCard),
          ],
        ],
      ),
    );
  }

  Widget _buildKpiGrid() {
    final firstFour = _kpis.take(4).toList();
    final fifth = _kpis.length > 4 ? _kpis[4] : null;

    return Column(
      children: [
        for (int i = 0; i < firstFour.length; i += 2) ...[
          Row(
            children: [
              Expanded(child: _kpiWidget(firstFour[i], i, fullWidth: false)),
              const SizedBox(width: 12),
              if (i + 1 < firstFour.length)
                Expanded(child: _kpiWidget(firstFour[i + 1], i + 1, fullWidth: false))
              else
                const Expanded(child: SizedBox.shrink()),
            ],
          ),
          const SizedBox(height: 12),
        ],
        if (fifth != null) _kpiWidget(fifth, 4, fullWidth: true),
      ],
    );
  }

  Widget _kpiWidget(Map<String, dynamic> kpi, int index, {required bool fullWidth}) {
    final key = (kpi['key'] ?? '').toString();
    final (icon, accent, bg) = _kpiStyle(key, index);
    return RmKpiCard(
      value: (kpi['value'] ?? '0').toString(),
      label: (kpi['label'] ?? '').toString(),
      subtitle: (kpi['note'] ?? '').toString(),
      icon: icon,
      accentColor: accent,
      iconBgColor: bg,
      fullWidth: fullWidth,
      onTap: () => _handleKpiTap(key),
    );
  }

  Widget _buildLeadCard(Map<String, dynamic> lead) {
    final id = asInt(lead['id']);
    final company = (lead['company_name'] ?? 'Lead').toString();
    final subject = (lead['subject'] ?? '').toString();
    final leadNo = (lead['lead_number'] ?? '').toString();
    final status = (lead['status'] ?? lead['stage'] ?? 'New').toString();
    final engineer = (lead['assigned_engineer']?['name'] ?? lead['engineer_name'] ?? 'Unassigned').toString();
    final source = (lead['source'] ?? 'Direct').toString();
    final dateText = (lead['date'] ?? formatDateOnly((lead['lead_date'] ?? lead['created_at'])?.toString())).toString();

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: RmColors.border),
        boxShadow: const [
          BoxShadow(color: Color(0x0810193B), blurRadius: 10, offset: Offset(0, 3)),
        ],
      ),
      child: Column(
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AvatarBadge(
                name: company,
                size: 40,
                background: RmColors.blueSoft,
                foreground: RmColors.blue,
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      company,
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w700,
                        color: RmColors.text,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      subject.isNotEmpty ? subject : '—',
                      style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  StatusPill(
                    label: status,
                    tone: StatusPill.toneForStatus(status),
                    compact: true,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    leadNo,
                    style: const TextStyle(
                      fontSize: 11.5,
                      color: RmColors.textMuted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ],
          ),
          const Divider(height: 20, color: RmColors.border),
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text('Assigned To', style: TextStyle(fontSize: 11, color: RmColors.textMuted)),
                    const SizedBox(height: 4),
                    Row(
                      children: [
                        AvatarBadge(
                          name: engineer,
                          size: 26,
                          background: RmColors.amberSoft,
                          foreground: RmColors.amber,
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            engineer,
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                              color: RmColors.text,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text('Source', style: TextStyle(fontSize: 11, color: RmColors.textMuted)),
                    const SizedBox(height: 4),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: RmColors.blueSoft,
                        borderRadius: BorderRadius.circular(999),
                      ),
                      child: Text(
                        source,
                        style: const TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w600,
                          color: RmColors.blue,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              const Icon(Icons.calendar_today_outlined, size: 14, color: RmColors.textMuted),
              const SizedBox(width: 5),
              Text(
                dateText,
                style: const TextStyle(fontSize: 12, color: RmColors.textMuted, fontWeight: FontWeight.w500),
              ),
              const Spacer(),
              ElevatedButton.icon(
                onPressed: () => widget.onOpenLead(id),
                icon: const Icon(Icons.visibility_outlined, size: 15),
                label: const Text('View'),
                style: ElevatedButton.styleFrom(
                  backgroundColor: RmColors.navy,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                ),
              ),
              if (widget.auth.can('quotes.create') && leadCanStartOrResumeQuote(lead)) ...[
                const SizedBox(width: 8),
                OutlinedButton.icon(
                  onPressed: () => widget.onCreateQuotationFromLead(lead),
                  icon: Icon(
                    leadExistingDraftQuoteId(lead) != null ? Icons.edit_note_outlined : Icons.note_add_outlined,
                    size: 15,
                  ),
                  label: Text(leadExistingDraftQuoteId(lead) != null ? 'Open Draft' : 'Quote'),
                  style: OutlinedButton.styleFrom(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                  ),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}
