import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

class RmColors {
  static const Color navy = Color(0xFF10193B);
  static const Color navyDark = Color(0xFF0A112C);
  static const Color navyMid = Color(0xFF1A2552);
  static const Color crimson = Color(0xFFA61233);
  static const Color crimsonDark = Color(0xFF8A0E29);
  static const Color crimsonSoft = Color(0xFFFDECEF);
  static const Color background = Color(0xFFF3F5FA);
  static const Color card = Color(0xFFFFFFFF);
  static const Color border = Color(0xFFE3E8F2);
  static const Color text = Color(0xFF151C36);
  static const Color textMuted = Color(0xFF6B7490);
  static const Color blue = Color(0xFF1E73D8);
  static const Color blueSoft = Color(0xFFEAF3FF);
  static const Color green = Color(0xFF15803D);
  static const Color greenSoft = Color(0xFFEAFAEF);
  static const Color amber = Color(0xFFB4690E);
  static const Color amberSoft = Color(0xFFFFF6E5);
  static const Color purple = Color(0xFF6D28D9);
  static const Color purpleSoft = Color(0xFFF3ECFF);
  static const Color red = Color(0xFFBE123C);
  static const Color redSoft = Color(0xFFFFEDF1);
}

ThemeData buildRichMountTheme() {
  final base = ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(
      seedColor: RmColors.crimson,
      primary: RmColors.crimson,
      secondary: RmColors.navy,
      surface: RmColors.card,
    ),
    scaffoldBackgroundColor: RmColors.background,
  );

  return base.copyWith(
    appBarTheme: const AppBarTheme(
      backgroundColor: RmColors.navy,
      foregroundColor: Colors.white,
      elevation: 0,
      centerTitle: false,
    ),
    cardTheme: CardThemeData(
      color: RmColors.card,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: const BorderSide(color: RmColors.border),
      ),
      margin: EdgeInsets.zero,
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      isDense: true,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: RmColors.border),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: RmColors.border),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: RmColors.crimson, width: 1.4),
      ),
    ),
    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(
        backgroundColor: RmColors.crimson,
        foregroundColor: Colors.white,
        elevation: 0,
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        textStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: RmColors.navy,
        side: const BorderSide(color: RmColors.border),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        textStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
      ),
    ),
  );
}

String formatAed(num? value, {int decimals = 2}) {
  final fmt = NumberFormat.currency(
    locale: 'en_US',
    symbol: 'AED ',
    decimalDigits: decimals,
  );
  return fmt.format((value ?? 0).toDouble());
}

double asDouble(dynamic value, [double fallback = 0.0]) {
  if (value == null) return fallback;
  if (value is num) return value.toDouble();
  return double.tryParse(value.toString()) ?? fallback;
}

int asInt(dynamic value, [int fallback = 0]) {
  if (value == null) return fallback;
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse(value.toString()) ?? fallback;
}

/// Format an ISO-8601 UTC timestamp in the device's local timezone.
String formatLocalDateTime(String? raw, {bool includeTime = true}) {
  if (raw == null || raw.trim().isEmpty) return '—';
  final parsed = DateTime.tryParse(raw.trim());
  if (parsed == null) return raw;
  final local = parsed.toLocal();
  if (!includeTime) {
    return DateFormat('dd MMM yyyy').format(local);
  }
  return DateFormat('dd MMM yyyy, hh:mm a').format(local);
}

String formatDateOnly(String? raw) {
  if (raw == null || raw.trim().isEmpty) return '—';
  final parsed = DateTime.tryParse(raw.trim());
  if (parsed == null) return raw;
  return DateFormat('dd MMM yyyy').format(parsed.toLocal());
}

/// Convert quotation builder HTML (`<b>`, `<br>`, `<li>`, `<span>`, etc.) into readable plain text.
String stripRichTextHtml(String? raw) {
  if (raw == null || raw.isEmpty) return '';
  return raw
      .replaceAll(RegExp(r'<br\s*/?>', caseSensitive: false), '\n')
      .replaceAll(RegExp(r'<(ul|ol)[^>]*>', caseSensitive: false), '\n')
      .replaceAll(RegExp(r'</(p|div|li|ul|ol)>', caseSensitive: false), '\n')
      .replaceAll(RegExp(r'<li[^>]*>', caseSensitive: false), '• ')
      .replaceAll(RegExp(r'<[^>]+>'), '')
      .replaceAll('&nbsp;', ' ')
      .replaceAll('&amp;', '&')
      .replaceAll('&lt;', '<')
      .replaceAll('&gt;', '>')
      .replaceAll('&quot;', '"')
      .replaceAll('&#39;', "'")
      .replaceAll(RegExp(r'\n{2,}'), '\n')
      .trim();
}

/// Format nullable quotation numbers consistently for draft/pending quotes before sending.
String formatQuoteNumber(dynamic raw, {String fallback = 'Draft'}) {
  final text = raw?.toString().trim() ?? '';
  if (text.isEmpty || text.toLowerCase() == 'null') {
    return fallback;
  }
  return text;
}

/// Extract the latest quotation map attached to a lead payload (either `latest_quotation` or `quotations[0]`).
Map<String, dynamic>? leadLatestQuotation(Map<String, dynamic> lead) {
  final latest = lead['latest_quotation'];
  if (latest is Map) {
    return Map<String, dynamic>.from(latest);
  }
  final list = lead['quotations'];
  if (list is List && list.isNotEmpty && list.first is Map) {
    return Map<String, dynamic>.from(list.first as Map);
  }
  return null;
}

/// Returns the existing draft quotation ID if a lead only has a draft to resume, or null.
int? leadExistingDraftQuoteId(Map<String, dynamic> lead) {
  final latest = leadLatestQuotation(lead);
  if (latest != null && (latest['status']?.toString() ?? '') == 'draft') {
    final id = asInt(latest['id']);
    return id > 0 ? id : null;
  }
  return null;
}

/// Whether Create/Open Draft Quotation action should be shown for a lead.
/// Hidden once any quotation is submitted/pending/approved/rejected/sent/awarded or lead is closed/awarded.
bool leadCanStartOrResumeQuote(Map<String, dynamic> lead) {
  final stage = (lead['stage']?.toString() ?? '').toLowerCase();
  final status = (lead['status']?.toString() ?? '').toLowerCase();
  if (const {'sent', 'awarded', 'project', 'lost', 'closed'}.contains(stage) || status == 'closed') {
    return false;
  }

  final quotes = lead['quotations'];
  if (quotes is List && quotes.isNotEmpty) {
    final hasLocked = quotes.whereType<Map>().any((q) => (q['status']?.toString() ?? '') != 'draft');
    if (hasLocked) return false;
    return true;
  }

  final latest = leadLatestQuotation(lead);
  if (latest != null) {
    return (latest['status']?.toString() ?? '') == 'draft';
  }

  if (lead['has_existing_quotation'] == true) {
    return false;
  }

  return true;
}
