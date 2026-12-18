import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'quotation_builder_screen.dart';
import 'quotation_detail_screen.dart';

class LeadDetailScreen extends StatefulWidget {
  const LeadDetailScreen({
    super.key,
    required this.leadId,
    required this.auth,
  });

  final int leadId;
  final AuthState auth;

  @override
  State<LeadDetailScreen> createState() => _LeadDetailScreenState();
}

class _LeadDetailScreenState extends State<LeadDetailScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic>? _lead;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.instance.getJson('/leads/${widget.leadId}');
      if (mounted) {
        setState(() {
          _lead = Map<String, dynamic>.from(res['lead'] as Map);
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

  Map<String, dynamic>? _existingDraftQuotation() {
    final quotations = (_lead?['quotations'] as List? ?? []).whereType<Map>();
    for (final q in quotations) {
      if ((q['status'] ?? '').toString() == 'draft') {
        return Map<String, dynamic>.from(q);
      }
    }
    return null;
  }

  Future<void> _openCreateQuotation() async {
    final lead = _lead;
    if (lead == null) return;
    final existingDraft = _existingDraftQuotation();
    final created = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => existingDraft != null
            ? QuotationBuilderScreen(auth: widget.auth, quotationId: asInt(existingDraft['id']))
            : QuotationBuilderScreen(auth: widget.auth, initialLead: lead),
      ),
    );
    if (created == true) {
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final lead = _lead;
    final quotations = (lead?['quotations'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final activities = (lead?['activities'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    return Scaffold(
      appBar: AppBar(
        title: Text(lead?['lead_number']?.toString() ?? 'Lead Details'),
        actions: [
          if (lead != null &&
              widget.auth.can('quotes.create') &&
              leadCanStartOrResumeQuote(lead))
            TextButton.icon(
              onPressed: _openCreateQuotation,
              icon: Icon(
                _existingDraftQuotation() != null ? Icons.edit_note_outlined : Icons.note_add_outlined,
                color: Colors.white,
                size: 18,
              ),
              label: Text(
                _existingDraftQuotation() != null ? 'Open Draft' : 'Create Quote',
                style: const TextStyle(color: Colors.white),
              ),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: RmColors.crimson))
          : _error != null
              ? Padding(
                  padding: const EdgeInsets.all(16),
                  child: EmptyStateCard(
                    icon: Icons.error_outline,
                    title: 'Could not load lead',
                    subtitle: _error,
                  ),
                )
              : RefreshIndicator(
                  color: RmColors.crimson,
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      (lead?['company_name'] ?? 'Lead').toString(),
                                      style: const TextStyle(
                                        fontSize: 18,
                                        fontWeight: FontWeight.w800,
                                        color: RmColors.text,
                                      ),
                                    ),
                                  ),
                                  StatusPill(
                                    label: (lead?['status'] ?? lead?['stage'] ?? 'New').toString(),
                                    tone: StatusPill.toneForStatus(lead?['status']?.toString()),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 6),
                              Text(
                                (lead?['subject'] ?? 'No subject').toString(),
                                style: const TextStyle(fontSize: 14, color: RmColors.textMuted),
                              ),
                              const Divider(height: 22),
                              _DetailRow('Contact Person', lead?['contact_person'] ?? lead?['customer_name']),
                              _DetailRow('Phone / Mobile', lead?['phone'] ?? lead?['contact_phone']),
                              _DetailRow('Email', lead?['email'] ?? lead?['contact_email']),
                              _DetailRow('Location', lead?['location']),
                              _DetailRow('Source', lead?['source']),
                              _DetailRow('RFQ Number', lead?['rfq_number']),
                              _DetailRow('Branch', lead?['branch']?['name']),
                              _DetailRow('Assigned To', lead?['assigned_engineer']?['name']),
                              _DetailRow('Lead Date', formatDateOnly(lead?['lead_date']?.toString())),
                              if ((lead?['notes'] ?? '').toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 8),
                                const Text(
                                  'Requirement Notes',
                                  style: TextStyle(fontSize: 11.5, color: RmColors.textMuted, fontWeight: FontWeight.w600),
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  lead!['notes'].toString(),
                                  style: const TextStyle(fontSize: 13, color: RmColors.text),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ),
                      if (lead != null &&
                          widget.auth.can('quotes.create') &&
                          leadCanStartOrResumeQuote(lead)) ...[
                        const SizedBox(height: 12),
                        SizedBox(
                          height: 44,
                          child: ElevatedButton.icon(
                            onPressed: _openCreateQuotation,
                            icon: Icon(
                              _existingDraftQuotation() != null ? Icons.edit_note_outlined : Icons.note_add_outlined,
                              size: 18,
                            ),
                            label: Text(
                              _existingDraftQuotation() != null
                                  ? 'Open Draft Quotation'
                                  : 'Create Quotation for This Lead',
                            ),
                          ),
                        ),
                      ],
                      const SizedBox(height: 20),
                      SectionHeader(title: 'Quotations (${quotations.length})'),
                      const SizedBox(height: 10),
                      if (quotations.isEmpty)
                        const EmptyStateCard(
                          icon: Icons.description_outlined,
                          title: 'No quotations created yet',
                        )
                      else
                        ...quotations.map(
                          (q) => Card(
                            margin: const EdgeInsets.only(bottom: 10),
                            child: ListTile(
                              title: Text(
                                formatQuoteNumber(q['quote_number']),
                                style: const TextStyle(fontWeight: FontWeight.w700),
                              ),
                              subtitle: Text(
                                '${formatAed(asDouble(q['grand_total']))} · ${q['subject'] ?? ''}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                              trailing: StatusPill(
                                label: (q['status'] ?? '').toString(),
                                tone: StatusPill.toneForStatus(q['status']?.toString()),
                                compact: true,
                              ),
                              onTap: () async {
                                await Navigator.push(
                                  context,
                                  MaterialPageRoute(
                                    builder: (_) => QuotationDetailScreen(
                                      quotationId: asInt(q['id']),
                                      auth: widget.auth,
                                    ),
                                  ),
                                );
                                _load();
                              },
                            ),
                          ),
                        ),
                      const SizedBox(height: 20),
                      SectionHeader(title: 'Activity Timeline (${activities.length})'),
                      const SizedBox(height: 10),
                      if (activities.isEmpty)
                        const EmptyStateCard(
                          icon: Icons.timeline_outlined,
                          title: 'No activity recorded',
                        )
                      else
                        Card(
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              children: activities.map((act) {
                                final by = act['user']?['name']?.toString() ?? 'System';
                                final when = formatLocalDateTime(act['created_at']?.toString());
                                return Padding(
                                  padding: const EdgeInsets.only(bottom: 12),
                                  child: Row(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      const Padding(
                                        padding: EdgeInsets.only(top: 5),
                                        child: CircleAvatar(radius: 4, backgroundColor: RmColors.crimson),
                                      ),
                                      const SizedBox(width: 10),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              (act['text'] ?? '').toString(),
                                              style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                                            ),
                                            const SizedBox(height: 2),
                                            Text(
                                              '$when · $by',
                                              style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted),
                                            ),
                                          ],
                                        ),
                                      ),
                                    ],
                                  ),
                                );
                              }).toList(),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow(this.label, this.value);

  final String label;
  final dynamic value;

  @override
  Widget build(BuildContext context) {
    final text = (value ?? '').toString().trim();
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 120,
            child: Text(
              label,
              style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
            ),
          ),
          Expanded(
            child: Text(
              text.isEmpty ? '—' : text,
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: RmColors.text),
            ),
          ),
        ],
      ),
    );
  }
}
