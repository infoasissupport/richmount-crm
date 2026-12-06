import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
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

  @override
  Widget build(BuildContext context) {
    final q = _quote;
    final status = (q?['status'] ?? 'draft').toString();
    final items = (q?['line_items'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final histories = (q?['histories'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    final canEdit = widget.auth.can('quotes.edit') && (status == 'draft' || status == 'rejected');
    final canSubmit = widget.auth.can('quotes.submit') && (status == 'draft' || status == 'rejected');

    return Scaffold(
      appBar: AppBar(
        title: Text(q?['quote_number']?.toString() ?? 'Quotation'),
        actions: [
          if (q != null)
            IconButton(
              icon: const Icon(Icons.picture_as_pdf_outlined),
              tooltip: 'View PDF',
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => PdfViewerScreen(
                    title: q['quote_number']?.toString() ?? 'Quotation',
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
                                      (q?['lead']?['company_name'] ?? 'Client').toString(),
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
                                (q?['subject'] ?? '').toString(),
                                style: const TextStyle(fontSize: 13.5, color: RmColors.textMuted),
                              ),
                              const Divider(height: 20),
                              _kv('Quotation Date', formatDateOnly(q?['quote_date']?.toString())),
                              _kv('Validity', '${q?['validity_days'] ?? 30} days'),
                              _kv('Prepared By', q?['prepared_by']?['name']),
                              _kv('Payment Terms', q?['payment_terms']),
                              if ((q?['scope_of_work'] ?? '').toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 6),
                                const Text('Scope of Work', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                                Text(q!['scope_of_work'].toString(), style: const TextStyle(fontSize: 13)),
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
                                  title: q?['quote_number']?.toString() ?? 'Quotation PDF',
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
                        ...items.asMap().entries.map((entry) {
                          final idx = entry.key + 1;
                          final it = entry.value;
                          final lineTotal = asDouble(it['total']) > 0
                              ? asDouble(it['total'])
                              : asDouble(it['quantity']) * asDouble(it['unit_price']);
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
                                    child: Text('$idx', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                                  ),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          (it['description'] ?? '').toString(),
                                          style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5),
                                        ),
                                        const SizedBox(height: 3),
                                        Text(
                                          '${asDouble(it['quantity'])} ${it['unit'] ?? 'Nos'} × ${formatAed(asDouble(it['unit_price']))}',
                                          style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                                        ),
                                      ],
                                    ),
                                  ),
                                  Text(
                                    formatAed(lineTotal),
                                    style: const TextStyle(fontWeight: FontWeight.w700, color: RmColors.navy),
                                  ),
                                ],
                              ),
                            ),
                          );
                        }),
                      const SizedBox(height: 12),
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            children: [
                              _kv('Subtotal', formatAed(asDouble(q?['subtotal']))),
                              _kv('Discount', formatAed(asDouble(q?['discount_amount']))),
                              _kv('Taxable Amount', formatAed(asDouble(q?['taxable_amount']))),
                              _kv('VAT (5%)', formatAed(asDouble(q?['vat_amount']))),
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
