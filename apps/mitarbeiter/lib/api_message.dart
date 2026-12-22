import 'dart:convert';

import 'app_locale.dart';

/// Mobile-API Fehlerformat (MA1a) + Netzhinweis (MA1d) — identisch in beiden Apps.
///
/// Erfolg: `{ "ok": true, "data": {…} }`
/// Fehler: `{ "ok": false, "error": "Menschliche Meldung", "code": "snake_case" }`

String get apiNetworkErrorMessage => AppCopy.t('api.offline');

bool apiIsOk(Map<String, dynamic>? res) => res != null && res['ok'] == true;

Map<String, dynamic> apiFailBody(String error, String code) => {
      'ok': false,
      'error': error,
      'code': code,
    };

/// Erkennung typischer Offline-/Netzwerk-Fehler (ohne dart:io — auch Web).
bool apiIsNetworkException(Object error) {
  final type = error.runtimeType.toString().toLowerCase();
  if (type.contains('socketexception') ||
      type.contains('handshakeexception') ||
      type.contains('clientexception') ||
      type.contains('timeoutexception') ||
      type.contains('tlsException'.toLowerCase())) {
    return true;
  }
  final s = error.toString().toLowerCase();
  return s.contains('socketexception') ||
      s.contains('failed host lookup') ||
      s.contains('network is unreachable') ||
      s.contains('connection refused') ||
      s.contains('connection reset') ||
      s.contains('connection timed out') ||
      s.contains('timed out') ||
      s.contains('timeout') ||
      s.contains('clientexception') ||
      s.contains('handshakeexception') ||
      s.contains('network error') ||
      s.contains('xmlhttprequest error') ||
      s.contains('failed to fetch');
}

/// API-`code` aus Fail-/Erfolgs-Map (leer wenn unbekannt).
String apiCodeOf(Object? source) {
  if (source is Map) {
    return '${source['code'] ?? ''}'.trim();
  }
  return '';
}

/// Bekannte API-`code`-Werte → deutsche Fallback-Meldung (wenn `error` leer).
String? apiCodeMessage(String code) {
  final key = switch (code.trim()) {
    'invalid_credentials' => 'api.invalid_credentials',
    'unauthorized' => 'api.unauthorized',
    'forbidden' => 'api.forbidden',
    'booking_disabled' => 'api.booking_disabled',
    'slot_unavailable' => 'api.slot_unavailable',
    'no_crm_user' => 'api.no_crm_user',
    'not_found' => 'api.not_found',
    'bad_request' => 'api.bad_request',
    'method_not_allowed' => 'api.method_not_allowed',
    'db_unavailable' => 'api.db_unavailable',
    'server_error' => 'api.server_error',
    'bad_response' => 'api.bad_response',
    'rate_limited' => 'api.rate_limited',
    'network_error' || 'offline' => 'api.offline',
    _ => '',
  };
  if (key.isEmpty) {
    return null;
  }
  final text = AppCopy.t(key);
  return text.isEmpty ? null : text;
}

/// Online-Buchung aus (Code oder bekannte Server-Meldung).
bool apiIsBookingDisabled(Object? source) {
  if (apiCodeOf(source) == 'booking_disabled') return true;
  final msg = apiUserMessage(source).toLowerCase();
  return (msg.contains('online-terminbuchung') &&
          (msg.contains('ausgeschaltet') || msg.contains('deaktiviert'))) ||
      (msg.contains('online appointment booking') && msg.contains('switched off'));
}

/// Slot weg / Konflikt (Code oder bekannte Server-Meldung).
bool apiIsSlotUnavailable(Object? source) {
  if (apiCodeOf(source) == 'slot_unavailable') return true;
  final msg = apiUserMessage(source).toLowerCase();
  return msg.contains('nicht verfügbar') ||
      msg.contains('nicht mehr frei') ||
      msg.contains('bereits belegt') ||
      msg.contains('no longer free') ||
      msg.contains('already taken');
}

/// Sitzung abgelaufen (401 / unauthorized).
bool apiIsSessionExpired(Object? source) {
  if (apiCodeOf(source) == 'unauthorized') return true;
  final msg = (source is Map ? '${source['error'] ?? ''}' : '').toLowerCase();
  return msg.contains('token ungültig') ||
      msg.contains('token abgelaufen') ||
      msg.contains('token is invalid') ||
      msg.contains('token has expired') ||
      msg.contains('token is invalid or expired');
}

/// Rate-Limit (429 / rate_limited) — Auth oder API.
bool apiIsRateLimited(Object? source) {
  if (apiCodeOf(source) == 'rate_limited') return true;
  final msg = apiUserMessage(source).toLowerCase();
  return msg.contains('zu viele versuche') || msg.contains('too many attempts');
}

/// Login / geschützte Screens: Rate-Limit und abgelaufene Sitzung immer klar.
String apiAuthUserMessage(
  Object? source, {
  String? fallback,
}) {
  final resolved = fallback ?? AppCopy.t('api.generic');
  if (apiIsRateLimited(source)) {
    return apiCodeMessage('rate_limited') ??
        apiUserMessage(source, fallback: resolved);
  }
  if (apiIsSessionExpired(source)) {
    return apiCodeMessage('unauthorized') ??
        apiUserMessage(source, fallback: resolved);
  }
  return apiUserMessage(source, fallback: resolved);
}

String _sanitizeException(String raw) {
  var s = raw.trim();
  for (final prefix in const [
    'Invalid argument(s): ',
    'Exception: ',
    'FormatException: ',
    'HttpException: ',
  ]) {
    if (s.startsWith(prefix)) {
      s = s.substring(prefix.length).trim();
    }
  }
  if (s.isEmpty) {
    return AppCopy.t('api.generic');
  }
  return s;
}

/// Menschliche Meldung aus API-Map, Exception oder String.
String apiUserMessage(
  Object? source, {
  String? fallback,
}) {
  final resolved = fallback ?? AppCopy.t('api.generic');
  if (source == null) {
    return resolved;
  }
  if (source is Map) {
    final error = '${source['error'] ?? ''}'.trim();
    if (error.isNotEmpty) {
      return error;
    }
    final code = '${source['code'] ?? ''}'.trim();
    if (code.isNotEmpty) {
      return apiCodeMessage(code) ?? resolved;
    }
    if (source['ok'] == true) {
      return '';
    }
    return resolved;
  }
  if (apiIsNetworkException(source)) {
    return apiNetworkErrorMessage;
  }
  if (source is String) {
    final t = source.trim();
    if (t.isEmpty) return resolved;
    if (apiIsNetworkException(t)) return apiNetworkErrorMessage;
    return _sanitizeException(t);
  }
  return _sanitizeException(source.toString());
}

/// JSON-Body der Mobile-API lesen; bei Müll → Fail-Map (`ok`/`error`/`code`).
Map<String, dynamic> apiParseJsonBody(List<int> bytes) {
  try {
    final decoded = jsonDecode(utf8.decode(bytes));
    if (decoded is Map<String, dynamic>) {
      return decoded;
    }
    if (decoded is Map) {
      return Map<String, dynamic>.from(decoded);
    }
  } catch (_) {
    // fall through
  }
  return apiFailBody(AppCopy.t('api.bad_response'), 'bad_response');
}

Map<String, dynamic> apiNetworkFailBody() =>
    apiFailBody(apiNetworkErrorMessage, 'network_error');
