import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'api_auth.dart';
import 'api_base_url.dart';
import 'api_message.dart';
import 'app_locale.dart';
import 'bootstrap_page.dart';

/// Einheitliche API-Fehlertexte (Tabs/Signature nutzen dieselben Helfer).
String maApiUserMessage(Object? source, {String? fallback}) =>
    apiUserMessage(source, fallback: fallback ?? AppCopy.t('api.error'));

bool maApiIsOk(Object? source) =>
    source is Map<String, dynamic> && apiIsOk(source);

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final locale = AppLocaleController();
  await locale.load();
  runApp(DgMitarbeiterApp(locale: locale));
}

const _supportedLocales = <Locale>[Locale('de'), Locale('en')];

class DgMitarbeiterApp extends StatefulWidget {
  const DgMitarbeiterApp({super.key, this.locale});

  final AppLocaleController? locale;

  @override
  State<DgMitarbeiterApp> createState() => _DgMitarbeiterAppState();
}

class _DgMitarbeiterAppState extends State<DgMitarbeiterApp> {
  late final AppLocaleController _locale;
  late final bool _ownsLocale;
  bool _ready = false;

  @override
  void initState() {
    super.initState();
    final given = widget.locale;
    if (given != null) {
      _locale = given;
      _ownsLocale = false;
      _ready = true;
    } else {
      _locale = AppLocaleController();
      _ownsLocale = true;
      _locale.load().whenComplete(() {
        if (mounted) {
          setState(() => _ready = true);
        }
      });
    }
    _locale.addListener(_onLocale);
  }

  @override
  void dispose() {
    _locale.removeListener(_onLocale);
    if (_ownsLocale) {
      _locale.dispose();
    }
    super.dispose();
  }

  void _onLocale() {
    if (mounted) {
      setState(() {});
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!_ready) {
      return const MaterialApp(
        home: Scaffold(body: Center(child: CircularProgressIndicator())),
      );
    }
    return AppLocaleScope(
      controller: _locale,
      child: MaterialApp(
        title: _locale.t('app.title'),
        locale: _locale.locale,
        supportedLocales: _supportedLocales,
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
      ),
    );
  }
}
