import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/clock_tab.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'catalog_harness.dart';

late AppLocaleController _locale;

void main() {
  setUpAll(() async {
    _locale = await bindTestCatalog();
  });

  testWidgets('Stempel-Tab: Pull-to-refresh und Fehlerbanner bei Lade-Fehler', (tester) async {
    // Unerreichbare Basis-URL → menschlicher API-/Netzfehler, kein Crash.
    final client = ApiClient('http://127.0.0.1:1');

    await tester.pumpWidget(
      catalogApp(ClockTab(client: client), locale: _locale),
    );

    expect(find.byType(RefreshIndicator), findsOneWidget);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);

    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle(const Duration(seconds: 2));

    // Nach fehlgeschlagenem Laden: keine Stempel-Daten, nur Banner + Retry.
    expect(find.byType(RefreshIndicator), findsOneWidget);
    expect(find.text('Erneut laden'), findsOneWidget);
    expect(find.byIcon(Icons.error_outline), findsOneWidget);
    expect(find.text('Einstempeln'), findsNothing);
    expect(find.text('Eingestempelt'), findsNothing);
  });
}
