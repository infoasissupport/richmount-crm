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
  List<Map<String, dynamic>> _quotations = [];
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
      final res = await ApiClient.instance.getJson('/quotations', query: {
        'status': _status,
        'search': _search,
        'per_page': 50,
      });
      final page = res['data'];
      final rows = (page is Map ? page['data'] : res['data']) as List? ?? [];
      if (mounted) {
        setState(() {
          _kpis = Map<String, dynamic>.from((res['kpis'] as Map?) ?? {});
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

  @override
  Widget build(BuildContext context) {
    final content = RefreshIndicator(
      color: RmColors.crimson,
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (widget.embedded) ...[
            SectionHeader(
              title: 'Quotations',
              trailing: Text(
                '${_kpis['total'] ?? _quotations.length} quotes',
                style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted, fontWeight: FontWeight.w600),
              ),
            ),
            const SizedBox(height: 12),
          ],
          Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _searchCtrl,
                    decoration: InputDecoration(
                      hintText: 'Search quote no, client, subject...',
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
                if (widget.auth.can('quotes.create')) ...[
                  const SizedBox(width: 8),
                  ElevatedButton.icon(
                    onPressed: _openCreateQuotation,
                    icon: const Icon(Icons.add, size: 17),
                    label: const Text('New'),
                  ),
                ],
              ],
            ),
            const SizedBox(height: 12),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  _statusChip('All (${_kpis['total'] ?? 0})', ''),
                  _statusChip('Draft (${_kpis['draft'] ?? 0})', 'draft'),
                  _statusChip('Pending (${_kpis['pending'] ?? 0})', 'pending'),
                  _statusChip('Revision Req. (${_kpis['rejected'] ?? 0})', 'rejected'),
                  _statusChip('Approved (${_kpis['approved'] ?? 0})', 'approved'),
                  _statusChip('Sent (${_kpis['sent'] ?? 0})', 'sent'),
                  _statusChip('Awarded (${_kpis['awarded'] ?? 0})', 'awarded'),
                ],
              ),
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

  Widget _statusChip(String label, String value) {
    final selected = _status == value;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) {
          _status = value;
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

  Widget _quoteCard(Map<String, dynamic> q) {
    final id = asInt(q['id']);
    final number = formatQuoteNumber(q['quote_number']);
    final status = (q['status'] ?? 'draft').toString();
    final statusLabel = status == 'rejected'
        ? 'Revision Req.'
        : status[0].toUpperCase() + status.substring(1);
    final client = (q['lead']?['company_name'] ?? 'Client').toString();
    final subject = (q['subject'] ?? '').toString();
    final total = asDouble(q['grand_total']);
    final canEdit = widget.auth.can('quotes.edit') &&
        (status == 'draft' ||
            status == 'rejected' ||
            (status == 'pending' && widget.auth.role != 'engineer'));

    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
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
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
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
                    tone: StatusPill.toneForStatus(status),
                  ),
                ],
              ),
              if (subject.isNotEmpty) ...[
                const SizedBox(height: 6),
                Text(
                  subject,
                  style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
              const Divider(height: 20),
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
                  if (canEdit)
                    OutlinedButton.icon(
                      onPressed: () async {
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
                      icon: const Icon(Icons.edit_outlined, size: 15),
                      label: const Text('Edit'),
                    ),
                  const SizedBox(width: 8),
                  ElevatedButton.icon(
                    onPressed: () async {
                      await Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => QuotationDetailScreen(quotationId: id, auth: widget.auth),
                        ),
                      );
                      _load();
                    },
                    icon: const Icon(Icons.visibility_outlined, size: 15),
                    label: const Text('View'),
                    style: ElevatedButton.styleFrom(backgroundColor: RmColors.navy),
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
