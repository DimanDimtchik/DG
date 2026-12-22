import 'dart:async';

import 'package:dg_mitarbeiter/api_client.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

import 'catalog_harness.dart';

void main() {
  setUpAll(() async {
    await bindTestCatalog();
  });

  test('Offline/Timeout → fester CRM-Text ohne Exception-Dump', () {
    expect(
      ApiClient.humanMessage(cause: TimeoutException('x')),
      ApiClient.offlineMessage,
    );
    expect(
      ApiClient.humanMessage(cause: http.ClientException('Connection failed')),
      ApiClient.offlineMessage,
    );
    expect(
      ApiClient.humanMessage(cause: Exception('SocketException: Failed host lookup')),
      ApiClient.offlineMessage,
    );
    expect(ApiClient.offlineMessage, 'Keine Verbindung zur CRM-Adresse.');
  });

  test('userFacingError nutzt ApiException.message', () {
    final err = ApiException(ApiClient.offlineMessage);
    expect(ApiClient.userFacingError(err), ApiClient.offlineMessage);
    expect(err.toString(), ApiClient.offlineMessage);
  });
}
