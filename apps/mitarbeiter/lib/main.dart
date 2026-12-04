import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'api_auth.dart';
import 'api_base_url.dart';
import 'api_message.dart';
import 'bootstrap_page.dart';

/// Einheitliche API-Fehlertexte (Tabs/Signature nutzen dieselben Helfer).
String maApiUserMessage(Object? source, {String fallback = 'Fehler'}) =>
    apiUserMessage(source, fallback: fallback);

bool maApiIsOk(Object? source) =>
    source is Map<String, dynamic> && apiIsOk(source);

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const DgMitarbeiterApp());
}

const _localeDe = Locale('de', 'DE');

class DgMitarbeiterApp extends StatelessWidget {
  const DgMitarbeiterApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'DG Mitarbeiter',
      locale: _localeDe,
      supportedLocales: const [_localeDe],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF0F766E)),
        useMaterial3: true,
      ),
      home: const BootstrapPage(),
    );
  }
}
