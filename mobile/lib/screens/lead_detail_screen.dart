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
  bool _postingComment = false;
  String? _error;
  Map<String, dynamic>? _lead;
  final _commentCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _commentCtrl.dispose();
    super.dispose();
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

  Future<void> _submitComment() async {
    final body = _commentCtrl.text.trim();
    if (body.isEmpty || _postingComment) return;
    setState(() => _postingComment = true);
    try {
      await ApiClient.instance.postJson(
        '/leads/${widget.leadId}/comments',
        body: {'body': body},
      );
      _commentCtrl.clear();
      if (mounted) {
        FocusScope.of(context).unfocus();
        showAppSnack(context, 'Comment added.');
      }
      await _load();
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _postingComment = false);
    }
  }

  void _openAttachmentPreview(Map<String, dynamic> att) {
    final filePath = (att['file_path'] ?? '').toString();
    if (filePath.isEmpty) return;
    final fileName = (att['file_name'] ?? 'Attachment').toString();
    final url = ApiClient.instance.resolvePublicUrl('storage/$filePath');
    final ext = fileName.split('.').last.toLowerCase();
    final isImage = const {'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'}.contains(ext);
    if (!isImage) {
      showAppSnack(context, '$fileName ($url)');
      return;
    }

    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog(
        insetPadding: const EdgeInsets.all(16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            AppBar(
              title: Text(fileName, overflow: TextOverflow.ellipsis),
              automaticallyImplyLeading: false,
              actions: [
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.pop(ctx),
                ),
              ],
            ),
            Flexible(
              child: InteractiveViewer(
                child: Image.network(
                  url,
                  fit: BoxFit.contain,
                  errorBuilder: (_, _, _) => const Padding(
                    padding: EdgeInsets.all(24),
                    child: Text('Could not preview attachment.'),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  int _stageStep(String? stage) {
    switch ((stage ?? '').toLowerCase()) {
      case 'draft':
        return 2;
      case 'sent':
        return 3;
      case 'awarded':
        return 4;
      case 'project':
        return 5;
      case 'new':
      case 'opened':
      default:
        return 1;
    }
  }

  String _formatDepartment(Map<String, dynamic> lead) {
    final label = (lead['department_label'] ?? '').toString().trim();
    if (label.isNotEmpty) return label;
    final raw = (lead['department'] ?? '').toString().trim();
    if (raw.isEmpty) return '—';
    return switch (raw.toLowerCase()) {
      'construction' => 'Construction',
      'interior' => 'Interior & Fit-Out',
      'renovation' => 'Renovation',
      'mep' => 'MEP Works',
      _ => raw[0].toUpperCase() + raw.substring(1),
    };
  }

  String _formatBranch(Map<String, dynamic> lead) {
    final branch = lead['branch'];
    if (branch is! Map) return '—';
    final name = (branch['name'] ?? '').toString().trim();
    final fmt = (branch['quote_format'] ?? '').toString().trim();
    if (name.isEmpty) return '—';
    return fmt.isNotEmpty ? '$name ($fmt)' : name;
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
    final attachments = (lead?['attachments'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final comments = (lead?['comments'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    final statusLabel = (lead?['status_label'] ?? lead?['status'] ?? lead?['stage'] ?? 'New').toString();
    final statusTone = (lead?['status_tone'] ?? '').toString().isNotEmpty
        ? lead!['status_tone'].toString()
        : StatusPill.toneForStatus(statusLabel);

    final engineerName = lead?['assigned_engineer']?['name']?.toString().trim() ?? '';
    final closeReason = (lead?['close_reason'] ?? '').toString().trim();
    final closedBy = lead?['closed_by']?['name']?.toString().trim() ?? '';
    final rfqNumber = (lead?['rfq_number'] ?? '').toString().trim();
    final notes = (lead?['notes'] ?? '').toString().trim();

    return Scaffold(
      appBar: AppBar(
        title: Text(
          (lead?['company_name'] ?? lead?['lead_number'] ?? 'Lead Details').toString(),
          overflow: TextOverflow.ellipsis,
        ),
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
                      _LeadStageStepper(currentStep: _stageStep(lead?['stage']?.toString())),
                      const SizedBox(height: 12),

                      if (closeReason.isNotEmpty) ...[
                        Container(
                          margin: const EdgeInsets.only(bottom: 12),
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: RmColors.redSoft,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: RmColors.red.withValues(alpha: 0.3)),
                          ),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Icon(Icons.error_outline, color: RmColors.red, size: 20),
                              const SizedBox(width: 8),
                              Expanded(
                                child: Text(
                                  'Lead closed${closedBy.isNotEmpty ? ' by $closedBy' : ''}'
                                  '${lead?['closed_at'] != null ? ' on ${formatLocalDateTime(lead!['closed_at'].toString())}' : ''}. '
                                  'Reason: $closeReason',
                                  style: const TextStyle(color: RmColors.red, fontWeight: FontWeight.w600, fontSize: 12.5),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],

                      // Lead Details Card matching web layout
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const Expanded(
                                    child: Text(
                                      'Lead Details',
                                      style: TextStyle(
                                        fontSize: 18,
                                        fontWeight: FontWeight.w800,
                                        color: RmColors.text,
                                      ),
                                    ),
                                  ),
                                  StatusPill(label: statusLabel, tone: statusTone),
                                ],
                              ),
                              const SizedBox(height: 14),
                              _KvTable(
                                rows: [
                                  _KvEntry(
                                    'Lead Number',
                                    Text(
                                      (lead?['lead_number'] ?? '—').toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Lead Date',
                                    Text(
                                      formatDateOnly((lead?['lead_date'] ?? lead?['created_at'])?.toString()),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Customer /\nCompany',
                                    Text(
                                      (lead?['company_name'] ?? '—').toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'RFQ / PR\nNumber',
                                    Text(
                                      rfqNumber.isEmpty ? 'N/A' : rfqNumber,
                                      style: TextStyle(
                                        fontSize: 13.5,
                                        fontFamily: 'monospace',
                                        color: rfqNumber.isEmpty ? RmColors.textMuted : RmColors.text,
                                      ),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Project\nSubject',
                                    Text(
                                      (lead?['subject'] ?? '—').toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Department',
                                    Text(
                                      _formatDepartment(lead ?? const {}),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Branch',
                                    Text(
                                      _formatBranch(lead ?? const {}),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Assigned\nEngineer',
                                    engineerName.isEmpty
                                        ? const Text(
                                            'Unassigned',
                                            style: TextStyle(fontSize: 13.5, fontStyle: FontStyle.italic, color: RmColors.textMuted),
                                          )
                                        : Row(
                                            children: [
                                              AvatarBadge(
                                                name: engineerName,
                                                size: 28,
                                                background: RmColors.blueSoft,
                                                foreground: RmColors.blue,
                                              ),
                                              const SizedBox(width: 8),
                                              Expanded(
                                                child: Text(
                                                  engineerName,
                                                  style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: RmColors.text),
                                                ),
                                              ),
                                            ],
                                          ),
                                  ),
                                  _KvEntry(
                                    'Lead Source',
                                    Text(
                                      (lead?['source'] ?? '—').toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Estimated\nValue',
                                    Text(
                                      formatAed(asDouble(lead?['estimated_value'])),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: RmColors.crimson),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),

                      // Contact & Documents Card
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                'Contact & Documents',
                                style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: RmColors.text),
                              ),
                              const SizedBox(height: 14),
                              _KvTable(
                                rows: [
                                  _KvEntry(
                                    'Contact\nPerson',
                                    Text(
                                      ((lead?['contact_person'] ?? lead?['customer_name'] ?? '').toString().trim().isEmpty)
                                          ? '—'
                                          : (lead?['contact_person'] ?? lead?['customer_name']).toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Phone',
                                    Text(
                                      ((lead?['phone'] ?? lead?['contact_phone'] ?? '').toString().trim().isEmpty)
                                          ? '—'
                                          : (lead?['phone'] ?? lead?['contact_phone']).toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                  _KvEntry(
                                    'Email',
                                    Text(
                                      ((lead?['email'] ?? lead?['contact_email'] ?? '').toString().trim().isEmpty)
                                          ? '—'
                                          : (lead?['email'] ?? lead?['contact_email']).toString(),
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w500, color: RmColors.text),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 14),
                              const Text(
                                'Notes & Scope Requirements',
                                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: RmColors.textMuted),
                              ),
                              const SizedBox(height: 6),
                              Container(
                                width: double.infinity,
                                padding: const EdgeInsets.all(11),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFFAFAFA),
                                  borderRadius: BorderRadius.circular(8),
                                  border: Border.all(color: const Color(0xFFEEEEEE)),
                                ),
                                child: Text(
                                  notes.isEmpty ? 'No additional notes provided.' : notes,
                                  style: TextStyle(
                                    fontSize: 13,
                                    color: notes.isEmpty ? RmColors.textMuted : RmColors.text,
                                  ),
                                ),
                              ),
                              const SizedBox(height: 14),
                              Text(
                                'Attachments (${attachments.length})',
                                style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: RmColors.textMuted),
                              ),
                              const SizedBox(height: 6),
                              if (attachments.isEmpty)
                                const Text(
                                  'No attached files.',
                                  style: TextStyle(fontSize: 12.5, fontStyle: FontStyle.italic, color: RmColors.textMuted),
                                )
                              else
                                ...attachments.map((att) {
                                  final name = (att['file_name'] ?? 'Attachment').toString();
                                  final kb = ((asDouble(att['file_size'])) / 1024).round();
                                  return ListTile(
                                    contentPadding: EdgeInsets.zero,
                                    dense: true,
                                    leading: const Icon(Icons.description_outlined, size: 18, color: RmColors.navy),
                                    title: Text(name, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                                    trailing: kb > 0 ? Text('$kb KB', style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted)) : null,
                                    onTap: () => _openAttachmentPreview(att),
                                  );
                                }),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),

                      if (lead != null &&
                          widget.auth.can('quotes.create') &&
                          leadCanStartOrResumeQuote(lead)) ...[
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
                        const SizedBox(height: 16),
                      ],

                      SectionHeader(title: 'Quotations (${quotations.length})'),
                      const SizedBox(height: 8),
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
                                label: q['status']?.toString() == 'rejected'
                                    ? 'Revision Req.'
                                    : (q['status'] ?? '').toString(),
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
                      const SizedBox(height: 16),

                      SectionHeader(title: 'Activity Timeline (${activities.length})'),
                      const SizedBox(height: 8),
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
                      const SizedBox(height: 16),

                      // Engineer Notes & Comments Card
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Engineer Notes & Comments (${comments.length})',
                                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: RmColors.text),
                              ),
                              if (lead?['can_comment'] == true) ...[
                                const SizedBox(height: 12),
                                TextField(
                                  controller: _commentCtrl,
                                  maxLines: 3,
                                  maxLength: 2000,
                                  decoration: const InputDecoration(
                                    labelText: 'Add a note or comment',
                                    hintText: 'Site observations, client requests, follow-ups...',
                                    alignLabelWithHint: true,
                                  ),
                                ),
                                const SizedBox(height: 8),
                                Align(
                                  alignment: Alignment.centerRight,
                                  child: ElevatedButton(
                                    onPressed: _postingComment ? null : _submitComment,
                                    child: _postingComment
                                        ? const SizedBox(
                                            width: 16,
                                            height: 16,
                                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                          )
                                        : const Text('Post Comment'),
                                  ),
                                ),
                              ],
                              const SizedBox(height: 10),
                              if (comments.isEmpty)
                                const Text(
                                  'No comments yet.',
                                  style: TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                                )
                              else
                                ...comments.map((c) {
                                  final author = (c['user']?['name'] ?? 'Former user').toString();
                                  final when = formatLocalDateTime(c['created_at']?.toString());
                                  return Padding(
                                    padding: const EdgeInsets.only(bottom: 12),
                                    child: Row(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        AvatarBadge(
                                          name: author,
                                          size: 30,
                                          background: RmColors.crimsonSoft,
                                          foreground: RmColors.crimson,
                                        ),
                                        const SizedBox(width: 10),
                                        Expanded(
                                          child: Column(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              Text(
                                                author,
                                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                                              ),
                                              Text(
                                                when,
                                                style: const TextStyle(fontSize: 11, color: RmColors.textMuted),
                                              ),
                                              const SizedBox(height: 4),
                                              Text(
                                                (c['body'] ?? '').toString(),
                                                style: const TextStyle(fontSize: 13, color: RmColors.text),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                    ),
                                  );
                                }),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 24),
                    ],
                  ),
                ),
    );
  }
}

class _LeadStageStepper extends StatelessWidget {
  const _LeadStageStepper({required this.currentStep});

  final int currentStep;

  static const _labels = [
    'New Lead',
    'Draft\nQuotation',
    'Sent\nQuotation',
    'Awarded',
    'Project',
  ];

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 16),
        child: Column(
          children: [
            Row(
              children: List.generate(_labels.length * 2 - 1, (idx) {
                if (idx.isOdd) {
                  final stepBefore = (idx ~/ 2) + 1;
                  final active = currentStep > stepBefore;
                  return Expanded(
                    child: Container(
                      height: 2,
                      color: active ? RmColors.crimson : const Color(0xFFE2E8F0),
                    ),
                  );
                }

                final step = (idx ~/ 2) + 1;
                final isDone = step < currentStep || (currentStep >= 5 && step == 5);
                final isCurrent = step == currentStep && !isDone;

                return Container(
                  width: 30,
                  height: 30,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: isDone
                        ? RmColors.crimson
                        : (isCurrent ? Colors.white : const Color(0xFFF1F5F9)),
                    border: Border.all(
                      color: (isDone || isCurrent) ? RmColors.crimson : const Color(0xFFE2E8F0),
                      width: isCurrent ? 2 : 1,
                    ),
                  ),
                  alignment: Alignment.center,
                  child: Text(
                    '$step',
                    style: TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w800,
                      color: isDone
                          ? Colors.white
                          : (isCurrent ? RmColors.crimson : RmColors.textMuted),
                    ),
                  ),
                );
              }),
            ),
            const SizedBox(height: 8),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: List.generate(_labels.length, (i) {
                final step = i + 1;
                final isCurrent = step == currentStep && !(currentStep >= 5 && step == 5);
                return Expanded(
                  child: Text(
                    _labels[i],
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 11,
                      height: 1.2,
                      fontWeight: isCurrent ? FontWeight.w800 : FontWeight.w500,
                      color: isCurrent ? RmColors.crimson : RmColors.textMuted,
                    ),
                  ),
                );
              }),
            ),
          ],
        ),
      ),
    );
  }
}

class _KvEntry {
  const _KvEntry(this.label, this.value);

  final String label;
  final Widget value;
}

class _KvTable extends StatelessWidget {
  const _KvTable({required this.rows});

  final List<_KvEntry> rows;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFEAEEF4)),
      ),
      child: Column(
        children: List.generate(rows.length, (index) {
          final row = rows[index];
          return Container(
            decoration: BoxDecoration(
              border: index == 0
                  ? null
                  : const Border(top: BorderSide(color: Color(0xFFEAEEF4))),
            ),
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                SizedBox(
                  width: 112,
                  child: Text(
                    row.label,
                    style: const TextStyle(
                      fontSize: 13,
                      color: RmColors.textMuted,
                      height: 1.3,
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(child: row.value),
              ],
            ),
          );
        }),
      ),
    );
  }
}
