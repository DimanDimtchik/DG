import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/jobs_tab.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _JobsClient extends ApiClient {
  _JobsClient(this.responses) : super('http://127.0.0.1:1');

  final Map<String, Map<String, dynamic>> responses;
  final List<String> paths = [];

  @override
  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    paths.add(path);
    final hit = responses[path];
    if (hit == null) {
      return {'ok': false, 'error': 'Auftrag nicht gefunden.'};
    }
    return hit;
  }
}

Map<String, dynamic> _listBody({
  bool enabled = true,
  List<Map<String, dynamic>> jobs = const [],
  String? message,
}) {
  return {
    'ok': true,
    'data': {
      'enabled': enabled,
      'jobs': jobs,
      if (message != null) 'message': message,
    },
  };
}

Widget _app(Widget child) {
  return MaterialApp(
    locale: const Locale('de', 'DE'),
    supportedLocales: const [Locale('de', 'DE')],
    localizationsDelegates: const [
      GlobalMaterialLocalizations.delegate,
      GlobalWidgetsLocalizations.delegate,
      GlobalCupertinoLocalizations.delegate,
    ],
    home: Scaffold(body: child),
  );
}

void main() {
  testWidgets('Leere Auftragsliste zeigt einen kurzen Satz', (tester) async {
    final client = _JobsClient({
      '/api/mobile/staff/jobs': _listBody(),
    });

    await tester.pumpWidget(_app(JobsTab(client: client)));
    await tester.pumpAndSettle();

    expect(find.text('Keine offenen Aufträge.'), findsOneWidget);
    expect(find.textContaining('€'), findsNothing);
    expect(find.textContaining('Betrag'), findsNothing);
  });

  testWidgets('Ausgeschaltete Auftragsbearbeitung zeigt den Hinweis', (tester) async {
    final client = _JobsClient({
      '/api/mobile/staff/jobs': _listBody(
        enabled: false,
        message: 'Die Auftragsbearbeitung ist aus.',
      ),
    });

    await tester.pumpWidget(_app(JobsTab(client: client)));
    await tester.pumpAndSettle();

    expect(find.text('Die Auftragsbearbeitung ist aus.'), findsOneWidget);
    expect(find.text('Keine offenen Aufträge.'), findsNothing);
  });

  testWidgets('Tipp öffnet die Akte und Zurück zeigt wieder die Liste', (tester) async {
    final client = _JobsClient({
      '/api/mobile/staff/jobs': _listBody(jobs: [
        {
          'id': 20,
          'title': 'Wartung Halle',
          'status_label': 'In Arbeit',
          'due_date': '2026-12-24',
          'customer': 'Kunde Nord',
        },
      ]),
      '/api/mobile/staff/jobs/20': {
        'ok': true,
        'data': {
          'id': 20,
          'title': 'Wartung Halle',
          'number': 'AB-20',
          'status_label': 'In Arbeit',
          'due_date': '2026-12-24',
          'customer': 'Kunde Nord',
          'address_lines': ['Werkstraße 1', '12345 Ort'],
          'phone': '0123 456',
          'positions': [
            {
              'line_no': 1,
              'article_number': 'A-1',
              'title': 'Filter wechseln',
              'quantity': '2',
              'unit': 'Stk',
            },
          ],
          'notes': [
            {
              'id': 1,
              'text': 'Schlüssel beim Pförtner.',
              'created_at': '2026-12-20 08:15:00',
              'actor': 'Büro',
            },
          ],
          'appointments': [
            {
              'id': 3,
              'slot': '2026-12-23 09:00',
              'slot_label': 'Vormittag',
              'person': 'Einsatz',
              'status_label': 'geplant',
            },
          ],
          'equipment': [
            {
              'id': 4,
              'label': 'Messgerät',
              'start_date': '2026-12-23',
              'end_date': '',
              'note': '',
            },
          ],
          'acceptance': {
            'items': [
              {
                'id': 8,
                'label': 'Dichtung prüfen',
                'is_required': true,
                'is_fulfilled': false,
                'photo_count': 0,
              },
            ],
          },
          'hours': [
            {
              'id': 9,
              'work_date': '2026-12-21',
              'minutes': 90,
              'hours_label': '1,50 Std.',
              'note': '',
            },
          ],
        },
      },
    });

    await tester.pumpWidget(_app(JobsTab(client: client)));
    await tester.pumpAndSettle();

    expect(find.text('Wartung Halle'), findsOneWidget);
    expect(find.textContaining('Kunde Nord'), findsOneWidget);
    expect(find.textContaining('24.12.2026'), findsOneWidget);
    expect(find.text('Filter wechseln'), findsNothing);

    await tester.tap(find.text('Wartung Halle'));
    await tester.pumpAndSettle();

    expect(client.paths, contains('/api/mobile/staff/jobs/20'));
    expect(find.text('Nummer'), findsOneWidget);
    expect(find.text('AB-20'), findsOneWidget);
    expect(find.text('Stand'), findsOneWidget);
    expect(find.text('In Arbeit'), findsWidgets);
    expect(find.text('Frist'), findsOneWidget);
    expect(find.text('24.12.2026'), findsWidgets);
    expect(find.text('Kunde'), findsOneWidget);
    expect(find.text('Einsatzadresse'), findsOneWidget);
    expect(find.text('Telefon'), findsOneWidget);
    expect(find.text('Filter wechseln'), findsOneWidget);
    expect(find.textContaining('2 Stk'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Messgerät'), 200);
    expect(find.text('Messgerät'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Dichtung prüfen'), 200);
    expect(find.text('Dichtung prüfen'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Schlüssel beim Pförtner.'), 200);
    expect(find.text('Schlüssel beim Pförtner.'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('1,50 Std.'), 200);
    expect(find.text('1,50 Std.'), findsOneWidget);
    expect(find.textContaining('€'), findsNothing);
    expect(find.textContaining('Marge'), findsNothing);
    expect(find.byType(Checkbox), findsNothing);
    expect(find.text('Foto'), findsNothing);
    expect(find.text('Abschließen'), findsNothing);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();

    expect(find.text('Wartung Halle'), findsOneWidget);
    expect(find.text('Filter wechseln'), findsNothing);
    expect(find.text('Keine offenen Aufträge.'), findsNothing);
  });
}
