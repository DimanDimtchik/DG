import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/shell_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('Shell zeigt Glocke für Benachrichtigungen', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final client = ApiClient('http://127.0.0.1:1');

    await tester.pumpWidget(
      MaterialApp(home: ShellPage(client: client)),
    );
    await tester.pump();

    expect(find.byTooltip('Benachrichtigungen aus'), findsOneWidget);
    expect(find.byIcon(Icons.notifications_active_rounded), findsOneWidget);
    expect(find.byIcon(Icons.logout), findsOneWidget);
  });
}
