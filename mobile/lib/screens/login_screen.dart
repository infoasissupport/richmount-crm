import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailCtrl = TextEditingController(text: 'ali.khan@richmount.ae');
  final _passwordCtrl = TextEditingController(text: 'demo1234');
  final _urlCtrl = TextEditingController(text: ApiClient.instance.baseUrl);
  bool _obscure = true;
  bool _showServerConfig = false;

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _urlCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;

    await ApiClient.instance.setBaseUrl(_urlCtrl.text);

    try {
      await widget.auth.login(_emailCtrl.text, _passwordCtrl.text);
    } on ApiException catch (e) {
      if (mounted) showAppSnack(context, e.message, isError: true);
    } catch (e) {
      if (mounted) {
        showAppSnack(
          context,
          'Could not connect to server. Check Server URL (${ApiClient.instance.baseUrl}).',
          isError: true,
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
      backgroundColor: RmColors.navy,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const SizedBox(height: 12),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(14),
                        ),
                        child: Image.asset(
                          'assets/images/logo.png',
                          width: 44,
                          height: 36,
                          fit: BoxFit.contain,
                          errorBuilder: (_, _, _) => const Icon(
                            Icons.business,
                            color: RmColors.crimson,
                            size: 32,
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      const Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'RICH MOUNT',
                            style: TextStyle(
                              color: Colors.white,
                              fontSize: 22,
                              fontWeight: FontWeight.w800,
                              letterSpacing: 0.8,
                            ),
                          ),
                          Text(
                            'ENGINEER MOBILE ERP',
                            style: TextStyle(
                              color: Colors.white70,
                              fontSize: 11,
                              fontWeight: FontWeight.w600,
                              letterSpacing: 1.2,
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                  const SizedBox(height: 28),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(22),
                      child: Form(
                        key: _formKey,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            const Text(
                              'Engineer Sign In',
                              style: TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w800,
                                color: RmColors.text,
                              ),
                            ),
                            const SizedBox(height: 4),
                            const Text(
                              'Access leads, quotations, projects, receipt scanning & cash ledger.',
                              style: TextStyle(fontSize: 12.5, color: RmColors.textMuted),
                            ),
                            const SizedBox(height: 20),
                            if (widget.auth.lockedNotice != null) ...[
                              Container(
                                margin: const EdgeInsets.only(bottom: 16),
                                padding: const EdgeInsets.all(12),
                                decoration: BoxDecoration(
                                  color: RmColors.redSoft,
                                  borderRadius: BorderRadius.circular(10),
                                  border: Border.all(color: RmColors.red.withValues(alpha: 0.35)),
                                ),
                                child: Row(
                                  children: [
                                    const Icon(Icons.lock_outline, color: RmColors.red, size: 20),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: Text(
                                        widget.auth.lockedNotice!,
                                        style: const TextStyle(
                                          color: RmColors.red,
                                          fontSize: 12.5,
                                          fontWeight: FontWeight.w600,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ],
                            const Text(
                              'Email Address',
                              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: RmColors.text),
                            ),
                            const SizedBox(height: 6),
                            TextFormField(
                              controller: _emailCtrl,
                              keyboardType: TextInputType.emailAddress,
                              decoration: const InputDecoration(
                                hintText: 'engineer@richmount.ae',
                                prefixIcon: Icon(Icons.email_outlined, size: 18),
                              ),
                              validator: (v) =>
                                  (v == null || v.trim().isEmpty) ? 'Email is required' : null,
                            ),
                            const SizedBox(height: 14),
                            const Text(
                              'Password',
                              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: RmColors.text),
                            ),
                            const SizedBox(height: 6),
                            TextFormField(
                              controller: _passwordCtrl,
                              obscureText: _obscure,
                              decoration: InputDecoration(
                                hintText: '••••••••',
                                prefixIcon: const Icon(Icons.lock_outline, size: 18),
                                suffixIcon: IconButton(
                                  icon: Icon(
                                    _obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined,
                                    size: 18,
                                  ),
                                  onPressed: () => setState(() => _obscure = !_obscure),
                                ),
                              ),
                              validator: (v) =>
                                  (v == null || v.isEmpty) ? 'Password is required' : null,
                            ),
                            const SizedBox(height: 12),
                            InkWell(
                              onTap: () => setState(() => _showServerConfig = !_showServerConfig),
                              borderRadius: BorderRadius.circular(8),
                              child: Padding(
                                padding: const EdgeInsets.symmetric(vertical: 4),
                                child: Row(
                                  children: [
                                    const Icon(Icons.dns_outlined, size: 15, color: RmColors.textMuted),
                                    const SizedBox(width: 6),
                                    Expanded(
                                      child: Text(
                                        'Server API: ${_urlCtrl.text}',
                                        style: const TextStyle(fontSize: 11.5, color: RmColors.textMuted),
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ),
                                    Icon(
                                      _showServerConfig ? Icons.expand_less : Icons.expand_more,
                                      size: 18,
                                      color: RmColors.textMuted,
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            if (_showServerConfig) ...[
                              const SizedBox(height: 8),
                              TextFormField(
                                controller: _urlCtrl,
                                keyboardType: TextInputType.url,
                                decoration: const InputDecoration(
                                  labelText: 'Backend API URL',
                                  hintText: 'https://zoho.shinewise.in/api/v1',
                                ),
                              ),
                              const SizedBox(height: 8),
                              Wrap(
                                spacing: 6,
                                runSpacing: 6,
                                children: [
                                  _PresetChip(
                                    label: 'Localhost',
                                    onTap: () => setState(() => _urlCtrl.text = 'http://127.0.0.1:8000/api/v1'),
                                  ),
                                  _PresetChip(
                                    label: 'Android Emu',
                                    onTap: () => setState(() => _urlCtrl.text = 'http://10.0.2.2:8000/api/v1'),
                                  ),
                                  _PresetChip(
                                    label: 'Live Server',
                                    onTap: () => setState(() => _urlCtrl.text = 'https://zoho.shinewise.in/api/v1'),
                                  ),
                                ],
                              ),
                            ],
                            const SizedBox(height: 18),
                            SizedBox(
                              height: 46,
                              child: ElevatedButton(
                                onPressed: widget.auth.loading ? null : _submit,
                                child: widget.auth.loading
                                    ? const SizedBox(
                                        width: 20,
                                        height: 20,
                                        child: CircularProgressIndicator(
                                          strokeWidth: 2.2,
                                          color: Colors.white,
                                        ),
                                      )
                                    : const Text('Sign In'),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    ),
    );
  }
}

class _PresetChip extends StatelessWidget {
  const _PresetChip({required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ActionChip(
      label: Text(label, style: const TextStyle(fontSize: 11)),
      onPressed: onTap,
      visualDensity: VisualDensity.compact,
      backgroundColor: RmColors.background,
    );
  }
}
