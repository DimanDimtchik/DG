import 'package:dg_kalender/app_locale.dart';
import 'package:dg_kalender/main.dart';
import 'package:flutter_test/flutter_test.dart';

import 'catalog_harness.dart';

class _EmptyClient extends ApiClient {
  _EmptyClient() : super('https://firma.example');

  @override
  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    if (path.contains('/bookings')) {
      return {
        'ok': true,
        'data': {'bookings': <Map<String, dynamic>>[]},
      };
    }
    return {
      'ok': true,
      'data': {
        'articles': [
          {
            'id': 1,
            'title': 'Schnitt',
            'duration_minutes': 30,
            'price_label': '45,00 €',
          },
        ],
      },
    };
  }

  @override
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    return {'ok': true, 'data': {}};
  }
}

class _SlotClient extends ApiClient {
  _SlotClient() : super('https://firma.example');

  @override
  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    return {
      'ok': true,
      'data': {
        'slots': ['2026-12-24 09:30:00'],
      },
    };
  }
}

void main() {
  test('Kataloge haben dieselben Schlüssel und englische Texte', () async {
    final catalog = await AppCatalog.loadFromAssets();
    expect(catalog.text('nav.bookings', 'de'), 'Termine');
    expect(catalog.text('nav.bookings', 'en'), 'Appointments');
    expect(catalog.text('bookings.none_title', 'en'), 'No appointments yet');
    expect(catalog.text('date.hint', 'en'), 'TT.MM.JJJJ');
    expect(catalog.text('language.de', 'en'), 'Deutsch');
    expect(catalog.text('missing.key', 'en'), isNot('missing.key'));
    expect(catalog.fill('slot.full', 'de', {'date': '03.12.2026', 'time': '14:30'}), '03.12.2026 · 14:30 Uhr');
    expect(catalog.fill('slot.full', 'en', {'date': '03.12.2026', 'time': '14:30'}), '03.12.2026 · 14:30');
  });

  testWidgets('Englische Terminliste zeigt den englischen Satz', (tester) async {
    final locale = await bindTestCatalog(language: appLanguageEn);
    await tester.pumpWidget(catalogApp(HomePage(client: _EmptyClient()), locale: locale, scaffold: false));
    await tester.pumpAndSettle();
    expect(find.text('No appointments yet'), findsOneWidget);
    expect(find.text('Noch keine Termine'), findsNothing);
    expect(find.text('My appointments'), findsOneWidget);
  });

  testWidgets('Englische Buchungsmaske behält das Datum TT.MM.JJJJ', (tester) async {
    final locale = await bindTestCatalog(language: appLanguageEn);
    await tester.pumpWidget(
      catalogApp(
        BookSlotPage(
          client: _SlotClient(),
          article: const {
            'id': 1,
            'title': 'Schnitt',
            'duration_minutes': 30,
            'price_label': '45,00 €',
          },
        ),
        locale: locale,
        scaffold: false,
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Choose a time'), findsOneWidget);
    expect(find.text('Date'), findsOneWidget);
    expect(find.text('Time'), findsOneWidget);
    expect(find.text('09:30'), findsOneWidget);
    final tomorrow = DateTime.now().add(const Duration(days: 1));
    final chipDate =
        '${tomorrow.day.toString().padLeft(2, '0')}.${tomorrow.month.toString().padLeft(2, '0')}.';
    expect(find.textContaining(chipDate), findsWidgets);
    expect(find.text('Schnitt'), findsOneWidget);
    expect(find.textContaining('45,00 €'), findsOneWidget);
    expect(find.textContaining('30 min'), findsOneWidget);
  });
}
