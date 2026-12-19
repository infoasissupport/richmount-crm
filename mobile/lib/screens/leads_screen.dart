import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

class LeadsScreen extends StatefulWidget {
  const LeadsScreen({
    super.key,
    required this.auth,
    required this.onOpenLead,
    required this.onCreateQuotationFromLead,
  });

  final AuthState auth;
  final ValueChanged<int> onOpenLead;
  final ValueChanged<Map<String, dynamic>> onCreateQuotationFromLead;

  @override
  State<LeadsScreen> createState() => _LeadsScreenState();
}

class _LeadsScreenState extends State<LeadsScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _kpis = {};
  List<Map<String, dynamic>> _kpiCards = [];
  List<Map<String, dynamic>> _leads = [];
  String _search = '';
  String _status = '';
  String _period = 'all';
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
      final res = await ApiClient.instance.getJson('/leads', query: {
        'status': _status,
        'search': _search,
        'period': _period,
        'per_page': 50,
      });
      final page = res['data'];
      final rows = (page is Map ? page['data'] : res['data']) as List? ?? [];
      final cards = (res['kpi_cards'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (mounted) {
        setState(() {
          _kpis = Map<String, dynamic>.from((res['kpis'] as Map?) ?? {});
          _kpiCards = cards;
          _leads = rows.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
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

  (IconData, Color, Color) _kpiStyle(String key, int index) {
    switch (key) {
      case 'leads':
        return (Icons.groups_rounded, RmColors.crimson, RmColors.crimsonSoft);
      case 'draft_quotes':
        return (Icons.description_outlined, RmColors.blue, RmColors.blueSoft);
      case 'sent_quotes':
        return (Icons.send_outlined, RmColors.green, RmColors.greenSoft);
      case 'awarded':
        return (Icons.emoji_events_outlined, RmColors.amber, RmColors.amberSoft);
      default:
        return switch (index) {
          0 => (Icons.groups_rounded, RmColors.crimson, RmColors.crimsonSoft),
          1 => (Icons.description_outlined, RmColors.blue, RmColors.blueSoft),
          2 => (Icons.send_outlined, RmColors.green, RmColors.greenSoft),
          _ => (Icons.emoji_events_outlined, RmColors.amber, RmColors.amberSoft),
        };
    }
  }

  List<Map<String, dynamic>> _resolvedKpis() {
    if (_kpiCards.isNotEmpty) return _kpiCards;
    return [
      {
        'key': 'leads',
        'value': '${_kpis['total'] ?? _leads.length}',
        'label': widget.auth.role == 'engineer' ? 'Active Leads' : 'Total Leads',
        'note': 'New enquiries this period',
      },
      {
        'key': 'draft_quotes',
        'value': '${_kpis['opened'] ?? 0}',
        'label': 'Draft Quotations',
        'note': 'Draft & pending quotes',
      },
      {
        'key': 'sent_quotes',
        'value': '${_kpis['quoted'] ?? 0}',
        'label': 'Sent Quotations',
        'note': 'Awaiting customer response',
      },
      {
        'key': 'awarded',
        'value': '${_kpis['awarded'] ?? 0}',
        'label': 'Awarded Quotes',
        'note': 'Won commercial contracts',
      },
    ];
  }

  @override
  Widget build(BuildContext context) {
    final kpis = _resolvedKpis();

    return RefreshIndicator(
      color: RmColors.crimson,
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          // 2x2 KPI Grid matching web Lead Management
          for (int i = 0; i < kpis.length && i < 4; i += 2) ...[
            Row(
              children: [
                Expanded(child: _kpiWidget(kpis[i], i)),
                const SizedBox(width: 12),
                if (i + 1 < kpis.length)
                  Expanded(child: _kpiWidget(kpis[i + 1], i + 1))
                else
                  const Expanded(child: SizedBox.shrink()),
              ],
            ),
            const SizedBox(height: 12),
          ],
          const SizedBox(height: 6),

          // Leads Directory Card matching web mobile view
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
                        'Leads Directory',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: RmColors.text,
                        ),
                      ),
                    ),
                    Text(
                      '${_leads.length} leads',
                      style: const TextStyle(fontSize: 12, color: RmColors.textMuted, fontWeight: FontWeight.w600),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _searchCtrl,
                  decoration: InputDecoration(
                    hintText: 'Search leads by name, company, subject...',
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
                  onSubmitted: (v) {
                    _search = v.trim();
                    _load();
                  },
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: _status,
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
                          DropdownMenuItem(value: 'New', child: Text('New', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Opened', child: Text('Opened', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Contacted', child: Text('Contacted', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Proposal', child: Text('Proposal', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Pending Approval', child: Text('Pending Approval', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Approved', child: Text('Approved', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Revision Req.', child: Text('Revision Req.', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Negotiation', child: Text('Negotiation', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Won', child: Text('Won', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Lost', child: Text('Lost', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'Closed', child: Text('Closed', overflow: TextOverflow.ellipsis)),
                        ],
                        onChanged: (v) {
                          _status = v ?? '';
                          _load();
                        },
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: _period,
                        isExpanded: true,
                        style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w500, color: RmColors.text),
                        icon: const Icon(Icons.keyboard_arrow_down, size: 18, color: RmColors.textMuted),
                        decoration: const InputDecoration(
                          prefixIcon: Icon(Icons.calendar_today_outlined, size: 15, color: RmColors.textMuted),
                          prefixIconConstraints: BoxConstraints(minWidth: 32, minHeight: 34),
                          contentPadding: EdgeInsets.symmetric(horizontal: 8, vertical: 9),
                        ),
                        items: const [
                          DropdownMenuItem(value: 'all', child: Text('All Time', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'month', child: Text('This Month', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: '7', child: Text('Last 7 Days', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: '30', child: Text('Last 30 Days', overflow: TextOverflow.ellipsis)),
                          DropdownMenuItem(value: 'year', child: Text('This Year', overflow: TextOverflow.ellipsis)),
                        ],
                        onChanged: (v) {
                          _period = v ?? 'all';
                          _load();
                        },
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                if (_loading)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 36),
                    child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
                  )
                else if (_error != null)
                  EmptyStateCard(
                    icon: Icons.error_outline,
                    title: 'Could not load leads',
                    subtitle: _error,
                  )
                else if (_leads.isEmpty)
                  const EmptyStateCard(
                    icon: Icons.groups_outlined,
                    title: 'No leads found',
                    subtitle: 'Assigned leads will appear here automatically.',
                  )
                else
                  ..._leads.map(_leadTile),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _kpiWidget(Map<String, dynamic> kpi, int index) {
    final key = (kpi['key'] ?? '').toString();
    final (icon, accent, bg) = _kpiStyle(key, index);
    return RmKpiCard(
      value: (kpi['value'] ?? '0').toString(),
      label: (kpi['label'] ?? '').toString(),
      subtitle: (kpi['note'] ?? '').toString(),
      icon: icon,
      accentColor: accent,
      iconBgColor: bg,
    );
  }

  Widget _leadTile(Map<String, dynamic> lead) {
    final id = asInt(lead['id']);
    final company = (lead['company_name'] ?? lead['customer_name'] ?? 'Lead').toString();
    final recordedBy = (lead['created_by']?['name'] ?? '').toString().trim();
    final subject = (lead['subject'] ?? '').toString().trim();
    final subtitleText = recordedBy.isNotEmpty ? 'Recorded By $recordedBy' : (subject.isNotEmpty ? subject : '—');
    final leadNumber = (lead['lead_number'] ?? '').toString();
    final status = (lead['status_label'] ?? lead['status'] ?? lead['stage'] ?? 'New').toString();
    final statusTone = (lead['status_tone'] ?? '').toString().isNotEmpty
        ? lead['status_tone'].toString()
        : StatusPill.toneForStatus(status);
    final source = (lead['source'] ?? 'Direct').toString();
    final engineer = (lead['assigned_engineer']?['name'] ?? 'Unassigned').toString();
    final dateText = formatDateOnly((lead['lead_date'] ?? lead['created_at'])?.toString());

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
                          style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: RmColors.text),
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
                      StatusPill(label: status, tone: statusTone, compact: true),
                      const SizedBox(height: 4),
                      Text(
                        leadNumber,
                        style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: RmColors.textMuted),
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
                      style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: RmColors.text),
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
                      isDraft: leadExistingDraftQuoteId(lead) != null,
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
