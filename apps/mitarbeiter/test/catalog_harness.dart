import 'package:dg_mitarbeiter/app_locale.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Lädt den App-Katalog und bindet die gewählte Sprache für Tests.
Future<AppLocaleController> bindTestCatalog({String language = appLanguageDe}) async {
  TestWidgetsFlutterBinding.ensureInitialized();
  SharedPreferences.setMockInitialValues({});
  final locale = AppLocaleController();
  await locale.load(device: const Locale('de'));
  if (language == appLanguageEn) {
    await locale.choose(appLanguageEn);
  }
  return locale;
}

Widget catalogApp(
  Widget child, {
  required AppLocaleController locale,
  bool scaffold = true,
}) {
  return AppLocaleScope(
    controller: locale,
    child: MaterialApp(
      locale: locale.locale,
      supportedLocales: const [Locale('de'), Locale('en')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      home: scaffold ? Scaffold(body: child) : child,
    ),
  );
}
