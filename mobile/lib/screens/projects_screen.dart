import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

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
  String? _error;
  Map<String, dynamic> _kpis = {};
  List<Map<String, dynamic>> _projects = [];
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
      if (mounted) {
        setState(() {
          _kpis = Map<String, dynamic>.from((res['kpis'] as Map?) ?? {});
          _projects = rows.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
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

  String _statusLabel(String raw) {
    switch (raw.toLowerCase()) {
      case 'popending':
        return 'PO Pending';
      case 'inprogress':
        return 'In Progress';
      case 'onhold':
        return 'On Hold';
      default:
        return raw.isEmpty ? 'Open' : raw[0].toUpperCase() + raw.substring(1);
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
            title: 'Projects',
            trailing: Text(
              '${_kpis['total'] ?? _projects.length} total',
              style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted, fontWeight: FontWeight.w600),
            ),
          ),
          const SizedBox(height: 12),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                _chip('All (${_kpis['total'] ?? 0})', ''),
                _chip('PO Pending (${_kpis['popending'] ?? 0})', 'popending'),
                _chip('In Progress', 'inprogress'),
                _chip('Completed (${_kpis['completed'] ?? 0})', 'completed'),
                _chip('Invoiced', 'invoiced'),
                _chip('Closed', 'closed'),
              ],
            ),
          ),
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
          const SizedBox(height: 14),
          if (_loading)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 40),
              child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
            )
          else if (_error != null)
            EmptyStateCard(icon: Icons.error_outline, title: 'Failed to load projects', subtitle: _error)
          else if (_projects.isEmpty)
            const EmptyStateCard(
              icon: Icons.work_outline_rounded,
              title: 'No projects found',
              subtitle: 'Awarded projects assigned to your branch will appear here.',
            )
          else
            ..._projects.map(_projectCard),
        ],
      ),
    );
  }

  Widget _chip(String label, String val) {
    final selected = _status == val;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) {
          _status = val;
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

  Widget _projectCard(Map<String, dynamic> p) {
    final id = asInt(p['id']);
    final number = (p['project_number'] ?? '').toString();
    final name = (p['name'] ?? 'Project').toString();
    final client = (p['client_name'] ?? '').toString();
    final status = (p['status'] ?? 'open').toString();
    final branch = (p['branch']?['name'] ?? '').toString();
    final engineer = (p['assigned_engineer']?['name'] ?? 'Unassigned').toString();
    final contractValue = asDouble(p['contract_value']);

    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => widget.onOpenProject(id),
        child: Padding(
          padding: const EdgeInsets.all(14),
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
                            fontSize: 14,
                            fontWeight: FontWeight.w800,
                            color: RmColors.crimson,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          name,
                          style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: RmColors.text),
                        ),
                        if (client.isNotEmpty) ...[
                          const SizedBox(height: 2),
                          Text(client, style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted)),
                        ],
                      ],
                    ),
                  ),
                  StatusPill(
                    label: _statusLabel(status),
                    tone: StatusPill.toneForStatus(status),
                  ),
                ],
              ),
              const Divider(height: 20),
              Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Contract Value', style: TextStyle(fontSize: 11, color: RmColors.textMuted)),
                        Text(
                          formatAed(contractValue),
                          style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800, color: RmColors.navy),
                        ),
                      ],
                    ),
                  ),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(engineer, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                      if (branch.isNotEmpty)
                        Text(branch, style: const TextStyle(fontSize: 11, color: RmColors.textMuted)),
                    ],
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
