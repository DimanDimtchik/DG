import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/main.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('App baut MaterialApp', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    final locale = AppLocaleController();
    await locale.load(device: const Locale('de'));
    await tester.pumpWidget(DgMitarbeiterApp(locale: locale));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byType(MaterialApp), findsOneWidget);
  });
}
