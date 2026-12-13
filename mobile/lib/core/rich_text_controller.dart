import 'package:flutter/material.dart';

class RichCharStyle {
  const RichCharStyle({
    this.bold = false,
    this.color,
    this.bgColor,
  });

  final bool bold;
  final Color? color;
  final Color? bgColor;

  static const empty = RichCharStyle();

  bool get isPlain => !bold && color == null && bgColor == null;

  RichCharStyle copyWith({
    bool? bold,
    Color? color,
    bool clearColor = false,
    Color? bgColor,
    bool clearBgColor = false,
  }) {
    return RichCharStyle(
      bold: bold ?? this.bold,
      color: clearColor ? null : (color ?? this.color),
      bgColor: clearBgColor ? null : (bgColor ?? this.bgColor),
    );
  }

  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      other is RichCharStyle &&
          bold == other.bold &&
          color?.toARGB32() == other.color?.toARGB32() &&
          bgColor?.toARGB32() == other.bgColor?.toARGB32();

  @override
  int get hashCode => Object.hash(bold, color?.toARGB32(), bgColor?.toARGB32());
}

/// Pure-Flutter WYSIWYG rich-text controller that renders bold, text color,
/// background highlight color, and bullet/numbered lists directly inside a
/// normal [TextField] without exposing raw HTML tags, and round-trips cleanly
/// with `App\Support\RichText` HTML on the Laravel backend.
class RichTextEditingController extends TextEditingController {
  RichTextEditingController({String initialContent = ''}) : super() {
    loadHtml(initialContent);
  }

  List<RichCharStyle> _styles = [];
  RichCharStyle? _pendingStyle;
  bool _internalUpdate = false;

  RichCharStyle get activeStyle {
    if (_pendingStyle != null) return _pendingStyle!;
    final sel = selection;
    if (sel.isValid && !sel.isCollapsed && sel.start >= 0 && sel.start < _styles.length) {
      return _styles[sel.start];
    }
    final cursor = sel.isValid ? sel.baseOffset : text.length;
    if (cursor > 0 && cursor - 1 < _styles.length) {
      return _styles[cursor - 1];
    }
    return RichCharStyle.empty;
  }

  void loadHtml(String raw) {
    final parsed = _parseHtml(raw);
    _internalUpdate = true;
    _styles = List<RichCharStyle>.from(parsed.styles);
    _pendingStyle = null;
    super.value = TextEditingValue(
      text: parsed.text,
      selection: TextSelection.collapsed(offset: parsed.text.length),
    );
    _internalUpdate = false;
  }

  @override
  set value(TextEditingValue newValue) {
    if (_internalUpdate) {
      super.value = newValue;
      return;
    }

    final oldText = text;
    final newText = newValue.text;

    if (oldText != newText) {
      final oldStyles = _styles;
      final minLen = oldText.length < newText.length ? oldText.length : newText.length;

      var prefix = 0;
      while (prefix < minLen && oldText.codeUnitAt(prefix) == newText.codeUnitAt(prefix)) {
        prefix++;
      }

      var suffix = 0;
      while (suffix < (oldText.length - prefix) &&
          suffix < (newText.length - prefix) &&
          oldText.codeUnitAt(oldText.length - 1 - suffix) ==
              newText.codeUnitAt(newText.length - 1 - suffix)) {
        suffix++;
      }

      final insertedCount = newText.length - prefix - suffix;
      final inheritStyle = _pendingStyle ??
          ((prefix > 0 && prefix - 1 < oldStyles.length)
              ? oldStyles[prefix - 1]
              : RichCharStyle.empty);

      final updated = <RichCharStyle>[
        ...oldStyles.take(prefix),
        for (var i = 0; i < insertedCount; i++) inheritStyle,
        ...oldStyles.skip(oldText.length - suffix),
      ];

      _styles = updated;
      if (insertedCount > 0 && _pendingStyle != null) {
        // Keep typing in the newly selected pending style for subsequent keystrokes
        // until the user explicitly moves the cursor elsewhere.
      } else if (insertedCount == 0 && newValue.text.isEmpty) {
        // Text cleared completely; keep pending style if user just picked a color
      }
    } else if (newValue.selection != selection) {
      // Cursor moved explicitly without editing text
      _pendingStyle = null;
    }

    if (_styles.length != newText.length) {
      _styles = _normalizeStyleLength(_styles, newText.length);
    }

    super.value = newValue;
  }

  List<RichCharStyle> _normalizeStyleLength(List<RichCharStyle> list, int target) {
    if (list.length == target) return list;
    if (list.length > target) return list.sublist(0, target);
    return [
      ...list,
      for (var i = list.length; i < target; i++) RichCharStyle.empty,
    ];
  }

  @override
  TextSpan buildTextSpan({
    required BuildContext context,
    TextStyle? style,
    required bool withComposing,
  }) {
    final baseStyle = style ?? const TextStyle();
    final t = text;
    if (t.isEmpty) {
      return TextSpan(text: '', style: baseStyle);
    }

    final styles = _normalizeStyleLength(_styles, t.length);
    final children = <InlineSpan>[];

    var runStart = 0;
    var runStyle = styles[0];
    for (var i = 1; i < t.length; i++) {
      if (styles[i] != runStyle) {
        children.add(_buildRunSpan(t.substring(runStart, i), runStyle, baseStyle));
        runStart = i;
        runStyle = styles[i];
      }
    }
    children.add(_buildRunSpan(t.substring(runStart), runStyle, baseStyle));

    return TextSpan(style: baseStyle, children: children);
  }

  TextSpan _buildRunSpan(String segment, RichCharStyle s, TextStyle baseStyle) {
    return TextSpan(
      text: segment,
      style: baseStyle.copyWith(
        fontWeight: s.bold ? FontWeight.w800 : baseStyle.fontWeight,
        color: s.color ?? baseStyle.color,
        backgroundColor: s.bgColor,
      ),
    );
  }

  // ---------- Toolbar formatting operations ----------

  void toggleBold({TextSelection? selectionOverride}) {
    final sel = selectionOverride ?? selection;
    if (_hasNonEmptySelection(sel)) {
      var allBold = true;
      for (var i = sel.start; i < sel.end; i++) {
        if (!_styles[i].bold) {
          allBold = false;
          break;
        }
      }
      _applyToRange(sel.start, sel.end, (s) => s.copyWith(bold: !allBold));
    } else {
      final base = activeStyle;
      _pendingStyle = base.copyWith(bold: !base.bold);
      notifyListeners();
    }
  }

  void applyColor(Color color, {required bool isBackground, TextSelection? selectionOverride}) {
    final sel = selectionOverride ?? selection;
    if (_hasNonEmptySelection(sel)) {
      _applyToRange(
        sel.start,
        sel.end,
        (s) => isBackground ? s.copyWith(bgColor: color) : s.copyWith(color: color),
      );
    } else {
      final base = activeStyle;
      _pendingStyle = isBackground ? base.copyWith(bgColor: color) : base.copyWith(color: color);
      notifyListeners();
    }
  }

  void toggleList({required bool ordered, TextSelection? selectionOverride}) {
    final sel = selectionOverride ?? selection;
    final t = text;
    if (t.isEmpty) {
      final prefix = ordered ? '1. ' : '• ';
      final prefixStyles = List<RichCharStyle>.filled(prefix.length, activeStyle);
      _internalUpdate = true;
      _styles = prefixStyles;
      super.value = TextEditingValue(
        text: prefix,
        selection: TextSelection.collapsed(offset: prefix.length),
      );
      _internalUpdate = false;
      return;
    }

    final start = sel.isValid ? sel.start.clamp(0, t.length) : t.length;
    final end = sel.isValid ? sel.end.clamp(0, t.length) : t.length;

    // Expand to full lines covered by [start, end]
    var blockStart = t.lastIndexOf('\n', start > 0 ? start - 1 : 0);
    blockStart = blockStart == -1 ? 0 : blockStart + 1;
    var blockEnd = t.indexOf('\n', end);
    if (blockEnd == -1) blockEnd = t.length;

    final rawLines = t.substring(blockStart, blockEnd).split('\n');
    final newTextBuf = StringBuffer();
    final newBlockStyles = <RichCharStyle>[];

    var offset = blockStart;
    final bulletPattern = RegExp(r'^(•\s+|\d+\.\s+)');
    var allAlreadyFormatted = true;
    for (final line in rawLines) {
      if (ordered && !RegExp(r'^\d+\.\s+').hasMatch(line)) allAlreadyFormatted = false;
      if (!ordered && !line.startsWith('• ')) allAlreadyFormatted = false;
    }

    for (var idx = 0; idx < rawLines.length; idx++) {
      final line = rawLines[idx];
      final lineStyles = _styles.sublist(offset, offset + line.length);
      if (idx > 0) {
        newTextBuf.write('\n');
        newBlockStyles.add(RichCharStyle.empty);
      }

      final match = bulletPattern.firstMatch(line);
      final cleanLine = match != null ? line.substring(match.end) : line;
      final cleanStyles = match != null ? lineStyles.sublist(match.end) : lineStyles;

      if (allAlreadyFormatted) {
        newTextBuf.write(cleanLine);
        newBlockStyles.addAll(cleanStyles);
      } else {
        final prefix = ordered ? '${idx + 1}. ' : '• ';
        final prefixStyle = cleanStyles.isNotEmpty ? cleanStyles.first : activeStyle;
        newTextBuf.write(prefix);
        newTextBuf.write(cleanLine);
        newBlockStyles.addAll(List<RichCharStyle>.filled(prefix.length, prefixStyle));
        newBlockStyles.addAll(cleanStyles);
      }
      offset += line.length + 1; // skip '\n'
    }

    final updatedText = t.substring(0, blockStart) + newTextBuf.toString() + t.substring(blockEnd);
    final updatedStyles = <RichCharStyle>[
      ..._styles.sublist(0, blockStart),
      ...newBlockStyles,
      ..._styles.sublist(blockEnd),
    ];

    _internalUpdate = true;
    _styles = updatedStyles;
    super.value = TextEditingValue(
      text: updatedText,
      selection: TextSelection.collapsed(offset: blockStart + newTextBuf.length),
    );
    _internalUpdate = false;
  }

  void clearFormatting({TextSelection? selectionOverride}) {
    final sel = selectionOverride ?? selection;
    if (_hasNonEmptySelection(sel)) {
      _applyToRange(sel.start, sel.end, (_) => RichCharStyle.empty);
    } else {
      _pendingStyle = RichCharStyle.empty;
      _styles = List<RichCharStyle>.filled(text.length, RichCharStyle.empty);
      notifyListeners();
    }
  }

  bool _hasNonEmptySelection(TextSelection sel) =>
      sel.isValid && !sel.isCollapsed && sel.start >= 0 && sel.end <= text.length;

  void _applyToRange(int start, int end, RichCharStyle Function(RichCharStyle) transform) {
    final updated = List<RichCharStyle>.from(_normalizeStyleLength(_styles, text.length));
    for (var i = start; i < end && i < updated.length; i++) {
      updated[i] = transform(updated[i]);
    }
    _styles = updated;
    notifyListeners();
  }

  // ---------- Serialization: Styled plain text <-> Laravel RichText HTML ----------

  String toHtml() {
    final t = text;
    if (t.trim().isEmpty) return '';
    final styles = _normalizeStyleLength(_styles, t.length);

    final lines = t.split('\n');
    final hasAnyStyle = styles.any((s) => !s.isPlain);
    final hasAnyList = lines.any((l) => l.startsWith('• ') || RegExp(r'^\d+\.\s+').hasMatch(l));
    if (!hasAnyStyle && !hasAnyList) {
      return t.trim();
    }

    final out = StringBuffer();
    var pos = 0;
    var i = 0;
    while (i < lines.length) {
      final line = lines[i];
      if (line.startsWith('• ')) {
        out.write('<ul>');
        while (i < lines.length && lines[i].startsWith('• ')) {
          final l = lines[i];
          final contentHtml = _encodeLineHtml(l.substring(2), styles.sublist(pos + 2, pos + l.length));
          out.write('<li>$contentHtml</li>');
          pos += l.length + 1;
          i++;
        }
        out.write('</ul>');
        continue;
      }

      final numMatch = RegExp(r'^\d+\.\s+').firstMatch(line);
      if (numMatch != null) {
        out.write('<ol>');
        while (i < lines.length) {
          final l = lines[i];
          final m = RegExp(r'^\d+\.\s+').firstMatch(l);
          if (m == null) break;
          final contentHtml = _encodeLineHtml(l.substring(m.end), styles.sublist(pos + m.end, pos + l.length));
          out.write('<li>$contentHtml</li>');
          pos += l.length + 1;
          i++;
        }
        out.write('</ol>');
        continue;
      }

      if (out.isNotEmpty && !out.toString().endsWith('</ul>') && !out.toString().endsWith('</ol>')) {
        out.write('<br>');
      }
      out.write(_encodeLineHtml(line, styles.sublist(pos, pos + line.length)));
      pos += line.length + 1;
      i++;
    }

    return out.toString();
  }

  String _encodeLineHtml(String lineText, List<RichCharStyle> lineStyles) {
    if (lineText.isEmpty) return '';
    final buf = StringBuffer();
    var runStart = 0;
    var runStyle = lineStyles[0];

    for (var i = 1; i < lineText.length; i++) {
      if (lineStyles[i] != runStyle) {
        buf.write(_wrapHtmlSpan(lineText.substring(runStart, i), runStyle));
        runStart = i;
        runStyle = lineStyles[i];
      }
    }
    buf.write(_wrapHtmlSpan(lineText.substring(runStart), runStyle));
    return buf.toString();
  }

  String _wrapHtmlSpan(String segment, RichCharStyle s) {
    var html = _escapeHtml(segment);
    if (s.bold) {
      html = '<b>$html</b>';
    }
    final css = <String>[
      if (s.color != null) 'color: ${colorToHex(s.color!)}',
      if (s.bgColor != null) 'background-color: ${colorToHex(s.bgColor!)}',
    ];
    if (css.isNotEmpty) {
      html = '<span style="${css.join('; ')}">$html</span>';
    }
    return html;
  }

  static String colorToHex(Color color) {
    final r = (color.r * 255).round().clamp(0, 255).toRadixString(16).padLeft(2, '0');
    final g = (color.g * 255).round().clamp(0, 255).toRadixString(16).padLeft(2, '0');
    final b = (color.b * 255).round().clamp(0, 255).toRadixString(16).padLeft(2, '0');
    return '#$r$g$b'.toUpperCase();
  }

  static String _escapeHtml(String s) => s
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;');

  static _ParsedRichText _parseHtml(String raw) {
    if (raw.isEmpty) return const _ParsedRichText('', []);
    if (!RegExp(r'<[a-z/][^>]*>', caseSensitive: false).hasMatch(raw)) {
      return _ParsedRichText(raw, List<RichCharStyle>.filled(raw.length, RichCharStyle.empty));
    }

    final textBuf = StringBuffer();
    final styles = <RichCharStyle>[];
    final stack = <RichCharStyle>[RichCharStyle.empty];
    final listStack = <_ListCtx>[];

    void appendText(String str, RichCharStyle style) {
      final decoded = _decodeEntities(str);
      for (var i = 0; i < decoded.length; i++) {
        textBuf.write(decoded[i]);
        styles.add(style);
      }
    }

    void appendBreak() {
      if (textBuf.isEmpty) return;
      final cur = textBuf.toString();
      if (!cur.endsWith('\n')) {
        textBuf.write('\n');
        styles.add(RichCharStyle.empty);
      }
    }

    final tokenRe = RegExp(r'<[^>]+>|[^<]+');
    for (final m in tokenRe.allMatches(raw)) {
      final token = m.group(0)!;
      if (!token.startsWith('<')) {
        appendText(token, stack.last);
        continue;
      }

      final isClosing = token.startsWith('</');
      final tagMatch = RegExp(r'^</?\s*([a-z0-9]+)', caseSensitive: false).firstMatch(token);
      if (tagMatch == null) continue;
      final tag = tagMatch.group(1)!.toLowerCase();

      if (tag == 'br') {
        appendBreak();
        continue;
      }

      if (isClosing) {
        if (['b', 'strong', 'span', 'font', 'mark'].contains(tag)) {
          if (stack.length > 1) stack.removeLast();
        } else if (tag == 'ul' || tag == 'ol') {
          if (listStack.isNotEmpty) listStack.removeLast();
          appendBreak();
        } else if (tag == 'li' || tag == 'p' || tag == 'div') {
          appendBreak();
        }
        continue;
      }

      if (tag == 'ul') {
        listStack.add(_ListCtx(ordered: false));
      } else if (tag == 'ol') {
        listStack.add(_ListCtx(ordered: true));
      } else if (tag == 'li') {
        appendBreak();
        if (listStack.isNotEmpty && listStack.last.ordered) {
          listStack.last.index++;
          appendText('${listStack.last.index}. ', stack.last);
        } else {
          appendText('• ', stack.last);
        }
      } else if (tag == 'p' || tag == 'div') {
        appendBreak();
      } else if (tag == 'b' || tag == 'strong') {
        stack.add(stack.last.copyWith(bold: true));
      } else if (tag == 'span' || tag == 'font' || tag == 'mark') {
        var next = stack.last;
        final colorAttr = RegExp(r'color\s*=\s*["\x27]?([^"\x27\s>]+)', caseSensitive: false).firstMatch(token);
        if (tag == 'font' && colorAttr != null) {
          final parsed = _parseCssColor(colorAttr.group(1)!);
          if (parsed != null) next = next.copyWith(color: parsed);
        }
        final styleAttr = RegExp(r'style\s*=\s*"([^"]*)"', caseSensitive: false).firstMatch(token) ??
            RegExp(r"style\s*=\s*'([^']*)'", caseSensitive: false).firstMatch(token);
        if (styleAttr != null) {
          for (final decl in styleAttr.group(1)!.split(';')) {
            final parts = decl.split(':');
            if (parts.length < 2) continue;
            final prop = parts[0].trim().toLowerCase();
            final val = parts.sublist(1).join(':').trim();
            if (prop == 'color') {
              final c = _parseCssColor(val);
              if (c != null) next = next.copyWith(color: c);
            } else if (prop == 'background-color' || prop == 'background') {
              final c = _parseCssColor(val);
              if (c != null) next = next.copyWith(bgColor: c);
            } else if (prop == 'font-weight' && (val.toLowerCase() == 'bold' || (int.tryParse(val) ?? 0) >= 600)) {
              next = next.copyWith(bold: true);
            }
          }
        }
        stack.add(next);
      }
    }

    var finalText = textBuf.toString();
    var finalStyles = styles;
    while (finalText.endsWith('\n')) {
      finalText = finalText.substring(0, finalText.length - 1);
      finalStyles = finalStyles.sublist(0, finalStyles.length - 1);
    }
    return _ParsedRichText(finalText, finalStyles);
  }

  static Color? _parseCssColor(String raw) {
    final v = raw.trim().toLowerCase();
    if (v.startsWith('#')) {
      var hex = v.substring(1);
      if (hex.length == 3) {
        hex = hex.split('').map((c) => '$c$c').join();
      }
      if (hex.length == 6) {
        final parsed = int.tryParse('FF$hex', radix: 16);
        if (parsed != null) return Color(parsed);
      }
    }
    final rgb = RegExp(r'^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)').firstMatch(v);
    if (rgb != null) {
      final r = int.parse(rgb.group(1)!).clamp(0, 255);
      final g = int.parse(rgb.group(2)!).clamp(0, 255);
      final b = int.parse(rgb.group(3)!).clamp(0, 255);
      return Color.fromARGB(255, r, g, b);
    }
    return null;
  }

  static String _decodeEntities(String s) => s
      .replaceAll('&nbsp;', ' ')
      .replaceAll('&amp;', '&')
      .replaceAll('&lt;', '<')
      .replaceAll('&gt;', '>')
      .replaceAll('&quot;', '"')
      .replaceAll('&#39;', "'")
      .replaceAll('&#039;', "'");
}

class _ParsedRichText {
  const _ParsedRichText(this.text, this.styles);
  final String text;
  final List<RichCharStyle> styles;
}

class _ListCtx {
  _ListCtx({required this.ordered});
  final bool ordered;
  int index = 0;
}
