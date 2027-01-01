import 'dart:convert';
import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../core/ocr_helper.dart';
import '../widgets/richmount_components.dart';

/// Expense types, same values and order as App\Support\ExpenseCategory on the server.
const expenseCategoryLabels = <String, String>{
  'purchase': 'Purchase (Materials / Tools / Site Fuel / Rental)',
  'asset_purchase': 'Asset Purchase (FA & Equipments)',
  'asset_purchase_vehicle': 'Asset Purchase (Vehicle)',
  'transport': 'Delivery & Transportation Expense',
  'travelling': 'Travelling Expense',
  'fuel': 'Vehicle Fuel Expense',
  'meals': 'Food & Refreshment Expense',
  'parking': 'Vehicle Parking Expense',
  'permits': 'Permit & Gate Pass Expense',
  'wages': 'Wages (Outside Labour)',
  'housekeeping': 'Housekeeping Expense',
  'digital_it': 'Digital & IT Service Expense',
  'other': 'Other Miscellaneous Expense',
};

const expenseTravelModes = <String, String>{
  'air': 'Air',
  'metro': 'Metro',
  'taxi': 'Taxi',
  'others': 'Others',
};

String? expenseTravelModeLabel(String? value) {
  if (value == null || value.trim().isEmpty) return null;
  final key = value.trim().toLowerCase();
  return expenseTravelModes[key] ?? value;
}

/// Keys from the previous list (renamed on the server).
const _legacyExpenseCategories = <String, String>{
  'materials': 'purchase',
  'tools': 'asset_purchase',
  'labor': 'wages',
  'miscellaneous': 'other',
};

/// Display label for a stored expense type.
String expenseCategoryLabel(String? value) {
  final v = _legacyExpenseCategories[value] ?? value ?? '';
  return expenseCategoryLabels[v] ?? v;
}
class _ExpenseLineDraft {
  _ExpenseLineDraft({this.description = '', this.quantity = 1, this.rate = 0});

  String description;
  double quantity;
  double rate;

  double get gross => (quantity * rate * 100).round() / 100;
}

class ExpenseFormSheet extends StatefulWidget {
  const ExpenseFormSheet({
    super.key,
    required this.auth,
    required this.meta,
    this.existingExpense,
    this.initialProjectId,
    this.openScanImmediately = false,
  });

  final AuthState auth;
  final Map<String, dynamic> meta;
  final Map<String, dynamic>? existingExpense;
  final int? initialProjectId;
  final bool openScanImmediately;

  @override
  State<ExpenseFormSheet> createState() => _ExpenseFormSheetState();
}

class _ExpenseFormSheetState extends State<ExpenseFormSheet> {
  final _formKey = GlobalKey<FormState>();
  bool _saving = false;
  bool _scanning = false;
  String? _scanBanner;
  bool _scanBannerError = false;

  int? _projectId;
  String _category = 'purchase';
  int? _vehicleId;
  String? _travelMode;
  final _wagesPartyCtrl = TextEditingController();

  static const _categories = expenseCategoryLabels;

  static String _normalizeCategory(String? value) {
    final v = _legacyExpenseCategories[value] ?? value ?? 'purchase';
    return _categories.containsKey(v) ? v : 'purchase';
  }

  bool get _needsVehicle => _category == 'fuel' || _category == 'parking';
  bool get _needsParty => _category == 'wages' || _category == 'travelling';
  String _type = 'cash';
  int? _cardId;
  double _vatRate = 0.05;

  late List<Map<String, dynamic>> _projects;
  late List<Map<String, dynamic>> _vehicles;
  late List<Map<String, dynamic>> _cards;
  late List<Map<String, dynamic>> _vendors;
  int? _vendorId;
  bool _createVendor = false;

  bool get _canUseVendorList => widget.auth.can('expenses.approve');
  bool get _vendorLocked => _canUseVendorList && _vendorId != null && !_createVendor;

  final _vendorCtrl = TextEditingController();
  final _trnCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _dateCtrl = TextEditingController(text: DateFormat('yyyy-MM-dd').format(DateTime.now()));
  final _billCtrl = TextEditingController();
  final _amountCtrl = TextEditingController();
  final _lpoCtrl = TextEditingController();
  final _termsCtrl = TextEditingController();
  final _jobCtrl = TextEditingController();
  final _descCtrl = TextEditingController();

  final List<_ExpenseLineDraft> _items = [];

  Uint8List? _receiptBytes;
  String? _receiptName;
  String? _receiptPath;
  Map<String, dynamic>? _ocrMetadata;

  bool get _isEdit => widget.existingExpense != null;
  bool get _isRejectedEdit => _isEdit && widget.existingExpense?['status'] == 'rejected';

  @override
  void initState() {
    super.initState();
    _projects = (widget.meta['projects'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    _vehicles = (widget.meta['vehicles'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    _cards = (widget.meta['company_cards'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    _vendors = (widget.meta['vendors'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    if (_isEdit) {
      final e = widget.existingExpense!;
      _projectId = e['project_id'] != null ? asInt(e['project_id']) : null;
      _category = _normalizeCategory(e['category']?.toString());
      _vehicleId = e['vehicle_id'] != null ? asInt(e['vehicle_id']) : null;
      _wagesPartyCtrl.text = (e['wages_party'] ?? '').toString();
      final rawMode = e['travel_mode']?.toString();
      _travelMode = (rawMode != null && expenseTravelModes.containsKey(rawMode)) ? rawMode : null;
      _type = (e['type'] ?? 'cash').toString();
      _cardId = e['company_card_id'] != null ? asInt(e['company_card_id']) : null;
      _vendorId = e['vendor_id'] != null ? asInt(e['vendor_id']) : null;
      _vatRate = asDouble(e['vat_rate'], 0.05) == 0 ? 0.0 : 0.05;
      _vendorCtrl.text = (e['vendor_name'] ?? '').toString();
      _trnCtrl.text = (e['vendor_trn'] ?? '').toString();
      _addressCtrl.text = (e['vendor_address'] ?? '').toString();
      _dateCtrl.text = (e['date'] ?? _dateCtrl.text).toString().split('T').first;
      _billCtrl.text = (e['bill_number'] ?? '').toString();
      final editAmount = asDouble(e['grand_total']) > 0 ? asDouble(e['grand_total']) : asDouble(e['subtotal']);
      _amountCtrl.text = editAmount > 0 ? editAmount.toStringAsFixed(2) : '';
      _lpoCtrl.text = (e['lpo_number'] ?? '').toString();
      _termsCtrl.text = (e['payment_terms'] ?? '').toString();
      _jobCtrl.text = (e['job_reference'] ?? '').toString();
      _descCtrl.text = (e['description'] ?? '').toString();

      final rows = (e['items'] as List? ?? []).whereType<Map>().toList();
      for (final row in rows) {
        _items.add(_ExpenseLineDraft(
          description: (row['description'] ?? '').toString(),
          quantity: asDouble(row['quantity'], 1),
          rate: asDouble(row['rate'], 0),
        ));
      }
      _recalcFromItems();
    } else if (widget.initialProjectId != null) {
      _projectId = widget.initialProjectId;
    }

    if (widget.openScanImmediately && !_isEdit) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _pickAndScanReceipt());
    }
  }

  @override
  void dispose() {
    _vendorCtrl.dispose();
    _trnCtrl.dispose();
    _addressCtrl.dispose();
    _dateCtrl.dispose();
    _billCtrl.dispose();
    _amountCtrl.dispose();
    _lpoCtrl.dispose();
    _termsCtrl.dispose();
    _jobCtrl.dispose();
    _descCtrl.dispose();
    _wagesPartyCtrl.dispose();
    super.dispose();
  }

  bool get _hasLineItems =>
      _items.any((it) => it.description.trim().isNotEmpty || it.rate > 0);

  void _recalcFromItems() {
    if (_hasLineItems) {
      final gross = _items.fold<double>(0.0, (sum, i) => sum + i.gross);
      final vat = (gross * _vatRate * 100).round() / 100;
      final total = gross + vat;
      _amountCtrl.text = total > 0 ? total.toStringAsFixed(2) : '';
    }
  }

  Future<void> _pickAndScanReceipt() async {
    final source = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(height: 8),
            const Text('Scan Receipt / Invoice', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(height: 8),
            ListTile(
              leading: const Icon(Icons.camera_alt_outlined, color: RmColors.crimson),
              title: const Text('Take Photo (Camera)'),
              onTap: () => Navigator.pop(ctx, 'camera'),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined, color: RmColors.navy),
              title: const Text('Choose Receipt Image (Gallery)'),
              onTap: () => Navigator.pop(ctx, 'gallery'),
            ),
            ListTile(
              leading: const Icon(Icons.picture_as_pdf_outlined, color: RmColors.blue),
              title: const Text('Choose PDF Invoice / File'),
              onTap: () => Navigator.pop(ctx, 'file'),
            ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
    if (source == null) return;

    Uint8List? bytes;
    String? name;
    String? filePath;

    try {
      if (source == 'camera' || source == 'gallery') {
        final picker = ImagePicker();
        final picked = await picker.pickImage(
          source: source == 'camera' ? ImageSource.camera : ImageSource.gallery,
          imageQuality: 92,
        );
        if (picked == null) return;
        bytes = await picked.readAsBytes();
        name = picked.name;
        filePath = picked.path;
      } else {
        final pickedFiles = await FilePicker.pickFiles(
          type: FileType.custom,
          allowedExtensions: ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
        );
        if (pickedFiles.isEmpty) return;
        final file = pickedFiles.first;
        bytes = await file.xFile.readAsBytes();
        name = file.name;
        filePath = file.path;
      }

      if (bytes.isEmpty || name.isEmpty) return;
      setState(() {
        _receiptBytes = bytes;
        _receiptName = name;
        _receiptPath = filePath;
      });
      await _runReceiptScan();
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _runReceiptScan() async {
    if (_receiptBytes == null || _receiptName == null) return;
    setState(() {
      _scanning = true;
      _scanBanner = 'Scanning $_receiptName...';
      _scanBannerError = false;
    });

    try {
      var res = await ApiClient.instance.sendMultipart(
        '/expenses/scan-receipt',
        files: [http.MultipartFile.fromBytes('receipt', _receiptBytes!, filename: _receiptName!)],
      );

      if (res['needs_client_ocr'] == true && _receiptPath != null) {
        final localText = await extractOnDeviceImageOcrText(_receiptPath!);
        if (localText != null && localText.trim().length >= 4) {
          res = await ApiClient.instance.postJson('/expenses/scan-receipt', body: {
            'ocr_text': localText,
          });
        }
      }

      final data = res['data'];
      if (data is Map) {
        _applyScannedData(Map<String, dynamic>.from(data));
      } else {
        setState(() {
          _scanBanner = 'Receipt attached. Could not extract text automatically — enter fields below.';
          _scanBannerError = true;
        });
      }
    } catch (e) {
      setState(() {
        _scanBanner = 'Scan failed: $e';
        _scanBannerError = true;
      });
    } finally {
      if (mounted) setState(() => _scanning = false);
    }
  }

  void _applyScannedData(Map<String, dynamic> data) {
    final filled = <String>[];

    setState(() {
      if (data['category'] != null) {
        _category = _normalizeCategory(data['category'].toString());
        filled.add('category');
      }
      if (data['vehicle_id'] != null) {
        _vehicleId = asInt(data['vehicle_id']);
        filled.add('vehicle');
      }
      if (_type != 'credit_bill' && (data['type'] == 'card' || data['type'] == 'cash')) {
        _type = data['type'].toString();
        filled.add('payment');
      }
      if (data['company_card_id'] != null) {
        _cardId = asInt(data['company_card_id']);
        filled.add('card');
      }
      if ((data['vendor_name'] ?? '').toString().trim().isNotEmpty) {
        _vendorCtrl.text = data['vendor_name'].toString().trim();
        filled.add('vendor');
      }
      if ((data['vendor_trn'] ?? '').toString().trim().isNotEmpty) {
        _trnCtrl.text = data['vendor_trn'].toString().trim();
        filled.add('TRN');
      }
      if ((data['vendor_address'] ?? '').toString().trim().isNotEmpty) {
        _addressCtrl.text = data['vendor_address'].toString().trim();
        filled.add('address');
      }
      final scannedDate = (data['date'] ?? '').toString().trim();
      final parsedDate = DateTime.tryParse(scannedDate);
      if (parsedDate != null) {
        final now = DateTime.now();
        final yearStart = DateTime(now.year, 1, 1);
        final today = DateTime(now.year, now.month, now.day);
        if (!parsedDate.isBefore(yearStart) && !parsedDate.isAfter(today)) {
          _dateCtrl.text = scannedDate;
          filled.add('date');
        }
      }
      if ((data['bill_number'] ?? '').toString().trim().isNotEmpty) {
        _billCtrl.text = data['bill_number'].toString().trim();
        filled.add('invoice no.');
      }
      if ((data['lpo_number'] ?? '').toString().trim().isNotEmpty) {
        _lpoCtrl.text = data['lpo_number'].toString().trim();
        filled.add('LPO no.');
      }
      if ((data['payment_terms'] ?? '').toString().trim().isNotEmpty) {
        _termsCtrl.text = data['payment_terms'].toString().trim();
        filled.add('terms');
      }
      if ((data['job_reference'] ?? '').toString().trim().isNotEmpty) {
        _jobCtrl.text = data['job_reference'].toString().trim();
        filled.add('job details');
      }
      if (data['vat_rate'] != null) {
        _vatRate = asDouble(data['vat_rate'], 0.05) == 0 ? 0.0 : 0.05;
      }

      final items = (data['items'] as List? ?? []).whereType<Map>().toList();
      if (items.isNotEmpty) {
        _items
          ..clear()
          ..addAll(items.map((it) => _ExpenseLineDraft(
                description: (it['description'] ?? '').toString(),
                quantity: asDouble(it['quantity'], 1),
                rate: asDouble(it['rate'], 0),
              )));
        _recalcFromItems();
        filled.add('${items.length} line item(s)');
      } else if (asDouble(data['grand_total']) > 0) {
        _amountCtrl.text = asDouble(data['grand_total']).toStringAsFixed(2);
        filled.add('amount');
      } else if (asDouble(data['subtotal']) > 0) {
        final computedTotal = asDouble(data['subtotal']) * (1 + _vatRate);
        _amountCtrl.text = computedTotal.toStringAsFixed(2);
        filled.add('amount');
      }

      if ((data['description'] ?? '').toString().trim().isNotEmpty) {
        _descCtrl.text = data['description'].toString().trim();
        filled.add('description');
      }

      _ocrMetadata = {
        'vendor_name': data['vendor_name'],
        'vendor_trn': data['vendor_trn'],
        'vehicle_number': data['vehicle_number'],
        'card_last_four': data['card_last_four'],
        'grand_total': data['grand_total'],
        'vat_amount': data['vat_amount'],
        'bill_number': data['bill_number'],
      };

      _scanBanner = filled.isNotEmpty
          ? 'Auto-filled: ${filled.join(', ')}. Review before submitting.'
          : 'Scanned file attached. Please review or fill fields below.';
      _scanBannerError = filled.isEmpty;
    });
  }

  Future<void> _addQuickVehicle() async {
    final regCtrl = TextEditingController();
    final nameCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Add Vehicle'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: regCtrl, decoration: const InputDecoration(labelText: 'Plate / Registration No. *')),
            const SizedBox(height: 8),
            TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Vehicle Name (optional)')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Add')),
        ],
      ),
    );
    if (ok != true || regCtrl.text.trim().isEmpty) return;
    try {
      final res = await ApiClient.instance.postJson('/vehicles', body: {
        'registration_number': regCtrl.text.trim(),
        'name': nameCtrl.text.trim(),
      });
      final v = Map<String, dynamic>.from(res['vehicle'] as Map);
      setState(() {
        _vehicles.add(v);
        _vehicleId = asInt(v['id']);
      });
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _addQuickCard() async {
    final nameCtrl = TextEditingController();
    final last4Ctrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Add Company Card'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Card Name *')),
            const SizedBox(height: 8),
            TextField(
              controller: last4Ctrl,
              keyboardType: TextInputType.number,
              maxLength: 4,
              decoration: const InputDecoration(labelText: 'Last 4 Digits'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Add')),
        ],
      ),
    );
    if (ok != true || nameCtrl.text.trim().isEmpty) return;
    try {
      final res = await ApiClient.instance.postJson('/company-cards', body: {
        'card_name': nameCtrl.text.trim(),
        'last_four': last4Ctrl.text.trim(),
      });
      final c = Map<String, dynamic>.from(res['card'] as Map);
      setState(() {
        _cards.add(c);
        _cardId = asInt(c['id']);
      });
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _deleteSelectedVehicle() async {
    final vehicleId = _vehicleId;
    if (!widget.auth.isSuperAdmin || vehicleId == null) return;
    final vehicle = _vehicles.cast<Map<String, dynamic>?>().firstWhere(
          (v) => asInt(v?['id']) == vehicleId,
          orElse: () => null,
        );
    final label = (vehicle?['display_label'] ?? vehicle?['registration_number'] ?? 'this vehicle').toString();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete vehicle?'),
        content: Text('Delete vehicle "$label"?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: RmColors.red),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final res = await ApiClient.instance.deleteJson('/vehicles/$vehicleId');
      if (mounted) {
        setState(() {
          _vehicles.removeWhere((v) => asInt(v['id']) == vehicleId);
          _vehicleId = null;
        });
        showAppSnack(context, res['message']?.toString() ?? 'Vehicle deleted.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _deleteSelectedCard() async {
    final cardId = _cardId;
    if (!widget.auth.isSuperAdmin || cardId == null) return;
    final card = _cards.cast<Map<String, dynamic>?>().firstWhere(
          (c) => asInt(c?['id']) == cardId,
          orElse: () => null,
        );
    final label = (card?['label'] ?? card?['card_name'] ?? 'this card').toString();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete company card?'),
        content: Text('Delete company card "$label"?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: RmColors.red),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final res = await ApiClient.instance.deleteJson('/company-cards/$cardId');
      if (mounted) {
        setState(() {
          _cards.removeWhere((c) => asInt(c['id']) == cardId);
          _cardId = null;
        });
        showAppSnack(context, res['message']?.toString() ?? 'Company card deleted.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (_needsVehicle && _vehicleId == null) {
      showAppSnack(
        context,
        _category == 'parking'
            ? 'Please select a vehicle for parking expenses.'
            : 'Please select a vehicle for fuel expenses.',
        isError: true,
      );
      return;
    }
    if (_category == 'travelling' && (_travelMode == null || _travelMode!.isEmpty)) {
      showAppSnack(context, 'Please select a travel mode (Air, Metro, Taxi, or Others).', isError: true);
      return;
    }
    final validItems = _items
        .where((i) => i.description.trim().isNotEmpty || i.rate > 0)
        .toList();
    if (validItems.isEmpty && (double.tryParse(_amountCtrl.text) ?? 0) <= 0) {
      showAppSnack(context, 'Enter Amount Incl. VAT or add at least one line item.', isError: true);
      return;
    }

    if (!_isEdit && _receiptBytes == null) {
      showAppSnack(context, 'Attach the receipt or bill for this expense.', isError: true);
      return;
    }
    if (_canUseVendorList && _createVendor && _vendorCtrl.text.trim().isEmpty) {
      showAppSnack(context, "Enter the new vendor's name.", isError: true);
      return;
    }
    if (_type == 'credit_bill' && _vendorCtrl.text.trim().isEmpty) {
      showAppSnack(context, 'Enter the vendor this credit bill is owed to.', isError: true);
      return;
    }

    setState(() => _saving = true);
    try {
      final fields = <String, String>{
        if (_projectId != null && !_needsVehicle) 'project_id': _projectId.toString(),
        'category': _category,
        if (_needsVehicle && _vehicleId != null) 'vehicle_id': _vehicleId.toString(),
        if (_needsParty) 'wages_party': _wagesPartyCtrl.text.trim(),
        if (_category == 'travelling' && _travelMode != null) 'travel_mode': _travelMode!,
        'type': _type,
        if (_type == 'card' && _cardId != null) 'company_card_id': _cardId.toString(),
        if (_canUseVendorList && _createVendor) 'create_vendor': '1',
        if (_canUseVendorList && !_createVendor && _vendorId != null) 'vendor_id': _vendorId.toString(),
        'vendor_name': _vendorCtrl.text.trim(),
        'vendor_trn': _trnCtrl.text.trim(),
        'vendor_address': _addressCtrl.text.trim(),
        'date': _dateCtrl.text.trim(),
        'bill_number': _billCtrl.text.trim(),
        if (_amountCtrl.text.trim().isNotEmpty) 'grand_total': _amountCtrl.text.trim(),
        'vat_rate': _vatRate == 0 ? '0' : '0.05',
        'lpo_number': _lpoCtrl.text.trim(),
        'payment_terms': _termsCtrl.text.trim(),
        'job_reference': _jobCtrl.text.trim(),
        'description': _descCtrl.text.trim(),
        if (_ocrMetadata != null) 'ocr_data': jsonEncode(_ocrMetadata),
        if (_isEdit) '_method': 'PUT',
      };

      for (int i = 0; i < validItems.length; i++) {
        fields['items[$i][description]'] = validItems[i].description.trim();
        fields['items[$i][quantity]'] = validItems[i].quantity.toString();
        fields['items[$i][rate]'] = validItems[i].rate.toStringAsFixed(2);
      }

      final path = _isEdit ? '/expenses/${widget.existingExpense!['id']}' : '/expenses';
      final res = await ApiClient.instance.sendMultipart(
        path,
        method: 'POST',
        fields: fields,
        files: _receiptBytes != null && _receiptName != null
            ? [http.MultipartFile.fromBytes('receipt', _receiptBytes!, filename: _receiptName!)]
            : null,
      );

      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Expense saved.');
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _voidExpense() async {
    if (_saving || !_isRejectedEdit) return;
    final expNo = widget.existingExpense?['expense_number']?.toString() ?? 'this expense';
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

    setState(() => _saving = true);
    try {
      final res = await ApiClient.instance.postJson('/expenses/${widget.existingExpense!['id']}/void');
      if (mounted) {
        showAppSnack(context, res['message']?.toString() ?? 'Expense voided.');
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
    final double subtotal;
    final double vat;
    final double grand;
    if (_hasLineItems) {
      subtotal = (_items.fold<double>(0.0, (sum, i) => sum + i.gross) * 100).round() / 100;
      vat = (subtotal * _vatRate * 100).round() / 100;
      grand = ((subtotal + vat) * 100).round() / 100;
    } else {
      grand = ((double.tryParse(_amountCtrl.text) ?? 0.0) * 100).round() / 100;
      subtotal = _vatRate > 0 ? ((grand / (1 + _vatRate)) * 100).round() / 100 : grand;
      vat = ((grand - subtotal) * 100).round() / 100;
    }

    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 14, 10, 10),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        _isRejectedEdit
                            ? 'Edit & Resubmit ${widget.existingExpense!['expense_number']}'
                            : (_isEdit ? 'Edit Expense ${widget.existingExpense!['expense_number']}' : 'Add Expense / Scan Receipt'),
                        style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                      ),
                      const Text(
                        'Log petty cash or card expense with OCR verification',
                        style: TextStyle(fontSize: 12, color: RmColors.textMuted),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.pop(context, false),
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          Expanded(
            child: Form(
              key: _formKey,
              child: ListView(
                padding: EdgeInsets.fromLTRB(16, 14, 16, MediaQuery.of(context).viewInsets.bottom + 24),
                children: [
                  if (_isRejectedEdit && (widget.existingExpense?['rejection_reason'] ?? '').toString().isNotEmpty) ...[
                    Container(
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEF2F2),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFFCA5A5)),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.error_outline, color: Color(0xFFDC2626), size: 18),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Rejected: ${widget.existingExpense!['rejection_reason']}',
                              style: const TextStyle(color: Color(0xFF991B1B), fontSize: 12.5, fontWeight: FontWeight.w600),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                  // Receipt Upload + Scan Card
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: RmColors.background,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: RmColors.border),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            const Icon(Icons.document_scanner_outlined, color: RmColors.crimson),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                _receiptName ?? (_isEdit ? 'Upload receipt image or PDF to auto-fill' : 'Upload receipt image or PDF (required)'),
                                style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                            ElevatedButton(
                              onPressed: _scanning ? null : _pickAndScanReceipt,
                              child: _scanning
                                  ? const SizedBox(
                                      width: 16,
                                      height: 16,
                                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                    )
                                  : Text(_receiptName == null ? 'Scan Receipt' : 'Re-scan'),
                            ),
                          ],
                        ),
                        if (_scanBanner != null) ...[
                          const SizedBox(height: 8),
                          Container(
                            width: double.infinity,
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(
                              color: _scanBannerError ? RmColors.amberSoft : RmColors.greenSoft,
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              _scanBanner!,
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: _scanBannerError ? RmColors.amber : RmColors.green,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                  DropdownButtonFormField<String>(
                    initialValue: _category,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Expense Type'),
                    items: _categories.entries
                        .map((c) => DropdownMenuItem(value: c.key, child: Text(c.value, overflow: TextOverflow.ellipsis)))
                        .toList(),
                    onChanged: (v) => setState(() => _category = v ?? 'purchase'),
                  ),
                  if (_needsParty) ...[
                    if (_category == 'wages' && _canUseVendorList) ...[
                      const SizedBox(height: 12),
                      DropdownButtonFormField<int?>(
                        initialValue: _vendorId != null && _vendors.any((v) => asInt(v['id']) == _vendorId) ? _vendorId : null,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Party Name (Zoho Sync)'),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('Enter manually / Custom')),
                          ..._vendors.map((v) => DropdownMenuItem<int?>(
                                value: asInt(v['id']),
                                child: Text((v['label'] ?? v['name'] ?? '').toString(), overflow: TextOverflow.ellipsis),
                              )),
                        ],
                        onChanged: (pickedId) {
                          setState(() {
                            if (pickedId != null) {
                              final found = _vendors.where((v) => asInt(v['id']) == pickedId).firstOrNull;
                              _vendorId = pickedId;
                              _createVendor = false;
                              if (found != null) {
                                _wagesPartyCtrl.text = (found['name'] ?? '').toString();
                                _vendorCtrl.text = (found['name'] ?? '').toString();
                                _trnCtrl.text = (found['trn'] ?? '').toString();
                                _addressCtrl.text = (found['address'] ?? '').toString();
                              }
                            } else {
                              if (_vendorLocked) {
                                _vendorCtrl.clear();
                                _trnCtrl.clear();
                                _addressCtrl.clear();
                              }
                              _vendorId = null;
                            }
                          });
                        },
                      ),
                    ],
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _wagesPartyCtrl,
                      readOnly: _category == 'wages' && _vendorLocked,
                      maxLength: 150,
                      decoration: InputDecoration(
                        labelText: 'Party Name *',
                        helperText: _category == 'travelling'
                            ? 'Mandatory for Travelling Expense'
                            : 'Helps Accounts post the wages to the correct ledger',
                        counterText: '',
                      ),
                      validator: (v) => _needsParty && (v == null || v.trim().isEmpty)
                          ? (_category == 'travelling'
                              ? 'Enter the party name for this travelling expense'
                              : 'Enter the party name for these wages')
                          : null,
                    ),
                  ],
                  if (_category == 'travelling') ...[
                    const SizedBox(height: 12),
                    DropdownButtonFormField<String>(
                      initialValue: _travelMode,
                      isExpanded: true,
                      decoration: const InputDecoration(labelText: 'Travel Mode *'),
                      items: expenseTravelModes.entries
                          .map((m) => DropdownMenuItem(value: m.key, child: Text(m.value)))
                          .toList(),
                      onChanged: (v) => setState(() => _travelMode = v),
                      validator: (v) => _category == 'travelling' && (v == null || v.isEmpty)
                          ? 'Select travel mode (Air, Metro, Taxi, or Others)'
                          : null,
                    ),
                  ],
                  if (!_needsVehicle) ...[
                  const SizedBox(height: 12),
                  DropdownButtonFormField<int?>(
                    initialValue: _projects.any((p) => asInt(p['id']) == _projectId) ? _projectId : null,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Project'),
                    items: [
                      const DropdownMenuItem<int?>(value: null, child: Text('General Overhead (No Project)')),
                      ..._projects.map((p) => DropdownMenuItem<int?>(
                            value: asInt(p['id']),
                            child: Text('${p['project_number']} · ${p['name']}', overflow: TextOverflow.ellipsis),
                          )),
                    ],
                    onChanged: (v) => setState(() => _projectId = v),
                  ),
                  ],
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    initialValue: _type,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Payment Method'),
                    items: const [
                      DropdownMenuItem(value: 'cash', child: Text('Cash (Petty Cash)')),
                      DropdownMenuItem(value: 'card', child: Text('Company Card')),
                      DropdownMenuItem(value: 'credit_bill', child: Text('Credit Bill')),
                    ],
                    onChanged: (v) => setState(() => _type = v ?? 'cash'),
                  ),
                  if (_needsVehicle) ...[
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: DropdownButtonFormField<int?>(
                            initialValue: _vehicles.any((v) => asInt(v['id']) == _vehicleId) ? _vehicleId : null,
                            isExpanded: true,
                            decoration: const InputDecoration(labelText: 'Vehicle *'),
                            items: _vehicles
                                .map((v) => DropdownMenuItem<int?>(
                                      value: asInt(v['id']),
                                      child: Text((v['display_label'] ?? v['registration_number']).toString(), overflow: TextOverflow.ellipsis),
                                    ))
                                .toList(),
                            onChanged: (v) => setState(() => _vehicleId = v),
                          ),
                        ),
                        if (widget.auth.isSuperAdmin || widget.auth.isAccountant) ...[
                          const SizedBox(width: 8),
                          IconButton(
                            icon: const Icon(Icons.add_circle_outline, color: RmColors.crimson),
                            tooltip: 'Add Vehicle',
                            onPressed: _addQuickVehicle,
                          ),
                        ],
                        if (widget.auth.isSuperAdmin && _vehicleId != null)
                          IconButton(
                            icon: const Icon(Icons.delete_outline, color: RmColors.red),
                            tooltip: 'Delete Vehicle',
                            onPressed: _deleteSelectedVehicle,
                          ),
                      ],
                    ),
                  ],
                  if (_type == 'card') ...[
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: DropdownButtonFormField<int?>(
                            initialValue: _cards.any((c) => asInt(c['id']) == _cardId) ? _cardId : null,
                            isExpanded: true,
                            decoration: const InputDecoration(labelText: 'Company Card'),
                            items: [
                              const DropdownMenuItem<int?>(value: null, child: Text('Select card (optional)')),
                              ..._cards.map((c) => DropdownMenuItem<int?>(
                                    value: asInt(c['id']),
                                    child: Text((c['label'] ?? c['card_name']).toString(), overflow: TextOverflow.ellipsis),
                                  )),
                            ],
                            onChanged: (v) => setState(() => _cardId = v),
                          ),
                        ),
                        if (widget.auth.isSuperAdmin || widget.auth.isAccountant) ...[
                          const SizedBox(width: 8),
                          IconButton(
                            icon: const Icon(Icons.add_card_outlined, color: RmColors.crimson),
                            tooltip: 'Add Card',
                            onPressed: _addQuickCard,
                          ),
                        ],
                        if (widget.auth.isSuperAdmin && _cardId != null)
                          IconButton(
                            icon: const Icon(Icons.delete_outline, color: RmColors.red),
                            tooltip: 'Delete Card',
                            onPressed: _deleteSelectedCard,
                          ),
                      ],
                    ),
                  ],
                  if (_canUseVendorList) ...[
                    const SizedBox(height: 12),
                    DropdownButtonFormField<String>(
                      initialValue: _createVendor
                          ? 'new'
                          : (_vendorId != null && _vendors.any((v) => asInt(v['id']) == _vendorId)
                              ? 'v_$_vendorId'
                              : ''),
                      isExpanded: true,
                      decoration: const InputDecoration(labelText: 'Vendor List'),
                      items: [
                        const DropdownMenuItem<String>(value: '', child: Text('Not linked (keep vendor as entered)')),
                        ..._vendors.map((v) => DropdownMenuItem<String>(
                              value: 'v_${asInt(v['id'])}',
                              child: Text((v['label'] ?? v['name'] ?? '').toString(), overflow: TextOverflow.ellipsis),
                            )),
                        const DropdownMenuItem<String>(value: 'new', child: Text('+ Create new vendor')),
                      ],
                      onChanged: (val) {
                        setState(() {
                          if (val == 'new') {
                            if (_vendorLocked) {
                              _vendorCtrl.clear();
                              _trnCtrl.clear();
                              _addressCtrl.clear();
                            }
                            _vendorId = null;
                            _createVendor = true;
                          } else if (val != null && val.startsWith('v_')) {
                            final pickedId = int.tryParse(val.substring(2));
                            final found = _vendors.where((v) => asInt(v['id']) == pickedId).firstOrNull;
                            _vendorId = pickedId;
                            _createVendor = false;
                            if (found != null) {
                              _vendorCtrl.text = (found['name'] ?? '').toString();
                              _trnCtrl.text = (found['trn'] ?? '').toString();
                              _addressCtrl.text = (found['address'] ?? '').toString();
                            }
                          } else {
                            if (_vendorLocked) {
                              _vendorCtrl.clear();
                              _trnCtrl.clear();
                              _addressCtrl.clear();
                            }
                            _vendorId = null;
                            _createVendor = false;
                          }
                        });
                      },
                    ),
                  ],
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _vendorCtrl,
                          readOnly: _vendorLocked,
                          decoration: const InputDecoration(labelText: 'Vendor'),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: TextFormField(
                          controller: _trnCtrl,
                          readOnly: _vendorLocked,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'Vendor TRN'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _addressCtrl,
                    readOnly: _vendorLocked,
                    maxLines: 2,
                    decoration: const InputDecoration(labelText: 'Vendor Address'),
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _dateCtrl,
                          readOnly: true,
                          decoration: const InputDecoration(
                            labelText: 'Invoice Date *',
                            suffixIcon: Icon(Icons.calendar_today_outlined, size: 16),
                          ),
                          onTap: () async {
                            final now = DateTime.now();
                            final yearStart = DateTime(now.year, 1, 1);
                            final today = DateTime(now.year, now.month, now.day);
                            final parsed = DateTime.tryParse(_dateCtrl.text);
                            final initial = (parsed != null && !parsed.isBefore(yearStart) && !parsed.isAfter(today))
                                ? parsed
                                : today;
                            final picked = await showDatePicker(
                              context: context,
                              firstDate: yearStart,
                              lastDate: today,
                              initialDate: initial,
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
                          controller: _billCtrl,
                          decoration: const InputDecoration(labelText: 'Invoice / Receipt No.'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _amountCtrl,
                          readOnly: _hasLineItems,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: InputDecoration(
                            labelText: 'Amount Incl. VAT (AED) *',
                            helperText: _hasLineItems ? 'Calculated from lines' : null,
                          ),
                          onChanged: (_) => setState(() {}),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: DropdownButtonFormField<double>(
                          initialValue: _vatRate,
                          isExpanded: true,
                          decoration: const InputDecoration(labelText: 'VAT Rate'),
                          items: const [
                            DropdownMenuItem(value: 0.05, child: Text('5% UAE VAT')),
                            DropdownMenuItem(value: 0.0, child: Text('0% Exempt')),
                          ],
                          onChanged: (v) => setState(() {
                            _vatRate = v ?? 0.05;
                            _recalcFromItems();
                          }),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Line Items (optional)', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                      TextButton.icon(
                        onPressed: () {
                          setState(() {
                            _items.add(_ExpenseLineDraft());
                            _recalcFromItems();
                          });
                        },
                        icon: const Icon(Icons.add, size: 16),
                        label: const Text('Add Line'),
                      ),
                    ],
                  ),
                  ..._items.asMap().entries.map((entry) {
                    final idx = entry.key;
                    final it = entry.value;
                    return Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: Padding(
                        padding: const EdgeInsets.all(10),
                        child: Column(
                          children: [
                            Row(
                              children: [
                                Expanded(
                                  child: TextFormField(
                                    initialValue: it.description,
                                    decoration: const InputDecoration(labelText: 'Description'),
                                    onChanged: (v) {
                                      setState(() {
                                        it.description = v;
                                        _recalcFromItems();
                                      });
                                    },
                                  ),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.close, size: 18, color: RmColors.red),
                                  onPressed: () {
                                    setState(() {
                                      _items.removeAt(idx);
                                      _recalcFromItems();
                                    });
                                  },
                                ),
                              ],
                            ),
                            const SizedBox(height: 6),
                            Row(
                              children: [
                                Expanded(
                                  child: TextFormField(
                                    initialValue: it.quantity.toString(),
                                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                    decoration: const InputDecoration(labelText: 'Qty'),
                                    onChanged: (v) {
                                      setState(() {
                                        it.quantity = double.tryParse(v) ?? 1;
                                        _recalcFromItems();
                                      });
                                    },
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: TextFormField(
                                    initialValue: it.rate.toStringAsFixed(2),
                                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                    decoration: const InputDecoration(labelText: 'Rate'),
                                    onChanged: (v) {
                                      setState(() {
                                        it.rate = double.tryParse(v) ?? 0;
                                        _recalcFromItems();
                                      });
                                    },
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Text(formatAed(it.gross), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
                              ],
                            ),
                          ],
                        ),
                      ),
                    );
                  }),
                  if (grand > 0) ...[
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: RmColors.background,
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Column(
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              const Text('Subtotal (Excl. VAT)', style: TextStyle(fontSize: 12)),
                              Text(formatAed(subtotal), style: const TextStyle(fontWeight: FontWeight.w600)),
                            ],
                          ),
                          const SizedBox(height: 4),
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text('VAT (${(_vatRate * 100).round()}%)', style: const TextStyle(fontSize: 12)),
                              Text(formatAed(vat), style: const TextStyle(fontWeight: FontWeight.w600)),
                            ],
                          ),
                          const Divider(height: 14),
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              const Text('Grand Total (Incl. VAT)', style: TextStyle(fontWeight: FontWeight.w800)),
                              Text(
                                formatAed(grand),
                                style: const TextStyle(fontWeight: FontWeight.w800, color: RmColors.crimson),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _lpoCtrl,
                          decoration: const InputDecoration(labelText: 'LPO No.'),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: TextFormField(
                          controller: _termsCtrl,
                          decoration: const InputDecoration(labelText: 'Terms'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _jobCtrl,
                    decoration: const InputDecoration(labelText: 'Job Details'),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _descCtrl,
                    maxLines: 3,
                    decoration: const InputDecoration(labelText: 'Description'),
                  ),
                  const SizedBox(height: 18),
                  if (_isRejectedEdit && widget.existingExpense?['can_void'] == true)
                    Row(
                      children: [
                        Expanded(
                          child: SizedBox(
                            height: 46,
                            child: OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                foregroundColor: RmColors.red,
                                side: const BorderSide(color: RmColors.red),
                              ),
                              onPressed: _saving ? null : _voidExpense,
                              icon: const Icon(Icons.block_outlined, size: 18),
                              label: const Text('Void'),
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          flex: 2,
                          child: SizedBox(
                            height: 46,
                            child: ElevatedButton.icon(
                              onPressed: _saving ? null : _submit,
                              icon: const Icon(Icons.send_outlined, size: 18),
                              label: _saving
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                    )
                                  : const Text('Resubmit for Approval'),
                            ),
                          ),
                        ),
                      ],
                    )
                  else
                    SizedBox(
                      height: 46,
                      child: ElevatedButton.icon(
                        onPressed: _saving ? null : _submit,
                        icon: const Icon(Icons.send_outlined, size: 18),
                        label: _saving
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                              )
                            : Text(_isRejectedEdit
                                ? 'Resubmit for Approval'
                                : (_isEdit
                                    ? 'Save Changes'
                                    : (widget.auth.isSuperAdmin || widget.auth.isAccountant || widget.auth.can('expenses.approve')
                                        ? 'Save Expense'
                                        : 'Submit for Approval'))),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
