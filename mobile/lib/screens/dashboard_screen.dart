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
            const SizedBox(height: 18),
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: RmColors.border),
                boxShadow: const [
                  BoxShadow(color: Color(0x0810193B), blurRadius: 10, offset: Offset(0, 3)),
                ],
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      const Expanded(
                        child: Text(
                          'Recent Leads',
                          style: TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w800,
                            color: RmColors.text,
                          ),
                        ),
                      ),
                      TextButton(
                        onPressed: () => widget.onNavigateTab(1),
                        style: TextButton.styleFrom(
                          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
                          minimumSize: Size.zero,
                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        ),
                        child: const Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              'View All',
                              style: TextStyle(
                                color: RmColors.crimson,
                                fontWeight: FontWeight.w700,
                                fontSize: 13,
                              ),
                            ),
                            SizedBox(width: 3),
                            Icon(Icons.arrow_forward, size: 15, color: RmColors.crimson),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _searchCtrl,
                    decoration: InputDecoration(
                      hintText: 'Search leads by name, company, source...',
                      hintStyle: const TextStyle(fontSize: 13, color: RmColors.textMuted),
                      prefixIcon: const Icon(Icons.search, size: 18, color: RmColors.textMuted),
                      prefixIconConstraints: const BoxConstraints(minWidth: 38, minHeight: 38),
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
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
                          style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w500, color: RmColors.text),
                          icon: const Icon(Icons.keyboard_arrow_down, size: 18, color: RmColors.textMuted),
                          decoration: const InputDecoration(
                            prefixIcon: Icon(Icons.filter_alt_outlined, size: 16, color: RmColors.textMuted),
                            prefixIconConstraints: BoxConstraints(minWidth: 32, minHeight: 34),
                            contentPadding: EdgeInsets.symmetric(horizontal: 8, vertical: 9),
                          ),
                          items: const [
                            DropdownMenuItem(value: '', child: Text('All Status', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'new', child: Text('New', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'opened', child: Text('Opened', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'quoted', child: Text('Quoted', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'awarded', child: Text('Won / Awarded', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'lost', child: Text('Lost', overflow: TextOverflow.ellipsis)),
                          ],
                          onChanged: (v) {
                            _statusFilter = v ?? '';
                            _load();
                          },
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: _periodFilter,
                          isExpanded: true,
                          style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w500, color: RmColors.text),
                          icon: const Icon(Icons.keyboard_arrow_down, size: 18, color: RmColors.textMuted),
                          decoration: const InputDecoration(
                            prefixIcon: Icon(Icons.calendar_today_outlined, size: 15, color: RmColors.textMuted),
                            prefixIconConstraints: BoxConstraints(minWidth: 32, minHeight: 34),
                            contentPadding: EdgeInsets.symmetric(horizontal: 8, vertical: 9),
                          ),
                          items: const [
                            DropdownMenuItem(value: 'month', child: Text('This Month', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: '7', child: Text('Last 7 Days', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: '30', child: Text('Last 30 Days', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'year', child: Text('This Year', overflow: TextOverflow.ellipsis)),
                            DropdownMenuItem(value: 'all', child: Text('All Time', overflow: TextOverflow.ellipsis)),
                          ],
                          onChanged: (v) {
                            _periodFilter = v ?? 'month';
                            _load();
                          },
                        ),
                      ),
                    ],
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
              ),
            ),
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
    final company = (lead['company_name'] ?? lead['customer_name'] ?? 'Lead').toString();
    final recordedBy = (lead['created_by']?['name'] ?? lead['recorded_by'] ?? '').toString().trim();
    final subject = (lead['subject'] ?? '').toString().trim();
    final subtitleText = recordedBy.isNotEmpty ? 'Recorded By $recordedBy' : (subject.isNotEmpty ? subject : '—');
    final leadNo = (lead['lead_number'] ?? '').toString();
    final status = (lead['status_label'] ?? lead['status'] ?? lead['stage'] ?? 'New').toString();
    final engineer = (lead['assigned_engineer']?['name'] ?? lead['engineer_name'] ?? 'Unassigned').toString();
    final source = (lead['source'] ?? 'Direct').toString();
    final dateText = (lead['date'] ?? formatDateOnly((lead['lead_date'] ?? lead['created_at'])?.toString())).toString();
    final isDraft = leadExistingDraftQuoteId(lead) != null;

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: RmColors.border),
        boxShadow: const [
          BoxShadow(color: Color(0x0610193B), blurRadius: 6, offset: Offset(0, 2)),
        ],
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () => widget.onOpenLead(id),
        child: Padding(
          padding: const EdgeInsets.all(13),
          child: Column(
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  AvatarBadge(
                    name: company,
                    size: 38,
                    background: const Color(0xFFF1F5F9),
                    foreground: RmColors.text,
                  ),
                  const SizedBox(width: 11),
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
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        const SizedBox(height: 2),
                        Text(
                          subtitleText,
                          style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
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
              const Divider(height: 18, color: RmColors.border),
              Row(
                children: [
                  AvatarBadge(
                    name: engineer,
                    size: 26,
                    background: const Color(0xFFF1F5F9),
                    foreground: RmColors.textMuted,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      engineer,
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                        color: RmColors.text,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  const SizedBox(width: 8),
                  RmSourcePill(source: source),
                ],
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  const Icon(Icons.calendar_today_outlined, size: 14, color: RmColors.textMuted),
                  const SizedBox(width: 6),
                  Text(
                    dateText,
                    style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted, fontWeight: FontWeight.w500),
                  ),
                  const Spacer(),
                  RmActionIconButton.view(
                    onTap: () => widget.onOpenLead(id),
                  ),
                  if (widget.auth.can('quotes.create') && leadCanStartOrResumeQuote(lead)) ...[
                    const SizedBox(width: 8),
                    RmActionIconButton.quote(
                      isDraft: isDraft,
                      onTap: () => widget.onCreateQuotationFromLead(lead),
                    ),
                  ],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
