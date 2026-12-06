import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

const MethodChannel _ocrChannel = MethodChannel('ae.richmount.erp/ocr');

/// Run native on-device Vision/PDFKit OCR on iOS when backend returns needs_client_ocr.
Future<String?> extractOnDeviceImageOcrText(String filePath) async {
  if (kIsWeb || defaultTargetPlatform != TargetPlatform.iOS) {
    return null;
  }

  try {
    final text = await _ocrChannel.invokeMethod<String>('extractText', {
      'path': filePath,
    });
    if (text == null) return null;
    final trimmed = text.trim();
    return trimmed.isEmpty ? null : trimmed;
  } catch (_) {
    return null;
  }
}
