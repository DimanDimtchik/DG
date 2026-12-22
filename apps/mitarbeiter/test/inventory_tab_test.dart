import 'package:dg_mitarbeiter/api_client.dart';
import 'package:dg_mitarbeiter/inventory_tab.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _InventoryClient extends ApiClient {
  _InventoryClient(this.responses) : super('http://127.0.0.1:1');

  final Map<String, Map<String, dynamic>> responses;
  final List<String> paths = [];
  final List<Map<String, dynamic>> posts = [];

  @override
  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    paths.add(path);
    final hit = responses[path];
    if (hit == null) {
      return {'ok': false, 'error': 'Inventar nicht gefunden.'};
    }
    return hit;
  }

  @override
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    paths.add(path);
    posts.add({'path': path, 'body': body});
    final hit = responses[path];
    if (hit == null) {
      return {'ok': false, 'error': 'Der Ort wurde nicht gespeichert.'};
    }
    return hit;
  }
}

Map<String, dynamic> _inventoryBody({
  List<Map<String, dynamic>> items = const [],
}) {
  return {
    'ok': true,
    'data': {
      'items': items,
      'places': [
        {'id': 9, 'label': 'Lager Hauptlager, Regal R2, Platz P4'},
      ],
      'vehicles': [
        {'id': 40, 'label': 'Transporter · B-DG 40'},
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

void main() {
  testWidgets('Leeres Inventar zeigt einen kurzen Satz', (tester) async {
    final client = _InventoryClient({
      '/api/mobile/staff/inventory': _inventoryBody(),
    });

    await tester.pumpWidget(_app(InventoryTab(client: client)));
    await tester.pumpAndSettle();

    expect(find.text('Dir ist kein Inventar zugewiesen.'), findsOneWidget);
    expect(find.textContaining('€'), findsNothing);
  });

  testWidgets('Inventar zeigt Kennzeichen und Fundhinweis', (tester) async {
    final client = _InventoryClient({
      '/api/mobile/staff/inventory': _inventoryBody(items: [
        {
          'id': 40,
          'kind': 'vehicle',
          'kind_label': 'Fahrzeug',
          'name': 'Transporter',
          'inventory_no': 'F-40',
          'license_plate': 'B-DG 40',
          'held_from': '2026-12-20 08:00:00',
          'location_kind': 'warehouse',
          'location_hint': 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.',
        },
        {
          'id': 41,
          'kind': 'device',
          'kind_label': 'Gerät',
          'name': 'Handy',
          'inventory_no': 'H-41',
          'license_plate': '',
          'held_from': '2026-12-21 08:00:00',
          'location_kind': 'vehicle',
          'location_hint': 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
        },
      ]),
    });

    await tester.pumpWidget(_app(InventoryTab(client: client)));
    await tester.pumpAndSettle();

    expect(find.text('Transporter'), findsOneWidget);
    expect(find.textContaining('Kennzeichen B-DG 40'), findsOneWidget);
    expect(find.textContaining('20.12.2026'), findsOneWidget);
    expect(
      find.textContaining('Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.'),
      findsOneWidget,
    );
    expect(find.text('Handy'), findsOneWidget);
    expect(
      find.textContaining('Das benötigte Gerät liegt im Fahrzeug B-DG 40.'),
      findsOneWidget,
    );
    expect(find.textContaining('€'), findsNothing);
    expect(find.textContaining('MAA'), findsNothing);
  });

  testWidgets('Ort melden setzt den Lagerplatz und lädt neu', (tester) async {
    final client = _InventoryClient({
      '/api/mobile/staff/inventory': _inventoryBody(items: [
        {
          'id': 41,
          'kind': 'device',
          'kind_label': 'Gerät',
          'name': 'Messgerät',
          'inventory_no': 'G-41',
          'license_plate': '',
          'held_from': '2026-12-21',
          'location_kind': 'vehicle',
          'location_hint': 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
        },
      ]),
      '/api/mobile/staff/inventory/41/location': {
        'ok': true,
        'data': {
          'item': {
            'id': 41,
            'location_kind': 'warehouse',
            'location_hint': 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.',
          },
        },
      },
    });

    await tester.pumpWidget(_app(InventoryTab(client: client)));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Ort melden'));
    await tester.pumpAndSettle();
    expect(find.text('Mitgenommen'), findsOneWidget);
    expect(find.text('Im Fahrzeug belassen'), findsOneWidget);
    await tester.tap(find.text('An den Lagerplatz zurück'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(DropdownButtonFormField<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Lager Hauptlager, Regal R2, Platz P4').last);
    await tester.pumpAndSettle();

    client.responses['/api/mobile/staff/inventory'] = _inventoryBody(items: [
      {
        'id': 41,
        'kind': 'device',
        'kind_label': 'Gerät',
        'name': 'Messgerät',
        'inventory_no': 'G-41',
        'license_plate': '',
        'held_from': '2026-12-21',
        'location_kind': 'warehouse',
        'location_hint': 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.',
      },
    ]);

    await tester.tap(find.text('Ort speichern'));
    await tester.pumpAndSettle();

    expect(
      client.posts.any((row) {
        final body = row['body'];
        return row['path'] == '/api/mobile/staff/inventory/41/location' &&
            body is Map &&
            body['location_kind'] == 'warehouse' &&
            body['stock_place_id'] == 9;
      }),
      isTrue,
    );
    expect(client.paths.where((path) => path == '/api/mobile/staff/inventory').length, greaterThan(1));
    expect(
      find.textContaining('Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.'),
      findsOneWidget,
    );
  });
}
