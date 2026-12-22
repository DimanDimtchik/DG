import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/jobs_tab.dart';
import 'package:dg_mitarbeiter/api_client.dart';
import 'package:flutter_test/flutter_test.dart';

import 'catalog_harness.dart';

class _JobsClient extends ApiClient {
  _JobsClient() : super('http://127.0.0.1:1');

  @override
  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    return {
      'ok': true,
      'data': {'enabled': true, 'jobs': <Map<String, dynamic>>[]},
    };
  }
}

void main() {
  test('Kataloge haben dieselben Schlüssel und englische Texte', () async {
    final catalog = await AppCatalog.loadFromAssets();
    expect(catalog.text('nav.jobs', 'de'), 'Aufträge');
    expect(catalog.text('nav.jobs', 'en'), 'Jobs');
    expect(catalog.text('jobs.none', 'en'), 'No open jobs.');
    expect(catalog.text('date.hint', 'en'), 'TT.MM.JJJJ');
    expect(catalog.text('language.de', 'en'), 'Deutsch');
    expect(catalog.text('missing.key', 'en'), isNot('missing.key'));
  });

  testWidgets('Englische Auftragsliste zeigt den englischen Satz', (tester) async {
    final locale = await bindTestCatalog(language: appLanguageEn);
    await tester.pumpWidget(catalogApp(JobsTab(client: _JobsClient()), locale: locale));
    await tester.pumpAndSettle();
    expect(find.text('No open jobs.'), findsOneWidget);
    expect(find.text('Keine offenen Aufträge.'), findsNothing);
    expect(find.text('24.12.2026'), findsNothing);
  });
}
