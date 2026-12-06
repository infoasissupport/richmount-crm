import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:richmount_erp/main.dart';

void main() {
  testWidgets('RichMountApp renders Engineer Sign In screen', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    await tester.pumpWidget(const RichMountApp());
    await tester.pumpAndSettle();

    expect(find.text('RICH MOUNT'), findsOneWidget);
    expect(find.text('Engineer Sign In'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
  });
}
