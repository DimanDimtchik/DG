import 'package:intl/intl.dart';

final _deDate = DateFormat('dd.MM.yyyy', 'de_DE');
final _deDateTime = DateFormat('dd.MM.yyyy HH:mm', 'de_DE');

/// Anzeige: TT.MM.JJJJ (ISO oder schon deutsch).
String formatDeDate(Object? raw) {
  if (raw is DateTime) return _deDate.format(raw);
  final s = raw?.toString().trim() ?? '';
  if (s.isEmpty) return '';
  final dt = DateTime.tryParse(s.replaceFirst(' ', 'T'));
  if (dt != null) return _deDate.format(dt);
  final m = RegExp(r'^(\d{1,2})\.(\d{1,2})\.(\d{4})$').firstMatch(s);
  if (m != null) {
    final d = int.parse(m.group(1)!);
    final mo = int.parse(m.group(2)!);
    final y = int.parse(m.group(3)!);
    return _deDate.format(DateTime(y, mo, d));
  }
  return s;
}

String formatDeDateTime(Object? raw) {
  if (raw is DateTime) return _deDateTime.format(raw);
  final s = raw?.toString().trim() ?? '';
  if (s.isEmpty) return '';
  final dt = DateTime.tryParse(s.replaceFirst(' ', 'T'));
  if (dt != null) return _deDateTime.format(dt);
  return formatDeDate(s);
}

/// ISO-Datum (yyyy-MM-dd…) → deutsch, sonst unverändert.
String formatDeIfDate(Object? raw) {
  final s = raw?.toString().trim() ?? '';
  if (s.isEmpty) return '';
  if (RegExp(r'^\d{4}-\d{2}-\d{2}').hasMatch(s)) return formatDeDate(s);
  return s;
}

DateTime? parseFlexibleDate(String raw) {
  final s = raw.trim();
  if (s.isEmpty) return null;
  final iso = DateTime.tryParse(s);
  if (iso != null) return iso;
  final m = RegExp(r'^(\d{1,2})\.(\d{1,2})\.(\d{4})$').firstMatch(s);
  if (m != null) {
    return DateTime(int.parse(m.group(3)!), int.parse(m.group(2)!), int.parse(m.group(1)!));
  }
  return null;
}

String toApiDate(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

String normalizeBaseUrl(String raw) {
  var u = raw.trim();
  if (u.isEmpty) {
    throw ArgumentError('CRM-Adresse fehlt.');
  }
  if (!u.contains('://')) {
    u = 'https://$u';
  }
  u = u.replaceAll(RegExp(r'/+$'), '');
  final parsed = Uri.tryParse(u);
  if (parsed == null || !parsed.hasScheme || parsed.host.isEmpty) {
    throw ArgumentError('Ungültige CRM-Adresse. Beispiel: https://dg.ganz-om.de');
  }
  return u;
}
