import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/shell_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// MF5b: NavigationBar-Labels nach Shell-Pump (ohne Live-Login).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('NavigationBar zeigt alle Tab-Labels', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final client = ApiClient('http://127.0.0.1:1');
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      MaterialApp(
        home: ShellPage(client: client),
      ),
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
