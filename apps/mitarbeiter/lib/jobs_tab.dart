import 'package:flutter/material.dart';

import 'api_client.dart';
import 'format_de.dart';

/// Liste der eigenen offenen Aufträge. Tipp öffnet die Akte.
class JobsTab extends StatefulWidget {
  const JobsTab({super.key, required this.client});
  final ApiClient client;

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
        builder: (_) => JobFilePage(client: widget.client, jobId: id),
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

/// Akte eines zugewiesenen Auftrags. Nur lesen.
class JobFilePage extends StatefulWidget {
  const JobFilePage({super.key, required this.client, required this.jobId});
  final ApiClient client;
  final int jobId;

  @override
  State<JobFilePage> createState() => _JobFilePageState();
}

class _JobFilePageState extends State<JobFilePage> {
  Map<String, dynamic>? _file;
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
      final res = await widget.client.get('/api/mobile/staff/jobs/${widget.jobId}');
      if (!mounted) return;
      if (res['ok'] == true && res['data'] is Map) {
        setState(() {
          _loading = false;
          _file = Map<String, dynamic>.from(res['data'] as Map);
          _loadError = null;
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
    final hours = _mapList(file['hours']);
    final acceptance = file['acceptance'];
    final acceptanceItems = acceptance is Map ? _mapList(acceptance['items']) : const <Map<String, dynamic>>[];

    return RefreshIndicator(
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
          if (equipment.isNotEmpty) ...[
            const _SectionTitle('Mittel'),
            for (final row in equipment)
              _Fact(
                label: row['label']?.toString().trim().isNotEmpty == true
                    ? row['label'].toString()
                    : 'Mittel',
                value: [
                  if (formatDeDate(row['start_date']).isNotEmpty) 'ab ${formatDeDate(row['start_date'])}',
                  if (formatDeDate(row['end_date']).isNotEmpty) 'bis ${formatDeDate(row['end_date'])}',
                  if ((row['note']?.toString().trim() ?? '').isNotEmpty) row['note'].toString(),
                ].join(' · '),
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
              for (final row in acceptanceItems) _AcceptanceLine(row: row),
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

class _AcceptanceLine extends StatelessWidget {
  const _AcceptanceLine({required this.row});
  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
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
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label.isNotEmpty ? label : 'Kriterium'),
          Text(bits.join(' · '), style: Theme.of(context).textTheme.bodySmall),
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

List<String> _stringList(Object? raw) {
  if (raw is! List) return const [];
  return raw.map((item) => item.toString().trim()).where((item) => item.isNotEmpty).toList();
}

List<Map<String, dynamic>> _mapList(Object? raw) {
  if (raw is! List) return const [];
  return raw.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
}
