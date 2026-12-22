import 'dart:io' show File;

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import 'api_client.dart';
import 'format_de.dart';
import 'inventory_tab.dart';

/// Woher der Fotonachweis kommt. Die Wahl startet erst nach einem Tipp.
enum JobPhotoSource { camera, gallery }

/// Ausgewähltes Foto. Der Pfad bleibt lokal, bis die App ihn hochlädt.
class JobPickedPhoto {
  const JobPickedPhoto({required this.path, required this.name});
  final String path;
  final String name;
}

typedef JobPhotoPicker = Future<JobPickedPhoto?> Function(JobPhotoSource source);

const _photoExtensions = ['jpg', 'jpeg', 'png', 'webp'];
const _photoMaxBytes = 25 * 1024 * 1024;

/// Kamera oder Galerie. Ohne Nutzeraktion wird nichts geöffnet.
Future<JobPickedPhoto?> pickJobPhoto(JobPhotoSource source) async {
  if (source == JobPhotoSource.camera) {
    final shot = await ImagePicker().pickImage(source: ImageSource.camera);
    if (shot == null) return null;
    final name = shot.name.trim().isNotEmpty ? shot.name.trim() : 'foto.jpg';
    return JobPickedPhoto(path: shot.path, name: name);
  }
  final picked = await FilePicker.platform.pickFiles(
    type: FileType.custom,
    allowedExtensions: _photoExtensions,
  );
  if (picked == null || picked.files.isEmpty) return null;
  final file = picked.files.first;
  final path = file.path;
  if (path == null || path.isEmpty) {
    throw ApiException('Die ausgewählte Datei konnte nicht gelesen werden.');
  }
  final name = file.name.trim().isNotEmpty ? file.name.trim() : 'foto.jpg';
  return JobPickedPhoto(path: path, name: name);
}

/// Liste der eigenen offenen Aufträge. Tipp öffnet die Akte.
class JobsTab extends StatefulWidget {
  const JobsTab({super.key, required this.client, this.pickPhoto});
  final ApiClient client;
  final JobPhotoPicker? pickPhoto;

  @override
  State<JobsTab> createState() => _JobsTabState();
}

class _JobsTabState extends State<JobsTab> {
  List<Map<String, dynamic>> _jobs = [];
  String? _disabledMessage;
  String? _loadError;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/jobs');
      if (!mounted) return;
      if (res['ok'] == true) {
        final data = res['data'] is Map ? Map<String, dynamic>.from(res['data'] as Map) : <String, dynamic>{};
        final enabled = data['enabled'] != false;
        final raw = (data['jobs'] as List?) ?? const [];
        setState(() {
          _loading = false;
          _loadError = null;
          _disabledMessage = enabled
              ? null
              : (data['message']?.toString().trim().isNotEmpty == true
                  ? data['message'].toString()
                  : 'Die Auftragsbearbeitung ist aus.');
          _jobs = enabled
              ? raw
                  .whereType<Map>()
                  .map((row) => Map<String, dynamic>.from(row))
                  .toList()
              : [];
        });
      } else {
        setState(() {
          _loading = false;
          _jobs = [];
          _disabledMessage = null;
          _loadError = res['error']?.toString() ?? 'Aufträge nicht ladbar.';
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _jobs = [];
        _disabledMessage = null;
        _loadError = ApiClient.userFacingError(e);
      });
    }
  }

  Future<void> _open(Map<String, dynamic> job) async {
    final id = int.tryParse('${job['id'] ?? ''}') ?? 0;
    if (id < 1) return;
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => JobFilePage(
          client: widget.client,
          jobId: id,
          pickPhoto: widget.pickPhoto,
        ),
      ),
    );
    if (mounted) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_loadError != null) {
      return _MessagePane(
        text: _loadError!,
        onRetry: _load,
      );
    }
    if (_disabledMessage != null) {
      return _MessagePane(text: _disabledMessage!);
    }
    if (_jobs.isEmpty) {
      return RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const [
            SizedBox(height: 120),
            Padding(
              padding: EdgeInsets.symmetric(horizontal: 24),
              child: Text(
                'Keine offenen Aufträge.',
                textAlign: TextAlign.center,
              ),
            ),
          ],
        ),
      );
    }
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        physics: const AlwaysScrollableScrollPhysics(),
        itemCount: _jobs.length,
        separatorBuilder: (_, __) => const Divider(height: 1),
        itemBuilder: (_, i) {
          final job = _jobs[i];
          final title = (job['title']?.toString().trim().isNotEmpty == true)
              ? job['title'].toString()
              : 'Auftrag';
          final status = job['status_label']?.toString().trim() ?? '';
          final customer = job['customer']?.toString().trim() ?? '';
          final due = formatDeDate(job['due_date']);
          final bits = <String>[
            if (status.isNotEmpty) status,
            if (customer.isNotEmpty) customer,
            if (due.isNotEmpty) 'Frist $due',
          ];
          return ListTile(
            title: Text(title),
            subtitle: bits.isEmpty ? null : Text(bits.join(' · ')),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => _open(job),
          );
        },
      ),
    );
  }
}

/// Akte eines zugewiesenen Auftrags. Abnahme, Foto, Bemerkung und Stand.
class JobFilePage extends StatefulWidget {
  const JobFilePage({
    super.key,
    required this.client,
    required this.jobId,
    this.pickPhoto,
  });
  final ApiClient client;
  final int jobId;
  final JobPhotoPicker? pickPhoto;

  @override
  State<JobFilePage> createState() => _JobFilePageState();
}

class _JobFilePageState extends State<JobFilePage> {
  final _noteCtrl = TextEditingController();
  Map<String, dynamic>? _file;
  String? _loadError;
  String? _actionError;
  String? _chosenStatus;
  bool _loading = true;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _noteCtrl.dispose();
    super.dispose();
  }

  Future<void> _load({bool keepError = false}) async {
    setState(() {
      _loading = true;
      _loadError = null;
      if (!keepError) _actionError = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/jobs/${widget.jobId}');
      if (!mounted) return;
      if (res['ok'] == true && res['data'] is Map) {
        var file = Map<String, dynamic>.from(res['data'] as Map);
        if (file['acceptance'] is Map) {
          final acceptance = await widget.client.get('/api/mobile/staff/jobs/${widget.jobId}/acceptance');
          if (!mounted) return;
          if (acceptance['ok'] == true && acceptance['data'] is Map) {
            file['acceptance'] = Map<String, dynamic>.from(acceptance['data'] as Map);
            final again = await widget.client.get('/api/mobile/staff/jobs/${widget.jobId}');
            if (!mounted) return;
            if (again['ok'] == true && again['data'] is Map) {
              final fresh = Map<String, dynamic>.from(again['data'] as Map);
              fresh['acceptance'] = file['acceptance'];
              file = fresh;
            }
          }
        }
        setState(() {
          _loading = false;
          _file = file;
          _loadError = null;
          final keys = _nextStatuses(file).map((row) => row['key']!).toSet();
          if (_chosenStatus != null && !keys.contains(_chosenStatus)) {
            _chosenStatus = null;
          }
        });
      } else {
        setState(() {
          _loading = false;
          _file = null;
          _loadError = res['error']?.toString() ?? 'Auftrag nicht gefunden.';
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _file = null;
        _loadError = ApiClient.userFacingError(e);
      });
    }
  }

  Future<void> _reportEquipment(Map<String, dynamic> row) async {
    final assetId = int.tryParse('${row['team_asset_id'] ?? ''}') ?? 0;
    if (assetId < 1 || _busy) return;
    setState(() {
      _busy = true;
      _actionError = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/inventory');
      if (!mounted) return;
      if (res['ok'] != true || res['data'] is! Map) {
        setState(() {
          _actionError = res['error']?.toString() ?? 'Inventar konnte nicht gelesen werden.';
        });
        return;
      }
      final data = Map<String, dynamic>.from(res['data'] as Map);
      final saved = await showLocationReport(
        context,
        client: widget.client,
        assetId: assetId,
        title: row['label']?.toString().trim().isNotEmpty == true ? row['label'].toString() : 'Mittel',
        places: mapList(data['places']),
        vehicles: mapList(data['vehicles']),
      );
      if (!mounted) return;
      if (saved) {
        await _load();
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _actionError = ApiClient.userFacingError(e);
      });
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _run(Future<Map<String, dynamic>> Function() action) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _actionError = null;
    });
    try {
      final res = await action();
      if (!mounted) return;
      if (res['ok'] == true) {
        await _load();
      } else {
        setState(() {
          _actionError = res['error']?.toString() ?? 'Die Aktion wurde abgelehnt.';
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _actionError = ApiClient.userFacingError(e);
      });
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _saveNote() async {
    final text = _noteCtrl.text.trim();
    if (text.isEmpty) {
      setState(() => _actionError = 'Bitte eine Bemerkung schreiben.');
      return;
    }
    await _run(() => widget.client.post(
          '/api/mobile/staff/jobs/${widget.jobId}/notes',
          {'text': text},
        ));
    if (mounted && _actionError == null) {
      _noteCtrl.clear();
    }
  }

  Future<void> _fulfill(int itemId) async {
    await _run(() => widget.client.post(
          '/api/mobile/staff/jobs/${widget.jobId}/acceptance/fulfill',
          {'item_id': itemId},
        ));
  }

  Future<void> _addPhoto(int itemId) async {
    final source = await showModalBottomSheet<JobPhotoSource>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Kamera'),
              onTap: () => Navigator.of(ctx).pop(JobPhotoSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_outlined),
              title: const Text('Galerie'),
              onTap: () => Navigator.of(ctx).pop(JobPhotoSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null || !mounted) return;
    try {
      final picker = widget.pickPhoto ?? pickJobPhoto;
      final photo = await picker(source);
      if (photo == null || !mounted) return;
      final problem = _photoProblem(photo);
      if (problem != null) {
        setState(() => _actionError = problem);
        return;
      }
      await _run(() => widget.client.postMultipart(
            '/api/mobile/staff/jobs/${widget.jobId}/acceptance/photo',
            fields: {'item_id': '$itemId'},
            fileField: 'acceptance_photo',
            filePath: photo.path,
            filename: photo.name,
          ));
    } catch (e) {
      if (!mounted) return;
      setState(() => _actionError = ApiClient.userFacingError(e));
    }
  }

  Future<void> _changeStatus() async {
    final file = _file;
    if (file == null) return;
    if (file['status_change_blocked'] == true) {
      final reason = file['status_change_block_reason']?.toString().trim() ?? '';
      setState(() {
        _actionError = reason.isNotEmpty
            ? reason
            : 'Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.';
      });
      return;
    }
    final next = _chosenStatus?.trim() ?? '';
    if (next.isEmpty) {
      setState(() => _actionError = 'Bitte einen Stand wählen.');
      return;
    }
    await _run(() => widget.client.post(
          '/api/mobile/staff/jobs/${widget.jobId}/status',
          {'status': next},
        ));
  }

  @override
  Widget build(BuildContext context) {
    final title = _file?['title']?.toString().trim();
    return Scaffold(
      appBar: AppBar(
        title: Text((title != null && title.isNotEmpty) ? title : 'Auftrag'),
      ),
      body: _body(),
    );
  }

  Widget _body() {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_loadError != null || _file == null) {
      return _MessagePane(
        text: _loadError ?? 'Auftrag nicht gefunden.',
        onRetry: _load,
      );
    }
    final file = _file!;
    final number = file['number']?.toString().trim() ?? '';
    final status = file['status_label']?.toString().trim() ?? '';
    final due = formatDeDate(file['due_date']);
    final customer = file['customer']?.toString().trim() ?? '';
    final phone = file['phone']?.toString().trim() ?? '';
    final address = _stringList(file['address_lines']);
    final positions = _mapList(file['positions']);
    final notes = _mapList(file['notes']);
    final appointments = _mapList(file['appointments']);
    final equipment = _mapList(file['equipment']);
    final equipmentEnabled = file['equipment_enabled'] == true || equipment.isNotEmpty;
    final hours = _mapList(file['hours']);
    final acceptance = file['acceptance'];
    final acceptanceItems = acceptance is Map ? _mapList(acceptance['items']) : const <Map<String, dynamic>>[];
    final nextStatuses = _nextStatuses(file);
    final blocked = file['status_change_blocked'] == true;
    final blockReason = file['status_change_block_reason']?.toString().trim() ?? '';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_actionError != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Text(
              _actionError!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
          _Fact(label: 'Bezeichnung', value: file['title']?.toString() ?? ''),
          if (number.isNotEmpty) _Fact(label: 'Nummer', value: number),
          if (status.isNotEmpty) _Fact(label: 'Stand', value: status),
          if (due.isNotEmpty) _Fact(label: 'Frist', value: due),
          if (customer.isNotEmpty) _Fact(label: 'Kunde', value: customer),
          if (address.isNotEmpty) _Fact(label: 'Einsatzadresse', value: address.join('\n')),
          if (phone.isNotEmpty) _Fact(label: 'Telefon', value: phone),
          if (appointments.isNotEmpty) ...[
            const _SectionTitle('Termin'),
            for (final row in appointments)
              _Fact(
                label: row['slot_label']?.toString().trim().isNotEmpty == true
                    ? row['slot_label'].toString()
                    : 'Termin',
                value: [
                  if ((row['slot']?.toString().trim() ?? '').isNotEmpty) row['slot'].toString(),
                  if ((row['person']?.toString().trim() ?? '').isNotEmpty) row['person'].toString(),
                  if ((row['status_label']?.toString().trim() ?? '').isNotEmpty) row['status_label'].toString(),
                ].join(' · '),
              ),
          ],
          const _SectionTitle('Positionen'),
          if (positions.isEmpty)
            const Padding(
              padding: EdgeInsets.only(bottom: 8),
              child: Text('Keine Positionen.'),
            )
          else
            for (final row in positions) _PositionLine(row: row),
          if (equipmentEnabled) ...[
            const _SectionTitle('Mittel'),
            if (equipment.isEmpty)
              const Padding(
                padding: EdgeInsets.only(bottom: 8),
                child: Text('Am Auftrag ist noch kein Gerät zugeordnet.'),
              )
            else
              for (final row in equipment)
                _EquipmentLine(
                  row: row,
                  busy: _busy,
                  onReport: _reportEquipment,
                ),
          ],
          if (acceptance is Map) ...[
            const _SectionTitle('Abnahme'),
            if (acceptanceItems.isEmpty)
              const Padding(
                padding: EdgeInsets.only(bottom: 8),
                child: Text('Keine Abnahmekriterien.'),
              )
            else
              for (final row in acceptanceItems)
                _AcceptanceLine(
                  row: row,
                  busy: _busy,
                  onFulfill: _fulfill,
                  onPhoto: _addPhoto,
                ),
          ],
          const _SectionTitle('Bemerkungen'),
          if (notes.isEmpty)
            const Padding(
              padding: EdgeInsets.only(bottom: 8),
              child: Text('Keine Bemerkungen.'),
            )
          else
            for (final row in notes)
              _Fact(
                label: [
                  if ((row['actor']?.toString().trim() ?? '').isNotEmpty) row['actor'].toString(),
                  if (formatDeDateTime(row['created_at']).isNotEmpty) formatDeDateTime(row['created_at']),
                ].join(' · '),
                value: row['text']?.toString() ?? '',
              ),
          TextField(
            controller: _noteCtrl,
            enabled: !_busy,
            minLines: 2,
            maxLines: 4,
            maxLength: 1000,
            decoration: const InputDecoration(
              labelText: 'Bemerkung',
              hintText: 'Kurzer Hinweis zur Ausführung',
              border: OutlineInputBorder(),
            ),
          ),
          const SizedBox(height: 8),
          Align(
            alignment: Alignment.centerLeft,
            child: FilledButton(
              onPressed: _busy ? null : _saveNote,
              child: const Text('Bemerkung speichern'),
            ),
          ),
          if (nextStatuses.isNotEmpty || blocked) ...[
            const _SectionTitle('Nächster Stand'),
            if (blocked && blockReason.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Text(blockReason),
              ),
            if (nextStatuses.isNotEmpty)
              DropdownButtonFormField<String>(
                value: _chosenStatus,
                decoration: const InputDecoration(
                  labelText: 'Stand wählen',
                  border: OutlineInputBorder(),
                ),
                items: [
                  for (final row in nextStatuses)
                    DropdownMenuItem<String>(
                      value: row['key'],
                      child: Text(row['label'] ?? row['key'] ?? ''),
                    ),
                ],
                onChanged: _busy || blocked
                    ? null
                    : (value) => setState(() {
                          _chosenStatus = value;
                          _actionError = null;
                        }),
              ),
            const SizedBox(height: 8),
            Align(
              alignment: Alignment.centerLeft,
              child: FilledButton(
                onPressed: _busy ? null : _changeStatus,
                child: const Text('Stand setzen'),
              ),
            ),
          ],
          if (hours.isNotEmpty) ...[
            const _SectionTitle('Eigene Stunden'),
            for (final row in hours)
              _Fact(
                label: formatDeDate(row['work_date']).isNotEmpty
                    ? formatDeDate(row['work_date'])
                    : 'Stunden',
                value: [
                  if ((row['hours_label']?.toString().trim() ?? '').isNotEmpty)
                    row['hours_label'].toString()
                  else if (row['minutes'] != null)
                    '${row['minutes']} Min.',
                  if ((row['note']?.toString().trim() ?? '').isNotEmpty) row['note'].toString(),
                ].join(' · '),
              ),
          ],
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _AcceptanceLine extends StatelessWidget {
  const _AcceptanceLine({
    required this.row,
    required this.busy,
    required this.onFulfill,
    required this.onPhoto,
  });
  final Map<String, dynamic> row;
  final bool busy;
  final Future<void> Function(int itemId) onFulfill;
  final Future<void> Function(int itemId) onPhoto;

  @override
  Widget build(BuildContext context) {
    final id = int.tryParse('${row['id'] ?? ''}') ?? 0;
    final label = row['label']?.toString().trim() ?? '';
    final required = row['is_required'] == true || row['is_required'] == 1;
    final fulfilled = row['is_fulfilled'] == true || row['is_fulfilled'] == 1;
    final photos = int.tryParse('${row['photo_count'] ?? 0}') ?? 0;
    final bits = <String>[
      required ? 'Pflicht' : 'Zusatz',
      fulfilled ? 'erfüllt' : 'offen',
      photos == 1 ? '1 Foto' : '$photos Fotos',
    ];
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label.isNotEmpty ? label : 'Kriterium'),
          Text(bits.join(' · '), style: Theme.of(context).textTheme.bodySmall),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: fulfilled,
            onChanged: fulfilled || busy || id < 1 ? null : (_) => onFulfill(id),
            title: const Text('Erfüllt'),
            controlAffinity: ListTileControlAffinity.leading,
          ),
          Align(
            alignment: Alignment.centerLeft,
            child: OutlinedButton.icon(
              onPressed: busy || id < 1 ? null : () => onPhoto(id),
              icon: const Icon(Icons.add_a_photo_outlined),
              label: const Text('Foto'),
            ),
          ),
        ],
      ),
    );
  }
}

class _PositionLine extends StatelessWidget {
  const _PositionLine({required this.row});
  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    final title = row['title']?.toString().trim() ?? '';
    final number = row['article_number']?.toString().trim() ?? '';
    final qty = row['quantity']?.toString().trim() ?? '';
    final unit = row['unit']?.toString().trim() ?? '';
    final qtyText = [qty, unit].where((part) => part.isNotEmpty).join(' ');
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title.isNotEmpty ? title : 'Position'),
          if (number.isNotEmpty || qtyText.isNotEmpty)
            Text(
              [if (number.isNotEmpty) number, if (qtyText.isNotEmpty) qtyText].join(' · '),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        ],
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    if (value.trim().isEmpty && label.trim().isEmpty) {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (label.trim().isNotEmpty)
            Text(label, style: Theme.of(context).textTheme.labelMedium),
          Text(value),
        ],
      ),
    );
  }
}

class _EquipmentLine extends StatelessWidget {
  const _EquipmentLine({
    required this.row,
    required this.busy,
    required this.onReport,
  });

  final Map<String, dynamic> row;
  final bool busy;
  final Future<void> Function(Map<String, dynamic> row) onReport;

  @override
  Widget build(BuildContext context) {
    final label = row['label']?.toString().trim().isNotEmpty == true ? row['label'].toString() : 'Mittel';
    final hint = row['location_hint']?.toString().trim() ?? '';
    final assetId = int.tryParse('${row['team_asset_id'] ?? ''}') ?? 0;
    final bits = [
      if (formatDeDate(row['start_date']).isNotEmpty) 'ab ${formatDeDate(row['start_date'])}',
      if (formatDeDate(row['end_date']).isNotEmpty) 'bis ${formatDeDate(row['end_date'])}',
      if ((row['note']?.toString().trim() ?? '').isNotEmpty) row['note'].toString(),
      if (hint.isNotEmpty) hint,
    ];
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: Theme.of(context).textTheme.labelMedium),
          if (bits.isNotEmpty) Text(bits.join(' · ')),
          if (assetId > 0)
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton(
                onPressed: busy ? null : () => onReport(row),
                child: const Text('Ort melden'),
              ),
            ),
        ],
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.text);
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 8, bottom: 8),
      child: Text(text, style: Theme.of(context).textTheme.titleMedium),
    );
  }
}

class _MessagePane extends StatelessWidget {
  const _MessagePane({required this.text, this.onRetry});
  final String text;
  final Future<void> Function()? onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(text, textAlign: TextAlign.center),
            if (onRetry != null) ...[
              const SizedBox(height: 12),
              TextButton(onPressed: onRetry, child: const Text('Erneut laden')),
            ],
          ],
        ),
      ),
    );
  }
}

String? _photoProblem(JobPickedPhoto photo) {
  final lower = photo.name.toLowerCase();
  final okExt = _photoExtensions.any((ext) => lower.endsWith('.$ext'));
  if (!okExt) {
    return 'Nur JPEG, PNG oder WebP sind erlaubt.';
  }
  try {
    final size = File(photo.path).lengthSync();
    if (size > _photoMaxBytes) {
      return 'Das Foto ist größer als 25 MB.';
    }
  } catch (_) {
    return 'Die ausgewählte Datei konnte nicht gelesen werden.';
  }
  return null;
}

List<Map<String, String>> _nextStatuses(Map<String, dynamic> file) {
  final raw = file['next_statuses'];
  if (raw is! List) return const [];
  final out = <Map<String, String>>[];
  for (final row in raw) {
    if (row is! Map) continue;
    final key = row['key']?.toString().trim() ?? '';
    if (key.isEmpty) continue;
    final label = row['label']?.toString().trim() ?? '';
    out.add({'key': key, 'label': label.isNotEmpty ? label : key});
  }
  return out;
}

List<String> _stringList(Object? raw) {
  if (raw is! List) return const [];
  return raw.map((item) => item.toString().trim()).where((item) => item.isNotEmpty).toList();
}

List<Map<String, dynamic>> _mapList(Object? raw) {
  if (raw is! List) return const [];
  return raw.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
}
