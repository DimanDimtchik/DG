import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/shell_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'catalog_harness.dart';

late AppLocaleController _locale;

/// MF5b: NavigationBar-Labels nach Shell-Pump (ohne Live-Login).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    _locale = await bindTestCatalog();
  });

  testWidgets('NavigationBar zeigt alle Tab-Labels', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final client = ApiClient('http://127.0.0.1:1');
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      catalogApp(ShellPage(client: client), locale: _locale, scaffold: false),
    );
    await tester.pump();

    expect(find.byType(NavigationBar), findsOneWidget);

    const labels = <String>[
      'Stempel',
      'Konto',
      'Abwesend',
      'Schicht',
      'Aufträge',
      'Inventar',
      'Akte',
      'Profil',
    ];
    for (final label in labels) {
      expect(find.text(label), findsWidgets, reason: 'Label „$label“ fehlt');
    }

    final destinations = tester.widgetList<NavigationDestination>(
      find.byType(NavigationDestination),
    );
    expect(destinations.map((d) => d.label), labels);

    await tester.tap(find.text('Konto'));
    await tester.pump();
    final bar = tester.widget<NavigationBar>(find.byType(NavigationBar));
    expect(bar.selectedIndex, 1);
  });
}
