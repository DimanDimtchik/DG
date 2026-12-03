import 'package:dg_mitarbeiter/docs_tab.dart';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('docsCanOpenDownloadedFile: Web nie, Desktop ja (VM-Test)', () {
    if (kIsWeb) {
      expect(docsCanOpenDownloadedFile(), isFalse);
      return;
    }
    // Cloud-/CI-Linux: Öffnen via xdg-open ist erlaubt.
    expect(docsCanOpenDownloadedFile(), isTrue);
  });
}
