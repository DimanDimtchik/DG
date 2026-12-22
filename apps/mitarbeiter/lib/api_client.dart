import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http_parser/http_parser.dart';
import 'package:path/path.dart' as p;
import 'package:shared_preferences/shared_preferences.dart';

import 'app_locale.dart';
import 'format_de.dart';

/// Prefs-Keys für Auth-Session (keine Secrets außer dem Bearer-Token).
class MobileAuthPrefs {
  MobileAuthPrefs._();

  static const baseUrl = 'base_url';
  static const token = 'token';
  static const tokenExpiresAt = 'token_expires_at';

  static Future<void> clearSession() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(token);
    await prefs.remove(tokenExpiresAt);
  }
}

/// API-/HTTP-Fehler mit kurzer Endnutzer-Meldung (kein Stacktrace).
class ApiException implements Exception {
  ApiException(
    this.message, {
    this.statusCode,
    this.unauthorized = false,
  });

  final String message;
  final int? statusCode;
  final bool unauthorized;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient(
    String baseUrl, {
    this.token,
    this.tokenExpiresAt,
  }) : baseUrl = normalizeBaseUrl(baseUrl);

  final String baseUrl;
  String? token;
  DateTime? tokenExpiresAt;

  /// Wird bei HTTP 401 / `code=unauthorized` einmalig aufgerufen (Session beenden).
  void Function()? onUnauthorized;

  bool _unauthorizedNotified = false;
  Future<bool>? _refreshInFlight;

  /// Proaktiv refreshen, wenn Ablauf innerhalb dieses Fensters liegt.
  static const Duration refreshSkew = Duration(days: 1);

  /// Timeout pro HTTP-Versuch (Offline/hängende Verbindung).
  static const Duration requestTimeout = Duration(seconds: 20);

  /// Einheitlicher Offline-/Timeout-Text (MF2c) — nie Stacktrace in der UI.
  static String get offlineMessage => AppCopy.t('api.offline_crm');

  Uri _u(String path, [Map<String, String>? q]) {
    final base = Uri.parse(baseUrl);
    final uri = base.replace(path: '${base.path.replaceAll(RegExp(r'/+$'), '')}$path');
    if (q == null || q.isEmpty) return uri;
    return uri.replace(queryParameters: q);
  }

  Map<String, String> get _languageHeader => {
        'X-App-Language': AppCopy.language,
      };

  Map<String, String> get _headers => {
        'Content-Type': 'application/json',
        ..._languageHeader,
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Map<String, String> get _authHeadersOnly => {
        ..._languageHeader,
        if (token != null) 'Authorization': 'Bearer $token',
      };

  void _emitUnauthorized() {
    if (_unauthorizedNotified) return;
    _unauthorizedNotified = true;
    onUnauthorized?.call();
  }

  /// PHP `Y-m-d H:i:s` → DateTime (lokal); ISO ebenfalls.
  static DateTime? parseExpiresAt(String? raw) {
    if (raw == null) return null;
    final s = raw.trim();
    if (s.isEmpty) return null;
    final normalized = s.contains('T') ? s : s.replaceFirst(' ', 'T');
    return DateTime.tryParse(normalized);
  }

  /// Token + Ablauf in Speicher und Prefs schreiben (Login / Refresh).
  Future<void> applySession({
    required String newToken,
    String? expiresAt,
  }) async {
    token = newToken;
    tokenExpiresAt = parseExpiresAt(expiresAt);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(MobileAuthPrefs.token, newToken);
    final exp = expiresAt?.trim() ?? '';
    if (exp.isNotEmpty) {
      await prefs.setString(MobileAuthPrefs.tokenExpiresAt, exp);
    } else {
      await prefs.remove(MobileAuthPrefs.tokenExpiresAt);
    }
  }

  /// Offline / Timeout / Transportfehler (kein Stacktrace, kein Exception-Dump).
  static bool isOfflineCause(Object? cause) {
    if (cause == null) return false;
    if (cause is TimeoutException) return true;
    if (cause is http.ClientException) return true;
    final raw = cause.toString();
    return raw.contains('SocketException') ||
        raw.contains('HttpException') ||
        raw.contains('HandshakeException') ||
        raw.contains('TimeoutException') ||
        raw.contains('ClientException') ||
        raw.contains('Failed host lookup') ||
        raw.contains('Connection refused') ||
        raw.contains('Network is unreachable') ||
        raw.contains('Connection reset') ||
        raw.contains('Software caused connection abort') ||
        raw.contains('Connection timed out') ||
        raw.contains('OS Error');
  }

  /// Menschliche Meldung aus API-Body / HTTP-Status (ohne Plan-Codes).
  static String humanMessage({
    Map<String, dynamic>? body,
    int? statusCode,
    Object? cause,
  }) {
    final fromBody = body?['error']?.toString().trim();
    if (fromBody != null && fromBody.isNotEmpty) return fromBody;

    if (statusCode == 401) {
      return AppCopy.t('api.unauthorized');
    }
    if (statusCode == 403) {
      return AppCopy.t('api.forbidden');
    }
    if (statusCode == 404) {
      return AppCopy.t('api.http_not_found');
    }
    if (statusCode == 405) {
      return AppCopy.t('api.http_method');
    }
    if (statusCode == 503) {
      return AppCopy.t('api.http_unavailable');
    }
    if (statusCode != null && statusCode >= 500) {
      return AppCopy.t('api.http_server');
    }
    if (statusCode != null && statusCode >= 400) {
      return AppCopy.fill('api.http_rejected', {'status': '$statusCode'});
    }

    if (isOfflineCause(cause)) return offlineMessage;

    if (cause != null) {
      final raw = cause.toString().replaceFirst('Invalid argument(s): ', '').trim();
      if (raw.isEmpty || raw.startsWith('FormatException')) {
        return AppCopy.t('api.bad_response');
      }
      // Keine Exception-/Error-Klassenstrings in der UI (Stacktrace-Schutz).
      if (raw.contains('Exception') ||
          raw.contains('Error:') ||
          raw.contains('\n') ||
          raw.contains('#')) {
        return AppCopy.t('api.request_failed');
      }
      return raw;
    }
    return AppCopy.t('api.bad_response');
  }

  /// Einheitliche UI-Meldung aus catch (ApiException oder Transport).
  static String userFacingError(Object error) {
    if (error is ApiException) return error.message;
    return humanMessage(cause: error);
  }

  /// HTTP mit Timeout; Transportfehler → [ApiException] mit [offlineMessage].
  Future<T> _withTransportGuard<T>(Future<T> Function() send) async {
    try {
      return await send().timeout(requestTimeout);
    } on ApiException {
      rethrow;
    } on TimeoutException catch (_, st) {
      Error.throwWithStackTrace(ApiException(offlineMessage), st);
    } on http.ClientException catch (_, st) {
      Error.throwWithStackTrace(ApiException(offlineMessage), st);
    } catch (e, st) {
      if (isOfflineCause(e)) {
        Error.throwWithStackTrace(ApiException(offlineMessage), st);
      }
      rethrow;
    }
  }

  Map<String, dynamic>? _tryDecode(List<int> bytes) {
    if (bytes.isEmpty) return null;
    try {
      final decoded = jsonDecode(utf8.decode(bytes));
      if (decoded is Map<String, dynamic>) return decoded;
      if (decoded is Map) return Map<String, dynamic>.from(decoded);
    } catch (_) {}
    return null;
  }

  bool _isUnauthorized(int statusCode, Map<String, dynamic>? body) {
    if (statusCode == 401) return true;
    final code = body?['code']?.toString();
    return code == 'unauthorized';
  }

  Future<void> _ensureFreshToken() async {
    final t = token;
    if (t == null || t.isEmpty) return;
    final exp = tokenExpiresAt;
    if (exp == null) return;
    final threshold = DateTime.now().add(refreshSkew);
    if (exp.isAfter(threshold)) return;
    await _silentRefresh();
  }

  /// `POST /api/mobile/auth/refresh` — ohne Auth-Retry-Schleife.
  Future<bool> _silentRefresh() {
    if (_refreshInFlight != null) return _refreshInFlight!;
    return _refreshInFlight = _doSilentRefresh().whenComplete(() {
      _refreshInFlight = null;
    });
  }

  Future<bool> _doSilentRefresh() async {
    final t = token;
    if (t == null || t.isEmpty) return false;
    try {
      final res = await _withTransportGuard(
        () => http.post(
          _u('/api/mobile/auth/refresh'),
          headers: {
            'Content-Type': 'application/json',
            'X-App-Language': AppCopy.language,
            'Authorization': 'Bearer $t',
          },
          body: '{}',
        ),
      );
      final body = _tryDecode(res.bodyBytes);
      if (res.statusCode < 200 || res.statusCode >= 300 || body?['ok'] != true) {
        return false;
      }
      final data = body?['data'];
      if (data is! Map) return false;
      final map = Map<String, dynamic>.from(data);
      final newToken = map['token']?.toString() ?? '';
      if (newToken.isEmpty) return false;
      await applySession(
        newToken: newToken,
        expiresAt: map['expires_at']?.toString(),
      );
      return true;
    } catch (_) {
      return false;
    }
  }

  /// Ein Versuch: bei 401 einmal Silent Refresh + Request wiederholen.
  Future<T> _sendAuthed<T>(
    Future<T> Function() send, {
    required int Function(T result) statusCode,
    required List<int> Function(T result) bodyBytes,
  }) async {
    await _ensureFreshToken();
    var result = await send();
    if (_isUnauthorized(statusCode(result), _tryDecode(bodyBytes(result)))) {
      if (await _silentRefresh()) {
        result = await send();
      }
    }
    return result;
  }

  /// JSON-APIs: bei 401 Session-Callback + Exception; sonst Map (auch `ok:false`).
  Map<String, dynamic> _parseJsonBody(int statusCode, List<int> bytes) {
    final body = _tryDecode(bytes);
    if (_isUnauthorized(statusCode, body)) {
      _emitUnauthorized();
      throw ApiException(
        humanMessage(body: body, statusCode: 401),
        statusCode: 401,
        unauthorized: true,
      );
    }
    if (body == null) {
      throw ApiException(
        humanMessage(statusCode: statusCode),
        statusCode: statusCode,
      );
    }
    return body;
  }

  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    final res = await _sendAuthed(
      () => _withTransportGuard(
        () => http.post(_u(path), headers: _headers, body: jsonEncode(body)),
      ),
      statusCode: (r) => r.statusCode,
      bodyBytes: (r) => r.bodyBytes,
    );
    return _parseJsonBody(res.statusCode, res.bodyBytes);
  }

  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    final res = await _sendAuthed(
      () => _withTransportGuard(
        () => http.get(_u(path, q), headers: _authHeadersOnly),
      ),
      statusCode: (r) => r.statusCode,
      bodyBytes: (r) => r.bodyBytes,
    );
    return _parseJsonBody(res.statusCode, res.bodyBytes);
  }

  Future<({List<int> bytes, String? filename, String? mime})> getBinary(
    String path, [
    Map<String, String>? q,
  ]) async {
    final res = await _sendAuthed(
      () => _withTransportGuard(
        () => http.get(_u(path, q), headers: _authHeadersOnly),
      ),
      statusCode: (r) => r.statusCode,
      bodyBytes: (r) => r.bodyBytes,
    );
    final probe = _tryDecode(res.bodyBytes);
    if (_isUnauthorized(res.statusCode, probe)) {
      _emitUnauthorized();
      throw ApiException(
        humanMessage(body: probe, statusCode: 401),
        statusCode: 401,
        unauthorized: true,
      );
    }
    if (res.statusCode < 200 || res.statusCode >= 300) {
      throw ApiException(
        humanMessage(body: probe, statusCode: res.statusCode),
        statusCode: res.statusCode,
      );
    }
    String? filename;
    final disp = res.headers['content-disposition'];
    if (disp != null) {
      final m = RegExp(r'filename="?([^";]+)"?', caseSensitive: false).firstMatch(disp);
      filename = m?.group(1);
    }
    return (bytes: res.bodyBytes, filename: filename, mime: res.headers['content-type']);
  }

  Future<Map<String, dynamic>> postMultipart(
    String path, {
    required Map<String, String> fields,
    required String fileField,
    required String filePath,
    String? filename,
  }) async {
    Future<(int, List<int>)> send() async {
      final req = http.MultipartRequest('POST', _u(path));
      req.headers['X-App-Language'] = AppCopy.language;
      if (token != null) {
        req.headers['Authorization'] = 'Bearer $token';
      }
      req.fields.addAll(fields);
      final name = filename ?? p.basename(filePath);
      final ext = p.extension(name).toLowerCase().replaceFirst('.', '');
      MediaType? mime;
      switch (ext) {
        case 'pdf':
          mime = MediaType('application', 'pdf');
          break;
        case 'png':
          mime = MediaType('image', 'png');
          break;
        case 'jpg':
        case 'jpeg':
          mime = MediaType('image', 'jpeg');
          break;
        case 'webp':
          mime = MediaType('image', 'webp');
          break;
      }
      req.files.add(await http.MultipartFile.fromPath(
        fileField,
        filePath,
        filename: name,
        contentType: mime,
      ));
      final streamed = await _withTransportGuard(req.send);
      final body = await streamed.stream.toBytes();
      return (streamed.statusCode, body);
    }

    final result = await _sendAuthed(
      send,
      statusCode: (r) => r.$1,
      bodyBytes: (r) => r.$2,
    );
    return _parseJsonBody(result.$1, result.$2);
  }
}
