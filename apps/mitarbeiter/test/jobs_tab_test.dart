import 'dart:io';

import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/jobs_tab.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _JobsClient extends ApiClient {
  _JobsClient(this.responses) : super('http://127.0.0.1:1');

  final Map<String, Map<String, dynamic>> responses;
  final List<String> paths = [];
  final List<Map<String, dynamic>> posts = [];
  final List<Map<String, String>> uploads = [];

  @override
  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    paths.add(path);
    final hit = responses[path];
    if (hit == null) {
      return {'ok': false, 'error': 'Auftrag nicht gefunden.'};
    }
    return hit;
  }

  @override
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    paths.add(path);
    posts.add({'path': path, 'body': body});
    final hit = responses[path];
    if (hit == null) {
      return {'ok': false, 'error': 'Die Aktion wurde abgelehnt.'};
    }
    return hit;
  }

  @override
  Future<Map<String, dynamic>> postMultipart(
    String path, {
    required Map<String, String> fields,
    required String fileField,
    required String filePath,
    String? filename,
  }) async {
    paths.add(path);
    uploads.add({
      'path': path,
      'field': fileField,
      'item': fields['item_id'] ?? '',
      'name': filename ?? '',
    });
    final hit = responses[path];
    if (hit == null) {
      return {'ok': false, 'error': 'Foto nicht gespeichert.'};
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

Map<String, dynamic> _fileBody({
  bool blocked = false,
  bool fulfilled = false,
  int photoCount = 0,
  String statusLabel = 'In Arbeit',
  List<Map<String, dynamic>>? notes,
}) {
  return {
    'ok': true,
    'data': {
      'id': 20,
      'title': 'Wartung Halle',
      'number': 'AB-20',
      'status': 'in_progress',
      'status_label': statusLabel,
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
      'notes': notes ??
          [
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
      'equipment_enabled': true,
      'equipment': [
        {
          'id': 4,
          'team_asset_id': 41,
          'label': 'Messgerät',
          'start_date': '2026-12-23',
          'end_date': '',
          'note': '',
          'location_hint': 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
        },
      ],
      'acceptance': {
        'items': [
          {
            'id': 8,
            'label': 'Dichtung prüfen',
            'is_required': true,
            'is_fulfilled': fulfilled,
            'photo_count': photoCount,
          },
        ],
      },
      'next_statuses': [
        {'key': 'waiting', 'label': 'Wartet'},
        {'key': 'done', 'label': 'Fertig'},
      ],
      'status_change_blocked': blocked,
      'status_change_block_reason': blocked
          ? 'Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.'
          : '',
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

Future<void> _openFile(WidgetTester tester) async {
  await tester.tap(find.text('Wartung Halle'));
  await tester.pumpAndSettle();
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
    final file = _fileBody();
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
      '/api/mobile/staff/jobs/20': file,
      '/api/mobile/staff/jobs/20/acceptance': {
        'ok': true,
        'data': file['data']['acceptance'],
      },
    });

    await tester.pumpWidget(_app(JobsTab(client: client)));
    await tester.pumpAndSettle();

    expect(find.text('Wartung Halle'), findsOneWidget);
    expect(find.textContaining('Kunde Nord'), findsOneWidget);
    expect(find.textContaining('24.12.2026'), findsOneWidget);
    expect(find.text('Filter wechseln'), findsNothing);

    await _openFile(tester);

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
    await tester.scrollUntilVisible(find.text('Messgerät'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('Messgerät'), findsOneWidget);
    expect(find.textContaining('Das benötigte Gerät liegt im Fahrzeug B-DG 40.'), findsOneWidget);
    expect(find.text('Ort melden'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Dichtung prüfen'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('Dichtung prüfen'), findsOneWidget);
    expect(find.byType(Checkbox), findsOneWidget);
    expect(find.text('Foto'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Schlüssel beim Pförtner.'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('Schlüssel beim Pförtner.'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('1,50 Std.'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('1,50 Std.'), findsOneWidget);
    expect(find.textContaining('€'), findsNothing);
    expect(find.textContaining('Marge'), findsNothing);
    expect(find.text('Abschließen'), findsNothing);
    expect(find.text('Abbrechen'), findsNothing);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();

    expect(find.text('Wartung Halle'), findsOneWidget);
    expect(find.text('Filter wechseln'), findsNothing);
    expect(find.text('Keine offenen Aufträge.'), findsNothing);
  });

  testWidgets('Bemerkung, Foto, Abnahme und Stand laden die Akte neu', (tester) async {
    final photo = File('${Directory.systemTemp.path}/maa3d-foto.jpg');
    photo.writeAsBytesSync(List<int>.filled(32, 1));
    addTearDown(() {
      if (photo.existsSync()) photo.deleteSync();
    });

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
      '/api/mobile/staff/jobs/20': _fileBody(),
      '/api/mobile/staff/jobs/20/acceptance': {
        'ok': true,
        'data': _fileBody()['data']['acceptance'],
      },
      '/api/mobile/staff/jobs/20/notes': {'ok': true, 'data': {}},
      '/api/mobile/staff/jobs/20/acceptance/photo': {'ok': true, 'data': {}},
      '/api/mobile/staff/jobs/20/acceptance/fulfill': {'ok': true, 'data': {}},
      '/api/mobile/staff/jobs/20/status': {'ok': true, 'data': {}},
    });

    await tester.pumpWidget(_app(JobsTab(
      client: client,
      pickPhoto: (source) async => JobPickedPhoto(path: photo.path, name: 'maa3d-foto.jpg'),
    )));
    await tester.pumpAndSettle();
    await _openFile(tester);

    await tester.scrollUntilVisible(find.text('Foto'), 240, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Foto'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Foto'));
    await tester.pumpAndSettle();
    expect(find.text('Kamera'), findsOneWidget);
    expect(find.text('Galerie'), findsOneWidget);
    await tester.tap(find.text('Galerie'));
    await tester.pumpAndSettle();
    expect(client.uploads, isNotEmpty);
    expect(client.uploads.last['field'], 'acceptance_photo');
    expect(client.uploads.last['item'], '8');

    client.responses['/api/mobile/staff/jobs/20'] = _fileBody(photoCount: 1);
    client.responses['/api/mobile/staff/jobs/20/acceptance'] = {
      'ok': true,
      'data': _fileBody(photoCount: 1)['data']['acceptance'],
    };
    await tester.scrollUntilVisible(find.byType(Checkbox), 240, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.byType(Checkbox));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(Checkbox));
    await tester.pumpAndSettle();
    expect(
      client.posts.any((row) => row['path'] == '/api/mobile/staff/jobs/20/acceptance/fulfill'),
      isTrue,
    );

    await tester.scrollUntilVisible(find.text('Bemerkung speichern'), 240, scrollable: find.byType(Scrollable).first);
    await tester.enterText(find.byType(TextField), 'Anlage läuft wieder.');
    await tester.tap(find.text('Bemerkung speichern'));
    await tester.pumpAndSettle();
    expect(
      client.posts.any((row) {
        final body = row['body'];
        return row['path'] == '/api/mobile/staff/jobs/20/notes' &&
            body is Map &&
            body['text'] == 'Anlage läuft wieder.';
      }),
      isTrue,
    );

    client.responses['/api/mobile/staff/jobs/20'] = _fileBody(
      fulfilled: true,
      photoCount: 1,
      statusLabel: 'Wartet',
      notes: [
        {
          'id': 2,
          'text': 'Anlage läuft wieder.',
          'created_at': '2026-12-22 12:00:00',
          'actor': 'Anna Beispiel',
        },
      ],
    );
    await tester.scrollUntilVisible(find.text('Stand wählen'), 240, scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('Stand wählen'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Wartet').last);
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Stand setzen'), 240, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Stand setzen'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Stand setzen'));
    await tester.pumpAndSettle();
    expect(
      client.posts.any((row) {
        final body = row['body'];
        return row['path'] == '/api/mobile/staff/jobs/20/status' &&
            body is Map &&
            body['status'] == 'waiting';
      }),
      isTrue,
    );
    expect(client.paths.where((path) => path == '/api/mobile/staff/jobs/20').length, greaterThan(2));
    expect(find.textContaining('€'), findsNothing);
  });

  testWidgets('Gesperrter Standwechsel zeigt den Grund', (tester) async {
    final file = _fileBody(blocked: true);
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
      '/api/mobile/staff/jobs/20': file,
      '/api/mobile/staff/jobs/20/acceptance': {
        'ok': true,
        'data': file['data']['acceptance'],
      },
      '/api/mobile/staff/jobs/20/status': {
        'ok': false,
        'error': 'Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.',
      },
    });

    await tester.pumpWidget(_app(JobsTab(client: client)));
    await tester.pumpAndSettle();
    await _openFile(tester);

    await tester.scrollUntilVisible(
      find.text('Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.'),
      240,
      scrollable: find.byType(Scrollable).first,
    );
    expect(
      find.text('Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.'),
      findsOneWidget,
    );
    await tester.scrollUntilVisible(find.text('Stand setzen'), 240, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Stand setzen'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Stand setzen'));
    await tester.pumpAndSettle();
    expect(
      find.text('Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.'),
      findsWidgets,
    );
    expect(
      client.posts.any((row) => row['path'] == '/api/mobile/staff/jobs/20/status'),
      isFalse,
    );
  });

  testWidgets('Erfüllen ohne Foto zeigt den Grund der Staff-API', (tester) async {
    final file = _fileBody();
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
      '/api/mobile/staff/jobs/20': file,
      '/api/mobile/staff/jobs/20/acceptance': {
        'ok': true,
        'data': file['data']['acceptance'],
      },
      '/api/mobile/staff/jobs/20/acceptance/fulfill': {
        'ok': false,
        'error': 'Erfüllung braucht mindestens ein Foto.',
      },
    });

    await tester.pumpWidget(_app(JobsTab(client: client)));
    await tester.pumpAndSettle();
    await _openFile(tester);
    await tester.scrollUntilVisible(find.byType(Checkbox), 240, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.byType(Checkbox));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(Checkbox));
    await tester.pumpAndSettle();
    expect(find.text('Erfüllung braucht mindestens ein Foto.'), findsOneWidget);
  });
}
