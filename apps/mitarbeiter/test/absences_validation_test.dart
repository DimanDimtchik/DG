import 'package:dg_mitarbeiter/absences_tab.dart';
import 'package:flutter_test/flutter_test.dart';

import 'catalog_harness.dart';

void main() {
  setUpAll(() async {
    await bindTestCatalog();
  });

  group('validateAbsenceDraft', () {
    test('fehlt Art', () {
      expect(
        validateAbsenceDraft(
          type: null,
          fromText: '01.06.2026',
          toText: '02.06.2026',
          reason: 'Urlaub',
          halfDay: false,
          acknowledged: false,
          needsAcknowledge: false,
          allowsHalfDay: true,
        ),
        'Bitte Abwesenheitsart wählen.',
      );
    });

    test('Bis vor Von', () {
      expect(
        validateAbsenceDraft(
          type: 'vacation',
          fromText: '05.06.2026',
          toText: '01.06.2026',
          reason: 'Urlaub',
          halfDay: false,
          acknowledged: false,
          needsAcknowledge: false,
          allowsHalfDay: true,
        ),
        '„Bis“ darf nicht vor „Von“ liegen.',
      );
    });

    test('Halber Tag braucht gleichen Tag', () {
      expect(
        validateAbsenceDraft(
          type: 'vacation',
          fromText: '01.06.2026',
          toText: '02.06.2026',
          reason: 'Arzt',
          halfDay: true,
          acknowledged: false,
          needsAcknowledge: false,
          allowsHalfDay: true,
        ),
        'Bei halbem Tag müssen Von und Bis derselbe Tag sein.',
      );
    });

    test('Hinweis muss bestätigt werden', () {
      expect(
        validateAbsenceDraft(
          type: 'vacation',
          fromText: '01.06.2026',
          toText: '01.06.2026',
          reason: 'Urlaub',
          halfDay: false,
          acknowledged: false,
          needsAcknowledge: true,
          allowsHalfDay: true,
        ),
        'Bitte den Hinweis bestätigen.',
      );
    });

    test('gültiger Antrag', () {
      expect(
        validateAbsenceDraft(
          type: 'vacation',
          fromText: '01.06.2026',
          toText: '03.06.2026',
          reason: 'Familienurlaub',
          halfDay: false,
          acknowledged: true,
          needsAcknowledge: true,
          allowsHalfDay: true,
        ),
        isNull,
      );
    });
  });
}
