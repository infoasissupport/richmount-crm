import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'quotation_detail_screen.dart';

class ProjectsScreen extends StatefulWidget {
  const ProjectsScreen({
    super.key,
    required this.auth,
    required this.onOpenProject,
  });

  final AuthState auth;
  final ValueChanged<int> onOpenProject;

  @override
  State<ProjectsScreen> createState() => _ProjectsScreenState();
}

class _ProjectsScreenState extends State<ProjectsScreen> {
  bool _loading = true;
  bool _showValues = false;
  String? _error;
  Map<String, dynamic> _kpis = {};
  List<Map<String, dynamic>> _projects = [];
  List<Map<String, dynamic>> _awaitingItems = [];
  String _status = '';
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
      final res = await ApiClient.instance.getJson('/projects', query: {
        'status': _status,
        'search': _search,
        'per_page': 50,
      });
      final page = res['data'];
      final rows = (page is Map ? page['data'] : res['data']) as List? ?? [];
      final awaiting = (res['awaiting_items'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (mounted) {
        setState(() {
          _showValues = res['show_values'] == true || widget.auth.role != 'engineer';
          _kpis = Map<String, dynamic>.from((res['kpis'] as Map?) ?? {});
          _projects = rows.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
          _awaitingItems = awaiting;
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

  String _statusLabel(Map<String, dynamic> p) {
    final explicit = (p['status_label'] ?? '').toString().trim();
    if (explicit.isNotEmpty) return explicit;
    final raw = (p['status'] ?? 'open').toString().toLowerCase();
    switch (raw) {
      case 'popending':
        return 'PO Pending';
      case 'inprogress':
        return 'In Progress';
      case 'onhold':
        return 'On Hold';
      case 'completed':
        return 'Work Completed';
      case 'invoicepending':
      case 'invoiced':
        return 'Invoice Pending';
      default:
        return raw.isEmpty ? 'Open' : raw[0].toUpperCase() + raw.substring(1);
    }
  }

  String _departmentLabel(Map<String, dynamic> p) {
    final direct = (p['department_label'] ?? '').toString().trim();
    if (direct.isNotEmpty) return direct;
    final raw = (p['lead']?['department'] ?? '').toString().trim();
    if (raw.isEmpty) return '';
    return switch (raw.toLowerCase()) {
      'construction' => 'Construction',
      'interior' => 'Interior & Fit-Out',
      'renovation' => 'Renovation',
      'mep' => 'MEP Works',
      _ => raw[0].toUpperCase() + raw.substring(1),
    };
  }

  @override
  Widget build(BuildContext context) {
    final awaitingActivation = asInt(_kpis['awaiting_activation'] ?? _kpis['popending']);
    final activeProjects = asInt(_kpis['active_projects'] ?? _kpis['active']);
    final completedProjects = asInt(_kpis['completed_projects'] ?? _kpis['completed']);
    final totalInvoiced = asDouble(_kpis['total_invoiced']);

    return RefreshIndicator(
      color: RmColors.crimson,
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          // 2x2 KPI Grid matching web mobile view
          Row(
            children: [
              Expanded(
                child: RmKpiCard(
                  value: '$awaitingActivation',
                  label: 'Awaiting Activation',
                  subtitle: 'Awarded / PO Pending',
                  icon: Icons.hourglass_top_rounded,
                  accentColor: RmColors.amber,
                  iconBgColor: RmColors.amberSoft,
                  onTap: () {
                    _status = 'popending';
                    _load();
                  },
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: RmKpiCard(
                  value: '$activeProjects',
                  label: 'Active Projects',
                  subtitle: 'Open & in progress',
                  icon: Icons.work_outline_rounded,
                  accentColor: RmColors.blue,
                  iconBgColor: RmColors.blueSoft,
                  onTap: () {
                    _status = 'inprogress';
                    _load();
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: RmKpiCard(
                  value: '$completedProjects',
                  label: 'Completed Projects',
                  subtitle: 'Work completed & closed',
                  icon: Icons.check_circle_outline_rounded,
                  accentColor: RmColors.green,
                  iconBgColor: RmColors.greenSoft,
                  onTap: () {
                    _status = 'completed';
                    _load();
                  },
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: RmKpiCard(
                  value: formatAed(totalInvoiced, decimals: 0),
                  label: 'Total Invoiced',
                  subtitle: 'Client billings issued',
                  icon: Icons.receipt_long_outlined,
                  accentColor: RmColors.crimson,
                  iconBgColor: RmColors.crimsonSoft,
                ),
              ),
            ],
          ),
          const SizedBox(height: 18),

          // All Projects Card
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
                        'All Projects',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: RmColors.text,
                        ),
                      ),
                    ),
                    Text(
                      '${_projects.length} shown',
                      style: const TextStyle(fontSize: 12, color: RmColors.textMuted, fontWeight: FontWeight.w600),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _searchCtrl,
                  decoration: InputDecoration(
                    hintText: 'Search projects...',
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
                DropdownButtonFormField<String>(
                  initialValue: _status,
                  isExpanded: true,
                  style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500, color: RmColors.text),
                  icon: const Icon(Icons.keyboard_arrow_down, size: 18, color: RmColors.textMuted),
                  decoration: const InputDecoration(
                    prefixIcon: Icon(Icons.filter_alt_outlined, size: 17, color: RmColors.textMuted),
                    prefixIconConstraints: BoxConstraints(minWidth: 36, minHeight: 36),
                    contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                  ),
                  items: const [
                    DropdownMenuItem(value: '', child: Text('All Statuses')),
                    DropdownMenuItem(value: 'popending', child: Text('PO Pending')),
                    DropdownMenuItem(value: 'open', child: Text('Open')),
                    DropdownMenuItem(value: 'inprogress', child: Text('In Progress')),
                    DropdownMenuItem(value: 'onhold', child: Text('On Hold')),
                    DropdownMenuItem(value: 'completed', child: Text('Work Completed')),
                    DropdownMenuItem(value: 'invoicepending', child: Text('Invoice Pending')),
                    DropdownMenuItem(value: 'closed', child: Text('Closed')),
                  ],
                  onChanged: (v) {
                    _status = v ?? '';
                    _load();
                  },
                ),
                const SizedBox(height: 12),
                if (_loading)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 36),
                    child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
                  )
                else if (_error != null)
                  EmptyStateCard(icon: Icons.error_outline, title: 'Failed to load projects', subtitle: _error)
                else if (_projects.isEmpty)
                  const EmptyStateCard(
                    icon: Icons.work_outline_rounded,
                    title: 'No projects found matching your criteria.',
                    subtitle: 'Try switching the status filter or search query.',
                  )
                else
                  ..._projects.map(_projectCard),
              ],
            ),
          ),

          if (widget.auth.role != 'accountant') ...[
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
                  const Text(
                    'Awaiting Project / PO',
                    style: TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                      color: RmColors.text,
                    ),
                  ),
                  const SizedBox(height: 12),
                  if (_loading)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 20),
                      child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
                    )
                  else if (_awaitingItems.isEmpty)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 14),
                      child: Text(
                        'No awarded quotations or projects awaiting PO.',
                        textAlign: TextAlign.center,
                        style: TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                      ),
                    )
                  else
                    ..._awaitingItems.map(_awaitingCard),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _projectCard(Map<String, dynamic> p) {
    final id = asInt(p['id']);
    final number = (p['project_number'] ?? '').toString();
    final name = (p['name'] ?? 'Project').toString();
    final dept = _departmentLabel(p);
    final client = (p['client_name'] ?? '').toString();
    final status = (p['status'] ?? 'open').toString();
    final statusTone = (p['status_tone'] ?? '').toString().isNotEmpty
        ? p['status_tone'].toString()
        : StatusPill.toneForStatus(status);
    final branch = (p['branch']?['short_name'] ?? p['branch']?['name'] ?? '').toString();
    final engineer = (p['assigned_engineer']?['name'] ?? 'Unassigned').toString();
    final clientPo = (p['client_po_number'] ?? '').toString().trim();
    final contractValue = asDouble(p['contract_value']);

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
        onTap: () => widget.onOpenProject(id),
        child: Padding(
          padding: const EdgeInsets.all(13),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      number,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                        color: RmColors.text,
                      ),
                    ),
                  ),
                  StatusPill(
                    label: _statusLabel(p),
                    tone: statusTone,
                    compact: true,
                  ),
                ],
              ),
              const SizedBox(height: 6),
              Text(
                name,
                style: const TextStyle(
                  fontSize: 14.5,
                  fontWeight: FontWeight.w700,
                  color: RmColors.text,
                ),
              ),
              if (dept.isNotEmpty) ...[
                const SizedBox(height: 2),
                Text(
                  dept,
                  style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                ),
              ],
              const Divider(height: 18, color: RmColors.border),
              Row(
                children: [
                  const SizedBox(
                    width: 68,
                    child: Text(
                      'CLIENT',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.3,
                        color: RmColors.textMuted,
                      ),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      client.isEmpty ? '—' : client,
                      style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: RmColors.text),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  if (branch.isNotEmpty) ...[
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF1F5F9),
                        borderRadius: BorderRadius.circular(999),
                      ),
                      child: Text(
                        branch,
                        style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: RmColors.text),
                      ),
                    ),
                  ],
                ],
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  const SizedBox(
                    width: 68,
                    child: Text(
                      'ENGINEER',
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.3,
                        color: RmColors.textMuted,
                      ),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      engineer,
                      style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500, color: RmColors.text),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
              if (_showValues) ...[
                const SizedBox(height: 10),
                Row(
                  children: [
                    if (clientPo.isNotEmpty)
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: RmColors.blueSoft,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          'PO #$clientPo',
                          style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: RmColors.blue),
                        ),
                      )
                    else
                      Text(
                        formatAed(contractValue),
                        style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: RmColors.navy),
                      ),
                    const Spacer(),
                    RmActionIconButton.view(
                      onTap: () => widget.onOpenProject(id),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _awaitingCard(Map<String, dynamic> item) {
    final stage = (item['stage'] ?? 'awarded').toString();
    final stageLabel = (item['stage_label'] ?? (stage == 'popending' ? 'PO Pending' : 'Awarded')).toString();
    final ref = (item['ref'] ?? '').toString();
    final client = (item['client'] ?? '—').toString();
    final subject = (item['subject'] ?? '—').toString();
    final branch = (item['branch'] ?? '').toString();
    final since = formatDateOnly(item['since']?.toString());
    final value = asDouble(item['value']);
    final projectId = asInt(item['project_id']);
    final quotationId = asInt(item['quotation_id']);

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(13),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: RmColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              StatusPill(
                label: stageLabel,
                tone: stage == 'popending' ? 'amber' : 'green',
                compact: true,
              ),
              const Spacer(),
              Text(since, style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: Text(
                  ref,
                  style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: RmColors.navy),
                ),
              ),
              if (_showValues)
                Text(
                  formatAed(value),
                  style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: RmColors.text),
                ),
            ],
          ),
          const SizedBox(height: 3),
          Text(client, style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: RmColors.text)),
          Text(subject, style: const TextStyle(fontSize: 12, color: RmColors.textMuted)),
          const SizedBox(height: 10),
          Row(
            children: [
              if (branch.isNotEmpty)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF1F5F9),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(branch, style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600)),
                ),
              const Spacer(),
              if (projectId > 0)
                RmActionIconButton.view(
                  onTap: () => widget.onOpenProject(projectId),
                )
              else if (quotationId > 0)
                RmActionIconButton.view(
                  onTap: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => QuotationDetailScreen(quotationId: quotationId, auth: widget.auth),
                    ),
                  ).then((_) => _load()),
                ),
            ],
          ),
        ],
      ),
    );
  }
}
