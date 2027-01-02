import 'package:flutter/foundation.dart';

import 'api_client.dart';

class AuthState extends ChangeNotifier {
  AuthState() {
    _api = ApiClient.instance;
    ApiClient.onAccountLocked = _handleAccountLocked;
  }

  late final ApiClient _api;
  bool _initialized = false;
  bool _loading = false;
  Map<String, dynamic>? _user;
  String? _lockedNotice;

  bool get initialized => _initialized;
  bool get loading => _loading;
  bool get isAuthenticated => _api.token != null && _api.token!.isNotEmpty && _user != null;
  Map<String, dynamic>? get user => _user;
  String? get lockedNotice => _lockedNotice;

  Future<void> _handleAccountLocked(String message) async {
    _lockedNotice = message;
    await _api.clearSession();
    _user = null;
    notifyListeners();
  }

  void clearLockedNotice() {
    if (_lockedNotice != null) {
      _lockedNotice = null;
      notifyListeners();
    }
  }

  String get name => (_user?['name'] ?? 'Engineer').toString();
  String get email => (_user?['email'] ?? '').toString();
  String get phone => (_user?['phone'] ?? '').toString();
  String get role => (_user?['role'] ?? 'engineer').toString();
  String get roleLabel => (_user?['role_label'] ?? 'Project Engineer').toString();
  String get engineerCode => (_user?['engineer_code'] ?? '').toString();
  String get branchName => (_user?['branch']?['name'] ?? 'Head Office').toString();
  double get cashBalance => double.tryParse((_user?['cash_balance'] ?? 0).toString()) ?? 0.0;
  int get userId => int.tryParse((_user?['id'] ?? 0).toString()) ?? 0;

  String get initials {
    final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (parts.isEmpty) return 'RM';
    if (parts.length == 1) return parts.first.substring(0, parts.first.length >= 2 ? 2 : 1).toUpperCase();
    return (parts.first[0] + parts.last[0]).toUpperCase();
  }

  List<String> get permissions {
    final raw = _user?['permissions'];
    if (raw is List) {
      return raw.map((e) => e.toString()).toList();
    }
    return const [];
  }

  bool get isTransferLocked => _user?['transfer_lock']?['locked'] == true;
  String? get transferLockMessage => _user?['transfer_lock']?['message']?.toString();
  List<String> get overdueTransferNumbers {
    final raw = _user?['transfer_lock']?['transfer_numbers'];
    if (raw is List) {
      return raw.map((e) => e.toString()).toList();
    }
    return const [];
  }

  bool get isSuperAdmin => role == 'super_admin';
  bool get isAccountant => role == 'accountant';
  bool can(String permission) => permissions.contains(permission) || role == 'super_admin';

  Future<void> bootstrap() async {
    await _api.init();
    _user = await _api.getCachedUser();
    _initialized = true;
    notifyListeners();

    if (_api.token != null && _api.token!.isNotEmpty) {
      try {
        await refreshMe();
      } catch (e) {
        if (e is ApiException && e.statusCode == 401) {
          await _api.clearSession();
          _user = null;
          notifyListeners();
        }
      }
    }
  }

  Future<void> login(String email, String password) async {
    _loading = true;
    _lockedNotice = null;
    notifyListeners();
    try {
      final res = await _api.postJson('/auth/login', body: {
        'email': email.trim(),
        'password': password,
      });
      final token = (res['token'] ?? '').toString();
      final user = Map<String, dynamic>.from(res['user'] as Map);
      await _api.setSession(token, user);
      _user = user;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  Future<void> refreshMe() async {
    final res = await _api.getJson('/user/me');
    if (res['user'] is Map) {
      _user = Map<String, dynamic>.from(res['user'] as Map);
      await _api.saveUser(_user!);
      notifyListeners();
    }
  }

  Future<void> updateProfile({required String name, String? phone}) async {
    final res = await _api.putJson('/user/profile', body: {
      'name': name.trim(),
      'phone': phone?.trim(),
    });
    if (res['user'] is Map) {
      _user = Map<String, dynamic>.from(res['user'] as Map);
      await _api.saveUser(_user!);
      notifyListeners();
    }
  }

  Future<void> logout() async {
    try {
      await _api.postJson('/auth/logout');
    } catch (_) {
      // ignore network failure on logout
    }
    await _api.clearSession();
    _user = null;
    notifyListeners();
  }
}
