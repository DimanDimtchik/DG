import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:path/path.dart' as p;

import 'api_client.dart';
import 'format_de.dart';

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
    try {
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
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = ApiClient.userFacingError(e);
      });
    }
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
    try {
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
    } catch (e) {
      if (!mounted) return;
      setState(() => _busyType = null);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(ApiClient.userFacingError(e))),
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
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(ApiClient.userFacingError(e))),
      );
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
