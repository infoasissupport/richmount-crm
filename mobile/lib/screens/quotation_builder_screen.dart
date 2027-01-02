import 'dart:async';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../core/rich_text_controller.dart';
import '../widgets/richmount_components.dart';

class _QuoteItemDraft {
  _QuoteItemDraft({
    this.type = 'item',
    this.pricing = 'priced',
    this.hidePricing = false,
    this.manualAmount = false,
    String description = '',
    String unit = 'Nos',
    double quantity = 1,
    double unitPrice = 0,
    double? manualAmountValue,
    List<String>? photos,
    List<String>? captions,
  })  : descCtrl = RichTextEditingController(initialContent: description),
        unitCtrl = TextEditingController(text: unit),
        qtyCtrl = TextEditingController(text: _fmtNum(quantity)),
        priceCtrl = TextEditingController(text: _fmtNum(unitPrice)),
        amountCtrl = TextEditingController(
          text: manualAmountValue != null ? manualAmountValue.toStringAsFixed(2) : '',
        ),
        photos = List<String>.from(photos ?? const []),
        captionCtrls = List<TextEditingController>.generate(
          (photos ?? const []).length,
          (i) => TextEditingController(
            text: (captions != null && i < captions.length) ? captions[i] : '',
          ),
        );

  String type; // 'item' | 'section' | 'subdesc' | 'note'
  String pricing; // 'priced' | 'included' | 'excluded'
  bool hidePricing;
  bool manualAmount;

  final RichTextEditingController descCtrl;
  final TextEditingController unitCtrl;
  final TextEditingController qtyCtrl;
  final TextEditingController priceCtrl;
  final TextEditingController amountCtrl;
  final List<String> photos;
  final List<TextEditingController> captionCtrls;

  static String _fmtNum(double v) {
    if (v == v.roundToDouble()) return v.toInt().toString();
    return v.toString();
  }

  double get quantity => double.tryParse(qtyCtrl.text.trim()) ?? 0.0;
  double get unitPrice => double.tryParse(priceCtrl.text.trim()) ?? 0.0;
  double get computedTotal => ((quantity * unitPrice) * 100).roundToDouble() / 100;

  double get total {
    if (type != 'item' || pricing != 'priced') return 0.0;
    if (manualAmount) {
      return double.tryParse(amountCtrl.text.trim()) ?? 0.0;
    }
    return computedTotal;
  }

  void addPhoto(String path, [String caption = '']) {
    if (photos.length >= 3) return;
    photos.add(path);
    captionCtrls.add(TextEditingController(text: caption));
  }

  void removePhotoAt(int idx) {
    if (idx < 0 || idx >= photos.length) return;
    photos.removeAt(idx);
    captionCtrls[idx].dispose();
    captionCtrls.removeAt(idx);
  }

  void dispose() {
    descCtrl.dispose();
    unitCtrl.dispose();
    qtyCtrl.dispose();
    priceCtrl.dispose();
    amountCtrl.dispose();
    for (final c in captionCtrls) {
      c.dispose();
    }
  }

  Map<String, dynamic> toPayload() {
    if (type == 'section') {
      return {
        'type': type,
        'description': descCtrl.text.trim(),
      };
    }
    if (type == 'subdesc') {
      return {
        'type': type,
        'description': descCtrl.toHtml(),
      };
    }
    if (type == 'note') {
      return {
        'type': 'note',
        'pricing': 'priced',
        'description': descCtrl.toHtml(),
        'photos': photos,
        'photo_captions': captionCtrls.map((c) => c.text.trim()).toList(),
      };
    }
    return {
      'type': 'item',
      'pricing': pricing,
      'hide_pricing': pricing != 'priced' && hidePricing,
      'description': descCtrl.toHtml(),
      'unit': unitCtrl.text.trim().isEmpty ? 'Nos' : unitCtrl.text.trim(),
      'quantity': quantity,
      'unit_price': pricing == 'priced' ? unitPrice : 0.0,
      if (pricing == 'priced' && manualAmount) 'manual_amount': true,
      if (pricing == 'priced' && manualAmount)
        'amount': double.tryParse(amountCtrl.text.trim()) ?? computedTotal,
      'photos': photos,
      'photo_captions': captionCtrls.map((c) => c.text.trim()).toList(),
    };
  }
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
  bool _readyForAutosave = false;
  Timer? _autosaveTimer;
  String? _autoSavedLabel;

  String _quoteNumber = 'New Draft';
  bool _hasQuoteNumber = false;
  String _quoteStatus = 'draft';
  String? _rejectionReason;

  List<Map<String, dynamic>> _quotableLeads = [];
  int? _leadId;
  Map<String, dynamic>? _leadInfo;

  // Builder metadata fetched from /quotations/builder-meta
  Map<String, dynamic> _meta = {};
  List<int> _validityOptions = [15, 30, 45, 60, 90];
  List<String> _unitOptions = ['Nos', 'Sqm', 'Lsm', 'Mtr', 'Pcs', 'Kg', 'Set', 'Unit'];
  bool _canOverrideAmount = false;
  List<Map<String, dynamic>> _templates = [];
  List<Map<String, dynamic>> _contacts = [];
  List<Map<String, dynamic>> _engineers = [];

  // Header & meta controls
  final _dateCtrl = TextEditingController(text: DateFormat('yyyy-MM-dd').format(DateTime.now()));
  int _validityDays = 30;
  String _outputType = 'tax';
  String _quoteType = 'section';

  // Client & Project details
  static const List<String> _defaultClientAddresses = [
    'Dubai, UAE',
    'Abu Dhabi, UAE',
    'Sharjah, UAE',
    'Ajman, UAE',
    'Ras Al Khaimah, UAE',
    'Fujairah, UAE',
    'Umm Al Quwain, UAE',
  ];

  final _clientCompanyCtrl = TextEditingController();
  String? _clientAddress = 'Dubai, UAE';
  final _prNumberCtrl = TextEditingController();
  final _siteVisitedByCtrl = TextEditingController();
  final _projectTitleCtrl = TextEditingController();

  // Descriptions, clauses & PoC
  final _techDescCtrl = TextEditingController();
  final _termsCtrl = TextEditingController();
  final _paymentTermsCtrl = TextEditingController();
  final _internalNotesCtrl = TextEditingController();
  final _pocNameCtrl = TextEditingController();
  final _pocPositionCtrl = TextEditingController();
  final _pocPhoneCtrl = TextEditingController();
  int? _selectedContactId;

  // Totals controls
  String _discountType = 'amt'; // 'amt' | 'pct'
  final _discountValCtrl = TextEditingController(text: '');
  final _vatPercentCtrl = TextEditingController(text: '5');

  // Line items & attachments
  final List<_QuoteItemDraft> _items = [];
  final List<Map<String, dynamic>> _attachments = [];
  bool _uploadingAttachment = false;
  Color _activeForeColor = const Color(0xFFC00000);
  Color _activeHiliteColor = const Color(0xFFFFF59D);

  bool get _isEdit => widget.quotationId != null;

  bool get _isReadOnly =>
      _isEdit &&
      (!widget.auth.can('quotes.edit') ||
          const {'approved', 'sent', 'awarded'}.contains(_quoteStatus) ||
          (_quoteStatus == 'pending' && widget.auth.role == 'engineer'));

  @override
  void initState() {
    super.initState();
    _initLoad();
  }

  @override
  void dispose() {
    _autosaveTimer?.cancel();
    _dateCtrl.dispose();
    _clientCompanyCtrl.dispose();
    _prNumberCtrl.dispose();
    _siteVisitedByCtrl.dispose();
    _projectTitleCtrl.dispose();
    _techDescCtrl.dispose();
    _termsCtrl.dispose();
    _paymentTermsCtrl.dispose();
    _internalNotesCtrl.dispose();
    _pocNameCtrl.dispose();
    _pocPositionCtrl.dispose();
    _pocPhoneCtrl.dispose();
    _discountValCtrl.dispose();
    _vatPercentCtrl.dispose();
    for (final item in _items) {
      item.dispose();
    }
    super.dispose();
  }

  String? _resolveClientAddress(String? raw, {bool fallbackToDefault = false}) {
    final clean = (raw ?? '').trim();
    if (clean.isEmpty) return fallbackToDefault ? 'Dubai, UAE' : null;
    final options = _clientAddressOptions;
    for (final opt in options) {
      if (opt.toLowerCase() == clean.toLowerCase() || opt.split(',').first.trim().toLowerCase() == clean.toLowerCase()) {
        return opt;
      }
    }
    if (RegExp(r'^(head\s*office|branch\s*\d+)', caseSensitive: false).hasMatch(clean)) {
      return fallbackToDefault ? 'Dubai, UAE' : null;
    }
    return clean;
  }

  List<String> get _clientAddressOptions {
    final raw = (_meta['client_addresses'] as List? ?? [])
        .map((e) => e.toString())
        .where((e) => e.isNotEmpty)
        .toList();
    final list = raw.isNotEmpty ? raw : List<String>.from(_defaultClientAddresses);
    if (_clientAddress != null && _clientAddress!.isNotEmpty && !list.contains(_clientAddress)) {
      list.add(_clientAddress!);
    }
    return list;
  }

  Future<void> _initLoad() async {
    try {
      if (_isEdit) {
        final qRes = await ApiClient.instance.getJson('/quotations/${widget.quotationId}');
        final q = Map<String, dynamic>.from(qRes['quotation'] as Map);
        _leadId = asInt(q['lead_id']);
        _leadInfo = q['lead'] is Map ? Map<String, dynamic>.from(q['lead'] as Map) : null;
        final rawQuoteNo = (q['quote_number'] ?? '').toString().trim();
        _hasQuoteNumber = rawQuoteNo.isNotEmpty && rawQuoteNo.toLowerCase() != 'null';
        _quoteNumber = formatQuoteNumber(q['quote_number'], fallback: 'Draft Quotation');
        _quoteStatus = (q['status'] ?? 'draft').toString();
        _rejectionReason = q['rejection_reason']?.toString();

        await _loadBuilderMeta(_leadId);

        final rawDate = (q['quote_date'] ?? '').toString().split('T').first;
        if (rawDate.isNotEmpty) _dateCtrl.text = rawDate;

        final valDays = asInt(q['validity_days'], 30);
        if (!_validityOptions.contains(valDays)) {
          _validityOptions = [..._validityOptions, valDays]..sort();
        }
        _validityDays = valDays;

        final outType = (q['output_type'] ?? 'tax').toString();
        _outputType = ['tax', 'notax', 'tech'].contains(outType) ? outType : 'tax';

        final qType = (q['quote_type'] ?? '').toString();
        _quoteType = ['simple', 'multiple', 'section'].contains(qType)
            ? qType
            : (_meta['defaults']?['quote_type']?.toString() ?? 'section');

        _clientCompanyCtrl.text = (q['client_company'] ?? _leadInfo?['company_name'] ?? '').toString();
        _clientAddress = _resolveClientAddress(q['client_address']?.toString());
        _prNumberCtrl.text = (q['pr_number'] ?? _leadInfo?['rfq_number'] ?? '').toString();
        _siteVisitedByCtrl.text = (q['site_visited_by'] ?? '').toString();
        _projectTitleCtrl.text = (q['project_title'] ?? _leadInfo?['subject'] ?? '').toString();

        _techDescCtrl.text = (q['technical_description'] ?? '').toString();
        _termsCtrl.text = (q['terms_conditions'] ?? _meta['default_terms'] ?? '').toString();
        _paymentTermsCtrl.text = (q['payment_terms'] ?? _meta['default_payment_terms'] ?? '').toString();
        _internalNotesCtrl.text = (q['internal_notes'] ?? '').toString();

        _pocNameCtrl.text = (q['poc_name'] ?? '').toString();
        _pocPositionCtrl.text = (q['poc_position'] ?? '').toString();
        _pocPhoneCtrl.text = (q['poc_phone'] ?? '').toString();

        _discountType = (q['discount_type'] ?? 'amt').toString() == 'pct' ? 'pct' : 'amt';
        final discVal = asDouble(q['discount_value'], 0);
        _discountValCtrl.text = discVal > 0 ? _fmtCleanNum(discVal) : '';

        final vatRate = asDouble(q['vat_rate'], 0.05);
        _vatPercentCtrl.text = _fmtCleanNum((vatRate * 10000).roundToDouble() / 100);

        if ((q['auto_saved_at'] ?? '').toString().isNotEmpty) {
          _autoSavedLabel = 'Last saved ${formatLocalDateTime(q['auto_saved_at']?.toString())}';
        }

        final lineRows = (q['line_items'] as List? ?? []).whereType<Map>().toList();
        for (final item in _items) {
          item.dispose();
        }
        _items.clear();
        if (lineRows.isNotEmpty) {
          for (final it in lineRows) {
            final rowType = (it['type'] ?? 'item').toString();
            final photos = <String>[];
            if (it['photos'] is List) {
              for (final p in (it['photos'] as List)) {
                if (p != null && p.toString().trim().isNotEmpty) {
                  photos.add(p.toString().trim());
                }
              }
            } else if (it['photo_path'] != null && it['photo_path'].toString().trim().isNotEmpty) {
              photos.add(it['photo_path'].toString().trim());
            }
            final captions = (it['photo_captions'] is List)
                ? (it['photo_captions'] as List).map((e) => (e ?? '').toString()).toList()
                : <String>[];

            _items.add(
              _QuoteItemDraft(
                type: ['item', 'section', 'subdesc', 'note'].contains(rowType) ? rowType : 'item',
                pricing: ['priced', 'included', 'excluded'].contains(it['pricing']?.toString())
                    ? it['pricing'].toString()
                    : 'priced',
                hidePricing: it['hide_pricing'] == true || it['hide_pricing'] == 1,
                manualAmount: it['manual_amount'] == true || it['manual_amount'] == 1,
                description: (it['description'] ?? '').toString(),
                unit: (it['unit'] ?? 'Nos').toString(),
                quantity: asDouble(it['quantity'], 1),
                unitPrice: asDouble(it['unit_price'], 0),
                manualAmountValue: (it['manual_amount'] == true || it['manual_amount'] == 1)
                    ? asDouble(it['total_amount'], 0)
                    : null,
                photos: photos.take(3).toList(),
                captions: captions,
              ),
            );
          }
        } else {
          _items.add(_QuoteItemDraft());
        }

        final attRows = (q['attachments'] as List? ?? []).whereType<Map>().toList();
        _attachments
          ..clear()
          ..addAll(attRows.map((a) => {
                'path': (a['file_path'] ?? '').toString(),
                'name': (a['file_name'] ?? 'file').toString(),
                'size': asInt(a['file_size'], 0),
              }));
      } else {
        final res = await ApiClient.instance.getJson('/leads', query: {'quotable': '1', 'per_page': 100});
        final rows = ((res['data'] is Map ? res['data']['data'] : res['data']) as List? ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _quotableLeads = rows;
        if (widget.initialLead != null) {
          _leadId = asInt(widget.initialLead!['id']);
          _leadInfo = Map<String, dynamic>.from(widget.initialLead!);
        } else if (rows.isNotEmpty) {
          _leadId = asInt(rows.first['id']);
          _leadInfo = rows.first;
        }
        await _loadBuilderMeta(_leadId, applyDefaults: true);
        if (_items.isEmpty) {
          _items.add(_QuoteItemDraft());
        }
      }
      _readyForAutosave = true;
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadBuilderMeta(int? leadId, {bool applyDefaults = false}) async {
    final res = await ApiClient.instance.getJson(
      '/quotations/builder-meta',
      query: leadId != null && leadId > 0 ? {'lead_id': leadId} : null,
    );
    _meta = res;
    if (res['validity_options'] is List) {
      _validityOptions = (res['validity_options'] as List).map((e) => asInt(e, 30)).toList();
    }
    if (res['units'] is List) {
      _unitOptions = (res['units'] as List).map((e) => e.toString()).toList();
    }
    _canOverrideAmount = res['can_override_amount'] == true;
    _templates = ((res['templates'] as List?) ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    _contacts = ((res['contacts'] as List?) ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    _engineers = ((res['engineers'] as List?) ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
    if (res['lead'] is Map) {
      _leadInfo = Map<String, dynamic>.from(res['lead'] as Map);
    }

    if (applyDefaults && res['defaults'] is Map) {
      final d = Map<String, dynamic>.from(res['defaults'] as Map);
      final qt = (d['quote_type'] ?? 'section').toString();
      if (['simple', 'multiple', 'section'].contains(qt)) {
        _quoteType = qt;
      }
      _clientCompanyCtrl.text = (d['client_company'] ?? _leadInfo?['company_name'] ?? '').toString();
      _clientAddress = _resolveClientAddress(d['client_address']?.toString(), fallbackToDefault: true);
      _prNumberCtrl.text = (d['pr_number'] ?? _leadInfo?['rfq_number'] ?? '').toString();
      _siteVisitedByCtrl.text = (d['site_visited_by'] ?? '').toString();
      _projectTitleCtrl.text = (d['project_title'] ?? _leadInfo?['subject'] ?? '').toString();
      _termsCtrl.text = (d['terms_conditions'] ?? res['default_terms'] ?? '').toString();
      _paymentTermsCtrl.text = (d['payment_terms'] ?? res['default_payment_terms'] ?? '').toString();
      _pocNameCtrl.text = (d['poc_name'] ?? '').toString();
      _pocPositionCtrl.text = (d['poc_position'] ?? '').toString();
      _pocPhoneCtrl.text = (d['poc_phone'] ?? '').toString();
    }
  }

  static String _fmtCleanNum(double value) {
    if (value == value.roundToDouble()) return value.toInt().toString();
    return value.toString();
  }

  double get _subtotal => _items.fold(0.0, (sum, i) => sum + i.total);
  double get _discountValue => (double.tryParse(_discountValCtrl.text.trim()) ?? 0.0).clamp(0, double.infinity);

  double get _discountAmount {
    if (_discountType == 'pct') {
      final pct = _discountValue.clamp(0, 100);
      return ((_subtotal * (pct / 100)) * 100).roundToDouble() / 100;
    }
    return _discountValue > _subtotal ? _subtotal : _discountValue;
  }

  double get _taxable => (_subtotal - _discountAmount).clamp(0.0, double.infinity);
  double get _vatPercent => (double.tryParse(_vatPercentCtrl.text.trim()) ?? 5.0).clamp(0, 100);
  double get _vatRate => ((_vatPercent / 100.0) * 10000).roundToDouble() / 10000;
  double get _vatAmount => ((_taxable * _vatRate) * 100).roundToDouble() / 100;
  double get _grandTotal => (((_taxable + _vatAmount)) * 100).roundToDouble() / 100;

  void _onFormMutated() {
    if (_isReadOnly) return;
    setState(() {});
    if (_isEdit && _readyForAutosave && ['draft', 'rejected'].contains(_quoteStatus)) {
      _autosaveTimer?.cancel();
      _autosaveTimer = Timer(const Duration(seconds: 2), _runAutosave);
    }
  }

  Future<void> _runAutosave() async {
    if (!mounted || !_isEdit || _saving) return;
    try {
      final res = await ApiClient.instance.postJson(
        '/quotations/${widget.quotationId}/autosave',
        body: _buildPayload(includeLeadAndSaveMeta: false),
      );
      if (mounted && res['success'] == true) {
        setState(() {
          _autoSavedLabel = 'Auto-saved at ${DateFormat('hh:mm:ss a').format(DateTime.now())}';
        });
      }
    } catch (_) {}
  }

  bool get _canDirectApprove => widget.auth.can('quotes.approve');
  bool get _canApproveAndSend =>
      _canDirectApprove &&
      widget.auth.can('quotes.send') &&
      (widget.auth.role == 'estimation' || widget.auth.role == 'super_admin');

  Map<String, dynamic> _buildPayload({
    bool submitForApproval = false,
    bool includeLeadAndSaveMeta = true,
    String? shareMode,
    String? recipient,
  }) {
    final itemsPayload = _items.map((e) => e.toPayload()).toList();
    return {
      if (includeLeadAndSaveMeta && !_isEdit && _leadId != null) 'lead_id': _leadId,
      if (!includeLeadAndSaveMeta && _isEdit) 'quotation_id': widget.quotationId,
      'quote_date': _dateCtrl.text.trim(),
      'validity_days': _validityDays,
      'output_type': _outputType,
      'quote_type': _quoteType,
      'client_company': _clientCompanyCtrl.text.trim(),
      'client_address': (_clientAddress ?? '').trim(),
      'pr_number': _prNumberCtrl.text.trim(),
      'site_visited_by': _siteVisitedByCtrl.text.trim(),
      'project_title': _projectTitleCtrl.text.trim(),
      'discount_type': _discountType,
      'discount_value': _discountValue,
      'vat_rate': _vatRate,
      'technical_description': _techDescCtrl.text.trim(),
      'terms_conditions': _termsCtrl.text.trim(),
      'payment_terms': _paymentTermsCtrl.text.trim(),
      'internal_notes': _internalNotesCtrl.text.trim(),
      'poc_name': _pocNameCtrl.text.trim(),
      'poc_position': _pocPositionCtrl.text.trim(),
      'poc_phone': _pocPhoneCtrl.text.trim(),
      'items': itemsPayload,
      'attachments_sync': true,
      'attachments': _attachments
          .map((a) => {
                'path': a['path'],
                'name': a['name'],
                'size': a['size'] ?? 0,
              })
          .toList(),
      if (submitForApproval) 'submit_for_approval': true,
      if (submitForApproval && shareMode != null) 'share_mode': shareMode,
      if (submitForApproval && recipient != null && recipient.isNotEmpty) 'recipient': recipient,
    };
  }

  Future<void> _save({bool submitForApproval = false}) async {
    if (!_formKey.currentState!.validate()) return;
    if (!_isEdit && (_leadId == null || _leadId == 0)) {
      showAppSnack(context, 'Please select a lead first.', isError: true);
      return;
    }

    final hasContentRow = _items.any((i) => i.descCtrl.text.trim().isNotEmpty);
    if (!hasContentRow) {
      showAppSnack(context, 'Add at least one item or section with a description.', isError: true);
      return;
    }

    String? chosenShareMode;
    String? chosenRecipient;

    if (submitForApproval) {
      final shareModes = const ['Gmail', 'WhatsApp', 'Outlook', 'Client Portal', 'Tender Submission', 'In-Person'];
      var selectedMode = shareModes.first;
      final recipientCtrl = TextEditingController();

      final titleText = _canApproveAndSend
          ? 'Approve & Send Quotation?'
          : (_canDirectApprove ? 'Approve Quotation?' : 'Submit for approval?');
      final bodyText = _canApproveAndSend
          ? 'This saves your latest edits, approves the quotation, generates its quote number, and marks it as Sent.'
          : (_canDirectApprove
              ? 'This saves your latest edits and marks the quotation as Approved.'
              : 'This saves your latest edits and routes the quotation for approval.');
      final confirmText = _canApproveAndSend
          ? 'Approve & Send'
          : (_canDirectApprove ? 'Approve Quotation' : 'Submit');

      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => StatefulBuilder(
          builder: (ctx, setDialogState) => AlertDialog(
            title: Text(titleText),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    _outputType == 'tech'
                        ? 'Technical Quote (No Pricing)'
                        : 'Grand Total: ${formatAed(_grandTotal)} (Subtotal ${formatAed(_subtotal)})',
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    bodyText,
                    style: const TextStyle(fontSize: 13, color: RmColors.textMuted),
                  ),
                  if (_canApproveAndSend) ...[
                    const SizedBox(height: 12),
                    DropdownButtonFormField<String>(
                      initialValue: selectedMode,
                      decoration: const InputDecoration(labelText: 'Mode of Share'),
                      items: shareModes.map((m) => DropdownMenuItem(value: m, child: Text(m))).toList(),
                      onChanged: (v) {
                        if (v != null) setDialogState(() => selectedMode = v);
                      },
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: recipientCtrl,
                      keyboardType: TextInputType.emailAddress,
                      decoration: const InputDecoration(
                        labelText: 'Send to (optional)',
                        hintText: 'name@company.com',
                      ),
                    ),
                  ],
                ],
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
              ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: Text(confirmText)),
            ],
          ),
        ),
      );
      chosenShareMode = selectedMode;
      chosenRecipient = recipientCtrl.text.trim();
      recipientCtrl.dispose();
      if (ok != true) return;
    }

    _autosaveTimer?.cancel();
    setState(() => _saving = true);
    try {
      final payload = _buildPayload(
        submitForApproval: submitForApproval,
        shareMode: chosenShareMode,
        recipient: chosenRecipient,
      );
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

  void _openLivePreviewPdf() {
    if (!_isEdit && (_leadId == null || _leadId == 0)) {
      showAppSnack(context, 'Please select a lead first.', isError: true);
      return;
    }
    final body = _buildPayload(includeLeadAndSaveMeta: false);
    if (_isEdit) {
      body['quotation_id'] = widget.quotationId;
    } else {
      body['lead_id'] = _leadId;
    }
    body['preview_output'] = _outputType;

    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => PdfViewerScreen(
          title: '$_quoteNumber Preview',
          apiPath: '/quotations/preview-pdf',
          postBody: body,
        ),
      ),
    );
  }

  // ---------- Line item actions ----------

  void _addLineItemRow({String description = '', String unit = 'Nos'}) {
    setState(() {
      _items.add(_QuoteItemDraft(type: 'item', description: description, unit: unit));
    });
    _onFormMutated();
  }

  void _addSectionRow(String title) {
    setState(() {
      _items.add(_QuoteItemDraft(type: 'section', description: title));
    });
    _onFormMutated();
  }

  void _addSubDescAfter(int index) {
    var insertAt = index + 1;
    while (insertAt < _items.length && _items[insertAt].type == 'subdesc') {
      insertAt++;
    }
    setState(() {
      _items.insert(insertAt, _QuoteItemDraft(type: 'subdesc'));
    });
    _onFormMutated();
  }

  void _moveItem(int index, int delta) {
    final target = index + delta;
    if (target < 0 || target >= _items.length) return;
    setState(() {
      final item = _items.removeAt(index);
      _items.insert(target, item);
    });
    _onFormMutated();
  }

  void _removeItem(int index) {
    if (_items.length <= 1) return;
    setState(() {
      final removed = _items.removeAt(index);
      removed.dispose();
    });
    _onFormMutated();
  }

  Future<void> _pickLinePhoto(int index) async {
    if (_items[index].photos.length >= 3) {
      showAppSnack(context, 'Maximum 3 photos per item.');
      return;
    }
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Wrap(
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Take Photo'),
              onTap: () => Navigator.pop(ctx, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: const Text('Choose from Gallery'),
              onTap: () => Navigator.pop(ctx, ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null) return;

    final picked = await ImagePicker().pickImage(source: source, imageQuality: 85);
    if (picked == null) return;
    try {
      final bytes = await picked.readAsBytes();
      final res = await ApiClient.instance.sendMultipart(
        '/quotations/line-photos',
        files: [http.MultipartFile.fromBytes('photo', bytes, filename: picked.name)],
      );
      final path = res['path']?.toString();
      if (path != null && mounted) {
        setState(() => _items[index].addPhoto(path));
        _onFormMutated();
        showAppSnack(context, 'Photo added.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _pickAndUploadAttachments() async {
    final pickedFiles = await FilePicker.pickFiles();
    if (pickedFiles.isEmpty) return;

    setState(() => _uploadingAttachment = true);
    try {
      for (final file in pickedFiles) {
        final bytes = await file.xFile.readAsBytes();
        final mf = http.MultipartFile.fromBytes('file', bytes, filename: file.name);
        final res = await ApiClient.instance.sendMultipart('/quotations/attachments', files: [mf]);
        if (res['path'] != null) {
          _attachments.add({
            'path': res['path'].toString(),
            'name': (res['name'] ?? file.name).toString(),
            'size': asInt(res['size'], bytes.length),
          });
        }
      }
      _onFormMutated();
      if (mounted) showAppSnack(context, 'Attachment uploaded.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _uploadingAttachment = false);
    }
  }

  // ---------- Rich Text Formatting helpers ----------

  Future<void> _chooseAndApplyColor(
    RichTextEditingController ctrl, {
    required bool isHighlight,
  }) async {
    final savedSelection = ctrl.selection;
    final initial = isHighlight ? _activeHiliteColor : _activeForeColor;
    final picked = await showDialog<Color>(
      context: context,
      builder: (_) => _RichColorPickerDialog(
        title: isHighlight ? 'Background Color' : 'Text Color',
        initialColor: initial,
      ),
    );
    if (picked == null || !mounted) return;
    setState(() {
      if (isHighlight) {
        _activeHiliteColor = picked;
      } else {
        _activeForeColor = picked;
      }
    });
    ctrl.applyColor(picked, isBackground: isHighlight, selectionOverride: savedSelection);
    _onFormMutated();
  }

  // ---------- Picker Bottom Sheets ----------

  void _openCatalogSheet() {
    final catalog = (_meta['catalog'] is Map) ? Map<String, dynamic>.from(_meta['catalog'] as Map) : <String, dynamic>{};
    final deptLabels = (_meta['department_labels'] is Map)
        ? Map<String, dynamic>.from(_meta['department_labels'] as Map)
        : <String, dynamic>{};
    final ownDept = _leadInfo?['department']?.toString();
    final orderedKeys = <String>[
      if (ownDept != null && catalog.containsKey(ownDept)) ownDept,
      ...catalog.keys.where((k) => k != ownDept),
    ];

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (ctx) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.72,
        builder: (_, sc) => Column(
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(16, 14, 16, 8),
              child: Text('Add Item from Catalog', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            ),
            const Divider(height: 1),
            Expanded(
              child: ListView(
                controller: sc,
                padding: const EdgeInsets.all(12),
                children: orderedKeys.map((dept) {
                  final items = (catalog[dept] as List? ?? []).whereType<List>().toList();
                  final label = deptLabels[dept]?.toString() ?? dept.toUpperCase();
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
                        child: Text(
                          dept == ownDept ? '$label (Lead Trade)' : label,
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w800,
                            color: dept == ownDept ? RmColors.crimson : RmColors.navy,
                          ),
                        ),
                      ),
                      ...items.map((pair) {
                        final desc = pair.isNotEmpty ? pair[0].toString() : '';
                        final unit = pair.length > 1 ? pair[1].toString() : 'Nos';
                        return ListTile(
                          dense: true,
                          title: Text(desc, style: const TextStyle(fontWeight: FontWeight.w600)),
                          subtitle: Text('Unit: $unit'),
                          trailing: const Icon(Icons.add_circle_outline, color: RmColors.crimson),
                          onTap: () {
                            Navigator.pop(ctx);
                            _addLineItemRow(description: desc, unit: unit);
                          },
                        );
                      }),
                    ],
                  );
                }).toList(),
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _openSectionPresetsSheet() {
    final presets = ((_meta['section_presets'] as List?) ?? []).whereType<Map>().toList();
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (ctx) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        builder: (_, sc) => Column(
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(16, 14, 16, 8),
              child: Text('Add Section Heading', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            ),
            const Divider(height: 1),
            Expanded(
              child: ListView(
                controller: sc,
                children: [
                  ...presets.map((p) {
                    final title = (p['title'] ?? '').toString();
                    final hint = (p['hint'] ?? '').toString();
                    final highlight = p['highlight'] == true;
                    return ListTile(
                      title: Text(
                        title,
                        style: TextStyle(
                          fontWeight: FontWeight.w800,
                          color: highlight ? RmColors.crimson : RmColors.text,
                        ),
                      ),
                      subtitle: hint.isNotEmpty ? Text(hint, style: const TextStyle(fontSize: 12)) : null,
                      onTap: () {
                        Navigator.pop(ctx);
                        _addSectionRow(title);
                      },
                    );
                  }),
                  ListTile(
                    leading: const Icon(Icons.edit_outlined),
                    title: const Text('Blank / Custom Section Heading...'),
                    onTap: () {
                      Navigator.pop(ctx);
                      _addSectionRow('');
                    },
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _openTechScopeCatalogSheet() {
    final dept = _leadInfo?['department']?.toString() ?? 'construction';
    final scopes = (_meta['standard_scopes'] is Map) ? Map<String, dynamic>.from(_meta['standard_scopes'] as Map) : {};
    final catalog = (_meta['catalog'] is Map) ? Map<String, dynamic>.from(_meta['catalog'] as Map) : {};
    final stdScope = (scopes[dept] ?? scopes['construction'] ?? '').toString();

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (ctx) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        builder: (_, sc) => ListView(
          controller: sc,
          padding: const EdgeInsets.all(14),
          children: [
            const Text('Technical Description Catalog', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            if (stdScope.isNotEmpty)
              ListTile(
                tileColor: RmColors.crimsonSoft.withValues(alpha: 0.35),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                title: const Text('Complete Scope & Method Statement', style: TextStyle(fontWeight: FontWeight.w700)),
                subtitle: const Text('5-point department execution strategy'),
                trailing: const Icon(Icons.add_circle_outline, color: RmColors.crimson),
                onTap: () {
                  Navigator.pop(ctx);
                  final cur = _techDescCtrl.text.trim();
                  _techDescCtrl.text = cur.isEmpty ? stdScope : '$cur\n\n$stdScope';
                  _onFormMutated();
                },
              ),
            const SizedBox(height: 8),
            ...catalog.entries.expand((entry) {
              final items = (entry.value as List? ?? []).whereType<List>();
              return items.map((pair) {
                final desc = pair.isNotEmpty ? pair[0].toString() : '';
                final textToAdd = 'Supply and execution of ${desc.toLowerCase()} as per specifications.';
                return ListTile(
                  dense: true,
                  title: Text(desc, style: const TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text(entry.key.toUpperCase(), style: const TextStyle(fontSize: 11)),
                  onTap: () {
                    Navigator.pop(ctx);
                    final cur = _techDescCtrl.text.trim();
                    _techDescCtrl.text = cur.isEmpty ? textToAdd : '$cur\n$textToAdd';
                    _onFormMutated();
                  },
                );
              });
            }),
          ],
        ),
      ),
    );
  }

  void _openClauseSheet({
    required String kind, // 'terms' | 'payment'
    required String title,
    required TextEditingController ctrl,
    required String defaultBody,
    required Map<String, dynamic> catalogMap,
  }) {
    final savedForKind = _templates.where((t) => t['kind'] == kind).toList();
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) => DraggableScrollableSheet(
          expand: false,
          initialChildSize: 0.78,
          builder: (_, sc) => ListView(
            controller: sc,
            padding: const EdgeInsets.all(14),
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                  TextButton.icon(
                    onPressed: () {
                      Navigator.pop(ctx);
                      ctrl.text = defaultBody;
                      _onFormMutated();
                    },
                    icon: const Icon(Icons.restart_alt, size: 17),
                    label: const Text('Reset Standard'),
                  ),
                ],
              ),
              const SizedBox(height: 6),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () async {
                        final body = ctrl.text.trim();
                        if (body.isEmpty) {
                          showAppSnack(context, 'Enter text before saving a template.', isError: true);
                          return;
                        }
                        final name = await _promptSingleInput('Save as Template', 'Template Name');
                        if (name == null || name.trim().isEmpty) return;
                        try {
                          final res = await ApiClient.instance.postJson(
                            '/quotation-templates',
                            body: {'kind': kind, 'name': name.trim(), 'body': body},
                          );
                          if (res['template'] is Map) {
                            await _loadBuilderMeta(_leadId);
                            setSheetState(() {});
                            if (mounted) showAppSnack(context, 'Template saved.');
                          }
                        } catch (e) {
                          if (mounted) showAppSnack(context, e.toString(), isError: true);
                        }
                      },
                      icon: const Icon(Icons.bookmark_add_outlined, size: 17),
                      label: const Text('Save Current as Template'),
                    ),
                  ),
                ],
              ),
              if (savedForKind.isNotEmpty) ...[
                const SizedBox(height: 12),
                const Text('Saved Company Templates', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13)),
                ...savedForKind.map((tpl) => ListTile(
                      dense: true,
                      title: Text((tpl['name'] ?? '').toString(), style: const TextStyle(fontWeight: FontWeight.w700)),
                      subtitle: Text((tpl['body'] ?? '').toString(), maxLines: 2, overflow: TextOverflow.ellipsis),
                      trailing: IconButton(
                        icon: const Icon(Icons.delete_outline, color: RmColors.red, size: 18),
                        onPressed: () async {
                          try {
                            await ApiClient.instance.deleteJson('/quotation-templates/${tpl['id']}');
                            await _loadBuilderMeta(_leadId);
                            setSheetState(() {});
                          } catch (e) {
                            if (mounted) showAppSnack(context, e.toString(), isError: true);
                          }
                        },
                      ),
                      onTap: () {
                        Navigator.pop(ctx);
                        ctrl.text = (tpl['body'] ?? '').toString();
                        _onFormMutated();
                      },
                    )),
              ],
              const Divider(height: 20),
              const Text('Add Clauses from Catalog', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13)),
              const SizedBox(height: 4),
              ...catalogMap.entries.map((group) {
                final clauses = (group.value as List? ?? []).map((e) => e.toString()).toList();
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: 10, bottom: 4),
                      child: Text(group.key, style: const TextStyle(fontWeight: FontWeight.w700, color: RmColors.navy, fontSize: 12.5)),
                    ),
                    ...clauses.map((c) => ListTile(
                          dense: true,
                          contentPadding: EdgeInsets.zero,
                          title: Text(c, style: const TextStyle(fontSize: 13)),
                          trailing: const Icon(Icons.add, size: 18, color: RmColors.crimson),
                          onTap: () {
                            Navigator.pop(ctx);
                            final cur = ctrl.text.trim();
                            final nextIdx = cur.isEmpty ? 1 : cur.split('\n').where((l) => l.trim().isNotEmpty).length + 1;
                            ctrl.text = cur.isEmpty ? '$nextIdx. $c' : '$cur\n$nextIdx. $c';
                            _onFormMutated();
                          },
                        )),
                  ],
                );
              }),
            ],
          ),
        ),
      ),
    );
  }

  Future<String?> _promptSingleInput(String title, String label) async {
    final c = TextEditingController();
    final res = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: TextField(controller: c, decoration: InputDecoration(labelText: label), autofocus: true),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, c.text), child: const Text('Save')),
        ],
      ),
    );
    c.dispose();
    return res;
  }

  Future<void> _saveCurrentPocContact() async {
    final name = _pocNameCtrl.text.trim();
    if (name.isEmpty) {
      showAppSnack(context, 'Enter Engineer Name first.', isError: true);
      return;
    }
    try {
      final res = await ApiClient.instance.postJson('/quotation-contacts', body: {
        'name': name,
        'position': _pocPositionCtrl.text.trim(),
        'phone': _pocPhoneCtrl.text.trim(),
      });
      await _loadBuilderMeta(_leadId);
      if (mounted) {
        setState(() {
          if (res['contact'] is Map) {
            _selectedContactId = asInt(res['contact']['id']);
          }
        });
        showAppSnack(context, 'Point of contact saved.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _deleteSelectedPocContact() async {
    if (_selectedContactId == null) return;
    try {
      await ApiClient.instance.deleteJson('/quotation-contacts/$_selectedContactId');
      await _loadBuilderMeta(_leadId);
      if (mounted) {
        setState(() => _selectedContactId = null);
        showAppSnack(context, 'Saved contact deleted.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final termsCatalog = (_meta['terms_catalog'] is Map) ? Map<String, dynamic>.from(_meta['terms_catalog'] as Map) : <String, dynamic>{};
    final payCatalog = (_meta['payment_terms_catalog'] is Map) ? Map<String, dynamic>.from(_meta['payment_terms_catalog'] as Map) : <String, dynamic>{};

    var itemCounter = 0;

    return Scaffold(
      appBar: AppBar(
        title: Text(_isEdit ? (_hasQuoteNumber ? 'Edit $_quoteNumber' : 'Edit Draft Quotation') : 'New Quotation'),
        actions: [
          IconButton(
            tooltip: 'Preview PDF',
            icon: const Icon(Icons.picture_as_pdf_outlined),
            onPressed: _loading ? null : _openLivePreviewPdf,
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: RmColors.crimson))
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (_isEdit || _autoSavedLabel != null) ...[
                    Row(
                      children: [
                        StatusPill(
                          label: _quoteStatus == 'rejected' ? 'Revision Req.' : _quoteStatus.toUpperCase(),
                          tone: StatusPill.toneForStatus(_quoteStatus),
                        ),
                        const SizedBox(width: 8),
                        if (_autoSavedLabel != null)
                          Expanded(
                            child: Text(
                              _autoSavedLabel!,
                              style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted),
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                      ],
                    ),
                    const SizedBox(height: 10),
                  ],
                  if (_rejectionReason != null && _rejectionReason!.trim().isNotEmpty) ...[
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
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Revision Required: $_rejectionReason',
                              style: const TextStyle(color: RmColors.red, fontWeight: FontWeight.w600, fontSize: 13),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],

                  if (_isReadOnly) ...[
                    Container(
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: RmColors.blueSoft,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: RmColors.blue.withValues(alpha: 0.25)),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.lock_outline, color: RmColors.blue, size: 18),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              _quoteStatus == 'pending'
                                  ? 'Read-only — Submitted for approval. Editing is locked until Estimation reviews it.'
                                  : 'Read-only — ${_quoteStatus[0].toUpperCase()}${_quoteStatus.substring(1)} quotation.',
                              style: const TextStyle(color: RmColors.blue, fontWeight: FontWeight.w600, fontSize: 12.5),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],

                  // 1. Customer & Project
                  AbsorbPointer(
                    absorbing: _isReadOnly,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                  _sectionCard(
                    icon: Icons.business_outlined,
                    title: 'Customer & Project',
                    children: [
                      if (!_isEdit) ...[
                        const Text('Select Lead *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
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
                          onChanged: (v) async {
                            if (v == null) return;
                            setState(() => _leadId = v);
                            await _loadBuilderMeta(v, applyDefaults: true);
                            if (mounted) setState(() {});
                          },
                          validator: (v) => v == null ? 'Select a lead' : null,
                        ),
                        const SizedBox(height: 10),
                      ],
                      if (_leadInfo != null) ...[
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: RmColors.background,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${_leadInfo?['lead_number'] ?? ''} · ${_leadInfo?['company_name'] ?? ''}',
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${_leadInfo?['branch_name'] ?? _leadInfo?['branch']?['name'] ?? ''} · ${_leadInfo?['department_label'] ?? _leadInfo?['department'] ?? ''}',
                                style: const TextStyle(fontSize: 12, color: RmColors.textMuted),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                'Quote No: ${_hasQuoteNumber ? _quoteNumber : 'Generated when sent'}',
                                style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: RmColors.navy),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],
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
                                  _dateCtrl.text = DateFormat('yyyy-MM-dd').format(picked);
                                  _onFormMutated();
                                }
                              },
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: DropdownButtonFormField<int>(
                              initialValue: _validityOptions.contains(_validityDays) ? _validityDays : 30,
                              isExpanded: true,
                              decoration: const InputDecoration(labelText: 'Validity'),
                              items: _validityOptions
                                  .map((d) => DropdownMenuItem<int>(value: d, child: Text('$d days')))
                                  .toList(),
                              onChanged: (v) {
                                if (v != null) {
                                  _validityDays = v;
                                  _onFormMutated();
                                }
                              },
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      DropdownButtonFormField<String>(
                        initialValue: _outputType,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Output Mode *'),
                        items: const [
                          DropdownMenuItem(value: 'tax', child: Text('Quote with Total + Tax (5%)')),
                          DropdownMenuItem(value: 'notax', child: Text('Quote with Total without Tax')),
                          DropdownMenuItem(value: 'tech', child: Text('Technical Quote (No Pricing)')),
                        ],
                        onChanged: (v) {
                          if (v != null) {
                            _outputType = v;
                            _onFormMutated();
                          }
                        },
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _clientCompanyCtrl,
                        decoration: const InputDecoration(labelText: 'Company Name (client)'),
                        onChanged: (_) => _onFormMutated(),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String?>(
                        initialValue: _clientAddressOptions.contains(_clientAddress) ? _clientAddress : null,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Address'),
                        items: [
                          const DropdownMenuItem<String?>(value: null, child: Text('Select Address')),
                          ..._clientAddressOptions.map((addr) => DropdownMenuItem<String?>(
                                value: addr,
                                child: Text(addr, overflow: TextOverflow.ellipsis),
                              )),
                        ],
                        onChanged: _isReadOnly
                            ? null
                            : (v) {
                                _clientAddress = v;
                                _onFormMutated();
                              },
                      ),
                      const SizedBox(height: 10),
                      TextFormField(
                        controller: _prNumberCtrl,
                        decoration: const InputDecoration(labelText: 'PR Number'),
                        onChanged: (_) => _onFormMutated(),
                      ),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: TextFormField(
                              controller: _siteVisitedByCtrl,
                              decoration: InputDecoration(
                                labelText: 'Site Visited By',
                                suffixIcon: _engineers.isNotEmpty
                                    ? PopupMenuButton<String>(
                                        icon: const Icon(Icons.arrow_drop_down),
                                        onSelected: (name) {
                                          _siteVisitedByCtrl.text = name;
                                          _onFormMutated();
                                        },
                                        itemBuilder: (_) => _engineers
                                            .map((e) => PopupMenuItem<String>(
                                                  value: (e['name'] ?? '').toString(),
                                                  child: Text((e['name'] ?? '').toString()),
                                                ))
                                            .toList(),
                                      )
                                    : null,
                              ),
                              onChanged: (_) => _onFormMutated(),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      TextFormField(
                        controller: _projectTitleCtrl,
                        decoration: InputDecoration(
                          labelText: _quoteType == 'simple' ? 'Subject *' : 'Project Name *',
                        ),
                        validator: (v) => (v == null || v.trim().isEmpty) ? 'Project Name / Subject is required' : null,
                        onChanged: (_) => _onFormMutated(),
                      ),
                    ],
                  ),

                  const SizedBox(height: 14),

                  // 2. Quotation Type
                  _sectionCard(
                    icon: Icons.grid_view_outlined,
                    title: 'Quotation Type',
                    children: [
                      _quoteTypeTile(
                        'simple',
                        'Simple Quotation',
                        'One or a few items, each photo shown in a REFERENCE row.',
                      ),
                      const SizedBox(height: 8),
                      _quoteTypeTile(
                        'multiple',
                        'Multiple Items Quotation',
                        'Several items, each with its own description and photos.',
                      ),
                      const SizedBox(height: 8),
                      _quoteTypeTile(
                        'section',
                        'Section-Based Detailed',
                        'Items grouped under headings (PRELIMINARIES, SCOPE OF WORK...), with subtotals.',
                      ),
                    ],
                  ),

                  const SizedBox(height: 18),

                  // 3. Line Items & Sections
                  const SectionHeader(title: 'Line Items'),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: _openCatalogSheet,
                          icon: const Icon(Icons.menu_book_outlined, size: 15),
                          label: const Text('Catalog', overflow: TextOverflow.ellipsis),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 10),
                            visualDensity: VisualDensity.compact,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: _openSectionPresetsSheet,
                          icon: const Icon(Icons.view_agenda_outlined, size: 15, color: RmColors.crimson),
                          label: const Text('Section', style: TextStyle(color: RmColors.crimson), overflow: TextOverflow.ellipsis),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 10),
                            side: const BorderSide(color: RmColors.crimsonSoft),
                            visualDensity: VisualDensity.compact,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: FilledButton.tonalIcon(
                          onPressed: () => _addLineItemRow(),
                          icon: const Icon(Icons.add, size: 16),
                          label: const Text('Item', overflow: TextOverflow.ellipsis),
                          style: FilledButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 10),
                            visualDensity: VisualDensity.compact,
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),

                  ..._items.asMap().entries.map((entry) {
                    final idx = entry.key;
                    final item = entry.value;
                    if (item.type == 'section') {
                      return _buildSectionCard(idx, item);
                    }
                    if (item.type == 'subdesc') {
                      return _buildSubDescCard(idx, item);
                    }
                    itemCounter++;
                    return _buildLineItemCard(idx, itemCounter, item);
                  }),

                  const SizedBox(height: 12),

                  // 4. Technical Description, Clauses & Internal Notes
                  _sectionCard(
                    icon: Icons.description_outlined,
                    title: 'Scope, Terms & Notes',
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Expanded(
                            child: Text(
                              'Technical Description & Scope of Work',
                              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                            ),
                          ),
                          TextButton.icon(
                            onPressed: _openTechScopeCatalogSheet,
                            icon: const Icon(Icons.menu_book_outlined, size: 15),
                            label: const Text('Catalog'),
                          ),
                        ],
                      ),
                      TextFormField(
                        controller: _techDescCtrl,
                        maxLines: 3,
                        decoration: const InputDecoration(
                          hintText: 'Method statement, execution timeline, materials grade...',
                        ),
                        onChanged: (_) => _onFormMutated(),
                      ),
                      const SizedBox(height: 12),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Expanded(
                            child: Text('Terms & Conditions', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                          ),
                          TextButton.icon(
                            onPressed: () => _openClauseSheet(
                              kind: 'terms',
                              title: 'Terms & Conditions',
                              ctrl: _termsCtrl,
                              defaultBody: (_meta['default_terms'] ?? '').toString(),
                              catalogMap: termsCatalog,
                            ),
                            icon: const Icon(Icons.menu_book_outlined, size: 15),
                            label: const Text('Catalog & Templates'),
                          ),
                        ],
                      ),
                      TextFormField(
                        controller: _termsCtrl,
                        maxLines: 4,
                        decoration: const InputDecoration(hintText: 'One condition per line...'),
                        onChanged: (_) => _onFormMutated(),
                      ),
                      const SizedBox(height: 12),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Expanded(
                            child: Text('Payment Terms', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                          ),
                          TextButton.icon(
                            onPressed: () => _openClauseSheet(
                              kind: 'payment',
                              title: 'Payment Terms',
                              ctrl: _paymentTermsCtrl,
                              defaultBody: (_meta['default_payment_terms'] ?? '').toString(),
                              catalogMap: payCatalog,
                            ),
                            icon: const Icon(Icons.menu_book_outlined, size: 15),
                            label: const Text('Catalog & Templates'),
                          ),
                        ],
                      ),
                      TextFormField(
                        controller: _paymentTermsCtrl,
                        maxLines: 3,
                        decoration: const InputDecoration(hintText: 'One payment term per line...'),
                        onChanged: (_) => _onFormMutated(),
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _internalNotesCtrl,
                        maxLines: 2,
                        decoration: const InputDecoration(
                          labelText: 'Internal Notes (Not printed on client quotation)',
                        ),
                        onChanged: (_) => _onFormMutated(),
                      ),
                    ],
                  ),

                  const SizedBox(height: 14),

                  // 5. Point of Contact
                  _sectionCard(
                    icon: Icons.contact_phone_outlined,
                    title: 'Point of Contact',
                    trailing: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        if (_selectedContactId != null)
                          IconButton(
                            tooltip: 'Delete saved contact',
                            icon: const Icon(Icons.delete_outline, color: RmColors.red, size: 19),
                            onPressed: _deleteSelectedPocContact,
                          ),
                        TextButton.icon(
                          onPressed: _saveCurrentPocContact,
                          icon: const Icon(Icons.bookmark_add_outlined, size: 16),
                          label: const Text('Save'),
                        ),
                      ],
                    ),
                    children: [
                      if (_contacts.isNotEmpty) ...[
                        DropdownButtonFormField<int>(
                          initialValue: _contacts.any((c) => asInt(c['id']) == _selectedContactId) ? _selectedContactId : null,
                          isExpanded: true,
                          decoration: const InputDecoration(labelText: 'Saved Contacts'),
                          items: _contacts
                              .map((c) => DropdownMenuItem<int>(
                                    value: asInt(c['id']),
                                    child: Text('${c['name']} (${c['position'] ?? 'Contact'})'),
                                  ))
                              .toList(),
                          onChanged: (v) {
                            setState(() {
                              _selectedContactId = v;
                              final found = _contacts.where((c) => asInt(c['id']) == v).firstOrNull;
                              if (found != null) {
                                _pocNameCtrl.text = (found['name'] ?? '').toString();
                                _pocPositionCtrl.text = (found['position'] ?? '').toString();
                                _pocPhoneCtrl.text = (found['phone'] ?? '').toString();
                              }
                            });
                            _onFormMutated();
                          },
                        ),
                        const SizedBox(height: 10),
                      ],
                      TextFormField(
                        controller: _pocNameCtrl,
                        decoration: const InputDecoration(labelText: 'Engineer Name'),
                        onChanged: (_) => _onFormMutated(),
                      ),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: TextFormField(
                              controller: _pocPositionCtrl,
                              decoration: const InputDecoration(labelText: 'Position'),
                              onChanged: (_) => _onFormMutated(),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: TextFormField(
                              controller: _pocPhoneCtrl,
                              keyboardType: TextInputType.phone,
                              decoration: const InputDecoration(labelText: 'Contact Number'),
                              onChanged: (_) => _onFormMutated(),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),

                  const SizedBox(height: 14),

                  // 6. Attachments
                  _sectionCard(
                    icon: Icons.attach_file,
                    title: 'Attachments',
                    trailing: TextButton.icon(
                      onPressed: _uploadingAttachment ? null : _pickAndUploadAttachments,
                      icon: _uploadingAttachment
                          ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
                          : const Icon(Icons.upload_file_outlined, size: 17),
                      label: const Text('Add Files'),
                    ),
                    children: [
                      if (_attachments.isEmpty)
                        const Text('No attachments added.', style: TextStyle(fontSize: 12.5, color: RmColors.textMuted))
                      else
                        ..._attachments.asMap().entries.map((e) {
                          final i = e.key;
                          final att = e.value;
                          final bytes = asInt(att['size'], 0);
                          final sizeLabel = bytes >= 1048576
                              ? '${(bytes / 1048576).toStringAsFixed(1)} MB'
                              : '${(bytes / 1024).ceil().clamp(1, 999999)} KB';
                          return ListTile(
                            dense: true,
                            contentPadding: EdgeInsets.zero,
                            leading: const Icon(Icons.insert_drive_file_outlined, color: RmColors.navy),
                            title: Text((att['name'] ?? 'file').toString(), overflow: TextOverflow.ellipsis),
                            subtitle: Text(sizeLabel, style: const TextStyle(fontSize: 11.5)),
                            trailing: IconButton(
                              icon: const Icon(Icons.close, color: RmColors.red, size: 18),
                              onPressed: () {
                                setState(() => _attachments.removeAt(i));
                                _onFormMutated();
                              },
                            ),
                          );
                        }),
                    ],
                  ),

                  const SizedBox(height: 14),

                  // 7. Summary Card
                  _sectionCard(
                    icon: Icons.calculate_outlined,
                    title: 'Summary',
                    children: [
                      if (_outputType == 'tech')
                        Container(
                          width: double.infinity,
                          margin: const EdgeInsets.only(bottom: 10),
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: RmColors.background,
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: const Text(
                            'Technical Quote mode: pricing columns and totals are hidden on the generated PDF.',
                            style: TextStyle(fontSize: 12, color: RmColors.textMuted, fontWeight: FontWeight.w600),
                          ),
                        ),
                      _sumRow('Subtotal', formatAed(_subtotal)),
                      const SizedBox(height: 8),
                      Row(
                        children: [
                          const Expanded(child: Text('Discount', style: TextStyle(color: RmColors.textMuted))),
                          SizedBox(
                            width: 96,
                            child: TextFormField(
                              controller: _discountValCtrl,
                              keyboardType: const TextInputType.numberWithOptions(decimal: true),
                              decoration: const InputDecoration(isDense: true, hintText: '0'),
                              onChanged: (_) => _onFormMutated(),
                            ),
                          ),
                          const SizedBox(width: 8),
                          SizedBox(
                            width: 78,
                            child: DropdownButtonFormField<String>(
                              initialValue: _discountType,
                              isExpanded: true,
                              decoration: const InputDecoration(isDense: true),
                              items: const [
                                DropdownMenuItem(value: 'amt', child: Text('AED')),
                                DropdownMenuItem(value: 'pct', child: Text('%')),
                              ],
                              onChanged: (v) {
                                if (v != null) {
                                  _discountType = v;
                                  _onFormMutated();
                                }
                              },
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      _sumRow('Discount amount', formatAed(_discountAmount)),
                      _sumRow('Taxable amount', formatAed(_taxable)),
                      const SizedBox(height: 6),
                      Row(
                        children: [
                          const Expanded(child: Text('VAT Rate (%)', style: TextStyle(color: RmColors.textMuted))),
                          SizedBox(
                            width: 88,
                            child: TextFormField(
                              controller: _vatPercentCtrl,
                              keyboardType: const TextInputType.numberWithOptions(decimal: true),
                              decoration: const InputDecoration(isDense: true, suffixText: '%'),
                              onChanged: (_) => _onFormMutated(),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      _sumRow('VAT amount', formatAed(_vatAmount)),
                      const Divider(),
                      _sumRow('Grand Total', formatAed(_grandTotal), highlight: true),
                    ],
                  ),
                      ],
                    ),
                  ),

                  const SizedBox(height: 16),

                  if (!_isReadOnly)
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: _saving ? null : () => _save(submitForApproval: false),
                            child: Text(_quoteStatus == 'pending' ? 'Save Changes' : 'Save Draft'),
                          ),
                        ),
                        if (_quoteStatus != 'pending' && (_canDirectApprove || widget.auth.can('quotes.submit'))) ...[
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
                                  : Text(
                                      _canApproveAndSend
                                          ? 'Approve & Send'
                                          : (_canDirectApprove ? 'Approve Quotation' : 'Submit for Approval'),
                                    ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  const SizedBox(height: 24),
                ],
              ),
            ),
    );
  }

  Widget _quoteTypeTile(String value, String title, String subtitle) {
    final selected = _quoteType == value;
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: () {
        _quoteType = value;
        _onFormMutated();
      },
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(12),
          color: selected ? RmColors.crimsonSoft.withValues(alpha: 0.35) : Colors.white,
          border: Border.all(color: selected ? RmColors.crimson : const Color(0xFFE2E8F0), width: selected ? 1.5 : 1),
        ),
        child: Row(
          children: [
            Icon(
              selected ? Icons.radio_button_checked : Icons.radio_button_off,
              color: selected ? RmColors.crimson : RmColors.textMuted,
              size: 20,
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: TextStyle(fontWeight: FontWeight.w700, color: selected ? RmColors.crimson : RmColors.text)),
                  const SizedBox(height: 2),
                  Text(subtitle, style: const TextStyle(fontSize: 12, color: RmColors.textMuted)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildSectionCard(int idx, _QuoteItemDraft item) {
    return Card(
      key: ValueKey(item),
      margin: const EdgeInsets.only(bottom: 10),
      color: const Color(0xFFFFF5F6),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: const BorderSide(color: Color(0xFFF1C9D3)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Row(
              children: [
                const Icon(Icons.view_agenda_outlined, size: 17, color: RmColors.crimson),
                const SizedBox(width: 6),
                const Text('SECTION HEADING', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12, color: RmColors.crimson)),
                const Spacer(),
                _reorderActions(idx),
              ],
            ),
            const SizedBox(height: 6),
            TextFormField(
              controller: item.descCtrl,
              textCapitalization: TextCapitalization.characters,
              style: const TextStyle(fontWeight: FontWeight.w700, color: RmColors.crimson),
              decoration: const InputDecoration(
                labelText: 'Section Title',
                hintText: 'e.g. PRELIMINARIES',
              ),
              onChanged: (_) => _onFormMutated(),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildSubDescCard(int idx, _QuoteItemDraft item) {
    return Card(
      key: ValueKey(item),
      margin: const EdgeInsets.only(left: 18, bottom: 10),
      color: const Color(0xFFF8FAFC),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.subdirectory_arrow_right, size: 17, color: RmColors.textMuted),
                const SizedBox(width: 6),
                const Text('Sub-description', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5, color: RmColors.textMuted)),
                const Spacer(),
                _reorderActions(idx),
              ],
            ),
            _richToolbar(item.descCtrl),
            TextFormField(
              controller: item.descCtrl,
              maxLines: 2,
              decoration: const InputDecoration(labelText: 'Sub-description text'),
              onChanged: (_) => _onFormMutated(),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildLineItemCard(int idx, int displayNo, _QuoteItemDraft item) {
    final rowKindValue = item.type == 'note' ? 'note' : item.pricing;
    final isNote = rowKindValue == 'note';
    final isUnpriced = rowKindValue != 'priced';

    return Card(
      key: ValueKey(item),
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Text('Item #$displayNo', style: const TextStyle(fontWeight: FontWeight.w800)),
                const Spacer(),
                _reorderActions(idx),
              ],
            ),
            _richToolbar(item.descCtrl),
            TextFormField(
              controller: item.descCtrl,
              maxLines: 3,
              minLines: 1,
              decoration: const InputDecoration(labelText: 'Description *', hintText: 'Item specifications & scope'),
              onChanged: (_) => _onFormMutated(),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: DropdownButtonFormField<String>(
                    initialValue: rowKindValue,
                    isExpanded: true,
                    decoration: const InputDecoration(isDense: true, labelText: 'Row Type'),
                    items: const [
                      DropdownMenuItem(value: 'priced', child: Text('Priced item')),
                      DropdownMenuItem(value: 'included', child: Text('Included')),
                      DropdownMenuItem(value: 'excluded', child: Text('Excluded')),
                      DropdownMenuItem(value: 'note', child: Text('Description only')),
                    ],
                    onChanged: (v) {
                      if (v == null) return;
                      setState(() {
                        if (v == 'note') {
                          item.type = 'note';
                          item.pricing = 'priced';
                          item.hidePricing = false;
                          item.manualAmount = false;
                        } else {
                          item.type = 'item';
                          item.pricing = v;
                          if (v == 'priced') item.hidePricing = false;
                        }
                      });
                      _onFormMutated();
                    },
                  ),
                ),
                const SizedBox(width: 8),
                TextButton.icon(
                  onPressed: () => _addSubDescAfter(idx),
                  icon: const Icon(Icons.subdirectory_arrow_right, size: 16),
                  label: const Text('+ Sub-desc'),
                ),
              ],
            ),
            if (rowKindValue == 'included' || rowKindValue == 'excluded')
              CheckboxListTile(
                dense: true,
                contentPadding: EdgeInsets.zero,
                value: item.hidePricing,
                title: const Text('Hide qty / rate (print single status cell)', style: TextStyle(fontSize: 12.5)),
                onChanged: (v) {
                  setState(() => item.hidePricing = v ?? false);
                  _onFormMutated();
                },
              ),
            if (!isNote) ...[
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    flex: 3,
                    child: TextFormField(
                      controller: item.qtyCtrl,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: const InputDecoration(isDense: true, labelText: 'Qty'),
                      onChanged: (_) => _onFormMutated(),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    flex: 4,
                    child: TextFormField(
                      controller: item.unitCtrl,
                      decoration: InputDecoration(
                        isDense: true,
                        labelText: 'Unit',
                        suffixIcon: PopupMenuButton<String>(
                          icon: const Icon(Icons.arrow_drop_down, size: 18),
                          onSelected: (u) {
                            item.unitCtrl.text = u;
                            _onFormMutated();
                          },
                          itemBuilder: (_) => _unitOptions
                              .map((u) => PopupMenuItem<String>(value: u, child: Text(u)))
                              .toList(),
                        ),
                      ),
                      onChanged: (_) => _onFormMutated(),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    flex: 4,
                    child: TextFormField(
                      controller: item.priceCtrl,
                      enabled: !isUnpriced,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: const InputDecoration(isDense: true, labelText: 'Rate'),
                      onChanged: (_) => _onFormMutated(),
                    ),
                  ),
                ],
              ),
            ],
            const SizedBox(height: 8),
            // Line Photos (max 3) + captions
            Row(
              children: [
                TextButton.icon(
                  onPressed: item.photos.length >= 3 ? null : () => _pickLinePhoto(idx),
                  icon: const Icon(Icons.add_a_photo_outlined, size: 16),
                  label: Text('Photos (${item.photos.length}/3)'),
                  style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
                ),
                const Spacer(),
                if (!isUnpriced && _canOverrideAmount)
                  TextButton(
                    onPressed: () {
                      setState(() {
                        item.manualAmount = !item.manualAmount;
                        if (item.manualAmount && item.amountCtrl.text.trim().isEmpty) {
                          item.amountCtrl.text = item.computedTotal.toStringAsFixed(2);
                        }
                      });
                      _onFormMutated();
                    },
                    child: Text(item.manualAmount ? 'Use Qty×Rate' : 'Override Amt', style: const TextStyle(fontSize: 12)),
                  ),
                Text(
                  isNote
                      ? 'Note'
                      : (isUnpriced ? rowKindValue.toUpperCase() : formatAed(item.total)),
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13, color: RmColors.navy),
                ),
              ],
            ),
            if (!isUnpriced && item.manualAmount) ...[
              const SizedBox(height: 6),
              TextFormField(
                controller: item.amountCtrl,
                enabled: _canOverrideAmount,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(
                  isDense: true,
                  labelText: 'Manual Amount Override (AED)',
                ),
                onChanged: (_) => _onFormMutated(),
              ),
            ],
            if (item.photos.isNotEmpty) ...[
              const SizedBox(height: 8),
              ...item.photos.asMap().entries.map((pe) {
                final pIdx = pe.key;
                final pPath = pe.value;
                return Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Row(
                    children: [
                      ClipRRect(
                        borderRadius: BorderRadius.circular(8),
                        child: Image.network(
                          ApiClient.instance.resolvePublicUrl('storage/$pPath'),
                          width: 48,
                          height: 48,
                          fit: BoxFit.cover,
                          errorBuilder: (_, _, _) => Container(
                            width: 48,
                            height: 48,
                            color: RmColors.background,
                            child: const Icon(Icons.image_outlined, size: 20),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextFormField(
                          controller: item.captionCtrls[pIdx],
                          decoration: const InputDecoration(
                            isDense: true,
                            hintText: 'Photo caption (optional)',
                          ),
                          onChanged: (_) => _onFormMutated(),
                        ),
                      ),
                      IconButton(
                        icon: const Icon(Icons.close, color: RmColors.red, size: 18),
                        onPressed: () {
                          setState(() => item.removePhotoAt(pIdx));
                          _onFormMutated();
                        },
                      ),
                    ],
                  ),
                );
              }),
            ],
          ],
        ),
      ),
    );
  }

  Widget _richToolbar(RichTextEditingController ctrl) {
    return ListenableBuilder(
      listenable: ctrl,
      builder: (context, _) {
        final active = ctrl.activeStyle;
        final boldActive = active.bold;
        final foreColor = active.color ?? _activeForeColor;
        final bgColor = active.bgColor ?? _activeHiliteColor;

        return Wrap(
          spacing: 4,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Container(
              height: 32,
              decoration: BoxDecoration(
                color: boldActive ? RmColors.crimsonSoft : Colors.white,
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: boldActive ? RmColors.crimson : const Color(0xFFE2E8F0)),
              ),
              child: IconButton(
                tooltip: 'Bold',
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints.tightFor(width: 34, height: 32),
                icon: Icon(Icons.format_bold, size: 17, color: boldActive ? RmColors.crimson : RmColors.text),
                onPressed: () {
                  ctrl.toggleBold();
                  _onFormMutated();
                },
              ),
            ),
            _colorSplitButton(
              tooltipApply: 'Apply text color',
              tooltipPick: 'Choose text color',
              color: foreColor,
              isHighlight: false,
              onApply: () {
                ctrl.applyColor(_activeForeColor, isBackground: false);
                _onFormMutated();
              },
              onPick: () => _chooseAndApplyColor(ctrl, isHighlight: false),
            ),
            _colorSplitButton(
              tooltipApply: 'Apply highlight color',
              tooltipPick: 'Choose background color',
              color: bgColor,
              isHighlight: true,
              onApply: () {
                ctrl.applyColor(_activeHiliteColor, isBackground: true);
                _onFormMutated();
              },
              onPick: () => _chooseAndApplyColor(ctrl, isHighlight: true),
            ),
            IconButton(
              tooltip: 'Bullet list',
              visualDensity: VisualDensity.compact,
              icon: const Icon(Icons.format_list_bulleted, size: 17),
              onPressed: () {
                ctrl.toggleList(ordered: false);
                _onFormMutated();
              },
            ),
            IconButton(
              tooltip: 'Numbered list',
              visualDensity: VisualDensity.compact,
              icon: const Icon(Icons.format_list_numbered, size: 17),
              onPressed: () {
                ctrl.toggleList(ordered: true);
                _onFormMutated();
              },
            ),
            IconButton(
              tooltip: 'Clear formatting',
              visualDensity: VisualDensity.compact,
              icon: const Icon(Icons.format_clear, size: 17),
              onPressed: () {
                ctrl.clearFormatting();
                _onFormMutated();
              },
            ),
          ],
        );
      },
    );
  }

  Widget _colorSplitButton({
    required String tooltipApply,
    required String tooltipPick,
    required Color color,
    required bool isHighlight,
    required VoidCallback onApply,
    required VoidCallback onPick,
  }) {
    return Container(
      height: 32,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Tooltip(
            message: tooltipApply,
            child: InkWell(
              onTap: onApply,
              borderRadius: const BorderRadius.horizontal(left: Radius.circular(7)),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                child: isHighlight
                    ? Container(
                        padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                        decoration: BoxDecoration(
                          color: color,
                          borderRadius: BorderRadius.circular(4),
                        ),
                        child: Text(
                          'A',
                          style: TextStyle(
                            fontWeight: FontWeight.w800,
                            fontSize: 13,
                            color: color.computeLuminance() > 0.5 ? RmColors.text : Colors.white,
                          ),
                        ),
                      )
                    : Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          const Text('A', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13, height: 1.05)),
                          const SizedBox(height: 2),
                          Container(width: 14, height: 3, color: color),
                        ],
                      ),
              ),
            ),
          ),
          Container(width: 1, height: 20, color: const Color(0xFFE2E8F0)),
          Tooltip(
            message: tooltipPick,
            child: InkWell(
              onTap: onPick,
              borderRadius: const BorderRadius.horizontal(right: Radius.circular(7)),
              child: const Padding(
                padding: EdgeInsets.symmetric(horizontal: 5, vertical: 6),
                child: Icon(Icons.arrow_drop_down, size: 17, color: RmColors.textMuted),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _reorderActions(int idx) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        IconButton(
          tooltip: 'Move up',
          visualDensity: VisualDensity.compact,
          icon: const Icon(Icons.arrow_upward, size: 18),
          onPressed: idx > 0 ? () => _moveItem(idx, -1) : null,
        ),
        IconButton(
          tooltip: 'Move down',
          visualDensity: VisualDensity.compact,
          icon: const Icon(Icons.arrow_downward, size: 18),
          onPressed: idx < _items.length - 1 ? () => _moveItem(idx, 1) : null,
        ),
        if (_items.length > 1)
          IconButton(
            tooltip: 'Remove row',
            visualDensity: VisualDensity.compact,
            icon: const Icon(Icons.delete_outline, color: RmColors.red, size: 19),
            onPressed: () => _removeItem(idx),
          ),
      ],
    );
  }

  Widget _sectionCard({
    required IconData icon,
    required String title,
    Widget? trailing,
    required List<Widget> children,
  }) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, size: 18, color: RmColors.crimson),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(title, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
                ),
                ?trailing,
              ],
            ),
            const Divider(height: 18),
            ...children,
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

class _RichColorPickerDialog extends StatefulWidget {
  const _RichColorPickerDialog({
    required this.title,
    required this.initialColor,
  });

  final String title;
  final Color initialColor;

  @override
  State<_RichColorPickerDialog> createState() => _RichColorPickerDialogState();
}

class _RichColorPickerDialogState extends State<_RichColorPickerDialog> {
  static const List<Color> _presets = [
    Color(0xFFC00000),
    Color(0xFF111827),
    Color(0xFF1E3A8A),
    Color(0xFF2563EB),
    Color(0xFF15803D),
    Color(0xFFD97706),
    Color(0xFFFFF59D),
    Color(0xFF7C3AED),
    Color(0xFF64748B),
    Color(0xFFFFFFFF),
  ];

  late HSVColor _hsv;
  late TextEditingController _rCtrl;
  late TextEditingController _gCtrl;
  late TextEditingController _bCtrl;

  @override
  void initState() {
    super.initState();
    _hsv = HSVColor.fromColor(widget.initialColor);
    final c = _hsv.toColor();
    _rCtrl = TextEditingController(text: _chan(c.r).toString());
    _gCtrl = TextEditingController(text: _chan(c.g).toString());
    _bCtrl = TextEditingController(text: _chan(c.b).toString());
  }

  @override
  void dispose() {
    _rCtrl.dispose();
    _gCtrl.dispose();
    _bCtrl.dispose();
    super.dispose();
  }

  int _chan(double unit) => (unit * 255).round().clamp(0, 255);

  void _syncRgbInputs() {
    final c = _hsv.toColor();
    _rCtrl.text = _chan(c.r).toString();
    _gCtrl.text = _chan(c.g).toString();
    _bCtrl.text = _chan(c.b).toString();
  }

  void _onRgbEdited() {
    final r = (int.tryParse(_rCtrl.text.trim()) ?? 0).clamp(0, 255);
    final g = (int.tryParse(_gCtrl.text.trim()) ?? 0).clamp(0, 255);
    final b = (int.tryParse(_bCtrl.text.trim()) ?? 0).clamp(0, 255);
    setState(() {
      _hsv = HSVColor.fromColor(Color.fromARGB(255, r, g, b));
    });
  }

  void _selectColor(Color c) {
    setState(() {
      _hsv = HSVColor.fromColor(c);
      _syncRgbInputs();
    });
  }

  void _updateSvFromOffset(Offset local, Size size) {
    final s = (local.dx / size.width).clamp(0.0, 1.0);
    final v = 1.0 - (local.dy / size.height).clamp(0.0, 1.0);
    setState(() {
      _hsv = _hsv.withSaturation(s).withValue(v);
      _syncRgbInputs();
    });
  }

  @override
  Widget build(BuildContext context) {
    final current = _hsv.toColor();
    final hueColor = HSVColor.fromAHSV(1.0, _hsv.hue, 1.0, 1.0).toColor();
    final hex = RichTextEditingController.colorToHex(current);

    return AlertDialog(
      title: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(widget.title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
          Text(hex, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: RmColors.textMuted)),
        ],
      ),
      content: SingleChildScrollView(
        child: SizedBox(
          width: 280,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              // 2D Saturation / Value spectrum
              LayoutBuilder(
                builder: (context, constraints) {
                  final size = Size(constraints.maxWidth, 160);
                  final dx = (_hsv.saturation * size.width).clamp(0.0, size.width);
                  final dy = ((1.0 - _hsv.value) * size.height).clamp(0.0, size.height);
                  return GestureDetector(
                    onPanDown: (d) => _updateSvFromOffset(d.localPosition, size),
                    onPanUpdate: (d) => _updateSvFromOffset(d.localPosition, size),
                    child: SizedBox(
                      width: size.width,
                      height: size.height,
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(10),
                        child: Stack(
                          children: [
                            Container(color: hueColor),
                            Container(
                              decoration: const BoxDecoration(
                                gradient: LinearGradient(
                                  colors: [Colors.white, Color(0x00FFFFFF)],
                                  begin: Alignment.centerLeft,
                                  end: Alignment.centerRight,
                                ),
                              ),
                            ),
                            Container(
                              decoration: const BoxDecoration(
                                gradient: LinearGradient(
                                  colors: [Color(0x00000000), Colors.black],
                                  begin: Alignment.topCenter,
                                  end: Alignment.bottomCenter,
                                ),
                              ),
                            ),
                            Positioned(
                              left: dx - 8,
                              top: dy - 8,
                              child: Container(
                                width: 16,
                                height: 16,
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  color: current,
                                  border: Border.all(color: Colors.white, width: 2),
                                  boxShadow: const [BoxShadow(color: Colors.black45, blurRadius: 3)],
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                },
              ),
              const SizedBox(height: 12),
              // Live preview swatch + Rainbow Hue slider
              Row(
                children: [
                  Container(
                    width: 34,
                    height: 34,
                    decoration: BoxDecoration(
                      color: current,
                      shape: BoxShape.circle,
                      border: Border.all(color: const Color(0xFFCBD5E1)),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: LayoutBuilder(
                      builder: (context, constraints) {
                        final barWidth = constraints.maxWidth;
                        void pickHue(double dx) {
                          final hue = ((dx / barWidth).clamp(0.0, 1.0)) * 360.0;
                          setState(() {
                            _hsv = _hsv.withHue(hue);
                            _syncRgbInputs();
                          });
                        }

                        final thumbLeft = ((_hsv.hue / 360.0) * barWidth).clamp(0.0, barWidth);
                        return GestureDetector(
                          onPanDown: (d) => pickHue(d.localPosition.dx),
                          onPanUpdate: (d) => pickHue(d.localPosition.dx),
                          child: SizedBox(
                            height: 24,
                            child: Stack(
                              alignment: Alignment.centerLeft,
                              children: [
                                Container(
                                  height: 14,
                                  decoration: BoxDecoration(
                                    borderRadius: BorderRadius.circular(999),
                                    gradient: const LinearGradient(
                                      colors: [
                                        Color(0xFFFF0000),
                                        Color(0xFFFFFF00),
                                        Color(0xFF00FF00),
                                        Color(0xFF00FFFF),
                                        Color(0xFF0000FF),
                                        Color(0xFFFF00FF),
                                        Color(0xFFFF0000),
                                      ],
                                    ),
                                  ),
                                ),
                                Positioned(
                                  left: (thumbLeft - 9).clamp(0.0, (barWidth - 18).clamp(0.0, barWidth)),
                                  child: Container(
                                    width: 18,
                                    height: 18,
                                    decoration: BoxDecoration(
                                      shape: BoxShape.circle,
                                      color: hueColor,
                                      border: Border.all(color: Colors.white, width: 2.5),
                                      boxShadow: const [BoxShadow(color: Colors.black38, blurRadius: 3)],
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              // R G B inputs
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: _rCtrl,
                      keyboardType: TextInputType.number,
                      textAlign: TextAlign.center,
                      decoration: const InputDecoration(isDense: true, labelText: 'R'),
                      onChanged: (_) => _onRgbEdited(),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: TextField(
                      controller: _gCtrl,
                      keyboardType: TextInputType.number,
                      textAlign: TextAlign.center,
                      decoration: const InputDecoration(isDense: true, labelText: 'G'),
                      onChanged: (_) => _onRgbEdited(),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: TextField(
                      controller: _bCtrl,
                      keyboardType: TextInputType.number,
                      textAlign: TextAlign.center,
                      decoration: const InputDecoration(isDense: true, labelText: 'B'),
                      onChanged: (_) => _onRgbEdited(),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              // Preset swatches
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: _presets.map((c) {
                  final active = RichTextEditingController.colorToHex(c) == hex;
                  return InkWell(
                    onTap: () => _selectColor(c),
                    borderRadius: BorderRadius.circular(999),
                    child: Container(
                      width: 24,
                      height: 24,
                      decoration: BoxDecoration(
                        color: c,
                        shape: BoxShape.circle,
                        border: Border.all(
                          color: active ? RmColors.crimson : const Color(0xFFCBD5E1),
                          width: active ? 2.5 : 1,
                        ),
                      ),
                    ),
                  );
                }).toList(),
              ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
        ElevatedButton(onPressed: () => Navigator.pop(context, current), child: const Text('Apply Color')),
      ],
    );
  }
}
