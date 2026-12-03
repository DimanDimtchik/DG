import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http_parser/http_parser.dart';
import 'package:path/path.dart' as p;

import 'format_de.dart';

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
  ApiClient(String baseUrl, {this.token}) : baseUrl = normalizeBaseUrl(baseUrl);
  final String baseUrl;
  String? token;

  /// Wird bei HTTP 401 / `code=unauthorized` einmalig aufgerufen (Session beenden).
  void Function()? onUnauthorized;

  bool _unauthorizedNotified = false;

  Uri _u(String path, [Map<String, String>? q]) {
    final base = Uri.parse(baseUrl);
    final uri = base.replace(path: '${base.path.replaceAll(RegExp(r'/+$'), '')}$path');
    if (q == null || q.isEmpty) return uri;
    return uri.replace(queryParameters: q);
  }

  Map<String, String> get _headers => {
        'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  void _emitUnauthorized() {
    if (_unauthorizedNotified) return;
    _unauthorizedNotified = true;
    onUnauthorized?.call();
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
      return 'Sitzung abgelaufen. Bitte erneut anmelden.';
    }
    if (statusCode == 403) {
      return 'Keine Berechtigung für diese Aktion.';
    }
    if (statusCode == 404) {
      return 'Die angeforderte Funktion wurde nicht gefunden.';
    }
    if (statusCode == 405) {
      return 'Diese Aktion ist so nicht erlaubt.';
    }
    if (statusCode == 503) {
      return 'Der Dienst ist vorübergehend nicht erreichbar.';
    }
    if (statusCode != null && statusCode >= 500) {
      return 'Am Server ist ein Fehler aufgetreten. Bitte später erneut versuchen.';
    }
    if (statusCode != null && statusCode >= 400) {
      return 'Die Anfrage wurde abgelehnt (${statusCode}).';
    }

    if (cause != null) {
      final raw = cause.toString().replaceFirst('Invalid argument(s): ', '').trim();
      if (raw.isNotEmpty && !raw.startsWith('FormatException')) return raw;
    }
    return 'Unerwartete Antwort vom Server.';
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
    final res = await http.post(_u(path), headers: _headers, body: jsonEncode(body));
    return _parseJsonBody(res.statusCode, res.bodyBytes);
  }

  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    final res = await http.get(_u(path, q), headers: {
      if (token != null) 'Authorization': 'Bearer $token',
    });
    return _parseJsonBody(res.statusCode, res.bodyBytes);
  }

  Future<({List<int> bytes, String? filename, String? mime})> getBinary(
    String path, [
    Map<String, String>? q,
  ]) async {
    final res = await http.get(_u(path, q), headers: {
      if (token != null) 'Authorization': 'Bearer $token',
    });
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
    final req = http.MultipartRequest('POST', _u(path));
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
    final streamed = await req.send();
    final body = await streamed.stream.toBytes();
    return _parseJsonBody(streamed.statusCode, body);
  }
}
