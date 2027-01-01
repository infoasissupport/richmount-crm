import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'project_detail_screen.dart';
import 'quotation_builder_screen.dart';

class QuotationDetailScreen extends StatefulWidget {
  const QuotationDetailScreen({
    super.key,
    required this.quotationId,
    required this.auth,
  });

  final int quotationId;
  final AuthState auth;

  @override
  State<QuotationDetailScreen> createState() => _QuotationDetailScreenState();
}

class _QuotationDetailScreenState extends State<QuotationDetailScreen> {
  bool _loading = true;
  bool _busy = false;
  String? _error;
  Map<String, dynamic>? _quote;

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
      final res = await ApiClient.instance.getJson('/quotations/${widget.quotationId}');
      if (mounted) {
        setState(() {
          _quote = Map<String, dynamic>.from(res['quotation'] as Map);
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

  Future<void> _performAction(String label, Future<Map<String, dynamic>> Function() fn) async {
    setState(() => _busy = true);
    try {
      final res = await fn();
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? '$label completed.');
        await _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reopenForEdit() async {
    final ctrl = TextEditingController();
    final reason = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Reopen Quotation for Editing?'),
        content: TextField(
          controller: ctrl,
          decoration: const InputDecoration(
            labelText: 'Reason for revision *',
            hintText: 'e.g. Client requested scope update',
          ),
          autofocus: true,
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, ctrl.text), child: const Text('Reopen Draft')),
        ],
      ),
    );
    ctrl.dispose();
    if (reason == null || reason.trim().isEmpty) return;

    await _performAction(
      'Reopen',
      () => ApiClient.instance.postJson(
        '/quotations/${widget.quotationId}/reopen',
        body: {'reason': reason.trim()},
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final q = _quote;
    final status = (q?['status'] ?? 'draft').toString();
    final items = (q?['line_items'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final attachments = (q?['attachments'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final histories = (q?['histories'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    final canEdit = widget.auth.can('quotes.edit') &&
        (status == 'draft' ||
            status == 'rejected' ||
            (status == 'pending' && widget.auth.role != 'engineer'));
    final canReopen = widget.auth.role != 'engineer' &&
        widget.auth.can('quotes.edit') &&
        (status == 'approved' || status == 'sent');
    final canApproveAndSend = widget.auth.can('quotes.approve') &&
        widget.auth.can('quotes.send') &&
        (widget.auth.role == 'estimation' || widget.auth.role == 'super_admin') &&
        (status == 'draft' || status == 'rejected');
    final canDirectApprove = !canApproveAndSend && widget.auth.can('quotes.approve') && (status == 'draft' || status == 'rejected');
    final canSubmit = !canApproveAndSend && !canDirectApprove && widget.auth.can('quotes.submit') && (status == 'draft' || status == 'rejected');
    final canSend = widget.auth.can('quotes.send') && status == 'approved';
    final canAward = widget.auth.can('quotes.award') && status == 'sent';
    final projectId = q?['project'] is Map ? asInt(q!['project']['id']) : 0;

    final outputType = (q?['output_type'] ?? 'tax').toString();
    final outputLabel = switch (outputType) {
      'notax' => 'Without Tax',
      'tech' => 'Technical (No Pricing)',
      _ => 'With Tax (5%)',
    };
    final quoteTypeLabel = switch ((q?['quote_type'] ?? '').toString()) {
      'simple' => 'Simple Quotation',
      'multiple' => 'Multiple Items',
      'section' => 'Section-Based Detailed',
      _ => 'Standard',
    };
    final vatPct = ((asDouble(q?['vat_rate'], 0.05) * 10000).roundToDouble() / 100);
    final vatLabel = vatPct == vatPct.roundToDouble() ? '${vatPct.toInt()}%' : '$vatPct%';
    var itemCounter = 0;

    return Scaffold(
      appBar: AppBar(
        title: Text(formatQuoteNumber(q?['quote_number'], fallback: 'Draft Quotation')),
        actions: [
          if (q != null)
            IconButton(
              icon: const Icon(Icons.picture_as_pdf_outlined),
              tooltip: 'View PDF',
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => PdfViewerScreen(
                    title: formatQuoteNumber(q['quote_number'], fallback: 'DRAFT'),
                    apiPath: '/quotations/${widget.quotationId}/pdf',
                  ),
                ),
              ),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: RmColors.crimson))
          : _error != null
              ? Padding(
                  padding: const EdgeInsets.all(16),
                  child: EmptyStateCard(icon: Icons.error_outline, title: 'Load failed', subtitle: _error),
                )
              : RefreshIndicator(
                  color: RmColors.crimson,
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      if (status == 'rejected' && (q?['rejection_reason'] ?? '').toString().isNotEmpty)
                        Container(
                          margin: const EdgeInsets.only(bottom: 12),
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: RmColors.redSoft,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: RmColors.red.withValues(alpha: 0.3)),
                          ),
                          child: Row(
                            children: [
                              const Icon(Icons.warning_amber_rounded, color: RmColors.red),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Text(
                                  'Revision Required: ${q!['rejection_reason']}',
                                  style: const TextStyle(color: RmColors.red, fontWeight: FontWeight.w600, fontSize: 13),
                                ),
                              ),
                            ],
                          ),
                        ),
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
                                      (q?['client_company'] ?? q?['lead']?['company_name'] ?? 'Client').toString(),
                                      style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                                    ),
                                  ),
                                  StatusPill(
                                    label: status == 'rejected' ? 'Revision Req.' : status.toUpperCase(),
                                    tone: StatusPill.toneForStatus(status),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 4),
                              Text(
                                (q?['project_title'] ?? q?['subject'] ?? q?['lead']?['subject'] ?? '').toString(),
                                style: const TextStyle(fontSize: 13.5, color: RmColors.textMuted),
                              ),
                              const Divider(height: 20),
                              _kv('Quote Number', formatQuoteNumber(q?['quote_number'], fallback: 'Generated when sent')),
                              _kv('Quotation Date', formatDateOnly(q?['quote_date']?.toString())),
                              _kv('Validity', '${q?['validity_days'] ?? 30} days'),
                              _kv('Quotation Type', quoteTypeLabel),
                              _kv('Output Mode', outputLabel),
                              if ((q?['client_address'] ?? '').toString().trim().isNotEmpty)
                                _kv('Client Address', q?['client_address']),
                              if ((q?['pr_number'] ?? '').toString().trim().isNotEmpty)
                                _kv('PR Number', q?['pr_number']),
                              if ((q?['site_visited_by'] ?? '').toString().trim().isNotEmpty)
                                _kv('Site Visited By', q?['site_visited_by']),
                              _kv('Prepared By', q?['prepared_by']?['name']),
                              if ((q?['poc_name'] ?? '').toString().trim().isNotEmpty)
                                _kv('Point of Contact', '${q?['poc_name']} (${q?['poc_position'] ?? 'Engineer'} · ${q?['poc_phone'] ?? ''})'),
                              if ((q?['technical_description'] ?? '').toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 8),
                                const Text('Technical Description & Scope', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                                Text(q!['technical_description'].toString(), style: const TextStyle(fontSize: 13)),
                              ],
                              if ((q?['terms_conditions'] ?? '').toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 8),
                                const Text('Terms & Conditions', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                                Text(q!['terms_conditions'].toString(), style: const TextStyle(fontSize: 13)),
                              ],
                              if ((q?['payment_terms'] ?? '').toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 8),
                                const Text('Payment Terms', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                                Text(q!['payment_terms'].toString(), style: const TextStyle(fontSize: 13)),
                              ],
                              if ((q?['internal_notes'] ?? '').toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 8),
                                const Text('Internal Notes', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                                Text(q!['internal_notes'].toString(), style: const TextStyle(fontSize: 13, fontStyle: FontStyle.italic)),
                              ],
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          if (canEdit)
                            ElevatedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () async {
                                      final updated = await Navigator.push<bool>(
                                        context,
                                        MaterialPageRoute(
                                          builder: (_) => QuotationBuilderScreen(
                                            auth: widget.auth,
                                            quotationId: widget.quotationId,
                                          ),
                                        ),
                                      );
                                      if (updated == true) _load();
                                    },
                              icon: const Icon(Icons.edit_outlined, size: 17),
                              label: const Text('Edit Quotation'),
                            ),
                          if (canReopen)
                            OutlinedButton.icon(
                              onPressed: _busy ? null : _reopenForEdit,
                              icon: const Icon(Icons.edit_outlined, size: 17),
                              label: const Text('Reopen to Edit'),
                            ),
                          if (canApproveAndSend)
                            ElevatedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _performAction(
                                        'Approve & Send',
                                        () => ApiClient.instance.postJson('/quotations/${widget.quotationId}/approve-and-send'),
                                      ),
                              style: ElevatedButton.styleFrom(backgroundColor: RmColors.green),
                              icon: const Icon(Icons.send_and_archive_outlined, size: 17),
                              label: const Text('Approve & Send'),
                            ),
                          if (canDirectApprove)
                            ElevatedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _performAction(
                                        'Approve',
                                        () => ApiClient.instance.postJson('/quotations/${widget.quotationId}/approve'),
                                      ),
                              style: ElevatedButton.styleFrom(backgroundColor: RmColors.green),
                              icon: const Icon(Icons.check_circle_outline, size: 17),
                              label: const Text('Approve Quotation'),
                            ),
                          if (canSubmit)
                            ElevatedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _performAction(
                                        'Submit',
                                        () => ApiClient.instance.postJson('/quotations/${widget.quotationId}/submit'),
                                      ),
                              style: ElevatedButton.styleFrom(backgroundColor: RmColors.navy),
                              icon: const Icon(Icons.send_outlined, size: 17),
                              label: const Text('Submit for Approval'),
                            ),
                          if (canSend)
                            ElevatedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _performAction(
                                        'Mark Sent',
                                        () => ApiClient.instance.postJson('/quotations/${widget.quotationId}/send'),
                                      ),
                              style: ElevatedButton.styleFrom(backgroundColor: RmColors.navy),
                              icon: const Icon(Icons.mark_email_read_outlined, size: 17),
                              label: const Text('Send Quotation'),
                            ),
                          if (canAward)
                            ElevatedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _performAction(
                                        'Mark Awarded',
                                        () => ApiClient.instance.postJson('/quotations/${widget.quotationId}/award'),
                                      ),
                              style: ElevatedButton.styleFrom(backgroundColor: RmColors.green),
                              icon: const Icon(Icons.emoji_events_outlined, size: 17),
                              label: const Text('Mark Awarded'),
                            ),
                          if (status == 'awarded' && projectId > 0)
                            ElevatedButton.icon(
                              onPressed: () => Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) => ProjectDetailScreen(projectId: projectId, auth: widget.auth),
                                ),
                              ),
                              style: ElevatedButton.styleFrom(backgroundColor: RmColors.navy),
                              icon: const Icon(Icons.work_outline, size: 17),
                              label: const Text('Open Project'),
                            ),
                          if (widget.auth.can('quotes.create'))
                            OutlinedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _performAction(
                                        'Clone',
                                        () => ApiClient.instance.postJson('/quotations/${widget.quotationId}/clone'),
                                      ),
                              icon: const Icon(Icons.copy_outlined, size: 17),
                              label: const Text('Clone'),
                            ),
                          OutlinedButton.icon(
                            onPressed: () => Navigator.push(
                              context,
                              MaterialPageRoute(
                                builder: (_) => PdfViewerScreen(
                                  title: formatQuoteNumber(q?['quote_number'], fallback: 'DRAFT'),
                                  apiPath: '/quotations/${widget.quotationId}/pdf',
                                ),
                              ),
                            ),
                            icon: const Icon(Icons.picture_as_pdf_outlined, size: 17),
                            label: const Text('PDF Document'),
                          ),
                        ],
                      ),
                      const SizedBox(height: 18),
                      SectionHeader(title: 'Line Items (${items.length})'),
                      const SizedBox(height: 10),
                      if (items.isEmpty)
                        const EmptyStateCard(icon: Icons.list_alt_outlined, title: 'No line items added')
                      else
                        ...items.map((it) {
                          final type = (it['type'] ?? 'item').toString();
                          final desc = stripRichTextHtml(it['description']?.toString());
                          if (type == 'section') {
                            return Container(
                              margin: const EdgeInsets.only(bottom: 8, top: 4),
                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                              decoration: BoxDecoration(
                                color: RmColors.crimsonSoft.withValues(alpha: 0.4),
                                borderRadius: BorderRadius.circular(10),
                              ),
                              child: Text(
                                desc,
                                style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.crimson, fontSize: 13.5),
                              ),
                            );
                          }
                          if (type == 'subdesc') {
                            return Container(
                              margin: const EdgeInsets.only(left: 18, bottom: 8),
                              padding: const EdgeInsets.all(10),
                              decoration: BoxDecoration(
                                color: const Color(0xFFF8FAFC),
                                borderRadius: BorderRadius.circular(10),
                                border: Border.all(color: const Color(0xFFE2E8F0)),
                              ),
                              child: Text(desc, style: const TextStyle(fontSize: 12.5, color: RmColors.text)),
                            );
                          }

                          itemCounter++;
                          final pricing = (it['pricing'] ?? 'priced').toString();
                          final isNote = type == 'note';
                          final lineTotal = asDouble(it['total_amount']) > 0
                              ? asDouble(it['total_amount'])
                              : asDouble(it['quantity']) * asDouble(it['unit_price']);
                          final photos = (it['photos'] is List)
                              ? (it['photos'] as List).map((e) => e.toString()).toList()
                              : <String>[
                                  if ((it['photo_path'] ?? '').toString().isNotEmpty) it['photo_path'].toString(),
                                ];

                          return Card(
                            margin: const EdgeInsets.only(bottom: 8),
                            child: Padding(
                              padding: const EdgeInsets.all(12),
                              child: Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  CircleAvatar(
                                    radius: 13,
                                    backgroundColor: RmColors.background,
                                    child: Text('$itemCounter', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                                  ),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(desc, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5)),
                                        if (!isNote) ...[
                                          const SizedBox(height: 3),
                                          Text(
                                            pricing == 'priced'
                                                ? '${asDouble(it['quantity'])} ${it['unit'] ?? 'Nos'} × ${formatAed(asDouble(it['unit_price']))}'
                                                : pricing.toUpperCase(),
                                            style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                                          ),
                                        ],
                                        if (photos.isNotEmpty) ...[
                                          const SizedBox(height: 6),
                                          Wrap(
                                            spacing: 6,
                                            runSpacing: 6,
                                            children: photos
                                                .map((p) => ClipRRect(
                                                      borderRadius: BorderRadius.circular(6),
                                                      child: Image.network(
                                                        ApiClient.instance.resolvePublicUrl('storage/$p'),
                                                        width: 44,
                                                        height: 44,
                                                        fit: BoxFit.cover,
                                                        errorBuilder: (_, _, _) => const SizedBox.shrink(),
                                                      ),
                                                    ))
                                                .toList(),
                                          ),
                                        ],
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  Text(
                                    isNote
                                        ? '—'
                                        : (pricing == 'priced' ? formatAed(lineTotal) : pricing.toUpperCase()),
                                    style: const TextStyle(fontWeight: FontWeight.w700, color: RmColors.navy),
                                  ),
                                ],
                              ),
                            ),
                          );
                        }),
                      if (attachments.isNotEmpty) ...[
                        const SizedBox(height: 14),
                        SectionHeader(title: 'Attachments (${attachments.length})'),
                        const SizedBox(height: 8),
                        Card(
                          child: Column(
                            children: attachments
                                .map((att) => ListTile(
                                      dense: true,
                                      leading: const Icon(Icons.attach_file, size: 18, color: RmColors.navy),
                                      title: Text((att['file_name'] ?? 'file').toString(), overflow: TextOverflow.ellipsis),
                                    ))
                                .toList(),
                          ),
                        ),
                      ],
                      const SizedBox(height: 12),
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            children: [
                              _kv('Subtotal', formatAed(asDouble(q?['subtotal']))),
                              _kv('Discount', formatAed(asDouble(q?['discount_amount']))),
                              _kv('Taxable Amount', formatAed(asDouble(q?['taxable_amount']))),
                              _kv('VAT ($vatLabel)', formatAed(asDouble(q?['vat_amount']))),
                              const Divider(),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Grand Total', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
                                  Text(
                                    formatAed(asDouble(q?['grand_total'])),
                                    style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: RmColors.crimson),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ),
                      if (histories.isNotEmpty) ...[
                        const SizedBox(height: 18),
                        const SectionHeader(title: 'History'),
                        const SizedBox(height: 10),
                        Card(
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              children: histories.map((h) {
                                return Padding(
                                  padding: const EdgeInsets.only(bottom: 10),
                                  child: Row(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      const Padding(
                                        padding: EdgeInsets.only(top: 5),
                                        child: CircleAvatar(radius: 4, backgroundColor: RmColors.navy),
                                      ),
                                      const SizedBox(width: 10),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              (h['text'] ?? '').toString(),
                                              style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                                            ),
                                            Text(
                                              '${formatLocalDateTime(h['created_at']?.toString())} · ${h['user']?['name'] ?? 'System'}',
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
                    ],
                  ),
                ),
    );
  }

  Widget _kv(String label, dynamic value) {
    final v = (value ?? '').toString().trim();
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted)),
          const SizedBox(width: 12),
          Flexible(
            child: Text(
              v.isEmpty ? '—' : v,
              textAlign: TextAlign.right,
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }
}
