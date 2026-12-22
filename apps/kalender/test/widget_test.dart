import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:dg_kalender/app_locale.dart';
import 'package:dg_kalender/main.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'catalog_harness.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    await bindTestCatalog();
  });

  testWidgets('App baut MaterialApp', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    final locale = AppLocaleController();
    await locale.load(device: const Locale('de'));
    await tester.pumpWidget(DgKalenderApp(locale: locale));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byType(MaterialApp), findsOneWidget);
  });

  group('normalizeBaseUrl', () {
    test('ergänzt https und entfernt Slash', () {
      expect(normalizeBaseUrl('firma.example/'), 'https://firma.example');
      expect(normalizeBaseUrl('https://example.com'), 'https://example.com');
    });

    test('leere Eingabe wirft', () {
      expect(() => normalizeBaseUrl('  '), throwsArgumentError);
    });

    test('ungültige Adresse wirft', () {
      expect(() => normalizeBaseUrl('://'), throwsArgumentError);
    });
  });

  group('Slot-Format', () {
    test('formatSlotTime', () {
      expect(formatSlotTime('2026-12-03 14:30:00'), '14:30');
      expect(formatSlotTime('09:05'), '09:05');
    });

    test('formatSlotFull', () {
      expect(
        formatSlotFull('2026-12-03 14:30:00'),
        '03.12.2026 · 14:30 Uhr',
      );
    });

    test('ymd', () {
      expect(ymd(DateTime(2026, 3, 5)), '2026-03-05');
    });
  });

  test('pushPlatformLabel liefert bekannten Wert', () {
    const allowed = {'android', 'ios', 'web', 'windows', 'macos', 'linux', 'other'};
    expect(allowed.contains(pushPlatformLabel()), isTrue);
  });
}
