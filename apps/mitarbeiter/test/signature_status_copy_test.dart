import 'package:dg_mitarbeiter/profile_tab.dart';
import 'package:flutter_test/flutter_test.dart';

import 'catalog_harness.dart';

void main() {
  setUpAll(() async {
    await bindTestCatalog();
  });

  test('CTA wechselt nach aktiver Unterschrift', () {
    expect(signatureCtaLabel(hasActive: false), 'Unterschrift aufnehmen');
    expect(signatureCtaLabel(hasActive: true), 'Unterschrift ändern');
  });

  test('Statuszeile mit und ohne Datum', () {
    expect(
      signatureStatusLine(hasCrmUser: true, hasActive: false, sinceDisplay: ''),
      'Noch keine aktive Unterschrift.',
    );
    expect(
      signatureStatusLine(
        hasCrmUser: true,
        hasActive: true,
        sinceDisplay: '01.06.2026 10:00',
      ),
      'Aktive Unterschrift vorhanden (seit 01.06.2026 10:00).',
    );
  });
}
