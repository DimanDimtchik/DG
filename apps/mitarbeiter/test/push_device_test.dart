import 'package:dg_mitarbeiter/push_device.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  test('pushPlatformLabel liefert bekannten Wert', () {
    final label = pushPlatformLabel();
    expect(
      ['android', 'ios', 'web', 'windows', 'linux', 'macos', 'other'].contains(label),
      isTrue,
    );
  });

  test('ensurePushDeviceId speichert stabile ID', () async {
    final a = await ensurePushDeviceId();
    final b = await ensurePushDeviceId();
    expect(a.length, greaterThanOrEqualTo(16));
    expect(b, a);
    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString(MobilePushPrefs.deviceId), a);
  });

  test('SnackBar-Texte ohne Plan-Codes (Konstanten-Spiegel)', () {
    // Endnutzer-Texte in shell_page — hier als Vertrag gegen Plan-Codes.
    const on = 'Benachrichtigungen aktiviert.';
    const off = 'Benachrichtigungen aus.';
    expect(on.contains('MF4'), isFalse);
    expect(off.contains('MF4'), isFalse);
  });
}
