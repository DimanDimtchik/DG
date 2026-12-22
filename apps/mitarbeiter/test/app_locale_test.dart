import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:dg_mitarbeiter/login_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('Gespeicherte Wahl gilt vor der Gerätesprache', () {
    expect(
      resolveAppLanguage(saved: 'en', device: const Locale('de')),
      appLanguageEn,
    );
    expect(
      resolveAppLanguage(saved: 'de', device: const Locale('en')),
      appLanguageDe,
    );
  });

  test('Ohne Wahl gilt Englisch nur bei Gerätesprache en, sonst Deutsch', () {
    expect(resolveAppLanguage(device: const Locale('en')), appLanguageEn);
    expect(resolveAppLanguage(device: const Locale('en', 'GB')), appLanguageEn);
    expect(resolveAppLanguage(device: const Locale('de')), appLanguageDe);
    expect(resolveAppLanguage(device: const Locale('fr')), appLanguageDe);
    expect(resolveAppLanguage(saved: 'fr', device: const Locale('en')), appLanguageEn);
    expect(resolveAppLanguage(saved: 'fr', device: const Locale('de')), appLanguageDe);
  });

  test('Fehlender englischer Text fällt auf Deutsch zurück', () {
    final catalog = AppCatalog(
      de: {
        'language.label': 'Sprache',
        'only.de': 'Nur Deutsch',
      },
      en: {
        'language.label': 'Language',
        'only.de': '',
      },
    );
    expect(catalog.text('language.label', 'en'), 'Language');
    expect(catalog.text('only.de', 'en'), 'Nur Deutsch');
    expect(catalog.text('only.de', 'de'), 'Nur Deutsch');
    expect(catalog.text('missing.key', 'en'), '');
    expect(catalog.text('missing.key', 'en'), isNot('missing.key'));
  });

  testWidgets('Katalog aus den App-Dateien lädt Deutsch und Englisch', (tester) async {
    final catalog = await AppCatalog.loadFromAssets();
    expect(catalog.text('language.label', 'de'), 'Sprache');
    expect(catalog.text('language.label', 'en'), 'Language');
    expect(catalog.text('language.de', 'en'), 'Deutsch');
    expect(catalog.text('language.en', 'de'), 'English');
  });

  testWidgets('Wahl wird am Gerät gespeichert', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final locale = AppLocaleController(
      catalog: AppCatalog(
        de: {'language.label': 'Sprache'},
        en: {'language.label': 'Language'},
      ),
    );
    await locale.load(device: const Locale('de'));
    expect(locale.language, appLanguageDe);
    await locale.choose('en');
    expect(locale.language, appLanguageEn);
    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString(appLanguagePrefKey), appLanguageEn);

    final again = AppLocaleController(catalog: locale.catalog);
    await again.load(device: const Locale('de'));
    expect(again.language, appLanguageEn);
    expect(again.t('language.label'), 'Language');
  });

  testWidgets('Login zeigt die Sprachwahl und speichert Englisch', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final locale = AppLocaleController();
    await locale.load(device: const Locale('de'));
    await tester.pumpWidget(
      AppLocaleScope(
        controller: locale,
        child: MaterialApp(
          locale: locale.locale,
          home: const LoginPage(baseUrl: 'https://beispiel.example'),
        ),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.text('Sprache'), findsOneWidget);
    expect(find.text('Anmelden'), findsWidgets);

    await tester.tap(find.byType(DropdownButtonFormField<String>));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    await tester.tap(find.text('English').last);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(locale.language, appLanguageEn);
    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString(appLanguagePrefKey), appLanguageEn);
    expect(find.text('Language'), findsOneWidget);
  });
}
