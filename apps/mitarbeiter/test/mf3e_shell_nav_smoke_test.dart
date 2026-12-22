import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/shell_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'catalog_harness.dart';

late AppLocaleController _locale;

/// MF3e: Smoke ohne Live-Login — Navigation Stempel → Abwesend → Akte.
/// API zeigt erwartete Fehlerbanner (unerreichbare Basis-URL).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    _locale = await bindTestCatalog();
  });

  testWidgets('MF3e Smoke: Stempel → Abwesend → Akte navigierbar', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final client = ApiClient('http://127.0.0.1:1');

    await tester.pumpWidget(
      catalogApp(ShellPage(client: client), locale: _locale, scaffold: false),
    );
    await tester.pump();

    expect(find.text('Stempel'), findsWidgets);
    expect(find.text('Abwesend'), findsOneWidget);
    expect(find.text('Akte'), findsOneWidget);

    // Stempel (Tab 0): Pull-to-refresh + Lade-/Fehlerpfad
    expect(find.byType(RefreshIndicator), findsOneWidget);
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle(const Duration(seconds: 2));
    expect(find.textContaining('Erneut'), findsWidgets);

    // Abwesend
    await tester.tap(find.text('Abwesend'));
    await tester.pumpAndSettle(const Duration(seconds: 3));
    expect(find.byType(RefreshIndicator), findsOneWidget);
    expect(find.textContaining('Erneut'), findsWidgets);

    // Akte
    await tester.tap(find.text('Akte'));
    await tester.pumpAndSettle(const Duration(seconds: 3));
    expect(find.byType(RefreshIndicator), findsOneWidget);
    expect(find.textContaining('Personalakte'), findsOneWidget);
    expect(find.textContaining('Erneut'), findsWidgets);
  });
}
