import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http_parser/http_parser.dart';
import 'package:path/path.dart' as p;

import 'format_de.dart';

class ApiClient {
  ApiClient(String baseUrl, {this.token}) : baseUrl = normalizeBaseUrl(baseUrl);
  final String baseUrl;
  String? token;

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

  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    final res = await http.post(_u(path), headers: _headers, body: jsonEncode(body));
    return jsonDecode(utf8.decode(res.bodyBytes)) as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> get(String path, [Map<String, String>? q]) async {
    final res = await http.get(_u(path, q), headers: {
      if (token != null) 'Authorization': 'Bearer $token',
    });
    return jsonDecode(utf8.decode(res.bodyBytes)) as Map<String, dynamic>;
  }

  Future<({List<int> bytes, String? filename, String? mime})> getBinary(
    String path, [
    Map<String, String>? q,
  ]) async {
    final res = await http.get(_u(path, q), headers: {
      if (token != null) 'Authorization': 'Bearer $token',
    });
    if (res.statusCode < 200 || res.statusCode >= 300) {
      throw Exception('Download fehlgeschlagen (${res.statusCode}).');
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
    return jsonDecode(utf8.decode(body)) as Map<String, dynamic>;
  }
}
