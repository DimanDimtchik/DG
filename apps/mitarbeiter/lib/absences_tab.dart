import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import 'api_client.dart';
import 'format_de.dart';

const _localeDe = Locale('de', 'DE');

/// Lokale Antragsprüfung (ohne API). Rückgabe = erste Fehlermeldung oder null.
String? validateAbsenceDraft({
  required String? type,
  required String fromText,
  required String toText,
  required String reason,
  required bool halfDay,
  required bool acknowledged,
  required bool needsAcknowledge,
  required bool allowsHalfDay,
}) {
  if (type == null || type.isEmpty) {
    return 'Bitte Abwesenheitsart wählen.';
  }
  if (fromText.trim().isEmpty) {
    return 'Bitte „Von“-Datum wählen.';
  }
  if (toText.trim().isEmpty) {
    return 'Bitte „Bis“-Datum wählen.';
  }
  final fromDt = parseFlexibleDate(fromText);
  final toDt = parseFlexibleDate(toText);
  if (fromDt == null || toDt == null) {
    return 'Bitte Datum als TT.MM.JJJJ wählen.';
  }
  if (toDt.isBefore(fromDt)) {
    return '„Bis“ darf nicht vor „Von“ liegen.';
  }
  if (halfDay && !allowsHalfDay) {
    return 'Halber Tag ist für diese Art nicht möglich.';
  }
  if (halfDay && (fromDt.year != toDt.year || fromDt.month != toDt.month || fromDt.day != toDt.day)) {
    return 'Bei halbem Tag müssen Von und Bis derselbe Tag sein.';
  }
  if (reason.trim().isEmpty) {
    return 'Bitte einen kurzen Grund angeben.';
  }
  if (reason.trim().length > 500) {
    return 'Der Grund darf höchstens 500 Zeichen haben.';
  }
  if (needsAcknowledge && !acknowledged) {
    return 'Bitte den Hinweis bestätigen.';
  }
  return null;
}

class AbsencesTab extends StatefulWidget {
  const AbsencesTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<AbsencesTab> createState() => _AbsencesTabState();
}

class _AbsencesTabState extends State<AbsencesTab> {
  late DateTime _month;
  Map<String, dynamic>? _data;
  String? _loadError;
  String? _formError;
  String? _uploadError;
  bool _loading = true;
  int _loadSeq = 0;
  double _dragDx = 0;

  String? _formType;
  final _fromCtrl = TextEditingController();
  final _toCtrl = TextEditingController();
  final _reasonCtrl = TextEditingController();
  bool _halfDay = false;
  bool _acknowledged = false;
  String? _evidencePath;
  String? _evidenceName;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _month = DateTime(now.year, now.month, 1);
    _load();
  }

  @override
  void dispose() {
    _fromCtrl.dispose();
    _toCtrl.dispose();
    _reasonCtrl.dispose();
    super.dispose();
  }

  String get _monthKey =>
      '${_month.year.toString().padLeft(4, '0')}-${_month.month.toString().padLeft(2, '0')}';

  String get _monthFallbackLabel {
    const names = [
      'Januar',
      'Februar',
      'März',
      'April',
      'Mai',
      'Juni',
      'Juli',
      'August',
      'September',
      'Oktober',
      'November',
      'Dezember',
    ];
    return '${names[_month.month - 1]} ${_month.year}';
  }

  Future<void> _load() async {
    final seq = ++_loadSeq;
    final requestedMonth = _monthKey;
    setState(() {
      _loading = true;
      _loadError = null;
      // Kein alter Kalender unter neuem Monatstitel.
      _data = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/absences', {'month': requestedMonth});
      if (!mounted || seq != _loadSeq) return;
      setState(() {
        _loading = false;
        if (res['ok'] == true) {
          _data = Map<String, dynamic>.from(res['data'] as Map? ?? {});
          _loadError = null;
        } else {
          _data = null;
          _loadError = res['error']?.toString() ?? 'Abwesenheiten nicht ladbar.';
        }
      });
    } catch (e) {
      if (!mounted || seq != _loadSeq) return;
      setState(() {
        _loading = false;
        _data = null;
        _loadError = ApiClient.userFacingError(e);
      });
    }
  }

  void _shiftMonth(int delta) {
    if (_loading) return;
    setState(() {
      _month = DateTime(_month.year, _month.month + delta, 1);
    });
    _load();
  }

  Color _parseColor(String? hex, {double opacity = 1}) {
    if (hex == null || hex.isEmpty) return Colors.transparent;
    var h = hex.replaceFirst('#', '');
    if (h.length == 6) h = 'FF$h';
    try {
      return Color(int.parse(h, radix: 16)).withValues(alpha: opacity);
    } catch (_) {
      return Colors.transparent;
    }
  }

  /// Kurzbuchstabe: Rahmen bis Freigabe, volle Fläche danach (wie Kalender).
  Widget _typeBadge({required String? short, required String? colorHex, required String? status}) {
    final accent = _parseColor(colorHex);
    final label = (short ?? '').trim();
    final approved = status == 'approved';
    if (approved) {
      return CircleAvatar(
        backgroundColor: accent == Colors.transparent
            ? Colors.grey
            : accent.withValues(alpha: 0.85),
        child: Text(
          label,
          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12),
        ),
      );
    }
    return Container(
      width: 40,
      height: 40,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        border: Border.all(
          color: accent == Colors.transparent ? Colors.grey : accent,
          width: 2.5,
        ),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: accent == Colors.transparent ? Colors.grey : accent,
          fontWeight: FontWeight.bold,
          fontSize: 12,
        ),
      ),
    );
  }

  Map<String, dynamic>? _selectedTypeMeta() {
    final opts = (_data?['type_options'] as List?) ?? const [];
    for (final raw in opts) {
      final m = Map<String, dynamic>.from(raw as Map);
      if (m['type']?.toString() == _formType) return m;
    }
    return null;
  }

  Future<void> _pickDate(TextEditingController ctrl) async {
    final now = DateTime.now();
    final initial = parseFlexibleDate(ctrl.text) ?? now;
    final picked = await showDatePicker(
      context: context,
      locale: _localeDe,
      initialDate: initial,
      firstDate: DateTime(now.year - 1),
      lastDate: DateTime(now.year + 2),
    );
    if (picked == null) return;
    ctrl.text = formatDeDate(picked);
    setState(() {
      _formError = null;
    });
  }

  Future<void> _pickEvidence() async {
    setState(() => _uploadError = null);
    try {
      final picked = await FilePicker.platform.pickFiles(
        type: FileType.custom,
        allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
      );
      if (picked == null || picked.files.isEmpty) return;
      final f = picked.files.first;
      final path = f.path;
      if (path == null || path.isEmpty) {
        setState(() {
          _evidencePath = null;
          _evidenceName = null;
          _uploadError = 'Die ausgewählte Datei konnte nicht gelesen werden.';
        });
        return;
      }
      final name = (f.name).trim();
      final lower = name.toLowerCase();
      final okExt = lower.endsWith('.pdf') ||
          lower.endsWith('.jpg') ||
          lower.endsWith('.jpeg') ||
          lower.endsWith('.png') ||
          lower.endsWith('.webp');
      if (!okExt) {
        setState(() {
          _evidencePath = null;
          _evidenceName = null;
          _uploadError = 'Nur PDF, JPG, PNG oder WEBP sind erlaubt.';
        });
        return;
      }
      setState(() {
        _evidencePath = path;
        _evidenceName = name.isEmpty ? 'Nachweis' : name;
        _uploadError = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _evidencePath = null;
        _evidenceName = null;
        _uploadError = ApiClient.userFacingError(e);
      });
    }
  }

  void _clearEvidence() {
    setState(() {
      _evidencePath = null;
      _evidenceName = null;
      _uploadError = null;
    });
  }

  Future<void> _submit() async {
    final typeMeta = _selectedTypeMeta();
    final ackText = typeMeta?['acknowledge_text']?.toString() ?? '';
    final msg = validateAbsenceDraft(
      type: _formType,
      fromText: _fromCtrl.text,
      toText: _toCtrl.text,
      reason: _reasonCtrl.text,
      halfDay: _halfDay,
      acknowledged: _acknowledged,
      needsAcknowledge: ackText.isNotEmpty,
      allowsHalfDay: typeMeta?['allows_half_day'] == true,
    );
    if (msg != null) {
      setState(() => _formError = msg);
      return;
    }

    final type = _formType!;
    final fromDt = parseFlexibleDate(_fromCtrl.text)!;
    final toDt = parseFlexibleDate(_toCtrl.text)!;
    final dateFrom = toApiDate(fromDt);
    final dateTo = toApiDate(toDt);

    setState(() {
      _submitting = true;
      _formError = null;
      _uploadError = null;
    });
    try {
      Map<String, dynamic> res;
      if (_evidencePath != null) {
        res = await widget.client.postMultipart(
          '/api/mobile/staff/absences',
          fields: {
            'type': type,
            'date_from': dateFrom,
            'date_to': dateTo,
            'reason': _reasonCtrl.text.trim(),
            if (_halfDay) 'half_day': '1',
            if (_acknowledged) 'acknowledge': '1',
          },
          fileField: 'evidence',
          filePath: _evidencePath!,
          filename: _evidenceName,
        );
      } else {
        res = await widget.client.post('/api/mobile/staff/absences', {
          'type': type,
          'date_from': dateFrom,
          'date_to': dateTo,
          'reason': _reasonCtrl.text.trim(),
          if (_halfDay) 'half_day': true,
          if (_acknowledged) 'acknowledge': true,
        });
      }
      if (!mounted) return;
      setState(() => _submitting = false);
      if (res['ok'] == true) {
        final okMsg = (res['data'] is Map)
            ? ((res['data'] as Map)['message']?.toString() ?? 'Antrag gestellt.')
            : 'Antrag gestellt.';
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(okMsg)));
        setState(() {
          _formType = null;
          _fromCtrl.clear();
          _toCtrl.clear();
          _reasonCtrl.clear();
          _halfDay = false;
          _acknowledged = false;
          _evidencePath = null;
          _evidenceName = null;
          _formError = null;
          _uploadError = null;
        });
        await _load();
      } else {
        final err = res['error']?.toString() ?? 'Antrag fehlgeschlagen.';
        // Upload-/Serverfehler am Formular sichtbar, nicht nur SnackBar.
        setState(() {
          if (_evidencePath != null) {
            _uploadError = err;
          } else {
            _formError = err;
          }
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _submitting = false;
        final text = ApiClient.userFacingError(e);
        if (_evidencePath != null) {
          _uploadError = text;
        } else {
          _formError = text;
        }
      });
    }
  }

  Widget _errorBanner({
    required ThemeData theme,
    required String message,
    required VoidCallback onDismiss,
    VoidCallback? onRetry,
  }) {
    return Material(
      color: theme.colorScheme.errorContainer,
      borderRadius: BorderRadius.circular(12),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 10, 4, 10),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.error_outline, color: theme.colorScheme.onErrorContainer),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                message,
                style: theme.textTheme.bodyMedium?.copyWith(
                  color: theme.colorScheme.onErrorContainer,
                ),
              ),
            ),
            if (onRetry != null)
              TextButton(
                onPressed: onRetry,
                child: Text(
                  'Erneut',
                  style: TextStyle(color: theme.colorScheme.onErrorContainer),
                ),
              ),
            IconButton(
              tooltip: 'Schließen',
              onPressed: onDismiss,
              icon: Icon(Icons.close, color: theme.colorScheme.onErrorContainer),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return RefreshIndicator(
      onRefresh: _load,
      child: _buildBody(theme),
    );
  }

  Widget _buildBody(ThemeData theme) {
    if (_loading && _data == null && _loadError == null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: const [
          SizedBox(height: 160),
          Center(child: CircularProgressIndicator()),
        ],
      );
    }

    final cal = Map<String, dynamic>.from(_data?['calendar'] as Map? ?? {});
    final days = (cal['days'] as List?) ?? const [];
    final legend = (cal['legend'] as List?) ?? (_data?['type_options'] as List?) ?? const [];
    final absences = (_data?['absences'] as List?) ?? const [];
    final typeOpts = (_data?['type_options'] as List?) ?? const [];
    final typeMeta = _selectedTypeMeta();
    final monthLabel = cal['month_label']?.toString().trim();
    final showMonthLabel =
        (monthLabel != null && monthLabel.isNotEmpty) ? monthLabel : _monthFallbackLabel;

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(12, 12, 12, 28),
      children: [
        if (_loadError != null) ...[
          _errorBanner(
            theme: theme,
            message: _loadError!,
            onDismiss: () => setState(() => _loadError = null),
            onRetry: _load,
          ),
          const SizedBox(height: 12),
        ],
        GestureDetector(
          onHorizontalDragUpdate: (d) => _dragDx += d.delta.dx,
          onHorizontalDragEnd: (_) {
            if (_dragDx > 60) {
              _shiftMonth(-1);
            } else if (_dragDx < -60) {
              _shiftMonth(1);
            }
            _dragDx = 0;
          },
          child: Card(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(8, 10, 8, 12),
              child: Column(
                children: [
                  Row(
                    children: [
                      IconButton(
                        tooltip: 'Vorheriger Monat',
                        onPressed: _loading ? null : () => _shiftMonth(-1),
                        icon: const Icon(Icons.chevron_left),
                      ),
                      Expanded(
                        child: Text(
                          showMonthLabel,
                          textAlign: TextAlign.center,
                          style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                        ),
                      ),
                      IconButton(
                        tooltip: 'Nächster Monat',
                        onPressed: _loading ? null : () => _shiftMonth(1),
                        icon: const Icon(Icons.chevron_right),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So']
                        .map(
                          (w) => Expanded(
                            child: Text(
                              w,
                              textAlign: TextAlign.center,
                              style: theme.textTheme.labelSmall?.copyWith(
                                color: theme.colorScheme.onSurfaceVariant,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                        )
                        .toList(),
                  ),
                  const SizedBox(height: 6),
                  if (_loading)
                    const Padding(
                      padding: EdgeInsets.all(24),
                      child: CircularProgressIndicator(),
                    )
                  else if (days.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 20, horizontal: 12),
                      child: Text(
                        _loadError != null
                            ? 'Kalender für diesen Monat nicht geladen.'
                            : 'Für diesen Monat liegen keine Kalendertage vor.',
                        textAlign: TextAlign.center,
                        style: theme.textTheme.bodyMedium?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                      ),
                    )
                  else
                    GridView.builder(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      itemCount: days.length,
                      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                        crossAxisCount: 7,
                        mainAxisSpacing: 4,
                        crossAxisSpacing: 4,
                        childAspectRatio: 0.72,
                      ),
                      itemBuilder: (context, i) {
                        final day = Map<String, dynamic>.from(days[i] as Map);
                        final inMonth = day['in_month'] == true;
                        final absence = day['absence'] is Map
                            ? Map<String, dynamic>.from(day['absence'] as Map)
                            : null;
                        final style = (day['display_style'] ?? '').toString();
                        final isFill = style == 'fill' ||
                            (style.isEmpty &&
                                absence != null &&
                                absence['status']?.toString() == 'approved');
                        final isOutline = style == 'outline' ||
                            (style.isEmpty &&
                                absence != null &&
                                absence['status']?.toString() != 'approved');
                        final colorHex = (day['display_color'] ?? absence?['color'])?.toString();
                        final accent = absence != null
                            ? _parseColor(colorHex, opacity: 1)
                            : Colors.transparent;
                        final fillColor = isFill && accent != Colors.transparent
                            ? accent.withValues(alpha: 0.85)
                            : (accent == Colors.transparent
                                ? theme.colorScheme.surfaceContainerHighest.withValues(alpha: 0.35)
                                : theme.colorScheme.surfaceContainerHighest.withValues(alpha: 0.25));
                        final planned = (day['planned_display'] ?? '').toString();
                        final textOnFill = isFill && accent != Colors.transparent;
                        return Opacity(
                          opacity: inMonth ? 1 : 0.35,
                          child: Container(
                            decoration: BoxDecoration(
                              color: fillColor,
                              borderRadius: BorderRadius.circular(8),
                              border: () {
                                if (isOutline && accent != Colors.transparent) {
                                  return Border.all(color: accent, width: 2.5);
                                }
                                if (day['is_today'] == true) {
                                  return Border.all(color: theme.colorScheme.primary, width: 2);
                                }
                                return null;
                              }(),
                            ),
                            padding: const EdgeInsets.all(3),
                            child: Column(
                              children: [
                                Text(
                                  '${day['day']}',
                                  style: TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 13,
                                    color: textOnFill
                                        ? Colors.white
                                        : (isOutline && accent != Colors.transparent ? accent : null),
                                  ),
                                ),
                                if (absence != null)
                                  Text(
                                    '${absence['type_short'] ?? ''}',
                                    style: TextStyle(
                                      fontSize: 10,
                                      fontWeight: FontWeight.w700,
                                      color: textOnFill
                                          ? Colors.white
                                          : (accent != Colors.transparent
                                              ? accent
                                              : theme.colorScheme.primary),
                                    ),
                                  ),
                                if (planned.isNotEmpty)
                                  Text(
                                    planned,
                                    style: TextStyle(
                                      fontSize: 9,
                                      color: textOnFill
                                          ? Colors.white.withValues(alpha: 0.9)
                                          : theme.colorScheme.onSurfaceVariant,
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
                  const SizedBox(height: 8),
                  Text(
                    'Rahmen = beantragt · volle Farbe = freigegeben · Wischen oder Pfeile',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        if (_data != null) ...[
          const SizedBox(height: 12),
          Text('Legende', style: theme.textTheme.titleSmall),
          const SizedBox(height: 6),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              ...legend.map((raw) {
                final m = Map<String, dynamic>.from(raw as Map);
                return Chip(
                  avatar: CircleAvatar(
                    backgroundColor: _parseColor(m['color']?.toString()),
                    radius: 8,
                    child: Text(
                      '${m['short'] ?? ''}',
                      style: const TextStyle(fontSize: 9, color: Colors.white, fontWeight: FontWeight.bold),
                    ),
                  ),
                  label: Text('${m['label'] ?? m['type']}'),
                  visualDensity: VisualDensity.compact,
                );
              }),
              Chip(
                avatar: CircleAvatar(
                  backgroundColor: theme.colorScheme.surfaceContainerHighest,
                  radius: 8,
                ),
                label: const Text('Sollzeit (h)'),
                visualDensity: VisualDensity.compact,
              ),
            ],
          ),
          const SizedBox(height: 18),
          Text('Abwesenheitsantrag', style: theme.textTheme.titleMedium),
          const SizedBox(height: 4),
          Text(
            'Wie auf der Stempeluhr: Art wählen, Zeitraum, Grund — HR bestätigt.',
            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
          if (_formError != null) ...[
            const SizedBox(height: 10),
            _errorBanner(
              theme: theme,
              message: _formError!,
              onDismiss: () => setState(() => _formError = null),
            ),
          ],
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: typeOpts.map((raw) {
              final m = Map<String, dynamic>.from(raw as Map);
              final t = m['type']?.toString() ?? '';
              final selected = _formType == t;
              return ChoiceChip(
                selected: selected,
                label: Text('${m['label']}'),
                selectedColor: _parseColor(m['color']?.toString(), opacity: 0.35),
                onSelected: (_) => setState(() {
                  _formType = t;
                  _acknowledged = false;
                  _formError = null;
                  if (m['allows_half_day'] != true) _halfDay = false;
                  if (m['needs_evidence'] != true) {
                    _evidencePath = null;
                    _evidenceName = null;
                    _uploadError = null;
                  }
                }),
              );
            }).toList(),
          ),
          if (_formType != null) ...[
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _fromCtrl,
                    readOnly: true,
                    decoration: const InputDecoration(
                      labelText: 'Von',
                      hintText: 'TT.MM.JJJJ',
                      border: OutlineInputBorder(),
                      suffixIcon: Icon(Icons.event),
                    ),
                    onTap: () => _pickDate(_fromCtrl),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: TextField(
                    controller: _toCtrl,
                    readOnly: true,
                    decoration: const InputDecoration(
                      labelText: 'Bis',
                      hintText: 'TT.MM.JJJJ',
                      border: OutlineInputBorder(),
                      suffixIcon: Icon(Icons.event),
                    ),
                    onTap: () => _pickDate(_toCtrl),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _reasonCtrl,
              maxLines: 3,
              maxLength: 500,
              onChanged: (_) {
                if (_formError != null) setState(() => _formError = null);
              },
              decoration: const InputDecoration(
                labelText: 'Grund',
                hintText: 'Kurz begründen',
                border: OutlineInputBorder(),
              ),
            ),
            if (typeMeta?['allows_half_day'] == true)
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: _halfDay,
                onChanged: (v) => setState(() {
                  _halfDay = v ?? false;
                  _formError = null;
                }),
                title: const Text('Halber Tag (gleiches Von/Bis)'),
              ),
            if (typeMeta?['needs_evidence'] == true) ...[
              const SizedBox(height: 4),
              if (_uploadError != null) ...[
                _errorBanner(
                  theme: theme,
                  message: _uploadError!,
                  onDismiss: () => setState(() => _uploadError = null),
                ),
                const SizedBox(height: 8),
              ],
              OutlinedButton.icon(
                onPressed: _submitting ? null : _pickEvidence,
                icon: const Icon(Icons.attach_file),
                label: Text(_evidenceName ?? 'Nachweis anhängen (optional)'),
              ),
              if (_evidenceName != null) ...[
                const SizedBox(height: 4),
                TextButton.icon(
                  onPressed: _submitting ? null : _clearEvidence,
                  icon: const Icon(Icons.close, size: 18),
                  label: const Text('Anhang entfernen'),
                ),
              ],
              Text(
                'z. B. Attest — JPG/PNG/PDF/WEBP',
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
              ),
            ],
            if ((typeMeta?['acknowledge_text']?.toString() ?? '').isNotEmpty)
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: _acknowledged,
                onChanged: (v) => setState(() {
                  _acknowledged = v ?? false;
                  _formError = null;
                }),
                controlAffinity: ListTileControlAffinity.leading,
                title: Text(
                  typeMeta!['acknowledge_text'].toString(),
                  style: theme.textTheme.bodyMedium,
                ),
              ),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: _submitting ? null : _submit,
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
              child: _submitting
                  ? const SizedBox(
                      width: 22,
                      height: 22,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Text('Beantragen'),
            ),
          ],
          const SizedBox(height: 20),
          Text('Meine Anträge (${_month.year})', style: theme.textTheme.titleSmall),
          const SizedBox(height: 6),
          if (absences.isEmpty)
            Text(
              'Noch keine Einträge.',
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
            )
          else
            ...absences.map((raw) {
              final r = Map<String, dynamic>.from(raw as Map);
              return Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  leading: _typeBadge(
                    short: r['type_short']?.toString(),
                    colorHex: r['color']?.toString(),
                    status: r['status']?.toString(),
                  ),
                  title: Text('${r['type_label']} · ${r['status_label']}'),
                  subtitle: Text(
                    '${formatDeDate(r['date_from'])} – ${formatDeDate(r['date_to'])} (${r['days_count']} T.)',
                  ),
                ),
              );
            }),
        ],
      ],
    );
  }
}
