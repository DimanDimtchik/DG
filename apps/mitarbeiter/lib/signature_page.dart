import 'dart:convert';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';

import 'api_client.dart';
import 'api_message.dart';
import 'app_locale.dart';
import 'format_de.dart';

/// ES6b: Minimal-UI Unterschrift aufnehmen + speichern (source=app).
/// Poppt mit `true`, wenn eine neue aktive Unterschrift gespeichert wurde.
class SignaturePage extends StatefulWidget {
  const SignaturePage({super.key, required this.client});

  final ApiClient client;

  @override
  State<SignaturePage> createState() => _SignaturePageState();
}

class _SignaturePageState extends State<SignaturePage> {
  final GlobalKey _padKey = GlobalKey();
  final List<Offset?> _strokes = <Offset?>[];
  Map<String, dynamic>? _active;
  bool _hasCrmUser = true;
  bool _busy = false;
  bool _dirty = false;
  bool _savedOk = false;
  String? _error;
  String? _info;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/signature');
      if (!mounted) return;
      if (!apiIsOk(res)) {
        setState(() {
          _error = apiUserMessage(res, fallback: AppCopy.t('signature.load_failed'));
          _busy = false;
        });
        return;
      }
      final data = Map<String, dynamic>.from(res['data'] as Map? ?? {});
      setState(() {
        _hasCrmUser = data['has_crm_user'] == true;
        _active = data['active'] is Map
            ? Map<String, dynamic>.from(data['active'] as Map)
            : null;
        _busy = false;
        _info = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = apiUserMessage(e, fallback: AppCopy.t('signature.load_failed'));
        _busy = false;
      });
    }
  }

  void _clearPad() {
    setState(() {
      _strokes.clear();
      _dirty = false;
    });
  }

  Future<void> _savePad() async {
    if (!_dirty) {
      setState(() => _error = AppCopy.t('signature.need_draw'));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _info = null;
    });
    try {
      final png = await _padToPng();
      if (png == null || png.isEmpty) {
        throw Exception(AppCopy.t('signature.draw_unreadable'));
      }
      final res = await widget.client.post('/api/mobile/staff/signature', {
        'png_base64': base64Encode(png),
      });
      if (!mounted) return;
      if (!apiIsOk(res)) {
        setState(() {
          _error = apiUserMessage(res, fallback: AppCopy.t('signature.save_failed'));
          _busy = false;
        });
        return;
      }
      final data = Map<String, dynamic>.from(res['data'] as Map? ?? {});
      setState(() {
        _active = data['active'] is Map
            ? Map<String, dynamic>.from(data['active'] as Map)
            : null;
        _hasCrmUser = data['has_crm_user'] != false;
        _info = data['message']?.toString() ?? AppCopy.t('signature.saved');
        _busy = false;
        _savedOk = _active != null;
      });
      _clearPad();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = apiUserMessage(e, fallback: AppCopy.t('signature.save_failed'));
        _busy = false;
      });
    }
  }

  Future<void> _pickUpload() async {
    setState(() {
      _busy = true;
      _error = null;
      _info = null;
    });
    try {
      final picked = await FilePicker.platform.pickFiles(
        type: FileType.custom,
        allowedExtensions: const ['png', 'webp'],
        withData: false,
      );
      if (picked == null || picked.files.isEmpty) {
        setState(() => _busy = false);
        return;
      }
      final file = picked.files.first;
      final path = file.path;
      if (path == null || path.isEmpty) {
        throw Exception(AppCopy.t('signature.path_missing'));
      }
      final res = await widget.client.postMultipart(
        '/api/mobile/staff/signature',
        fields: const {},
        fileField: 'signature_file',
        filePath: path,
        filename: file.name,
      );
      if (!mounted) return;
      if (!apiIsOk(res)) {
        setState(() {
          _error = apiUserMessage(res, fallback: AppCopy.t('signature.upload_failed'));
          _busy = false;
        });
        return;
      }
      final data = Map<String, dynamic>.from(res['data'] as Map? ?? {});
      setState(() {
        _active = data['active'] is Map
            ? Map<String, dynamic>.from(data['active'] as Map)
            : null;
        _hasCrmUser = data['has_crm_user'] != false;
        _info = data['message']?.toString() ?? AppCopy.t('signature.saved');
        _busy = false;
        _savedOk = _active != null;
      });
      _clearPad();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = apiUserMessage(e, fallback: AppCopy.t('signature.upload_failed'));
        _busy = false;
      });
    }
  }

  Future<Uint8List?> _padToPng() async {
    final boundary = _padKey.currentContext?.findRenderObject() as RenderRepaintBoundary?;
    if (boundary == null) return null;
    final image = await boundary.toImage(pixelRatio: 2);
    final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
    return bytes?.buffer.asUint8List();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final sinceRaw = (_active?['valid_from'] ?? '').toString().trim();
    final since = sinceRaw.isEmpty ? '' : formatDeDateTime(sinceRaw);
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        Navigator.of(context).pop(_savedOk);
      },
      child: Scaffold(
      appBar: AppBar(title: Text(appText(context, 'signature.title'))),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
        children: [
          Text(
            appText(context, 'signature.purpose'),
            style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
          const SizedBox(height: 12),
          if (!_hasCrmUser)
            Card(
              color: theme.colorScheme.errorContainer,
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Text(
                  appText(context, 'signature.no_user_detail'),
                ),
              ),
            ),
          if (_active != null) ...[
            Card(
              color: const Color(0xFF15803D).withValues(alpha: 0.08),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        const Icon(Icons.check_circle_outline, color: Color(0xFF15803D)),
                        const SizedBox(width: 8),
                        Text(
                          appText(context, 'signature.active_title'),
                          style: theme.textTheme.titleMedium?.copyWith(
                            color: const Color(0xFF15803D),
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(appFill(context, 'profile.source', {'source': '${_active!['source'] ?? '—'}'})),
                    if (since.isNotEmpty) Text(appFill(context, 'signature.since', {'since': since})),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
          ] else if (_hasCrmUser && !_busy)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Text(
                  appText(context, 'signature.none_stored'),
                  style: theme.textTheme.bodyMedium,
                ),
              ),
            ),
          const SizedBox(height: 8),
          Text(appText(context, 'signature.draw'), style: theme.textTheme.titleMedium),
          const SizedBox(height: 8),
          DecoratedBox(
            decoration: BoxDecoration(
              border: Border.all(color: theme.colorScheme.outlineVariant),
              borderRadius: BorderRadius.circular(8),
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: RepaintBoundary(
                key: _padKey,
                child: SizedBox(
                  height: 180,
                  width: double.infinity,
                  child: ColoredBox(
                    color: Colors.white,
                    child: GestureDetector(
                      onPanStart: _hasCrmUser && !_busy
                          ? (d) => setState(() {
                                _strokes.add(d.localPosition);
                                _dirty = true;
                              })
                          : null,
                      onPanUpdate: _hasCrmUser && !_busy
                          ? (d) => setState(() {
                                _strokes.add(d.localPosition);
                                _dirty = true;
                              })
                          : null,
                      onPanEnd: _hasCrmUser && !_busy ? (_) => setState(() => _strokes.add(null)) : null,
                      child: CustomPaint(
                        painter: _SignaturePadPainter(_strokes),
                        child: const SizedBox.expand(),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton(
                onPressed: _busy || !_hasCrmUser ? null : _clearPad,
                child: Text(appText(context, 'signature.clear')),
              ),
              FilledButton(
                onPressed: _busy || !_hasCrmUser ? null : _savePad,
                child: Text(appText(context, 'signature.save_draw')),
              ),
              OutlinedButton.icon(
                onPressed: _busy || !_hasCrmUser ? null : _pickUpload,
                icon: const Icon(Icons.upload_file),
                label: Text(appText(context, 'signature.upload')),
              ),
            ],
          ),
          if (_busy) ...[
            const SizedBox(height: 16),
            const Center(child: CircularProgressIndicator()),
          ],
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
          ],
          if (_info != null) ...[
            const SizedBox(height: 12),
            Text(_info!, style: TextStyle(color: theme.colorScheme.primary)),
          ],
        ],
      ),
    ),
    );
  }
}

class _SignaturePadPainter extends CustomPainter {
  _SignaturePadPainter(this.strokes);

  final List<Offset?> strokes;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = const Color(0xFF111111)
      ..strokeWidth = 2.4
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round
      ..style = PaintingStyle.stroke;

    Path? path;
    for (final p in strokes) {
      if (p == null) {
        if (path != null) {
          canvas.drawPath(path, paint);
          path = null;
        }
        continue;
      }
      if (path == null) {
        path = Path()..moveTo(p.dx, p.dy);
      } else {
        path.lineTo(p.dx, p.dy);
      }
    }
    if (path != null) {
      canvas.drawPath(path, paint);
    }
  }

  @override
  bool shouldRepaint(covariant _SignaturePadPainter oldDelegate) => true;
}
