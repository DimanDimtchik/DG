import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import 'api_client.dart';
import 'format_de.dart';

const _localeDe = Locale('de', 'DE');

class AbsencesTab extends StatefulWidget {
  const AbsencesTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<AbsencesTab> createState() => _AbsencesTabState();
}

class _AbsencesTabState extends State<AbsencesTab> {
  late DateTime _month;
  Map<String, dynamic>? _data;
  String? _error;
  bool _loading = true;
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

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/absences', {'month': _monthKey});
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res['ok'] == true) {
          _data = Map<String, dynamic>.from(res['data'] as Map? ?? {});
        } else {
          _error = res['error']?.toString() ?? 'Abwesenheiten nicht ladbar';
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = ApiClient.userFacingError(e);
      });
    }
  }

  void _shiftMonth(int delta) {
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
    setState(() {});
  }

  Future<void> _pickEvidence() async {
    final picked = await FilePicker.platform.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
    );
    if (picked == null || picked.files.isEmpty) return;
    final f = picked.files.first;
    if (f.path == null) return;
    setState(() {
      _evidencePath = f.path;
      _evidenceName = f.name;
    });
  }

  Future<void> _submit() async {
    final type = _formType;
    if (type == null || type.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Bitte Abwesenheitsart wählen.')),
      );
      return;
    }
    if (_fromCtrl.text.isEmpty || _toCtrl.text.isEmpty || _reasonCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Von, Bis und Grund sind Pflicht.')),
      );
      return;
    }
    final typeMeta = _selectedTypeMeta();
    final ackText = typeMeta?['acknowledge_text']?.toString();
    if (ackText != null && ackText.isNotEmpty && !_acknowledged) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Bitte den Hinweis bestätigen (Checkbox).')),
      );
      return;
    }
    final fromDt = parseFlexibleDate(_fromCtrl.text);
    final toDt = parseFlexibleDate(_toCtrl.text);
    if (fromDt == null || toDt == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Bitte Datum als TT.MM.JJJJ wählen.')),
      );
      return;
    }
    final dateFrom = toApiDate(fromDt);
    final dateTo = toApiDate(toDt);
    setState(() => _submitting = true);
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
        final msg = (res['data'] is Map)
            ? ((res['data'] as Map)['message']?.toString() ?? 'Antrag gestellt.')
            : 'Antrag gestellt.';
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
        setState(() {
          _formType = null;
          _fromCtrl.clear();
          _toCtrl.clear();
          _reasonCtrl.clear();
          _halfDay = false;
          _acknowledged = false;
          _evidencePath = null;
          _evidenceName = null;
        });
        await _load();
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('${res['error'] ?? 'Antrag fehlgeschlagen'}')),
        );
      }
    } catch (e) {
      if (!mounted) return;
      setState(() => _submitting = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(ApiClient.userFacingError(e))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _data == null) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null && _data == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              FilledButton(onPressed: _load, child: const Text('Erneut laden')),
            ],
          ),
        ),
      );
    }

    final cal = Map<String, dynamic>.from(_data?['calendar'] as Map? ?? {});
    final days = (cal['days'] as List?) ?? const [];
    final legend = (cal['legend'] as List?) ?? (_data?['type_options'] as List?) ?? const [];
    final absences = (_data?['absences'] as List?) ?? const [];
    final typeOpts = (_data?['type_options'] as List?) ?? const [];
    final typeMeta = _selectedTypeMeta();
    final theme = Theme.of(context);

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 28),
        children: [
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
                          onPressed: () => _shiftMonth(-1),
                          icon: const Icon(Icons.chevron_left),
                        ),
                        Expanded(
                          child: Text(
                            cal['month_label']?.toString() ?? _monthKey,
                            textAlign: TextAlign.center,
                            style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                          ),
                        ),
                        IconButton(
                          tooltip: 'Nächster Monat',
                          onPressed: () => _shiftMonth(1),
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
                                          : (isOutline && accent != Colors.transparent
                                              ? accent
                                              : null),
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
                  if (m['allows_half_day'] != true) _halfDay = false;
                  if (m['needs_evidence'] != true) {
                    _evidencePath = null;
                    _evidenceName = null;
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
                onChanged: (v) => setState(() => _halfDay = v ?? false),
                title: const Text('Halber Tag (gleiches Von/Bis)'),
              ),
            if (typeMeta?['needs_evidence'] == true) ...[
              const SizedBox(height: 4),
              OutlinedButton.icon(
                onPressed: _pickEvidence,
                icon: const Icon(Icons.attach_file),
                label: Text(_evidenceName ?? 'Nachweis anhängen (optional)'),
              ),
              Text(
                'z. B. Attest — JPG/PNG/PDF',
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
              ),
            ],
            if ((typeMeta?['acknowledge_text']?.toString() ?? '').isNotEmpty)
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: _acknowledged,
                onChanged: (v) => setState(() => _acknowledged = v ?? false),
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
      ),
    );
  }
}
