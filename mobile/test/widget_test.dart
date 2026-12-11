import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:richmount_erp/core/app_theme.dart';
import 'package:richmount_erp/main.dart';
import 'package:richmount_erp/screens/home_shell.dart';

void main() {
  testWidgets('RichMountApp renders Engineer Sign In screen', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    await tester.pumpWidget(const RichMountApp());
    await tester.pumpAndSettle();

    expect(find.text('RICH MOUNT'), findsOneWidget);
    expect(find.text('Engineer Sign In'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
  });

  test('parseNotificationTarget resolves lead, quotation, project, and expense links', () {
    final leadTarget = parseNotificationTarget({'link': '/leads/42'});
    expect(leadTarget?.type, NotificationTargetType.lead);
    expect(leadTarget?.id, 42);

    final quoteBuilderTarget = parseNotificationTarget({'link': '/quotations/builder?id=19'});
    expect(quoteBuilderTarget?.type, NotificationTargetType.quotation);
    expect(quoteBuilderTarget?.id, 19);

    final quoteTarget = parseNotificationTarget({'link': 'https://richmount.test/quotations/21'});
    expect(quoteTarget?.type, NotificationTargetType.quotation);
    expect(quoteTarget?.id, 21);

    final projectTarget = parseNotificationTarget({'link': '/projects/7'});
    expect(projectTarget?.type, NotificationTargetType.project);
    expect(projectTarget?.id, 7);

    final expenseTarget = parseNotificationTarget({'link': '/expenses#transfersTable'});
    expect(expenseTarget?.type, NotificationTargetType.expenses);

    expect(parseNotificationTarget({'link': ''}), isNull);
    expect(parseNotificationTarget({'link': '/unknown/path'}), isNull);
  });

  test('stripRichTextHtml converts builder HTML tags cleanly', () {
    const html = '<b>Supply</b> &amp; install<ul><li>Gypsum ceiling</li><li>LED lights</li></ul>';
    expect(stripRichTextHtml(html), 'Supply & install\n• Gypsum ceiling\n• LED lights');
  });
}
