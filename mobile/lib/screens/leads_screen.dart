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
  List<Map<String, dynamic>> _leads = [];
  String _search = '';
  String _stage = '';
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
        'search': _search,
        'stage': _stage,
        'period': _period,
        'per_page': 50,
      });
      final page = res['data'];
      final rows = (page is Map ? page['data'] : res['data']) as List? ?? [];
      if (mounted) {
        setState(() {
          _kpis = Map<String, dynamic>.from((res['kpis'] as Map?) ?? {});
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

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      color: RmColors.crimson,
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          SectionHeader(
            title: 'Lead Management',
            trailing: Text(
              '${_kpis['total'] ?? _leads.length} leads',
              style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted, fontWeight: FontWeight.w600),
            ),
          ),
          const SizedBox(height: 12),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                _MiniStageChip(
                  label: 'All (${_kpis['total'] ?? 0})',
                  selected: _stage.isEmpty,
                  onTap: () {
                    _stage = '';
                    _load();
                  },
                ),
                _MiniStageChip(
                  label: 'New (${_kpis['new'] ?? 0})',
                  selected: _stage == 'new',
                  onTap: () {
                    _stage = 'new';
                    _load();
                  },
                ),
                _MiniStageChip(
                  label: 'Opened (${_kpis['opened'] ?? 0})',
                  selected: _stage == 'opened',
                  onTap: () {
                    _stage = 'opened';
                    _load();
                  },
                ),
                _MiniStageChip(
                  label: 'Quoted (${_kpis['quoted'] ?? 0})',
                  selected: _stage == 'quoted',
                  onTap: () {
                    _stage = 'quoted';
                    _load();
                  },
                ),
                _MiniStageChip(
                  label: 'Won (${_kpis['awarded'] ?? 0})',
                  selected: _stage == 'awarded',
                  onTap: () {
                    _stage = 'awarded';
                    _load();
                  },
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                flex: 3,
                child: TextField(
                  controller: _searchCtrl,
                  decoration: InputDecoration(
                    hintText: 'Search lead no, client, subject...',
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
              ),
              const SizedBox(width: 8),
              Expanded(
                flex: 2,
                child: DropdownButtonFormField<String>(
                  initialValue: _period,
                  isExpanded: true,
                  items: const [
                    DropdownMenuItem(value: 'all', child: Text('All Time')),
                    DropdownMenuItem(value: 'month', child: Text('This Month')),
                    DropdownMenuItem(value: 'week', child: Text('This Week')),
                    DropdownMenuItem(value: 'today', child: Text('Today')),
                  ],
                  onChanged: (v) {
                    _period = v ?? 'all';
                    _load();
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          if (_loading)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 40),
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
              title: 'No leads assigned',
              subtitle: 'Assigned leads will appear here automatically.',
            )
          else
            ..._leads.map(_leadTile),
        ],
      ),
    );
  }

  Widget _leadTile(Map<String, dynamic> lead) {
    final id = asInt(lead['id']);
    final company = (lead['company_name'] ?? 'Lead').toString();
    final subject = (lead['subject'] ?? '').toString();
    final leadNumber = (lead['lead_number'] ?? '').toString();
    final status = (lead['status'] ?? lead['stage'] ?? 'New').toString();
    final source = (lead['source'] ?? 'Website').toString();
    final engineer = (lead['assigned_engineer']?['name'] ?? 'Unassigned').toString();
    final branch = (lead['branch']?['name'] ?? '').toString();
    final latestQuote = leadLatestQuotation(lead);

    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => widget.onOpenLead(id),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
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
                          style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: RmColors.text),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          subject.isNotEmpty ? subject : '—',
                          style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                        ),
                      ],
                    ),
                  ),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      StatusPill(label: status, tone: StatusPill.toneForStatus(status), compact: true),
                      const SizedBox(height: 4),
                      Text(
                        leadNumber,
                        style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: RmColors.textMuted),
                      ),
                    ],
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  _TagChip(icon: Icons.person_outline, label: engineer),
                  _TagChip(icon: Icons.language_outlined, label: source),
                  if (branch.isNotEmpty) _TagChip(icon: Icons.location_on_outlined, label: branch),
                  if (latestQuote != null)
                    _TagChip(
                      icon: Icons.description_outlined,
                      label: '${formatQuoteNumber(latestQuote['quote_number'])} (${latestQuote['status']})',
                    ),
                ],
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  const Icon(Icons.calendar_today_outlined, size: 13, color: RmColors.textMuted),
                  const SizedBox(width: 5),
                  Text(
                    formatDateOnly((lead['lead_date'] ?? lead['created_at'])?.toString()),
                    style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                  ),
                  const Spacer(),
                  ElevatedButton.icon(
                    onPressed: () => widget.onOpenLead(id),
                    icon: const Icon(Icons.visibility_outlined, size: 15),
                    label: const Text('View'),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: RmColors.navy,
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
                      label: Text(leadExistingDraftQuoteId(lead) != null ? 'Open Draft' : 'Create Quote'),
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
        ),
      ),
    );
  }
}

class _MiniStageChip extends StatelessWidget {
  const _MiniStageChip({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) => onTap(),
        selectedColor: RmColors.crimsonSoft,
        labelStyle: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: selected ? RmColors.crimson : RmColors.textMuted,
        ),
      ),
    );
  }
}

class _TagChip extends StatelessWidget {
  const _TagChip({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: RmColors.background,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 12, color: RmColors.textMuted),
          const SizedBox(width: 4),
          Text(label, style: const TextStyle(fontSize: 11.5, color: RmColors.text)),
        ],
      ),
    );
  }
}
