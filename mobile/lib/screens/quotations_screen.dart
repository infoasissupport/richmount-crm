import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'quotation_builder_screen.dart';
import 'quotation_detail_screen.dart';

class QuotationsScreen extends StatefulWidget {
  const QuotationsScreen({
    super.key,
    required this.auth,
    this.embedded = false,
  });

  final AuthState auth;
  final bool embedded;

  @override
  State<QuotationsScreen> createState() => _QuotationsScreenState();
}

class _QuotationsScreenState extends State<QuotationsScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _kpis = {};
  List<Map<String, dynamic>> _kpiCards = [];
  List<Map<String, dynamic>> _quotations = [];
  String _status = '';
  String _period = 'all';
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
      final res = await ApiClient.instance.getJson('/quotations', query: {
        'status': _status,
        'period': _period,
        'search': _search,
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
          _quotations = rows.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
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

  Future<void> _openCreateQuotation() async {
    final created = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => QuotationBuilderScreen(auth: widget.auth),
      ),
    );
    if (created == true) {
      _load();
    }
  }

  (IconData, Color, Color) _kpiStyle(String key, int index) {
    switch (key) {
      case 'quotes':
        return (Icons.description_outlined, RmColors.crimson, RmColors.crimsonSoft);
      case 'draft_quotes':
        return (Icons.edit_note_rounded, RmColors.blue, RmColors.blueSoft);
      case 'sent_quotes':
        return (Icons.send_outlined, RmColors.green, RmColors.greenSoft);
      case 'approved_quotes':
        return (Icons.check_circle_outline_rounded, RmColors.blue, RmColors.blueSoft);
      case 'awarded':
        return (Icons.emoji_events_outlined, RmColors.amber, RmColors.amberSoft);
      default:
        return switch (index) {
          0 => (Icons.description_outlined, RmColors.crimson, RmColors.crimsonSoft),
          1 => (Icons.edit_note_rounded, RmColors.blue, RmColors.blueSoft),
          2 => (Icons.send_outlined, RmColors.green, RmColors.greenSoft),
          _ => (Icons.emoji_events_outlined, RmColors.amber, RmColors.amberSoft),
        };
    }
  }

  List<Map<String, dynamic>> _resolvedKpis() {
    if (_kpiCards.isNotEmpty) return _kpiCards;
    final draftTotal = asInt(_kpis['draft']) + asInt(_kpis['pending']) + asInt(_kpis['approved']) + asInt(_kpis['rejected']);
    return [
      {
        'key': 'quotes',
        'value': '${_kpis['total'] ?? _quotations.length}',
        'label': 'Quotations',
        'note': 'Quotes issued this period',
      },
      {
        'key': 'draft_quotes',
        'value': '$draftTotal',
        'label': 'Draft Quotations',
        'note': 'Draft & review pipeline',
      },
      {
        'key': 'sent_quotes',
        'value': '${_kpis['sent'] ?? 0}',
        'label': 'Sent Quotations',
        'note': 'Awaiting client award',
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
    final isAccountant = widget.auth.role == 'accountant';

    final statusItems = isAccountant
        ? <DropdownMenuItem<String>>[
            DropdownMenuItem(value: '', child: Text('All Status (${_kpis['total'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'approved', child: Text('Approved (${_kpis['approved'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'awarded', child: Text('Awarded (${_kpis['awarded'] ?? 0})', overflow: TextOverflow.ellipsis)),
            const DropdownMenuItem(value: 'awaiting_project', child: Text('Awaiting Project', overflow: TextOverflow.ellipsis)),
          ]
        : <DropdownMenuItem<String>>[
            DropdownMenuItem(value: '', child: Text('All Status (${_kpis['total'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'draft', child: Text('Draft (${_kpis['draft'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'pending', child: Text('Pending Approval (${_kpis['pending'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'approved', child: Text('Approved (${_kpis['approved'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'rejected', child: Text('Revision Req. (${_kpis['rejected'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'sent', child: Text('Sent (${_kpis['sent'] ?? 0})', overflow: TextOverflow.ellipsis)),
            DropdownMenuItem(value: 'awarded', child: Text('Awarded (${_kpis['awarded'] ?? 0})', overflow: TextOverflow.ellipsis)),
            const DropdownMenuItem(value: 'awaiting_project', child: Text('Awaiting Project', overflow: TextOverflow.ellipsis)),
          ];

    final content = RefreshIndicator(
      color: RmColors.crimson,
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          // 2x2 KPI Grid matching web Quotations screen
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

          // Quotations Card matching web mobile view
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
                        'Quotations',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: RmColors.text,
                        ),
                      ),
                    ),
                    if (widget.auth.can('quotes.create'))
                      ElevatedButton.icon(
                        onPressed: _openCreateQuotation,
                        icon: const Icon(Icons.add, size: 16),
                        label: const Text('New'),
                        style: ElevatedButton.styleFrom(
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                          minimumSize: Size.zero,
                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        ),
                      )
                    else
                      Text(
                        '${_quotations.length} quotes',
                        style: const TextStyle(fontSize: 12, color: RmColors.textMuted, fontWeight: FontWeight.w600),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _searchCtrl,
                  decoration: InputDecoration(
                    hintText: 'Search by quote no, client, subject...',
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
                        items: statusItems,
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
                    title: 'Failed to load quotations',
                    subtitle: _error,
                  )
                else if (_quotations.isEmpty)
                  const EmptyStateCard(
                    icon: Icons.description_outlined,
                    title: 'No quotations found',
                    subtitle: 'Create a quotation from an assigned lead.',
                  )
                else
                  ..._quotations.map(_quoteCard),
              ],
            ),
          ),
        ],
      ),
    );

    if (widget.embedded) {
      return content;
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('Quotations'),
        actions: [
          if (widget.auth.can('quotes.create'))
            IconButton(
              onPressed: _openCreateQuotation,
              icon: const Icon(Icons.add_circle_outline),
              tooltip: 'Create Quotation',
            ),
        ],
      ),
      body: content,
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
      onTap: () {
        if (key == 'draft_quotes') {
          _status = 'draft';
        } else if (key == 'sent_quotes') {
          _status = 'sent';
        } else if (key == 'awarded') {
          _status = 'awarded';
        } else if (key == 'approved_quotes') {
          _status = 'approved';
        } else {
          _status = '';
        }
        _load();
      },
    );
  }

  Widget _quoteCard(Map<String, dynamic> q) {
    final id = asInt(q['id']);
    final number = formatQuoteNumber(q['quote_number']);
    final status = (q['status'] ?? 'draft').toString();
    final statusLabel = switch (status) {
      'rejected' => 'Revision Req.',
      'pending' => 'Pending Approval',
      _ => status.isEmpty ? 'Draft' : status[0].toUpperCase() + status.substring(1),
    };
    final client = (q['lead']?['company_name'] ?? 'Client').toString();
    final subject = (q['project_title'] ?? q['subject'] ?? q['lead']?['subject'] ?? '').toString();
    final engineer = (q['lead']?['assigned_engineer']?['name'] ?? q['prepared_by']?['name'] ?? '').toString().trim();
    final dateText = formatDateOnly((q['quote_date'] ?? q['created_at'])?.toString());
    final total = asDouble(q['grand_total']);
    final canEdit = widget.auth.can('quotes.edit') &&
        (status == 'draft' ||
            status == 'rejected' ||
            (status == 'pending' && widget.auth.role != 'engineer'));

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
        onTap: () async {
          await Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) => QuotationDetailScreen(quotationId: id, auth: widget.auth),
            ),
          );
          _load();
        },
        child: Padding(
          padding: const EdgeInsets.all(13),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          number,
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w800,
                            color: RmColors.crimson,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          client,
                          style: const TextStyle(
                            fontSize: 14,
                            fontWeight: FontWeight.w700,
                            color: RmColors.text,
                          ),
                        ),
                      ],
                    ),
                  ),
                  StatusPill(
                    label: statusLabel,
                    tone: StatusPill.toneForStatus(statusLabel),
                    compact: true,
                  ),
                ],
              ),
              if (subject.isNotEmpty) ...[
                const SizedBox(height: 5),
                Text(
                  subject,
                  style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
              const Divider(height: 18, color: RmColors.border),
              Row(
                children: [
                  if (engineer.isNotEmpty) ...[
                    AvatarBadge(
                      name: engineer,
                      size: 24,
                      background: const Color(0xFFF1F5F9),
                      foreground: RmColors.textMuted,
                    ),
                    const SizedBox(width: 7),
                    Expanded(
                      child: Text(
                        engineer,
                        style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600, color: RmColors.text),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ] else
                    const Spacer(),
                  const Icon(Icons.calendar_today_outlined, size: 13, color: RmColors.textMuted),
                  const SizedBox(width: 5),
                  Text(
                    dateText,
                    style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Text(
                    formatAed(total),
                    style: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w800,
                      color: RmColors.navy,
                    ),
                  ),
                  const Spacer(),
                  if (canEdit) ...[
                    RmActionIconButton.edit(
                      onTap: () async {
                        final res = await Navigator.push<bool>(
                          context,
                          MaterialPageRoute(
                            builder: (_) => QuotationBuilderScreen(
                              auth: widget.auth,
                              quotationId: id,
                            ),
                          ),
                        );
                        if (res == true) _load();
                      },
                    ),
                    const SizedBox(width: 8),
                  ],
                  RmActionIconButton.view(
                    onTap: () async {
                      await Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => QuotationDetailScreen(quotationId: id, auth: widget.auth),
                        ),
                      );
                      _load();
                    },
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
