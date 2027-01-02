import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'expense_form_sheet.dart';

class ExpensesScreen extends StatefulWidget {
  const ExpensesScreen({
    super.key,
    required this.auth,
    this.openScanOnMount = false,
    this.initialSection = 'expenses',
  });

  final AuthState auth;
  final bool openScanOnMount;
  final String initialSection;

  @override
  State<ExpensesScreen> createState() => _ExpensesScreenState();
}

class _ExpensesScreenState extends State<ExpensesScreen> {
  late String _section; // expenses | transfers | ledger
  String _tab = 'all';
  String _search = '';
  bool _loading = true;
  String? _error;

  Map<String, dynamic> _kpis = {};
  Map<String, dynamic> _meta = {};
  List<Map<String, dynamic>> _expenses = [];
  List<Map<String, dynamic>> _transfers = [];
  Map<String, dynamic>? _ledger;

  final _searchCtrl = TextEditingController();
  Timer? _syncTimer;

  @override
  void initState() {
    super.initState();
    _section = widget.initialSection;
    _load().then((_) {
      if (widget.openScanOnMount &&
          mounted &&
          widget.auth.can('expenses.create') &&
          !widget.auth.isTransferLocked) {
        _openExpenseForm(scanImmediately: true);
      }
    });
    _syncTimer = Timer.periodic(const Duration(seconds: 12), (_) {
      if (mounted && !_loading) {
        _load(silent: true);
      }
    });
  }

  @override
  void dispose() {
    _syncTimer?.cancel();
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    if (!silent) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final results = await Future.wait([
        ApiClient.instance.getJson('/expenses', query: {
          'tab': _tab,
          if (_search.isNotEmpty) 'search': _search,
          'per_page': 50,
        }),
        ApiClient.instance.getJson('/expenses/meta'),
        if (widget.auth.can('transfers.view'))
          ApiClient.instance.getJson('/transfers', query: {'per_page': 50}),
        ApiClient.instance.getJson('/expenses/ledger'),
      ]);

      final expRes = results[0];
      final metaRes = results[1];
      final trRes = widget.auth.can('transfers.view') ? results[2] : const <String, dynamic>{};
      final ledgerRes = widget.auth.can('transfers.view') ? results[3] : results[2];

      final expRows = ((expRes['data'] is Map ? expRes['data']['data'] : expRes['data']) as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();

      final trRows = ((trRes['data'] is Map ? trRes['data']['data'] : trRes['data']) as List? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();

      if (mounted) {
        setState(() {
          _kpis = Map<String, dynamic>.from((expRes['kpis'] as Map?) ?? {});
          _meta = metaRes;
          _expenses = expRows;
          _transfers = trRows;
          _ledger = ledgerRes['ledger'] is Map ? Map<String, dynamic>.from(ledgerRes['ledger'] as Map) : null;
          _loading = false;
        });
      }
      await widget.auth.refreshMe().catchError((_) {});
      if (mounted && widget.auth.isTransferLocked && _section != 'transfers') {
        setState(() => _section = 'transfers');
      }
    } catch (e) {
      if (mounted && !silent) {
        setState(() {
          _error = e.toString();
          _loading = false;
        });
      }
    }
  }

  Future<void> _openExpenseForm({Map<String, dynamic>? existing, bool scanImmediately = false}) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.transparent,
      builder: (_) => ExpenseFormSheet(
        auth: widget.auth,
        meta: _meta,
        existingExpense: existing,
        openScanImmediately: scanImmediately,
      ),
    );
    if (saved == true) _load();
  }

  Future<void> _openNewTransferForm() async {
    final isAccountantOrAdmin = widget.auth.role == 'accountant' || widget.auth.role == 'super_admin';
    final rawRecipients = (_meta['transfer_recipients'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final recipients = isAccountantOrAdmin
        ? rawRecipients.where((r) => asInt(r['id']) != widget.auth.userId).toList()
        : rawRecipients;
    final cards = (_meta['company_cards'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    if (recipients.isEmpty && cards.isEmpty) {
      showAppSnack(context, 'No transfer recipients or company cards available.', isError: true);
      return;
    }

    String transferType = recipients.isNotEmpty ? 'internal' : 'card_bill_payment';
    int? fromUserId;
    int? toUserId = recipients.isNotEmpty ? asInt(recipients.first['id']) : null;
    int? cardId = cards.isNotEmpty ? asInt(cards.first['id']) : null;
    final amountCtrl = TextEditingController();
    final dateCtrl = TextEditingController(text: DateFormat('yyyy-MM-dd').format(DateTime.now()));
    final notesCtrl = TextEditingController();
    String method = 'cash';

    String recipientLabel(Map<String, dynamic> r) {
      final roleName = (r['role_name'] ?? '').toString();
      final roleText = switch (roleName) {
        'estimation' => 'Estimation',
        'accountant' => 'Accountant',
        'engineer' => 'Engineer',
        _ => '',
      };
      final branchText = (r['branch']?['name'] ?? r['branch']?['short_name'] ?? '').toString();
      final metaParts = [if (roleText.isNotEmpty) roleText, if (branchText.isNotEmpty) branchText];
      return metaParts.isEmpty ? '${r['name']}' : '${r['name']} (${metaParts.join(' · ')})';
    }

    final ok = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) {
          final isCardPayment = transferType == 'card_bill_payment';
          return SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(18, 18, 18, MediaQuery.of(ctx).viewInsets.bottom + 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  isCardPayment ? 'Credit Card Bill Payment' : 'New Internal Transfer',
                  style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: transferType,
                  decoration: const InputDecoration(labelText: 'Transfer Type *'),
                  items: [
                    if (recipients.isNotEmpty)
                      const DropdownMenuItem(value: 'internal', child: Text('Internal / Petty Cash Transfer')),
                    const DropdownMenuItem(value: 'card_bill_payment', child: Text('Credit Card Bill Payment')),
                  ],
                  onChanged: (v) => setModalState(() {
                    transferType = v ?? 'internal';
                  }),
                ),
                const SizedBox(height: 10),
                if (isCardPayment) ...[
                  if (cards.isEmpty)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 6),
                      child: Text(
                        'No saved company cards available.',
                        style: TextStyle(color: RmColors.red, fontSize: 12.5, fontWeight: FontWeight.w600),
                      ),
                    )
                  else
                    DropdownButtonFormField<int>(
                      initialValue: cardId,
                      decoration: const InputDecoration(labelText: 'Card *'),
                      items: cards
                          .map((c) => DropdownMenuItem<int>(
                                value: asInt(c['id']),
                                child: Text((c['label'] ?? c['card_name'] ?? '').toString()),
                              ))
                          .toList(),
                      onChanged: (v) => setModalState(() => cardId = v),
                    ),
                  const SizedBox(height: 10),
                  TextFormField(
                    initialValue: 'Cash',
                    readOnly: true,
                    decoration: const InputDecoration(labelText: 'Payment Method *'),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: dateCtrl,
                    readOnly: true,
                    decoration: const InputDecoration(
                      labelText: 'Date *',
                      suffixIcon: Icon(Icons.calendar_today_outlined, size: 18),
                    ),
                    onTap: () async {
                      final now = DateTime.now();
                      final parsed = DateTime.tryParse(dateCtrl.text) ?? now;
                      final picked = await showDatePicker(
                        context: ctx,
                        initialDate: parsed.isAfter(now) ? now : parsed,
                        firstDate: DateTime(now.year, 1, 1),
                        lastDate: now,
                      );
                      if (picked != null) {
                        setModalState(() => dateCtrl.text = DateFormat('yyyy-MM-dd').format(picked));
                      }
                    },
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: amountCtrl,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: const InputDecoration(labelText: 'Amount (AED) *'),
                  ),
                  const SizedBox(height: 14),
                  ElevatedButton(
                    onPressed: cards.isEmpty || cardId == null ? null : () => Navigator.pop(ctx, true),
                    child: const Text('Submit Card Payment'),
                  ),
                ] else ...[
                  if (isAccountantOrAdmin) ...[
                    DropdownButtonFormField<int?>(
                      initialValue: fromUserId,
                      decoration: const InputDecoration(labelText: 'Transfer From'),
                      items: [
                        const DropdownMenuItem<int?>(value: null, child: Text('Main Float / Company')),
                        if (widget.auth.role == 'accountant')
                          DropdownMenuItem<int?>(
                            value: widget.auth.userId,
                            child: Text('My Petty Cash (${widget.auth.name})'),
                          ),
                      ],
                      onChanged: (v) => setModalState(() => fromUserId = v),
                    ),
                    const SizedBox(height: 10),
                  ],
                  DropdownButtonFormField<int>(
                    initialValue: toUserId,
                    decoration: const InputDecoration(labelText: 'Transfer To *'),
                    items: recipients
                        .map((r) => DropdownMenuItem<int>(
                              value: asInt(r['id']),
                              child: Text(recipientLabel(r)),
                            ))
                        .toList(),
                    onChanged: (v) => setModalState(() => toUserId = v),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: amountCtrl,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'Amount (AED) *'),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: method,
                          decoration: const InputDecoration(labelText: 'Method'),
                          items: const [
                            DropdownMenuItem(value: 'cash', child: Text('Cash')),
                            DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                            DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                          ],
                          onChanged: (v) => setModalState(() => method = v ?? 'cash'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(controller: dateCtrl, decoration: const InputDecoration(labelText: 'Date (YYYY-MM-DD)')),
                  const SizedBox(height: 10),
                  TextField(controller: notesCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Notes')),
                  const SizedBox(height: 14),
                  ElevatedButton(
                    onPressed: () => Navigator.pop(ctx, true),
                    child: const Text('Submit Transfer'),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );

    if (ok != true) return;
    try {
      final isCardPayment = transferType == 'card_bill_payment';
      final body = isCardPayment
          ? {
              'transfer_type': 'card_bill_payment',
              'company_card_id': cardId,
              'payment_method': 'cash',
              'date': dateCtrl.text.trim(),
              'amount': double.tryParse(amountCtrl.text) ?? 0,
            }
          : {
              'transfer_type': 'internal',
              'from_user_id': ?fromUserId,
              'to_user_id': toUserId,
              'amount': double.tryParse(amountCtrl.text) ?? 0,
              'payment_method': method,
              'date': dateCtrl.text.trim(),
              'notes': notesCtrl.text.trim(),
            };
      final res = await ApiClient.instance.postJson('/transfers', body: body);
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Transfer created.');
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _voidExpense(Map<String, dynamic> exp) async {
    final expNo = exp['expense_number']?.toString() ?? 'this expense';
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Void expense?'),
        content: Text('$expNo will be marked as Void and can no longer be resubmitted.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: RmColors.red),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Void'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final res = await ApiClient.instance.postJson('/expenses/${exp['id']}/void');
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Expense voided.');
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  void _openExpenseDetails(Map<String, dynamic> exp) {
    final payload = exp['view_payload'] is Map
        ? Map<String, dynamic>.from(exp['view_payload'] as Map)
        : <String, dynamic>{};
    final items = (payload['items'] as List? ?? []).whereType<Map>().toList();
    final sections = (payload['sections'] is Map ? payload['sections'] as Map : const {});

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => ListView(
        padding: const EdgeInsets.all(18),
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  exp['expense_number']?.toString() ?? 'Expense',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                ),
              ),
              StatusPill(
                label: (exp['status'] ?? 'pending').toString().toUpperCase(),
                tone: StatusPill.toneForStatus(exp['status']?.toString()),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            formatAed(asDouble(exp['grand_total'])),
            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: RmColors.crimson),
          ),
          if ((exp['rejection_reason'] ?? '').toString().isNotEmpty) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(color: RmColors.redSoft, borderRadius: BorderRadius.circular(10)),
              child: Text(
                'Rejection reason: ${exp['rejection_reason']}',
                style: const TextStyle(color: RmColors.red, fontWeight: FontWeight.w600),
              ),
            ),
          ],
          const Divider(height: 22),
          ...sections.entries.map((sec) {
            final rows = (sec.value as List? ?? []).whereType<List>().toList();
            return Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(sec.key.toString(), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                const SizedBox(height: 8),
                ...rows.map((r) => Padding(
                      padding: const EdgeInsets.only(bottom: 6),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          SizedBox(
                            width: 130,
                            child: Text(r[0].toString(), style: const TextStyle(fontSize: 12, color: RmColors.textMuted)),
                          ),
                          Expanded(
                            child: Text(
                              r.length > 1 ? r[1].toString() : '—',
                              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                            ),
                          ),
                        ],
                      ),
                    )),
                const SizedBox(height: 12),
              ],
            );
          }),
          if (items.isNotEmpty) ...[
            const Text('Line Items', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
            const SizedBox(height: 8),
            ...items.map((it) => ListTile(
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  title: Text((it['description'] ?? '').toString(), style: const TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text('Qty ${it['quantity']} × AED ${it['rate']}'),
                  trailing: Text('AED ${it['amount']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                )),
          ],
          if ((exp['description'] ?? '').toString().trim().isNotEmpty) ...[
            const SizedBox(height: 8),
            const Text('Description', style: TextStyle(fontSize: 12, color: RmColors.textMuted)),
            const SizedBox(height: 4),
            Text(exp['description'].toString(), style: const TextStyle(fontSize: 13.5)),
          ],
          if (!widget.auth.isTransferLocked && (exp['can_edit'] == true || exp['can_void'] == true)) ...[
            const SizedBox(height: 16),
            Row(
              children: [
                if (exp['can_void'] == true) ...[
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        foregroundColor: RmColors.red,
                        side: const BorderSide(color: RmColors.red),
                      ),
                      onPressed: () {
                        Navigator.pop(context);
                        _voidExpense(exp);
                      },
                      icon: const Icon(Icons.block_outlined, size: 17),
                      label: const Text('Void'),
                    ),
                  ),
                  if (exp['can_edit'] == true) const SizedBox(width: 10),
                ],
                if (exp['can_edit'] == true)
                  Expanded(
                    child: ElevatedButton.icon(
                      onPressed: () {
                        Navigator.pop(context);
                        _openExpenseForm(existing: Map<String, dynamic>.from(exp['edit_payload'] as Map));
                      },
                      icon: const Icon(Icons.edit_outlined, size: 17),
                      label: Text(exp['status'] == 'rejected' ? 'Edit & Resubmit' : 'Edit Pending Expense'),
                    ),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _openTransferDetails(Map<String, dynamic> tr) async {
    final details = Map<String, dynamic>.from((tr['details'] as Map?) ?? {});
    final can = details['can'] is Map ? details['can'] as Map : const {};
    final history = (details['history'] as List? ?? []).whereType<Map>().toList();
    final isAllocation = details['isAllocation'] == true;
    final isCardPayment = details['isCardPayment'] == true;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (ctx) => ListView(
        padding: const EdgeInsets.all(18),
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  isCardPayment
                      ? 'Credit Card Bill Payment Details'
                      : (isAllocation ? 'Cash Allocation Details' : 'Internal Transfer Details'),
                  style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                ),
              ),
              StatusPill(
                label: (details['statusLabel'] ?? tr['status'] ?? '').toString(),
                tone: (details['statusTone'] ?? 'blue').toString(),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            '${details['number']} · ${formatAed(asDouble(details['amount']))}',
            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: RmColors.crimson),
          ),
          const Divider(height: 20),
          _trRow('From', details['from']),
          _trRow('To', details['to']),
          _trRow('Method', details['method']),
          _trRow('Initiated By', details['initiatedBy']),
          _trRow('Submitted', formatLocalDateTime((details['submittedAtIso'] ?? details['submittedAt'])?.toString())),
          if (details['receivedAtIso'] != null || details['receivedAt'] != null)
            _trRow('Cash Received', formatLocalDateTime((details['receivedAtIso'] ?? details['receivedAt'])?.toString())),
          if ((details['notes'] ?? '').toString().isNotEmpty) _trRow('Notes', details['notes']),
          if ((details['remarks'] ?? '').toString().isNotEmpty) _trRow('Remarks', details['remarks']),
          if (can['approve'] == true || can['reject'] == true) ...[
            const SizedBox(height: 12),
            Row(
              children: [
                if (can['reject'] == true)
                  Expanded(
                    child: OutlinedButton(
                      onPressed: () async {
                        Navigator.pop(ctx);
                        await _rejectTransfer(asInt(tr['id']), details['number'].toString());
                      },
                      style: OutlinedButton.styleFrom(foregroundColor: RmColors.red),
                      child: const Text('Reject'),
                    ),
                  ),
                if (can['reject'] == true && can['approve'] == true) const SizedBox(width: 10),
                if (can['approve'] == true)
                  Expanded(
                    child: ElevatedButton(
                      onPressed: () async {
                        Navigator.pop(ctx);
                        await _approveTransfer(asInt(tr['id']), details['number'].toString(), isAllocation);
                      },
                      child: Text(isAllocation ? 'Confirm Cash Received' : 'Approve'),
                    ),
                  ),
              ],
            ),
          ],
          if (can['resubmit'] == true) ...[
            const SizedBox(height: 12),
            ElevatedButton.icon(
              onPressed: () async {
                Navigator.pop(ctx);
                await _resubmitTransfer(tr, details);
              },
              icon: const Icon(Icons.edit_outlined, size: 18),
              label: const Text('Correct & Resubmit'),
            ),
          ],
          const SizedBox(height: 18),
          const Text('Approval History', style: TextStyle(fontSize: 14, fontWeight: FontWeight.w800)),
          const SizedBox(height: 8),
          ...history.map((h) {
            final who = '${h['by'] ?? 'System'}${h['role'] != null ? ' (${h['role']})' : ''}';
            final when = formatLocalDateTime((h['atIso'] ?? h['at'])?.toString());
            return Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: Padding(
                padding: const EdgeInsets.all(10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(who, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5)),
                        Text(when, style: const TextStyle(fontSize: 11, color: RmColors.textMuted)),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text((h['description'] ?? '').toString(), style: const TextStyle(fontSize: 12.5)),
                    if ((h['remarks'] ?? '').toString().isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 3),
                        child: Text(
                          '“${h['remarks']}”',
                          style: const TextStyle(fontSize: 12, color: RmColors.textMuted, fontStyle: FontStyle.italic),
                        ),
                      ),
                  ],
                ),
              ),
            );
          }),
        ],
      ),
    );
  }

  Future<void> _approveTransfer(int id, String number, bool isAllocation) async {
    final remarksCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(isAllocation ? 'Confirm Cash Received' : 'Approve Transfer'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('Confirm receipt for $number? Cash balance will update immediately.'),
            const SizedBox(height: 10),
            TextField(controller: remarksCtrl, decoration: const InputDecoration(labelText: 'Remarks (optional)')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Confirm')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final res = await ApiClient.instance.postJson('/transfers/$id/approve', body: {
        'remarks': remarksCtrl.text.trim(),
      });
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Transfer confirmed.');
        await widget.auth.refreshMe().catchError((_) {});
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _rejectTransfer(int id, String number) async {
    final reasonCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Reject $number'),
        content: TextField(
          controller: reasonCtrl,
          maxLines: 2,
          decoration: const InputDecoration(labelText: 'Reason for rejection *'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Reject')),
        ],
      ),
    );
    if (ok != true || reasonCtrl.text.trim().isEmpty) return;
    try {
      final res = await ApiClient.instance.postJson('/transfers/$id/reject', body: {
        'reason': reasonCtrl.text.trim(),
      });
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Transfer rejected.');
        await widget.auth.refreshMe().catchError((_) {});
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _resubmitTransfer(Map<String, dynamic> tr, Map<String, dynamic> details) async {
    final raw = (details['raw'] is Map) ? Map<String, dynamic>.from(details['raw'] as Map) : <String, dynamic>{};
    final amountCtrl = TextEditingController(text: (raw['amount'] ?? details['amount'] ?? '').toString());
    final notesCtrl = TextEditingController(text: (raw['notes'] ?? details['notes'] ?? '').toString());
    final refCtrl = TextEditingController(text: (raw['reference_number'] ?? '').toString());
    String method = (raw['payment_method'] ?? 'cash').toString();
    final reason = (details['rejectionReason'] ?? '').toString().trim();

    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: Text('Resubmit ${details['number']}'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (reason.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Text('Rejected reason: $reason', style: const TextStyle(color: RmColors.red, fontSize: 12.5)),
                  ),
                TextField(
                  controller: amountCtrl,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Corrected Amount (AED) *'),
                ),
                const SizedBox(height: 10),
                DropdownButtonFormField<String>(
                  initialValue: ['cash', 'bank_transfer', 'card', 'cheque'].contains(method) ? method : 'cash',
                  decoration: const InputDecoration(labelText: 'Payment Method'),
                  items: const [
                    DropdownMenuItem(value: 'cash', child: Text('Cash')),
                    DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                    DropdownMenuItem(value: 'card', child: Text('Card')),
                  ],
                  onChanged: (v) => setDlgState(() => method = v ?? 'cash'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: refCtrl,
                  decoration: const InputDecoration(labelText: 'Reference No.'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: notesCtrl,
                  maxLines: 2,
                  decoration: const InputDecoration(labelText: 'Notes'),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Resubmit')),
          ],
        ),
      ),
    );
    if (ok != true) return;
    final parsedAmount = double.tryParse(amountCtrl.text.trim()) ?? 0;
    if (parsedAmount < 1) {
      if (mounted) showAppSnack(context, 'Enter a valid amount of at least AED 1.', isError: true);
      return;
    }
    try {
      final res = await ApiClient.instance.postJson('/transfers/${asInt(tr['id'])}/resubmit', body: {
        'amount': parsedAmount,
        'payment_method': method,
        'reference_number': refCtrl.text.trim(),
        'notes': notesCtrl.text.trim(),
      });
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Transfer resubmitted.');
        await widget.auth.refreshMe().catchError((_) {});
        _load();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Widget _trRow(String k, dynamic v) {
    final t = (v ?? '').toString().trim();
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 115, child: Text(k, style: const TextStyle(fontSize: 12, color: RmColors.textMuted))),
          Expanded(child: Text(t.isEmpty ? '—' : t, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13))),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final locked = widget.auth.isTransferLocked;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Expenses & Petty Cash'),
        actions: [
          if (widget.auth.can('transfers.create') && !locked)
            IconButton(
              icon: const Icon(Icons.swap_horiz_rounded),
              tooltip: 'New Transfer',
              onPressed: _openNewTransferForm,
            ),
          if (widget.auth.can('expenses.create') && !locked)
            IconButton(
              icon: const Icon(Icons.document_scanner_outlined),
              tooltip: 'Add / Scan Expense',
              onPressed: () => _openExpenseForm(scanImmediately: true),
            ),
        ],
      ),
      body: RefreshIndicator(
        color: RmColors.crimson,
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (locked) ...[
              Container(
                margin: const EdgeInsets.only(bottom: 14),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF2F2),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFFFCA5A5)),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.lock_clock_outlined, color: Color(0xFFDC2626), size: 22),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        widget.auth.transferLockMessage ??
                            'Other actions are locked until overdue pending internal transfer(s) are approved or rejected.',
                        style: const TextStyle(color: Color(0xFF991B1B), fontSize: 12.5, fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                ),
              ),
            ],
            Row(
              children: [
                Expanded(
                  child: RmKpiCard(
                    value: formatAed(asDouble(_kpis['cash_in_hand'])),
                    label: 'Cash in Hand',
                    subtitle: 'Current petty cash',
                    icon: Icons.monetization_on_outlined,
                    accentColor: RmColors.crimson,
                    iconBgColor: RmColors.crimsonSoft,
                    onTap: () => setState(() => _section = 'ledger'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: RmKpiCard(
                    value: formatAed(asDouble(_kpis['cash_expense'])),
                    label: 'Cash Expenses',
                    subtitle: 'Cleared claims',
                    icon: Icons.payments_outlined,
                    accentColor: RmColors.green,
                    iconBgColor: RmColors.greenSoft,
                    onTap: () => setState(() => _section = 'expenses'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: RmKpiCard(
                    value: formatAed(asDouble(_kpis['card_expense'])),
                    label: 'Card Expenses',
                    subtitle: 'Company cards',
                    icon: Icons.credit_card_outlined,
                    accentColor: RmColors.blue,
                    iconBgColor: RmColors.blueSoft,
                    onTap: () => setState(() => _section = 'expenses'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: RmKpiCard(
                    value: formatAed(asDouble(_kpis['transfers'])),
                    label: 'Transfers',
                    subtitle: 'Approved floats',
                    icon: Icons.sync_alt_rounded,
                    accentColor: RmColors.amber,
                    iconBgColor: RmColors.amberSoft,
                    onTap: () => setState(() => _section = 'transfers'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),
            SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'expenses', label: Text('Expenses'), icon: Icon(Icons.receipt_long_outlined, size: 16)),
                ButtonSegment(value: 'transfers', label: Text('Transfers'), icon: Icon(Icons.swap_horiz, size: 16)),
                ButtonSegment(value: 'ledger', label: Text('Ledger'), icon: Icon(Icons.menu_book_outlined, size: 16)),
              ],
              selected: {_section},
              onSelectionChanged: (s) => setState(() => _section = s.first),
            ),
            const SizedBox(height: 14),
            if (_loading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 40),
                child: Center(child: CircularProgressIndicator(color: RmColors.crimson)),
              )
            else if (_error != null)
              EmptyStateCard(icon: Icons.error_outline, title: 'Load failed', subtitle: _error)
            else if (_section == 'expenses')
              _buildExpensesSection()
            else if (_section == 'transfers')
              _buildTransfersSection()
            else
              _buildLedgerSection(),
          ],
        ),
      ),
      floatingActionButton: (widget.auth.can('expenses.create') && !locked)
          ? FloatingActionButton.extended(
              backgroundColor: RmColors.crimson,
              foregroundColor: Colors.white,
              onPressed: () => _openExpenseForm(scanImmediately: false),
              icon: const Icon(Icons.add),
              label: const Text('Add Expense'),
            )
          : null,
    );
  }

  Widget _buildExpensesSection() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (final t in [
                ('All', 'all'),
                ('Cash', 'cash'),
                ('Card', 'card'),
                ('Credit Bill', 'credit_bill'),
                ('Pending', 'pending'),
                ('Approved', 'approved'),
                ('Rejected', 'rejected'),
                ('Voided', 'void'),
              ])
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(t.$1),
                    selected: _tab == t.$2,
                    onSelected: (_) {
                      _tab = t.$2;
                      _load();
                    },
                    selectedColor: RmColors.crimsonSoft,
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 10),
        TextField(
          controller: _searchCtrl,
          decoration: InputDecoration(
            hintText: 'Search expense no, vendor, bill no...',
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
        const SizedBox(height: 12),
        if (_expenses.isEmpty)
          const EmptyStateCard(icon: Icons.receipt_long_outlined, title: 'No expenses recorded')
        else
          ..._expenses.map((exp) => Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: InkWell(
                  borderRadius: BorderRadius.circular(16),
                  onTap: () => _openExpenseDetails(exp),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                '${exp['expense_number']} · ${exp['vendor_name'] ?? 'Vendor'}',
                                style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14),
                              ),
                            ),
                            StatusPill(
                              label: (exp['status'] ?? 'pending').toString().toUpperCase(),
                              tone: StatusPill.toneForStatus(exp['status']?.toString()),
                              compact: true,
                            ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text(
                          '${expenseCategoryLabel(exp['category']?.toString())}${exp['wages_party'] != null ? ' (${exp['wages_party']})' : ''}${expenseTravelModeLabel(exp['travel_mode']?.toString()) != null ? ' · ${expenseTravelModeLabel(exp['travel_mode']?.toString())}' : ''} · ${exp['type'] == 'credit_bill' ? 'Credit Bill' : exp['type'] == 'card' ? 'Card' : 'Cash'} · ${formatDateOnly(exp['date']?.toString())}',
                          style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                        ),
                        if (exp['project'] is Map) ...[
                          const SizedBox(height: 2),
                          Text(
                            '${exp['project']['project_number']} · ${exp['project']['name']}',
                            style: const TextStyle(fontSize: 12, color: RmColors.blue, fontWeight: FontWeight.w600),
                          ),
                        ],
                        const Divider(height: 18),
                        Row(
                          children: [
                            Text(
                              formatAed(asDouble(exp['grand_total'])),
                              style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: RmColors.navy),
                            ),
                            const Spacer(),
                            if (exp['can_edit'] == true && !widget.auth.isTransferLocked) ...[
                              RmActionIconButton.edit(
                                tooltip: exp['status'] == 'rejected' ? 'Resubmit' : 'Edit',
                                onTap: () => _openExpenseForm(
                                  existing: Map<String, dynamic>.from(exp['edit_payload'] as Map),
                                ),
                              ),
                              const SizedBox(width: 8),
                            ],
                            RmActionIconButton.view(
                              onTap: () => _openExpenseDetails(exp),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              )),
      ],
    );
  }

  Widget _buildTransfersSection() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.auth.can('transfers.create') && !widget.auth.isTransferLocked) ...[
          OutlinedButton.icon(
            onPressed: _openNewTransferForm,
            icon: const Icon(Icons.add, size: 18),
            label: const Text('New Internal Transfer'),
          ),
          const SizedBox(height: 10),
        ],
        if (_transfers.isEmpty)
          const EmptyStateCard(icon: Icons.swap_horiz, title: 'No internal transfers')
        else
          ..._transfers.map((tr) {
            final d = (tr['details'] as Map? ?? {});
            final can = (d['can'] as Map? ?? {});
            final needsAction = can['approve'] == true || can['reject'] == true;
            return Card(
              margin: const EdgeInsets.only(bottom: 10),
              color: needsAction ? RmColors.amberSoft : Colors.white,
              child: InkWell(
                borderRadius: BorderRadius.circular(16),
                onTap: () => _openTransferDetails(tr),
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              (d['number'] ?? tr['transfer_number'] ?? '').toString(),
                              style: const TextStyle(fontWeight: FontWeight.w800),
                            ),
                          ),
                          StatusPill(
                            label: (d['statusLabel'] ?? tr['status'] ?? '').toString(),
                            tone: (d['statusTone'] ?? 'blue').toString(),
                            compact: true,
                          ),
                        ],
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '${d['from']} → ${d['to']} (${d['method']})',
                        style: const TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                      ),
                      const SizedBox(height: 8),
                      Row(
                        children: [
                          Text(
                            formatAed(asDouble(d['amount'] ?? tr['amount'])),
                            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: RmColors.navy),
                          ),
                          const Spacer(),
                          if (needsAction)
                            ElevatedButton(
                              onPressed: () => _openTransferDetails(tr),
                              style: ElevatedButton.styleFrom(
                                backgroundColor: RmColors.crimson,
                                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                              ),
                              child: const Text('View & Confirm'),
                            )
                          else
                            RmActionIconButton.view(
                              onTap: () => _openTransferDetails(tr),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            );
          }),
      ],
    );
  }

  Widget _buildLedgerSection() {
    final ledger = _ledger;
    if (ledger == null) {
      return const EmptyStateCard(icon: Icons.menu_book_outlined, title: 'No ledger history available');
    }
    final history = (ledger['history'] as List? ?? []).whereType<Map>().toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                Column(
                  children: [
                    const Text('Received', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                    Text(
                      formatAed(asDouble(ledger['total_credited'] ?? ledger['total_received'])),
                      style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.green),
                    ),
                  ],
                ),
                Column(
                  children: [
                    const Text('Spent', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                    Text(
                      formatAed(asDouble(ledger['total_spent'])),
                      style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.crimson),
                    ),
                  ],
                ),
                Column(
                  children: [
                    const Text('Balance', style: TextStyle(fontSize: 11.5, color: RmColors.textMuted)),
                    Text(
                      formatAed(asDouble(ledger['current_balance'] ?? ledger['current_cash_balance'])),
                      style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.navy),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 10),
        if (history.isEmpty)
          const EmptyStateCard(icon: Icons.history, title: 'No cash movements recorded yet')
        else
          ...history.map((row) {
            final credit = asDouble(row['in'] ?? row['credit']);
            final debit = asDouble(row['out'] ?? row['debit']);
            return Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                title: Text(
                  (row['description'] ?? row['type_label'] ?? row['type'] ?? '').toString(),
                  style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                ),
                subtitle: Text(
                  '${row['date'] ?? ''}${row['ref'] != null ? ' · ${row['ref']}' : ''} · Bal ${formatAed(asDouble(row['balance']))}',
                ),
                trailing: Text(
                  credit > 0 ? '+${formatAed(credit)}' : '-${formatAed(debit)}',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    color: credit > 0 ? RmColors.green : RmColors.red,
                  ),
                ),
              ),
            );
          }),
      ],
    );
  }
}
