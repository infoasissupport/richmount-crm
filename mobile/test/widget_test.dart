import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:richmount_erp/core/api_client.dart';
import 'package:richmount_erp/core/app_theme.dart';
import 'package:richmount_erp/core/rich_text_controller.dart';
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

  test('RichTextEditingController renders colors/bold WYSIWYG without raw HTML tags', () {
    final ctrl = RichTextEditingController();

    // Empty box -> pick text color -> type text -> NO raw HTML in .text
    ctrl.applyColor(const Color(0xFF703737), isBackground: false);
    ctrl.value = const TextEditingValue(
      text: 'hii',
      selection: TextSelection.collapsed(offset: 3),
    );
    expect(ctrl.text, 'hii');
    expect(ctrl.toHtml(), '<span style="color: #703737">hii</span>');

    // Select 'hii' and toggle bold + background highlight
    ctrl.selection = const TextSelection(baseOffset: 0, extentOffset: 3);
    ctrl.toggleBold();
    ctrl.applyColor(const Color(0xFFFFF59D), isBackground: true);
    expect(ctrl.text, 'hii');
    expect(
      ctrl.toHtml(),
      '<span style="color: #703737; background-color: #FFF59D"><b>hii</b></span>',
    );

    // Round-trip loading existing HTML from server
    final loaded = RichTextEditingController(
      initialContent: '<span style="color: #C00000"><b>Urgent</b></span><ul><li>First</li><li>Second</li></ul>',
    );
    expect(loaded.text, 'Urgent\n• First\n• Second');
    expect(loaded.activeStyle.bold, isFalse); // cursor at end ('Second' is not bold)
  });

  test('ApiClient.init resets stale cached localhost URL when default server changes', () async {
    SharedPreferences.setMockInitialValues({
      'rm_api_base_url': 'http://127.0.0.1:8000/api/v1',
      'rm_api_token': 'old-local-token',
    });

    await ApiClient.instance.init();

    expect(ApiClient.instance.baseUrl, 'https://zoho.shinewise.in/api/v1');
    expect(ApiClient.instance.token, isNull);
  });
}
