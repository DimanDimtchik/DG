import 'dart:io' show Directory, File, Platform, Process;

import 'package:file_picker/file_picker.dart';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:path/path.dart' as p;

import 'api_client.dart';
import 'format_de.dart';

/// Ob lokale Dateien nach Download geöffnet werden können (Desktop).
bool docsCanOpenDownloadedFile() {
  if (kIsWeb) return false;
  try {
    return Platform.isWindows || Platform.isMacOS || Platform.isLinux;
  } catch (_) {
    return false;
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
  String? _loadError;
  String? _actionError;
  String? _busyType;
  String? _busyDownloadKey;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
      _slots = [];
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/documents');
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res['ok'] == true) {
          final data = res['data'] as Map? ?? {};
          var slots = (data['slots'] as List?) ?? const [];
          if (slots.isEmpty) {
            // Fallback ältere API: nur documents-Liste
            final docs = (data['documents'] as List?) ?? const [];
            slots = docs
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
          _slots = List<dynamic>.from(slots);
          _loadError = null;
        } else {
          _slots = [];
          _loadError = res['error']?.toString() ?? 'Akte nicht ladbar.';
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _slots = [];
        _loadError = ApiClient.userFacingError(e);
      });
    }
  }

  int get _fileCount {
    var n = 0;
    for (final raw in _slots) {
      final slot = Map<String, dynamic>.from(raw as Map);
      n += ((slot['files'] as List?) ?? const []).length;
    }
    return n;
  }

  Future<void> _upload(String type, String label) async {
    setState(() => _actionError = null);
    try {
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
        setState(() => _actionError = 'Die ausgewählte Datei konnte nicht gelesen werden.');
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
        setState(() {
          _slots = List<dynamic>.from((data['slots'] as List?) ?? _slots);
          _actionError = null;
        });
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('$label hochgeladen.')),
        );
      } else {
        setState(() {
          _actionError = res['error']?.toString() ?? 'Upload fehlgeschlagen.';
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busyType = null;
        _actionError = ApiClient.userFacingError(e);
      });
    }
  }

  String _downloadKey(Map doc) {
    final type = doc['type']?.toString() ?? '';
    final idx = doc['fileIndex']?.toString() ?? doc['name']?.toString() ?? '';
    return '$type::$idx';
  }

  Future<void> _download(Map doc) async {
    final type = doc['type']?.toString() ?? '';
    if (type.isEmpty) {
      setState(() => _actionError = 'Dokumenttyp fehlt — Download nicht möglich.');
      return;
    }
    if (kIsWeb) {
      setState(() {
        _actionError =
            'Download und Öffnen sind in der Browser-Version nicht verfügbar. Bitte die App oder das CRM nutzen.';
      });
      return;
    }

    final key = _downloadKey(doc);
    setState(() {
      _busyDownloadKey = key;
      _actionError = null;
    });
    final q = <String, String>{'type': type};
    if (doc['fileIndex'] != null) {
      q['file'] = '${doc['fileIndex']}';
    }
    try {
      final bin = await widget.client.getBinary('/api/mobile/staff/documents/download', q);
      if (bin.bytes.isEmpty) {
        throw ApiException('Die Datei ist leer oder konnte nicht geladen werden.');
      }
      final name = (bin.filename?.trim().isNotEmpty == true)
          ? bin.filename!
          : (doc['name']?.toString() ?? 'dokument.bin');
      final safeName = name.replaceAll(RegExp(r'[\\/]+'), '_');
      final out = File(p.join(Directory.systemTemp.path, safeName));
      await out.writeAsBytes(bin.bytes, flush: true);

      if (!mounted) return;
      setState(() => _busyDownloadKey = null);

      if (!docsCanOpenDownloadedFile()) {
        setState(() {
          _actionError =
              'Datei geladen, aber Öffnen/Teilen ist auf diesem Gerät in der App nicht möglich. Bitte im CRM öffnen.';
        });
        return;
      }

      try {
        if (Platform.isWindows) {
          await Process.start('cmd', ['/c', 'start', '', out.path], runInShell: false);
        } else if (Platform.isMacOS) {
          await Process.start('open', [out.path]);
        } else if (Platform.isLinux) {
          await Process.start('xdg-open', [out.path]);
        } else {
          setState(() {
            _actionError = 'Öffnen wird auf diesem System nicht unterstützt.';
          });
          return;
        }
      } catch (_) {
        if (!mounted) return;
        setState(() {
          _actionError =
              'Datei wurde gespeichert, ließ sich aber nicht automatisch öffnen. Bitte im CRM erneut versuchen.';
        });
        return;
      }

      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Geöffnet: $safeName')),
      );
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busyDownloadKey = null;
        _actionError = ApiClient.userFacingError(e);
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
    if (_loading && _slots.isEmpty && _loadError == null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: const [
          SizedBox(height: 160),
          Center(child: CircularProgressIndicator()),
        ],
      );
    }

    final canOpen = docsCanOpenDownloadedFile();
    final emptyAkte = !_loading && _loadError == null && (_slots.isEmpty || _fileCount == 0);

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
        if (_actionError != null) ...[
          _errorBanner(
            theme: theme,
            message: _actionError!,
            onDismiss: () => setState(() => _actionError = null),
          ),
          const SizedBox(height: 12),
        ],
        Padding(
          padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
          child: Text(
            'Personalakte — Dokumente ansehen und fehlende Dateien anhängen (PDF/JPG/PNG/WEBP).',
            style: theme.textTheme.bodyMedium?.copyWith(
              color: theme.colorScheme.onSurfaceVariant,
            ),
          ),
        ),
        if (!canOpen && !kIsWeb)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
            child: Text(
              'Hinweis: Automatisches Öffnen von Dateien ist auf diesem Gerät nicht verfügbar.',
              style: theme.textTheme.bodySmall?.copyWith(
                color: theme.colorScheme.onSurfaceVariant,
              ),
            ),
          ),
        if (kIsWeb)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
            child: Text(
              'Hinweis: Im Browser ist Download/Öffnen eingeschränkt — bitte die App nutzen.',
              style: theme.textTheme.bodySmall?.copyWith(
                color: theme.colorScheme.onSurfaceVariant,
              ),
            ),
          ),
        if (emptyAkte && _slots.isEmpty)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                children: [
                  Icon(Icons.folder_open_outlined, size: 40, color: theme.colorScheme.onSurfaceVariant),
                  const SizedBox(height: 10),
                  Text(
                    'Noch keine Dokumente in der Akte.',
                    textAlign: TextAlign.center,
                    style: theme.textTheme.titleMedium,
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Sobald Dokumenttypen verfügbar sind, können Sie Dateien hier anhängen.',
                    textAlign: TextAlign.center,
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            ),
          )
        else if (emptyAkte)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
            child: Text(
              'Noch keine Dateien hinterlegt. Sie können fehlende Dokumente unten anhängen.',
              style: theme.textTheme.bodyMedium?.copyWith(
                color: theme.colorScheme.onSurfaceVariant,
              ),
            ),
          ),
        ..._slots.map((raw) {
          final slot = Map<String, dynamic>.from(raw as Map);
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
                        child: Text(label, style: theme.textTheme.titleMedium),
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
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                      ),
                    )
                  else
                    ...files.map((fileRaw) {
                      final doc = Map<String, dynamic>.from(fileRaw as Map);
                      final uploaded = (doc['uploaded_at'] ?? '').toString().trim();
                      final dKey = _downloadKey(doc);
                      final downloading = _busyDownloadKey == dKey;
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
                        trailing: downloading
                            ? const SizedBox(
                                width: 22,
                                height: 22,
                                child: CircularProgressIndicator(strokeWidth: 2),
                              )
                            : IconButton(
                                tooltip: canOpen ? 'Öffnen' : 'Laden',
                                onPressed: () => _download(doc),
                                icon: Icon(canOpen ? Icons.open_in_new : Icons.download_outlined),
                              ),
                      );
                    }),
                ],
              ),
            ),
          );
        }),
      ],
    );
  }
}
