import 'package:flutter/material.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  late final TextEditingController _nameCtrl;
  late final TextEditingController _phoneCtrl;
  late final TextEditingController _urlCtrl;

  final _currentPwdCtrl = TextEditingController();
  final _newPwdCtrl = TextEditingController();
  final _confirmPwdCtrl = TextEditingController();

  bool _savingProfile = false;
  bool _savingPwd = false;

  @override
  void initState() {
    super.initState();
    _nameCtrl = TextEditingController(text: widget.auth.name);
    _phoneCtrl = TextEditingController(text: widget.auth.phone);
    _urlCtrl = TextEditingController(text: ApiClient.instance.baseUrl);
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _urlCtrl.dispose();
    _currentPwdCtrl.dispose();
    _newPwdCtrl.dispose();
    _confirmPwdCtrl.dispose();
    super.dispose();
  }

  Future<void> _saveProfile() async {
    setState(() => _savingProfile = true);
    try {
      await widget.auth.updateProfile(name: _nameCtrl.text, phone: _phoneCtrl.text);
      await ApiClient.instance.setBaseUrl(_urlCtrl.text);
      if (mounted) showAppSnack(context, 'Profile & server settings updated.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _savingProfile = false);
    }
  }

  Future<void> _updatePassword() async {
    if (_newPwdCtrl.text != _confirmPwdCtrl.text) {
      showAppSnack(context, 'Passwords do not match.', isError: true);
      return;
    }
    setState(() => _savingPwd = true);
    try {
      await ApiClient.instance.putJson('/user/password', body: {
        'current_password': _currentPwdCtrl.text,
        'password': _newPwdCtrl.text,
        'password_confirmation': _confirmPwdCtrl.text,
      });
      _currentPwdCtrl.clear();
      _newPwdCtrl.clear();
      _confirmPwdCtrl.clear();
      if (mounted) showAppSnack(context, 'Password updated successfully.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _savingPwd = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Profile & Security')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                children: [
                  AvatarBadge(
                    name: widget.auth.name,
                    size: 56,
                    background: RmColors.crimsonSoft,
                    foreground: RmColors.crimson,
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(widget.auth.name, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                        Text('${widget.auth.roleLabel} · ${widget.auth.branchName}', style: const TextStyle(color: RmColors.textMuted, fontSize: 13)),
                        const SizedBox(height: 4),
                        Text('Cash in Hand: ${formatAed(widget.auth.cashBalance)}', style: const TextStyle(fontWeight: FontWeight.w700, color: RmColors.crimson)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('Personal & Connection Details', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                  const SizedBox(height: 12),
                  TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'Full Name')),
                  const SizedBox(height: 10),
                  TextField(controller: _phoneCtrl, decoration: const InputDecoration(labelText: 'Phone')),
                  const SizedBox(height: 10),
                  TextField(controller: _urlCtrl, decoration: const InputDecoration(labelText: 'Server API Base URL')),
                  const SizedBox(height: 14),
                  ElevatedButton(
                    onPressed: _savingProfile ? null : _saveProfile,
                    child: Text(_savingProfile ? 'Saving...' : 'Save Profile'),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('Change Password', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                  const SizedBox(height: 12),
                  TextField(controller: _currentPwdCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Current Password')),
                  const SizedBox(height: 10),
                  TextField(controller: _newPwdCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'New Password')),
                  const SizedBox(height: 10),
                  TextField(controller: _confirmPwdCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Confirm Password')),
                  const SizedBox(height: 14),
                  OutlinedButton(
                    onPressed: _savingPwd ? null : _updatePassword,
                    child: Text(_savingPwd ? 'Updating...' : 'Update Password'),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Role Permissions', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: widget.auth.permissions
                        .map((p) => Chip(
                              label: Text(p, style: const TextStyle(fontSize: 11)),
                              visualDensity: VisualDensity.compact,
                            ))
                        .toList(),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 18),
          OutlinedButton.icon(
            onPressed: () => widget.auth.logout(),
            style: OutlinedButton.styleFrom(
              foregroundColor: RmColors.crimson,
              side: const BorderSide(color: RmColors.crimson),
              padding: const EdgeInsets.symmetric(vertical: 14),
            ),
            icon: const Icon(Icons.logout),
            label: const Text('Sign Out'),
          ),
        ],
      ),
    );
  }
}
