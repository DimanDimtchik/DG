import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';

/// Prefs für Geräte-Push (MF4b) — getrennt vom Auth-Token.
class MobilePushPrefs {
  MobilePushPrefs._();

  static const enabled = 'push_enabled';
  static const deviceId = 'push_device_id';
}

/// Stabile Geräte-ID für Push-Registrierung (FCM-Token folgt, wenn Instanz FCM aktiviert).
Future<String> ensurePushDeviceId() async {
  final p = await SharedPreferences.getInstance();
  var id = (p.getString(MobilePushPrefs.deviceId) ?? '').trim();
  if (id.length >= 16) return id;
  final rnd = Random.secure();
  final bytes = List<int>.generate(24, (_) => rnd.nextInt(256));
  id = base64UrlEncode(bytes).replaceAll('=', '');
  await p.setString(MobilePushPrefs.deviceId, id);
  return id;
}

String pushPlatformLabel() {
  if (kIsWeb) return 'web';
  return switch (defaultTargetPlatform) {
    TargetPlatform.android => 'android',
    TargetPlatform.iOS => 'ios',
    TargetPlatform.windows => 'windows',
    TargetPlatform.macOS => 'macos',
    TargetPlatform.linux => 'linux',
    _ => 'other',
  };
}

/// Nach Login / Session-Restore: Gerät am CRM registrieren (Default an).
Future<void> registerPushDevice(ApiClient client) async {
  final p = await SharedPreferences.getInstance();
  if (p.getBool(MobilePushPrefs.enabled) == false) return;
  final token = await ensurePushDeviceId();
  try {
    await client.post('/api/mobile/staff/push/register', {
      'app_id': 'mitarbeiter',
      'platform': pushPlatformLabel(),
      'token': token,
    });
    await p.setBool(MobilePushPrefs.enabled, true);
  } catch (_) {
    // App bleibt nutzbar, auch wenn Push-Registrierung scheitert.
  }
}

Future<void> unregisterPushDevice(ApiClient client) async {
  final p = await SharedPreferences.getInstance();
  final token = (p.getString(MobilePushPrefs.deviceId) ?? '').trim();
  if (token.isEmpty) return;
  try {
    await client.post('/api/mobile/staff/push/unregister', {'token': token});
  } catch (_) {}
}
