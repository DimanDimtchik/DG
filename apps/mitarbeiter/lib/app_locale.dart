import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Wahl der App-Sprache. Gespeichert am Gerät.
const appLanguagePrefKey = 'app_language';

const appLanguageDe = 'de';
const appLanguageEn = 'en';

const appCatalogDeAsset = 'assets/locales/de.json';
const appCatalogEnAsset = 'assets/locales/en.json';

/// `de` oder `en`. Alles andere ist leer und gilt als keine Wahl.
String normalizeAppLanguage(String? raw) {
  final value = (raw ?? '').trim().toLowerCase();
  if (value == appLanguageEn || value.startsWith('en-') || value.startsWith('en_')) {
    return appLanguageEn;
  }
  if (value == appLanguageDe || value.startsWith('de-') || value.startsWith('de_')) {
    return appLanguageDe;
  }
  return '';
}

/// Gespeicherte Wahl, sonst Gerätesprache `en`, sonst Deutsch.
String resolveAppLanguage({String? saved, Locale? device}) {
  final chosen = normalizeAppLanguage(saved);
  if (chosen.isNotEmpty) {
    return chosen;
  }
  final deviceCode = (device?.languageCode ?? '').trim().toLowerCase();
  if (deviceCode == appLanguageEn) {
    return appLanguageEn;
  }
  return appLanguageDe;
}

Locale localeForAppLanguage(String language) {
  return normalizeAppLanguage(language) == appLanguageEn
      ? const Locale('en')
      : const Locale('de');
}

/// Katalog `de` und `en`. Fehlt der englische Text, gilt Deutsch.
class AppCatalog {
  AppCatalog({
    required Map<String, String> de,
    required Map<String, String> en,
  })  : _de = Map<String, String>.unmodifiable(de),
        _en = Map<String, String>.unmodifiable(en);

  final Map<String, String> _de;
  final Map<String, String> _en;

  /// Setzt Platzhalter `{name}` im Katalogtext.
  String fill(String key, String language, Map<String, String> vars) {
    var out = text(key, language);
    vars.forEach((name, value) {
      out = out.replaceAll('{$name}', value);
    });
    return out;
  }

  /// Liest einen Katalogtext. Fehlt Englisch, erscheint der deutsche Text.
  /// Fehlt auch Deutsch, bleibt die Ausgabe leer. Der Schlüssel erscheint nicht.
  String text(String key, String language) {
    final trimmed = key.trim();
    if (trimmed.isEmpty) {
      return '';
    }
    final lang = normalizeAppLanguage(language);
    if (lang == appLanguageEn) {
      final english = _clean(_en[trimmed]);
      if (english != null) {
        return english;
      }
    }
    return _clean(_de[trimmed]) ?? '';
  }

  static String? _clean(String? raw) {
    if (raw == null) {
      return null;
    }
    final trimmed = raw.trim();
    return trimmed.isEmpty ? null : trimmed;
  }

  static Map<String, String> parse(String jsonText) {
    final decoded = jsonDecode(jsonText);
    if (decoded is! Map) {
      return {};
    }
    final out = <String, String>{};
    decoded.forEach((key, value) {
      if (key is String && value is String) {
        out[key] = value;
      }
    });
    return out;
  }

  static AppCatalog? _assetCache;

  static Future<AppCatalog> loadFromAssets([AssetBundle? bundle]) async {
    if (bundle == null && _assetCache != null) {
      return _assetCache!;
    }
    final source = bundle ?? rootBundle;
    final de = parse(await source.loadString(appCatalogDeAsset));
    final en = parse(await source.loadString(appCatalogEnAsset));
    final catalog = AppCatalog(de: de, en: en);
    if (bundle == null) {
      _assetCache = catalog;
    }
    return catalog;
  }
}

class AppLocaleController extends ChangeNotifier {
  AppLocaleController({
    AppCatalog? catalog,
    String language = appLanguageDe,
  })  : catalog = catalog ?? AppCatalog(de: const {}, en: const {}),
        _language = normalizeAppLanguage(language).isEmpty
            ? appLanguageDe
            : normalizeAppLanguage(language) {
    AppCopy.bind(this);
  }

  AppCatalog catalog;
  String _language;

  String get language => _language;

  Locale get locale => localeForAppLanguage(_language);

  String t(String key) => catalog.text(key, _language);

  String fill(String key, Map<String, String> vars) =>
      catalog.fill(key, _language, vars);

  Future<void> load({AssetBundle? bundle, Locale? device}) async {
    try {
      catalog = await AppCatalog.loadFromAssets(bundle);
    } catch (_) {
      catalog = AppCatalog(de: const {}, en: const {});
    }
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString(appLanguagePrefKey);
    final deviceLocale =
        device ?? WidgetsBinding.instance.platformDispatcher.locale;
    _language = resolveAppLanguage(saved: saved, device: deviceLocale);
    AppCopy.bind(this);
    notifyListeners();
  }

  Future<void> choose(String language) async {
    final next = normalizeAppLanguage(language);
    if (next.isEmpty) {
      return;
    }
    _language = next;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(appLanguagePrefKey, next);
    AppCopy.bind(this);
    notifyListeners();
  }
}

/// Aktiver Katalog für Texte ohne BuildContext.
class AppCopy {
  static AppLocaleController? _controller;

  static void bind(AppLocaleController controller) {
    _controller = controller;
  }

  static String get language => _controller?.language ?? appLanguageDe;

  static String t(String key) => _controller?.t(key) ?? '';

  static String fill(String key, Map<String, String> vars) =>
      _controller?.fill(key, vars) ?? '';
}

String appText(BuildContext context, String key) {
  final scope = AppLocaleScope.maybeOf(context);
  if (scope != null) {
    return scope.t(key);
  }
  return AppCopy.t(key);
}

String appFill(BuildContext context, String key, Map<String, String> vars) {
  final scope = AppLocaleScope.maybeOf(context);
  if (scope != null) {
    return scope.fill(key, vars);
  }
  return AppCopy.fill(key, vars);
}

class AppLocaleScope extends InheritedNotifier<AppLocaleController> {
  const AppLocaleScope({
    super.key,
    required AppLocaleController controller,
    required super.child,
  }) : super(notifier: controller);

  static AppLocaleController of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppLocaleScope>();
    assert(scope != null, 'AppLocaleScope missing');
    return scope!.notifier!;
  }

  static AppLocaleController? maybeOf(BuildContext context) {
    return context.dependOnInheritedWidgetOfExactType<AppLocaleScope>()?.notifier;
  }
}
