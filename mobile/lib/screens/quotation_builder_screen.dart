import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

class _QuoteItemDraft {
  _QuoteItemDraft({
    this.description = '',
    this.unit = 'Nos',
    this.quantity = 1,
    this.unitPrice = 0,
    this.photoPath,
  });

  String description;
  String unit;
  double quantity;
  double unitPrice;
  String? photoPath;

  double get total => (quantity * unitPrice * 100).round() / 100;
}

class QuotationBuilderScreen extends StatefulWidget {
  const QuotationBuilderScreen({
    super.key,
    required this.auth,
    this.quotationId,
    this.initialLead,
  });

  final AuthState auth;
  final int? quotationId;
  final Map<String, dynamic>? initialLead;

  @override
  State<QuotationBuilderScreen> createState() => _QuotationBuilderScreenState();
}

class _QuotationBuilderScreenState extends State<QuotationBuilderScreen> {
  final _formKey = GlobalKey<FormState>();
  bool _loading = true;
  bool _saving = false;

  List<Map<String, dynamic>> _quotableLeads = [];
  int? _leadId;

  final _subjectCtrl = TextEditingController();
  final _dateCtrl = TextEditingController(text: DateFormat('yyyy-MM-dd').format(DateTime.now()));
  final _validityCtrl = TextEditingController(text: '30');
  final _discountCtrl = TextEditingController(text: '0');
  final _termsCtrl = TextEditingController(text: '50% Advance, 50% Upon Completion');
  final _scopeCtrl = TextEditingController();
  final _notesCtrl = TextEditingController();

  final List<_QuoteItemDraft> _items = [_QuoteItemDraft()];

  bool get _isEdit => widget.quotationId != null;

  @override
  void initState() {
    super.initState();
    _initLoad();
  }

  @override
  void dispose() {
    _subjectCtrl.dispose();
    _dateCtrl.dispose();
    _validityCtrl.dispose();
    _discountCtrl.dispose();
    _termsCtrl.dispose();
    _scopeCtrl.dispose();
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _initLoad() async {
    try {
      if (_isEdit) {
        final res = await ApiClient.instance.getJson('/quotations/${widget.quotationId}');
        final q = Map<String, dynamic>.from(res['quotation'] as Map);
        _leadId = asInt(q['lead_id']);
        _subjectCtrl.text = (q['subject'] ?? '').toString();
        _dateCtrl.text = ((q['quote_date'] ?? '').toString().split('T').first).isNotEmpty
            ? q['quote_date'].toString().split('T').first
            : _dateCtrl.text;
        _validityCtrl.text = (q['validity_days'] ?? 30).toString();
        _discountCtrl.text = (q['discount_percent'] ?? 0).toString();
        _termsCtrl.text = (q['payment_terms'] ?? '').toString();
        _scopeCtrl.text = (q['scope_of_work'] ?? '').toString();
        _notesCtrl.text = (q['notes'] ?? '').toString();

        final lineRows = (q['line_items'] as List? ?? []).whereType<Map>().toList();
        if (lineRows.isNotEmpty) {
          _items
            ..clear()
            ..addAll(lineRows.map((it) => _QuoteItemDraft(
                  description: (it['description'] ?? '').toString(),
                  unit: (it['unit'] ?? 'Nos').toString(),
                  quantity: asDouble(it['quantity'], 1),
                  unitPrice: asDouble(it['unit_price'], 0),
                  photoPath: it['photo_path']?.toString(),
                )));
        }
      } else {
        final res = await ApiClient.instance.getJson('/leads', query: {'quotable': '1', 'per_page': 100});
        final rows = ((res['data'] is Map ? res['data']['data'] : res['data']) as List? ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _quotableLeads = rows;
        if (widget.initialLead != null) {
          _leadId = asInt(widget.initialLead!['id']);
          _subjectCtrl.text = (widget.initialLead!['subject'] ?? '').toString();
        } else if (rows.isNotEmpty) {
          _leadId = asInt(rows.first['id']);
        }
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  double get _subtotal => _items.fold(0.0, (sum, i) => sum + i.total);
  double get _discountPercent => double.tryParse(_discountCtrl.text) ?? 0.0;
  double get _discountAmount => (_subtotal * (_discountPercent.clamp(0, 100) / 100));
  double get _taxable => (_subtotal - _discountAmount).clamp(0, double.infinity);
  double get _vat => _taxable * 0.05;
  double get _grandTotal => _taxable + _vat;

  Future<void> _pickLinePhoto(int index) async {
    final picker = ImagePicker();
    final picked = await picker.pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (picked == null) return;
    try {
      final bytes = await picked.readAsBytes();
      final res = await ApiClient.instance.sendMultipart(
        '/quotations/line-photos',
        files: [http.MultipartFile.fromBytes('photo', bytes, filename: picked.name)],
      );
      final path = res['path']?.toString();
      if (path != null && mounted) {
        setState(() => _items[index].photoPath = path);
        showAppSnack(context, 'Line photo uploaded.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _save({bool submitForApproval = false}) async {
    if (!_formKey.currentState!.validate()) return;
    if (!_isEdit && (_leadId == null || _leadId == 0)) {
      showAppSnack(context, 'Please select a lead first.', isError: true);
      return;
    }

    final validItems = _items
        .where((i) => i.description.trim().isNotEmpty)
        .map((i) => {
              'description': i.description.trim(),
              'unit': i.unit.trim().isEmpty ? 'Nos' : i.unit.trim(),
              'quantity': i.quantity,
              'unit_price': i.unitPrice,
              if (i.photoPath != null) 'photo_path': i.photoPath,
            })
        .toList();

    if (validItems.isEmpty) {
      showAppSnack(context, 'Add at least one line item with a description.', isError: true);
      return;
    }

    setState(() => _saving = true);
    try {
      final payload = {
        if (!_isEdit) 'lead_id': _leadId,
        'subject': _subjectCtrl.text.trim(),
        'quote_date': _dateCtrl.text.trim(),
        'validity_days': int.tryParse(_validityCtrl.text) ?? 30,
        'discount_percent': _discountPercent,
        'payment_terms': _termsCtrl.text.trim(),
        'scope_of_work': _scopeCtrl.text.trim(),
        'notes': _notesCtrl.text.trim(),
        'items': validItems,
        if (submitForApproval) 'submit_for_approval': true,
      };

      final res = _isEdit
          ? await ApiClient.instance.putJson('/quotations/${widget.quotationId}', body: payload)
          : await ApiClient.instance.postJson('/quotations', body: payload);

      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Quotation saved.');
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEdit ? 'Edit Quotation' : 'New Quotation'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: RmColors.crimson))
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (!_isEdit) ...[
                    const Text('Lead', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 6),
                    DropdownButtonFormField<int>(
                      initialValue: _quotableLeads.any((l) => asInt(l['id']) == _leadId) ? _leadId : null,
                      isExpanded: true,
                      items: _quotableLeads
                          .map((l) => DropdownMenuItem<int>(
                                value: asInt(l['id']),
                                child: Text(
                                  '${l['lead_number']} · ${l['company_name']}',
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ))
                          .toList(),
                      onChanged: (v) {
                        setState(() {
                          _leadId = v;
                          final found = _quotableLeads.where((l) => asInt(l['id']) == v).firstOrNull;
                          if (found != null && _subjectCtrl.text.trim().isEmpty) {
                            _subjectCtrl.text = (found['subject'] ?? '').toString();
                          }
                        });
                      },
                      validator: (v) => v == null ? 'Select a lead' : null,
                    ),
                    const SizedBox(height: 12),
                  ],
                  TextFormField(
                    controller: _subjectCtrl,
                    decoration: const InputDecoration(labelText: 'Project / Subject *'),
                    validator: (v) => (v == null || v.trim().isEmpty) ? 'Subject is required' : null,
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _dateCtrl,
                          readOnly: true,
                          decoration: const InputDecoration(
                            labelText: 'Quote Date',
                            suffixIcon: Icon(Icons.calendar_today_outlined, size: 16),
                          ),
                          onTap: () async {
                            final picked = await showDatePicker(
                              context: context,
                              firstDate: DateTime(2024),
                              lastDate: DateTime(2032),
                              initialDate: DateTime.tryParse(_dateCtrl.text) ?? DateTime.now(),
                            );
                            if (picked != null) {
                              setState(() => _dateCtrl.text = DateFormat('yyyy-MM-dd').format(picked));
                            }
                          },
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: TextFormField(
                          controller: _validityCtrl,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'Validity (days)'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _discountCtrl,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'Discount (%)'),
                          onChanged: (_) => setState(() {}),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        flex: 2,
                        child: TextFormField(
                          controller: _termsCtrl,
                          decoration: const InputDecoration(labelText: 'Payment Terms'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _scopeCtrl,
                    maxLines: 2,
                    decoration: const InputDecoration(labelText: 'Scope of Work'),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _notesCtrl,
                    maxLines: 2,
                    decoration: const InputDecoration(labelText: 'Notes / Assumptions'),
                  ),
                  const SizedBox(height: 18),
                  SectionHeader(
                    title: 'Line Items',
                    trailing: OutlinedButton.icon(
                      onPressed: () => setState(() => _items.add(_QuoteItemDraft())),
                      icon: const Icon(Icons.add, size: 16),
                      label: const Text('Add Row'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  ..._items.asMap().entries.map((entry) {
                    final idx = entry.key;
                    final item = entry.value;
                    return Card(
                      margin: const EdgeInsets.only(bottom: 10),
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          children: [
                            Row(
                              children: [
                                Text('Item #${idx + 1}', style: const TextStyle(fontWeight: FontWeight.w700)),
                                const Spacer(),
                                IconButton(
                                  icon: Icon(
                                    item.photoPath != null ? Icons.photo_library : Icons.add_a_photo_outlined,
                                    color: item.photoPath != null ? RmColors.green : RmColors.textMuted,
                                    size: 19,
                                  ),
                                  tooltip: 'Attach item photo',
                                  onPressed: () => _pickLinePhoto(idx),
                                ),
                                if (_items.length > 1)
                                  IconButton(
                                    icon: const Icon(Icons.delete_outline, color: RmColors.red, size: 19),
                                    onPressed: () => setState(() => _items.removeAt(idx)),
                                  ),
                              ],
                            ),
                            TextFormField(
                              initialValue: item.description,
                              decoration: const InputDecoration(labelText: 'Description *'),
                              onChanged: (v) => item.description = v,
                            ),
                            const SizedBox(height: 8),
                            Row(
                              children: [
                                Expanded(
                                  child: TextFormField(
                                    initialValue: item.unit,
                                    decoration: const InputDecoration(labelText: 'Unit'),
                                    onChanged: (v) => item.unit = v,
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: TextFormField(
                                    initialValue: item.quantity.toString(),
                                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                    decoration: const InputDecoration(labelText: 'Qty'),
                                    onChanged: (v) => setState(() => item.quantity = double.tryParse(v) ?? 0),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: TextFormField(
                                    initialValue: item.unitPrice.toString(),
                                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                    decoration: const InputDecoration(labelText: 'Rate'),
                                    onChanged: (v) => setState(() => item.unitPrice = double.tryParse(v) ?? 0),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 6),
                            Align(
                              alignment: Alignment.centerRight,
                              child: Text(
                                'Line Total: ${formatAed(item.total)}',
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5, color: RmColors.navy),
                              ),
                            ),
                          ],
                        ),
                      ),
                    );
                  }),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        children: [
                          _sumRow('Subtotal', formatAed(_subtotal)),
                          _sumRow('Discount', formatAed(_discountAmount)),
                          _sumRow('VAT (5%)', formatAed(_vat)),
                          const Divider(),
                          _sumRow('Grand Total', formatAed(_grandTotal), highlight: true),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton(
                          onPressed: _saving ? null : () => _save(submitForApproval: false),
                          child: const Text('Save Draft'),
                        ),
                      ),
                      if (widget.auth.can('quotes.submit')) ...[
                        const SizedBox(width: 10),
                        Expanded(
                          child: ElevatedButton(
                            onPressed: _saving ? null : () => _save(submitForApproval: true),
                            child: _saving
                                ? const SizedBox(
                                    width: 18,
                                    height: 18,
                                    child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                  )
                                : const Text('Save & Submit'),
                          ),
                        ),
                      ],
                    ],
                  ),
                ],
              ),
            ),
    );
  }

  Widget _sumRow(String label, String value, {bool highlight = false}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: TextStyle(
              fontWeight: highlight ? FontWeight.w800 : FontWeight.w500,
              color: highlight ? RmColors.text : RmColors.textMuted,
            ),
          ),
          Text(
            value,
            style: TextStyle(
              fontWeight: highlight ? FontWeight.w800 : FontWeight.w700,
              fontSize: highlight ? 16 : 13,
              color: highlight ? RmColors.crimson : RmColors.text,
            ),
          ),
        ],
      ),
    );
  }
}
