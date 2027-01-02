import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.statusCode, this.errors});

  final String message;
  final int? statusCode;
  final Map<String, dynamic>? errors;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient._();

  static final ApiClient instance = ApiClient._();

  static const _tokenKey = 'rm_api_token';
  static const _baseUrlKey = 'rm_api_base_url';
  static const _defaultBaseUrlKey = 'rm_api_default_base_url';
  static const _userKey = 'rm_cached_user';

  String _baseUrl = normalizeBaseUrl(defaultBaseUrl());
  String? _token;
  static void Function(String message)? onAccountLocked;

  String get baseUrl => _baseUrl;
  String? get token => _token;

  static String defaultBaseUrl() {
    if (kIsWeb) return 'https://zoho.shinewise.in/api/v1';
    if (defaultTargetPlatform == TargetPlatform.android) {
      return 'https://zoho.shinewise.in/api/v1';
    }
    return 'https://zoho.shinewise.in/api/v1';
  }

  /// Convert a relative storage or API asset path into a full URL using the server origin.
  String resolvePublicUrl(String? rawUrl) {
    if (rawUrl == null || rawUrl.isEmpty) return '';
    if (rawUrl.startsWith('http://') || rawUrl.startsWith('https://')) {
      return rawUrl;
    }
    final uri = Uri.parse(_baseUrl);
    final origin = '${uri.scheme}://${uri.host}${uri.hasPort ? ':${uri.port}' : ''}';
    final path = rawUrl.startsWith('/') ? rawUrl : '/$rawUrl';
    return '$origin$path';
  }

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    final compiledDefault = normalizeBaseUrl(defaultBaseUrl());
    final previousDefault = prefs.getString(_defaultBaseUrlKey);

    if (previousDefault != compiledDefault) {
      // Compiled default server changed (e.g. localhost -> live domain): drop stale cached URL & session
      await prefs.setString(_defaultBaseUrlKey, compiledDefault);
      await prefs.remove(_baseUrlKey);
      await prefs.remove(_tokenKey);
      await prefs.remove(_userKey);
      _baseUrl = compiledDefault;
      _token = null;
      return;
    }

    _token = prefs.getString(_tokenKey);
    final savedUrl = prefs.getString(_baseUrlKey);
    if (savedUrl != null && savedUrl.trim().isNotEmpty) {
      _baseUrl = normalizeBaseUrl(savedUrl);
    }
  }

  static String normalizeBaseUrl(String url) {
    var clean = url.trim().replaceAll(RegExp(r'/+$'), '');
    if (!clean.startsWith('http://') && !clean.startsWith('https://')) {
      clean = 'http://$clean';
    }
    if (!clean.endsWith('/api/v1')) {
      clean = '$clean/api/v1';
    }
    return clean;
  }

  Future<void> setBaseUrl(String url) async {
    _baseUrl = normalizeBaseUrl(url);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_baseUrlKey, _baseUrl);
  }

  Future<void> setSession(String token, Map<String, dynamic> user) async {
    _token = token;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, token);
    await prefs.setString(_userKey, jsonEncode(user));
  }

  Future<void> saveUser(Map<String, dynamic> user) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_userKey, jsonEncode(user));
  }

  Future<Map<String, dynamic>?> getCachedUser() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_userKey);
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      return decoded is Map<String, dynamic> ? decoded : null;
    } catch (_) {
      return null;
    }
  }

  Future<void> clearSession() async {
    _token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
    await prefs.remove(_userKey);
  }

  Map<String, String> _headers({bool json = true}) {
    final headers = <String, String>{
      'Accept': 'application/json',
    };
    if (json) {
      headers['Content-Type'] = 'application/json';
    }
    if (_token != null && _token!.isNotEmpty) {
      headers['Authorization'] = 'Bearer $_token';
    }
    return headers;
  }

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final normalizedPath = path.startsWith('/') ? path : '/$path';
    final uri = Uri.parse('$_baseUrl$normalizedPath');
    if (query == null || query.isEmpty) return uri;
    final qp = <String, String>{};
    query.forEach((key, value) {
      if (value != null && value.toString().trim().isNotEmpty) {
        qp[key] = value.toString();
      }
    });
    return uri.replace(queryParameters: qp.isEmpty ? null : qp);
  }

  Future<Map<String, dynamic>> getJson(
    String path, {
    Map<String, dynamic>? query,
  }) async {
    final res = await http
        .get(_uri(path, query), headers: _headers())
        .timeout(const Duration(seconds: 25));
    return _decodeResponse(res);
  }

  Future<Map<String, dynamic>> postJson(
    String path, {
    Map<String, dynamic>? body,
    Map<String, dynamic>? query,
  }) async {
    final res = await http
        .post(
          _uri(path, query),
          headers: _headers(),
          body: jsonEncode(body ?? <String, dynamic>{}),
        )
        .timeout(const Duration(seconds: 25));
    return _decodeResponse(res);
  }

  Future<Map<String, dynamic>> putJson(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final res = await http
        .put(
          _uri(path),
          headers: _headers(),
          body: jsonEncode(body ?? <String, dynamic>{}),
        )
        .timeout(const Duration(seconds: 25));
    return _decodeResponse(res);
  }

  Future<Map<String, dynamic>> deleteJson(String path) async {
    final res = await http
        .delete(_uri(path), headers: _headers())
        .timeout(const Duration(seconds: 25));
    return _decodeResponse(res);
  }

  Future<Uint8List> postBytes(
    String path, {
    Map<String, dynamic>? body,
    Map<String, dynamic>? query,
  }) async {
    final headers = _headers();
    headers['Accept'] = 'application/pdf, application/json';
    final res = await http
        .post(
          _uri(path, query),
          headers: headers,
          body: jsonEncode(body ?? <String, dynamic>{}),
        )
        .timeout(const Duration(seconds: 30));
    if (res.statusCode >= 200 && res.statusCode < 300) {
      return res.bodyBytes;
    }
    throw ApiException('Could not generate PDF preview (${res.statusCode}).', statusCode: res.statusCode);
  }

  Future<Map<String, dynamic>> sendMultipart(
    String path, {
    String method = 'POST',
    Map<String, String>? fields,
    List<http.MultipartFile>? files,
  }) async {
    final req = http.MultipartRequest(method, _uri(path));
    req.headers.addAll(_headers(json: false));
    if (fields != null) {
      req.fields.addAll(fields);
    }
    if (files != null) {
      req.files.addAll(files);
    }
    final streamed = await req.send().timeout(const Duration(seconds: 40));
    final res = await http.Response.fromStream(streamed);
    return _decodeResponse(res);
  }

  Future<Uint8List> getBytes(String path, {Map<String, dynamic>? query}) async {
    final headers = <String, String>{};
    if (_token != null && _token!.isNotEmpty) {
      headers['Authorization'] = 'Bearer $_token';
    }
    final res = await http
        .get(_uri(path, query), headers: headers)
        .timeout(const Duration(seconds: 30));
    if (res.statusCode >= 200 && res.statusCode < 300) {
      return res.bodyBytes;
    }
    throw ApiException('Could not download file (${res.statusCode}).', statusCode: res.statusCode);
  }

  Map<String, dynamic> _decodeResponse(http.Response res) {
    dynamic decoded;
    try {
      decoded = jsonDecode(res.body);
    } catch (_) {
      decoded = null;
    }

    if (res.statusCode >= 200 && res.statusCode < 300) {
      if (decoded is Map<String, dynamic>) return decoded;
      return {'success': true, 'data': decoded};
    }

    String msg = 'Request failed (${res.statusCode}).';
    Map<String, dynamic>? errors;
    if (decoded is Map<String, dynamic>) {
      if (decoded['errors'] is Map<String, dynamic>) {
        errors = decoded['errors'] as Map<String, dynamic>;
        final firstErr = errors.values.firstOrNull;
        if (firstErr is List && firstErr.isNotEmpty) {
          msg = firstErr.first.toString();
        }
      } else if (decoded['message'] != null) {
        msg = decoded['message'].toString();
      }
      if (res.statusCode == 403 && decoded['account_locked'] == true) {
        onAccountLocked?.call(msg);
      }
    }
    throw ApiException(msg, statusCode: res.statusCode, errors: errors);
  }
}
