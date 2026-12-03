import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:path/path.dart' as p;

import 'api_client.dart';
import 'bootstrap_page.dart';
import 'format_de.dart';
import 'signature_page.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const DgMitarbeiterApp());
}

const _localeDe = Locale('de', 'DE');

class DgMitarbeiterApp extends StatelessWidget {
  const DgMitarbeiterApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'DG Mitarbeiter',
      locale: _localeDe,
      supportedLocales: const [_localeDe],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF0F766E)),
        useMaterial3: true,
      ),
      home: const BootstrapPage(),
    );
  }
}

class DocsTab extends StatefulWidget {
  const DocsTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<DocsTab> createState() => _DocsTabState();
}

class _DocsTabState extends State<DocsTab> {
  List<dynamic> _slots = [];
  bool _loading = true;
  String? _error;
  String? _busyType;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final res = await widget.client.get('/api/mobile/staff/documents');
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res['ok'] == true) {
        final data = res['data'] as Map? ?? {};
        _slots = (data['slots'] as List?) ?? const [];
        if (_slots.isEmpty) {
          // Fallback ältere API: nur documents-Liste
          final docs = (data['documents'] as List?) ?? const [];
          _slots = docs
              .map((d) {
                final m = Map<String, dynamic>.from(d as Map);
                return {
                  'type': m['type'],
                  'label': m['label'],
                  'multi': false,
                  'files': [m],
                };
              })
              .toList();
        }
      } else {
        _error = res['error']?.toString() ?? 'Akte nicht ladbar';
      }
    });
  }

  Future<void> _upload(String type, String label) async {
    final picked = await FilePicker.platform.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
      withData: false,
    );
    if (picked == null || picked.files.isEmpty) return;
    final file = picked.files.first;
    final path = file.path;
    if (path == null || path.isEmpty) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Datei konnte nicht gelesen werden.')),
      );
      return;
    }
    setState(() => _busyType = type);
    final res = await widget.client.postMultipart(
      '/api/mobile/staff/documents',
      fields: {'type': type},
      fileField: 'file',
      filePath: path,
      filename: file.name,
    );
    if (!mounted) return;
    setState(() => _busyType = null);
    if (res['ok'] == true) {
      final data = res['data'] as Map? ?? {};
      setState(() => _slots = (data['slots'] as List?) ?? _slots);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('$label hochgeladen.')),
      );
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${res['error'] ?? 'Upload fehlgeschlagen'}')),
      );
    }
  }

  Future<void> _download(Map doc) async {
    final type = doc['type']?.toString() ?? '';
    if (type.isEmpty) return;
    final q = <String, String>{'type': type};
    if (doc['fileIndex'] != null) {
      q['file'] = '${doc['fileIndex']}';
    }
    try {
      final bin = await widget.client.getBinary('/api/mobile/staff/documents/download', q);
      final name = (bin.filename?.trim().isNotEmpty == true)
          ? bin.filename!
          : (doc['name']?.toString() ?? 'dokument.bin');
      final out = File(p.join(Directory.systemTemp.path, name));
      await out.writeAsBytes(bin.bytes, flush: true);
      if (Platform.isWindows) {
        await Process.start('cmd', ['/c', 'start', '', out.path], runInShell: false);
      } else if (Platform.isMacOS) {
        await Process.start('open', [out.path]);
      } else {
        await Process.start('xdg-open', [out.path]);
      }
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Geöffnet: $name')),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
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

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 28),
        itemCount: _slots.length + 1,
        itemBuilder: (context, i) {
          if (i == 0) {
            return Padding(
              padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
              child: Text(
                'Personalakte — alle Dokumenttypen. Fehlende Dateien können Sie hier anhängen (PDF/JPG/PNG).',
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                      color: Theme.of(context).colorScheme.onSurfaceVariant,
                    ),
              ),
            );
          }
          final slot = Map<String, dynamic>.from(_slots[i - 1] as Map);
          final type = slot['type']?.toString() ?? '';
          final label = slot['label']?.toString() ?? type;
          final multi = slot['multi'] == true;
          final files = (slot['files'] as List?) ?? const [];
          final busy = _busyType == type;

          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(label, style: Theme.of(context).textTheme.titleMedium),
                      ),
                      if (busy)
                        const SizedBox(
                          width: 22,
                          height: 22,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      else
                        TextButton.icon(
                          onPressed: () => _upload(type, label),
                          icon: Icon(multi ? Icons.note_add_outlined : Icons.upload_file),
                          label: Text(files.isEmpty ? 'Anhängen' : (multi ? 'Weitere' : 'Ersetzen')),
                        ),
                    ],
                  ),
                  if (files.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 4, top: 2),
                      child: Text(
                        'Noch kein Dokument hinterlegt.',
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                              color: Theme.of(context).colorScheme.onSurfaceVariant,
                            ),
                      ),
                    )
                  else
                    ...files.map((raw) {
                      final doc = Map<String, dynamic>.from(raw as Map);
                      final uploaded = (doc['uploaded_at'] ?? '').toString().trim();
                      return ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: Icon(
                          (doc['mime']?.toString().startsWith('image/') ?? false)
                              ? Icons.image_outlined
                              : Icons.picture_as_pdf_outlined,
                        ),
                        title: Text('${doc['name'] ?? 'Datei'}'),
                        subtitle: uploaded.isEmpty
                            ? null
                            : Text('Hochgeladen: ${formatDeDateTime(uploaded)}'),
                        trailing: IconButton(
                          tooltip: 'Öffnen',
                          onPressed: () => _download(doc),
                          icon: const Icon(Icons.open_in_new),
                        ),
                      );
                    }),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class ProfileTab extends StatefulWidget {
  const ProfileTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<ProfileTab> createState() => _ProfileTabState();
}

class _ProfileTabState extends State<ProfileTab> {
  Map<String, dynamic>? _data;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final res = await widget.client.get('/api/mobile/staff/profile');
    if (!mounted) return;
    setState(() {
      if (res['ok'] == true) {
        _data = res['data'] as Map<String, dynamic>;
        _error = null;
      } else {
        _error = res['error']?.toString() ?? 'Profil nicht ladbar';
      }
    });
  }

  Widget _kv(String label, String? value) {
    final v = (value ?? '').trim();
    return ListTile(
      dense: true,
      contentPadding: EdgeInsets.zero,
      title: Text(label, style: const TextStyle(fontSize: 13, color: Color(0xFF64748B))),
      subtitle: Text(
        v.isEmpty ? '—' : v,
        style: TextStyle(
          fontSize: 15,
          fontWeight: FontWeight.w600,
          color: v.isEmpty ? const Color(0xFF94A3B8) : null,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) {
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
    if (_data == null) return const Center(child: CircularProgressIndicator());

    final c = Map<String, dynamic>.from(_data!['contact'] as Map? ?? {});
    final sections = (_data!['sections'] as List?) ?? const [];
    final banks = (_data!['bank_accounts'] as List?) ?? const [];
    final theme = Theme.of(context);
    final addressLines = (c['address_lines'] as List?)?.map((e) => '$e').where((e) => e.trim().isNotEmpty).toList() ??
        [
          if ('${c['address_street'] ?? ''}'.trim().isNotEmpty) '${c['address_street']}',
          [
            '${c['address_postal'] ?? ''}'.trim(),
            '${c['address_city'] ?? ''}'.trim(),
          ].where((e) => e.isNotEmpty).join(' '),
          if ('${c['address_country'] ?? ''}'.trim().isNotEmpty) '${c['address_country']}',
        ].where((e) => e.trim().isNotEmpty).toList();

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
        children: [
          Text('${c['label'] ?? 'Mitarbeiter'}', style: theme.textTheme.headlineSmall),
          if ('${c['login'] ?? ''}'.trim().isNotEmpty)
            Text('Kennung: ${c['login']}', style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
          const SizedBox(height: 12),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Unterschrift', style: theme.textTheme.titleMedium),
                  const SizedBox(height: 6),
                  Text(
                    'Zeichnen oder PNG/WebP speichern — Zweck: Briefe und E-Mails im CRM (kein QES, Historie ohne Löschen).',
                    style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                  ),
                  const SizedBox(height: 10),
                  FilledButton.icon(
                    onPressed: () {
                      Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => SignaturePage(client: widget.client),
                        ),
                      );
                    },
                    icon: const Icon(Icons.draw),
                    label: const Text('Unterschrift aufnehmen'),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Kontaktdaten', style: theme.textTheme.titleMedium),
                  _kv('Anrede', c['salutation']?.toString()),
                  _kv('Vorname', c['first_name']?.toString()),
                  _kv('Nachname', c['last_name']?.toString()),
                  _kv('Anzeigename', c['display_name']?.toString()),
                  _kv('E-Mail', c['email']?.toString()),
                  _kv('E-Mail 2', c['email2']?.toString()),
                  _kv('Telefon', c['phone']?.toString()),
                  _kv('Telefon 2', c['phone2']?.toString()),
                  _kv('Kunden-/Personalnr.', c['customer_number']?.toString()),
                  _kv('Adresse', addressLines.isEmpty ? null : addressLines.join('\n')),
                ],
              ),
            ),
          ),
          if (sections.isEmpty) ...[
            const SizedBox(height: 12),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Mitarbeiterdaten', style: theme.textTheme.titleMedium),
                    ...(() {
                      final e = Map<String, dynamic>.from(_data!['employee'] as Map? ?? {});
                      return [
                        _kv('Tätigkeit', e['job_type']?.toString()),
                        _kv('Arbeitszeit', e['working_hours']?.toString()),
                        _kv('Eintritt', formatDeIfDate(e['entry_date'])),
                        _kv('Vertragsbeginn', formatDeIfDate(e['contract_start'])),
                        _kv('Beschäftigungsverhältnis', e['employment_relationship']?.toString()),
                        _kv('Arbeitsort', e['work_location']?.toString()),
                      ];
                    })(),
                  ],
                ),
              ),
            ),
          ],
          ...sections.map((raw) {
            final sec = Map<String, dynamic>.from(raw as Map);
            final fields = (sec['fields'] as List?) ?? const [];
            return Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${sec['label']}', style: theme.textTheme.titleMedium),
                      ...fields.map((fRaw) {
                        final f = Map<String, dynamic>.from(fRaw as Map);
                        return _kv('${f['label']}', formatDeIfDate(f['value']));
                      }),
                    ],
                  ),
                ),
              ),
            );
          }),
          if (banks.isNotEmpty) ...[
            const SizedBox(height: 12),
            ...banks.map((raw) {
              final bank = Map<String, dynamic>.from(raw as Map);
              final fields = (bank['fields'] as List?) ?? const [];
              return Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${bank['type_label'] ?? 'Bankkonto'}', style: theme.textTheme.titleMedium),
                        ...fields.map((fRaw) {
                          final f = Map<String, dynamic>.from(fRaw as Map);
                          return _kv('${f['label']}', formatDeIfDate(f['value']));
                        }),
                      ],
                    ),
                  ),
                ),
              );
            }),
          ],
          const SizedBox(height: 8),
          Text(
            'Änderungen bitte über Personal/HR im CRM melden. Hier sehen Sie Ihre hinterlegten Stammdaten.',
            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
        ],
      ),
    );
  }
}
