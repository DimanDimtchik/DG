import 'package:dg_mitarbeiter/format_de.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() async {
    await initializeDateFormatting('de_DE');
  });

  group('normalizeBaseUrl', () {
    test('fügt https hinzu und entfernt Slash-Ende', () {
      expect(normalizeBaseUrl('ganz-soft.de/'), 'https://ganz-soft.de');
      expect(normalizeBaseUrl('  https://dg.ganz-om.de  '), 'https://dg.ganz-om.de');
    });

    test('behält http und Pfad-Präfix', () {
      expect(normalizeBaseUrl('http://localhost:8080'), 'http://localhost:8080');
      expect(
        normalizeBaseUrl('https://crm.example.com/crm/'),
        'https://crm.example.com/crm',
      );
    });

    test('leere oder ungültige Adresse wirft', () {
      expect(() => normalizeBaseUrl(''), throwsArgumentError);
      expect(() => normalizeBaseUrl('   '), throwsArgumentError);
      expect(() => normalizeBaseUrl('https://'), throwsArgumentError);
      expect(() => normalizeBaseUrl('://ohne-host'), throwsArgumentError);
    });
  });

  group('Datumshelfer DE↔API', () {
    test('toApiDate formatiert yyyy-MM-dd', () {
      expect(toApiDate(DateTime(2026, 6, 1)), '2026-06-01');
      expect(toApiDate(DateTime(2026, 12, 9)), '2026-12-09');
    });

    test('parseFlexibleDate: ISO und DE', () {
      expect(parseFlexibleDate('2026-06-01'), DateTime(2026, 6, 1));
      expect(parseFlexibleDate('01.06.2026'), DateTime(2026, 6, 1));
      expect(parseFlexibleDate('1.6.2026'), DateTime(2026, 6, 1));
      expect(parseFlexibleDate(''), isNull);
      expect(parseFlexibleDate('kein-datum'), isNull);
    });

    test('formatDeDate: ISO und DE → TT.MM.JJJJ', () {
      expect(formatDeDate('2026-06-01'), '01.06.2026');
      expect(formatDeDate('01.06.2026'), '01.06.2026');
      expect(formatDeDate(DateTime(2026, 6, 1)), '01.06.2026');
      expect(formatDeDate(null), '');
      expect(formatDeDate(''), '');
    });

    test('formatDeDateTime und formatDeIfDate', () {
      expect(formatDeDateTime('2026-06-01 14:30:00'), '01.06.2026 14:30');
      expect(formatDeDateTime('01.06.2026'), '01.06.2026');
      expect(formatDeIfDate('2026-06-01'), '01.06.2026');
      expect(formatDeIfDate('Freitext'), 'Freitext');
      expect(formatDeIfDate(''), '');
    });

    test('Runde: DE → parse → API → formatDe', () {
      final parsed = parseFlexibleDate('09.12.2026');
      expect(parsed, isNotNull);
      final api = toApiDate(parsed!);
      expect(api, '2026-12-09');
      expect(formatDeDate(api), '09.12.2026');
    });
  });
}
