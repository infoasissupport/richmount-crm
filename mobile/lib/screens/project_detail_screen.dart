import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'expense_form_sheet.dart';

class ProjectDetailScreen extends StatefulWidget {
  const ProjectDetailScreen({
    super.key,
    required this.projectId,
    required this.auth,
  });

  final int projectId;
  final AuthState auth;

  @override
  State<ProjectDetailScreen> createState() => _ProjectDetailScreenState();
}

class _ProjectDetailScreenState extends State<ProjectDetailScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic>? _project;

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
      final res = await ApiClient.instance.getJson('/projects/${widget.projectId}');
      if (mounted) {
        setState(() {
          _project = Map<String, dynamic>.from(res['project'] as Map);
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

  Future<void> _recordCustomerPayment(Map<String, dynamic> invoice) async {
    final amountCtrl = TextEditingController(
      text: asDouble(invoice['grand_total']).toStringAsFixed(2),
    );
    final refCtrl = TextEditingController();
    String method = 'bank_transfer';

    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Payment · ${invoice['invoice_number']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: amountCtrl,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'Amount (AED)'),
            ),
            const SizedBox(height: 10),
            DropdownButtonFormField<String>(
              initialValue: method,
              decoration: const InputDecoration(labelText: 'Payment Method'),
              items: const [
                DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                DropdownMenuItem(value: 'cash', child: Text('Cash')),
              ],
              onChanged: (v) => method = v ?? 'bank_transfer',
            ),
            const SizedBox(height: 10),
            TextField(
              controller: refCtrl,
              decoration: const InputDecoration(labelText: 'Reference / Cheque No.'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Record')),
        ],
      ),
    );

    if (ok != true) return;
    try {
      await ApiClient.instance.postJson('/invoices/${invoice['id']}/payment', body: {
        'amount': double.tryParse(amountCtrl.text) ?? 0,
        'payment_method': method,
        'reference_number': refCtrl.text.trim(),
      });
      if (mounted) {
        showAppSnack(context, 'Customer payment recorded.');
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _completeWork() async {
    final notesCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Record Work Completion'),
        content: TextField(
          controller: notesCtrl,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'Completion Report / Site Notes *'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Submit WCC')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ApiClient.instance.postJson('/projects/${widget.projectId}/complete-work', body: {
        'completion_report': notesCtrl.text.trim(),
      });
      if (mounted) {
        showAppSnack(context, 'Work completion recorded.');
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _logProjectExpense() async {
    final p = _project;
    if (p == null) return;
    final meta = await ApiClient.instance.getJson('/expenses/meta');
    if (!mounted) return;
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.transparent,
      builder: (_) => ExpenseFormSheet(
        auth: widget.auth,
        meta: meta,
        initialProjectId: asInt(p['id']),
      ),
    );
    if (saved == true) _load();
  }

  @override
  Widget build(BuildContext context) {
    final p = _project;
    final pos = (p?['purchase_orders'] as List? ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final wccs = (p?['work_completion_certificates'] as List? ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final invoices = (p?['invoices'] as List? ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    final expenses = (p?['expenses'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .where((e) => !['rejected', 'void'].contains((e['status'] ?? '').toString().toLowerCase()))
        .toList();
    final activities = (p?['activities'] as List? ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();

    return Scaffold(
      appBar: AppBar(
        title: Text(p?['project_number']?.toString() ?? 'Project Details'),
        actions: [
          if (p != null && widget.auth.can('expenses.create'))
            IconButton(
              icon: const Icon(Icons.add_card_outlined),
              tooltip: 'Log Project Expense',
              onPressed: _logProjectExpense,
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: RmColors.crimson))
          : _error != null
              ? Padding(
                  padding: const EdgeInsets.all(16),
                  child: EmptyStateCard(icon: Icons.error_outline, title: 'Could not load project', subtitle: _error),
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
                                      (p?['name'] ?? 'Project').toString(),
                                      style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                                    ),
                                  ),
                                  StatusPill(
                                    label: (p?['status'] ?? 'open').toString().toUpperCase(),
                                    tone: StatusPill.toneForStatus(p?['status']?.toString()),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 6),
                              Text(
                                (p?['client_name'] ?? '').toString(),
                                style: const TextStyle(fontSize: 13.5, color: RmColors.textMuted),
                              ),
                              const Divider(height: 20),
                              _row('Contract Value', formatAed(asDouble(p?['contract_value']))),
                              _row('Client PO No.', p?['client_po_number'] ?? 'Waiting'),
                              _row('Branch', p?['branch']?['name']),
                              _row('Engineer', p?['assigned_engineer']?['name']),
                              _row('Start Date', formatDateOnly(p?['start_date']?.toString())),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          if (widget.auth.can('expenses.create'))
                            ElevatedButton.icon(
                              onPressed: _logProjectExpense,
                              icon: const Icon(Icons.document_scanner_outlined, size: 17),
                              label: const Text('Add Project Expense'),
                            ),
                          if (widget.auth.can('projects.edit') && (p?['status'] == 'open' || p?['status'] == 'inprogress'))
                            OutlinedButton.icon(
                              onPressed: _completeWork,
                              icon: const Icon(Icons.verified_outlined, size: 17),
                              label: const Text('Complete Work'),
                            ),
                        ],
                      ),
                      if (pos.isNotEmpty) ...[
                        const SizedBox(height: 18),
                        SectionHeader(title: 'Purchase Orders (${pos.length})'),
                        const SizedBox(height: 8),
                        ...pos.map((po) => Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                title: Text(po['po_number']?.toString() ?? 'PO', style: const TextStyle(fontWeight: FontWeight.w700)),
                                subtitle: Text('${po['vendor_name'] ?? ''} · ${formatAed(asDouble(po['grand_total']))}'),
                                trailing: const Icon(Icons.picture_as_pdf_outlined, color: RmColors.crimson),
                                onTap: () => Navigator.push(
                                  context,
                                  MaterialPageRoute(
                                    builder: (_) => PdfViewerScreen(
                                      title: po['po_number']?.toString() ?? 'Purchase Order',
                                      apiPath: '/purchase-orders/${po['id']}/pdf',
                                    ),
                                  ),
                                ),
                              ),
                            )),
                      ],
                      if (wccs.isNotEmpty) ...[
                        const SizedBox(height: 18),
                        SectionHeader(title: 'Work Completion Certificates (${wccs.length})'),
                        const SizedBox(height: 8),
                        ...wccs.map((wcc) => Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                title: Text(wcc['wcc_number']?.toString() ?? 'WCC', style: const TextStyle(fontWeight: FontWeight.w700)),
                                subtitle: Text(wcc['completion_report']?.toString() ?? formatDateOnly(wcc['completion_date']?.toString())),
                                trailing: const Icon(Icons.picture_as_pdf_outlined, color: RmColors.crimson),
                                onTap: () => Navigator.push(
                                  context,
                                  MaterialPageRoute(
                                    builder: (_) => PdfViewerScreen(
                                      title: wcc['wcc_number']?.toString() ?? 'WCC',
                                      apiPath: '/work-completion-certificates/${wcc['id']}/pdf',
                                    ),
                                  ),
                                ),
                              ),
                            )),
                      ],
                      const SizedBox(height: 18),
                      SectionHeader(title: 'Invoices (${invoices.length})'),
                      const SizedBox(height: 8),
                      if (invoices.isEmpty)
                        const EmptyStateCard(icon: Icons.receipt_outlined, title: 'No invoices raised yet')
                      else
                        ...invoices.map((inv) => Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: Padding(
                                padding: const EdgeInsets.all(12),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            inv['invoice_number']?.toString() ?? '',
                                            style: const TextStyle(fontWeight: FontWeight.w800),
                                          ),
                                        ),
                                        StatusPill(
                                          label: (inv['status'] ?? 'issued').toString(),
                                          tone: StatusPill.toneForStatus(inv['status']?.toString()),
                                          compact: true,
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Total: ${formatAed(asDouble(inv['grand_total']))} · Date: ${formatDateOnly(inv['invoice_date']?.toString())}',
                                      style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                                    ),
                                    const SizedBox(height: 8),
                                    Row(
                                      children: [
                                        OutlinedButton.icon(
                                          onPressed: () => Navigator.push(
                                            context,
                                            MaterialPageRoute(
                                              builder: (_) => PdfViewerScreen(
                                                title: inv['invoice_number']?.toString() ?? 'Invoice',
                                                apiPath: '/invoices/${inv['id']}/pdf',
                                              ),
                                            ),
                                          ),
                                          icon: const Icon(Icons.picture_as_pdf_outlined, size: 15),
                                          label: const Text('PDF'),
                                        ),
                                        if ((widget.auth.role == 'accountant' || widget.auth.role == 'super_admin') && inv['status'] != 'paid') ...[
                                          const SizedBox(width: 8),
                                          ElevatedButton.icon(
                                            onPressed: () => _recordCustomerPayment(inv),
                                            icon: const Icon(Icons.payments_outlined, size: 15),
                                            label: const Text('Record Payment'),
                                          ),
                                        ],
                                      ],
                                    ),
                                  ],
                                ),
                              ),
                            )),
                      const SizedBox(height: 18),
                      SectionHeader(title: 'Project Expenses (${expenses.length})'),
                      const SizedBox(height: 8),
                      if (expenses.isEmpty)
                        const EmptyStateCard(icon: Icons.wallet_outlined, title: 'No project expenses yet')
                      else
                        ...expenses.map((exp) => Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                title: Text(
                                  '${exp['expense_number']} · ${exp['vendor_name'] ?? 'Vendor'}',
                                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5),
                                ),
                                subtitle: Text('${formatDateOnly(exp['date']?.toString())} · ${exp['user']?['name'] ?? ''}'),
                                trailing: Column(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  crossAxisAlignment: CrossAxisAlignment.end,
                                  children: [
                                    Text(formatAed(asDouble(exp['grand_total'])), style: const TextStyle(fontWeight: FontWeight.w800)),
                                    Text(
                                      (exp['status'] ?? 'pending').toString().toUpperCase(),
                                      style: const TextStyle(fontSize: 10.5, color: RmColors.textMuted),
                                    ),
                                  ],
                                ),
                              ),
                            )),
                      if (activities.isNotEmpty) ...[
                        const SizedBox(height: 18),
                        const SectionHeader(title: 'Project Activity'),
                        const SizedBox(height: 8),
                        Card(
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              children: activities.map((act) {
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
                                            Text((act['text'] ?? '').toString(), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                                            Text(
                                              '${formatLocalDateTime(act['created_at']?.toString())} · ${act['user']?['name'] ?? 'System'}',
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

  Widget _row(String k, dynamic v) {
    final text = (v ?? '').toString().trim();
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(k, style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted)),
          Flexible(
            child: Text(
              text.isEmpty ? '—' : text,
              textAlign: TextAlign.right,
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }
}
