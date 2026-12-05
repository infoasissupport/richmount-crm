import 'package:flutter/material.dart';

import 'core/app_theme.dart';
import 'core/auth_state.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const RichMountApp());
}

class RichMountApp extends StatefulWidget {
  const RichMountApp({super.key});

  @override
  State<RichMountApp> createState() => _RichMountAppState();
}

class _RichMountAppState extends State<RichMountApp> {
  final AuthState _auth = AuthState();

  @override
  void initState() {
    super.initState();
    _auth.bootstrap();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _auth,
      builder: (context, _) {
        return MaterialApp(
          title: 'Rich Mount ERP',
          debugShowCheckedModeBanner: false,
          theme: buildRichMountTheme(),
          home: !_auth.initialized
              ? const Scaffold(
                  backgroundColor: RmColors.navy,
                  body: Center(
                    child: CircularProgressIndicator(color: RmColors.crimson),
                  ),
                )
              : _auth.isAuthenticated
                  ? HomeShell(auth: _auth)
                  : LoginScreen(auth: _auth),
        );
      },
    );
  }
}
