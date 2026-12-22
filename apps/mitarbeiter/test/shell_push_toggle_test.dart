import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/shell_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'catalog_harness.dart';

late AppLocaleController _locale;

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    _locale = await bindTestCatalog();
  });

  testWidgets('Shell zeigt Glocke für Benachrichtigungen', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final client = ApiClient('http://127.0.0.1:1');

    await tester.pumpWidget(
      catalogApp(ShellPage(client: client), locale: _locale, scaffold: false),
    );
    await tester.pump();

    expect(find.byTooltip('Benachrichtigungen aus'), findsOneWidget);
    expect(find.byIcon(Icons.notifications_active_rounded), findsOneWidget);
    expect(find.byIcon(Icons.logout), findsOneWidget);
  });
}
