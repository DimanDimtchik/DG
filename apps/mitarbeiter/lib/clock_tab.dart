import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';

import 'api_client.dart';
import 'app_locale.dart';

class ClockTab extends StatefulWidget {
  const ClockTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<ClockTab> createState() => _ClockTabState();
}

class _ClockTabState extends State<ClockTab> {
  Map<String, dynamic>? _data;
  String? _loadError;
  String? _actionError;
  bool _loading = true;
  bool _actionBusy = false;
  Timer? _tick;
  Timer? _refresh;
  DateTime _now = DateTime.now();

  @override
  void initState() {
    super.initState();
    _load();
    _tick = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      setState(() => _now = DateTime.now());
    });
    // Hintergrund-Aktualisierung: nur bei Erfolg ersetzen, nie alte Daten stehen lassen
    // und zugleich Fehlerbanner blitzen — kein silent-Flag mehr.
    _refresh = Timer.periodic(const Duration(seconds: 30), (_) => _pollBackground());
  }

  @override
  void dispose() {
    _tick?.cancel();
    _refresh?.cancel();
    super.dispose();
  }

  /// Manuelles Laden (Pull / Button / Erststart): alte Daten weg, dann neu.
  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
      _actionError = null;
      _data = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/clock');
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res['ok'] == true) {
          _data = res['data'] as Map<String, dynamic>;
          _loadError = null;
        } else {
          _data = null;
          _loadError = res['error']?.toString() ?? AppCopy.t('clock.load_failed');
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _data = null;
        _loadError = ApiClient.userFacingError(e);
      });
    }
  }

  /// Periodischer Hintergrund-Abruf: nur bei Erfolg aktualisieren, sonst unverändert.
  Future<void> _pollBackground() async {
    if (_loading || _actionBusy) return;
    try {
      final res = await widget.client.get('/api/mobile/staff/clock');
      if (!mounted) return;
      if (res['ok'] == true) {
        setState(() {
          _data = res['data'] as Map<String, dynamic>;
          _loadError = null;
        });
      }
    } catch (_) {
      // Hintergrund: kein Banner, keine Daten löschen.
    }
  }

  Future<void> _event(String type) async {
    if (_actionBusy) return;
    setState(() {
      _actionBusy = true;
      _actionError = null;
    });
    try {
      final res = await widget.client.post('/api/mobile/staff/clock', {'event_type': type});
      if (!mounted) return;
      setState(() {
        _actionBusy = false;
        if (res['ok'] == true) {
          _data = res['data'] as Map<String, dynamic>;
          _actionError = null;
          _loadError = null;
        } else {
          _actionError = res['error']?.toString() ?? AppCopy.t('clock.action_failed');
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _actionBusy = false;
        _actionError = ApiClient.userFacingError(e);
      });
    }
  }

  DateTime? _parseServerTime(String? raw) {
    if (raw == null || raw.trim().isEmpty) return null;
    final normalized = raw.trim().replaceFirst(' ', 'T');
    return DateTime.tryParse(normalized);
  }

  String _fmtHm(int totalMinutes) {
    final m = totalMinutes.abs();
    final h = m ~/ 60;
    final min = m % 60;
    final body = '$h:${min.toString().padLeft(2, '0')}';
    return totalMinutes < 0 ? '-$body' : body;
  }

  String _fmtDuration(Duration d) {
    final total = d.inSeconds < 0 ? Duration.zero : d;
    final h = total.inHours;
    final m = total.inMinutes.remainder(60);
    final s = total.inSeconds.remainder(60);
    if (h > 0) {
      return '${h.toString().padLeft(2, '0')}:${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}';
    }
    return '${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}';
  }

  String _fmtClock(DateTime t) =>
      '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}:${t.second.toString().padLeft(2, '0')}';

  /// Klare Endnutzer-Zustände (API-Label bevorzugen, sonst Fallback).
  String _stateTitle(String state, String? apiLabel) {
    final label = (apiLabel ?? '').trim();
    if (label.isNotEmpty) return label;
    switch (state) {
      case 'working':
        return AppCopy.t('clock.working');
      case 'break':
        return AppCopy.t('clock.break');
      default:
        return AppCopy.t('clock.off');
    }
  }

  String _stateHint(String state) {
    switch (state) {
      case 'working':
        return AppCopy.t('clock.hint_working');
      case 'break':
        return AppCopy.t('clock.hint_break');
      default:
        return AppCopy.t('clock.hint_off');
    }
  }

  IconData _stateIcon(String state) {
    switch (state) {
      case 'working':
        return Icons.work_outline;
      case 'break':
        return Icons.coffee_outlined;
      default:
        return Icons.logout;
    }
  }

  Color _stateColor(String state) {
    switch (state) {
      case 'working':
        return const Color(0xFF15803D);
      case 'break':
        return const Color(0xFFC2410C);
      default:
        return const Color(0xFF64748B);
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
                  appText(context, 'common.retry'),
                  style: TextStyle(color: theme.colorScheme.onErrorContainer),
                ),
              ),
            IconButton(
              tooltip: appText(context, 'common.close'),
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
    if (_loading && _data == null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: const [
          SizedBox(height: 160),
          Center(child: CircularProgressIndicator()),
        ],
      );
    }

    if (_data == null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 24, 16, 28),
        children: [
          if (_loadError != null) ...[
            _errorBanner(
              theme: theme,
              message: _loadError!,
              onDismiss: () => setState(() => _loadError = null),
              onRetry: () => _load(),
            ),
            const SizedBox(height: 16),
          ],
          Text(
            appText(context, 'common.pull'),
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
          const SizedBox(height: 12),
          Center(
            child: FilledButton.icon(
              onPressed: () => _load(),
              icon: const Icon(Icons.refresh),
              label: Text(appText(context, 'common.retry_load')),
            ),
          ),
        ],
      );
    }

    final status = Map<String, dynamic>.from(_data!['status'] as Map? ?? {});
    final summary = Map<String, dynamic>.from(_data!['summary'] as Map? ?? {});
    final state = status['state']?.toString() ?? 'off';
    final events = (summary['events'] as List?) ?? const [];
    final warnings = (summary['warnings'] as List?) ?? const [];

    final sinceAt = _parseServerTime(status['since']?.toString());
    // API-Keys session_start* = Arbeitsbeginn des heutigen Stempelblocks (Server-Feldname).
    // Kein PHP-/App-Session-Speicher — Stempel kommen immer frisch von der API.
    var workStartAt = _parseServerTime(status['session_start']?.toString());
    var workStartDisplay = status['session_start_display']?.toString();
    if (workStartAt == null || workStartDisplay == null) {
      for (final raw in events) {
        final e = Map<String, dynamic>.from(raw as Map);
        if (e['event_type']?.toString() == 'clock_in') {
          workStartAt ??= _parseServerTime(e['occurred_at']?.toString());
          workStartDisplay ??= e['occurred_display']?.toString();
          break;
        }
      }
    }
    final segmentElapsed = sinceAt == null ? null : _now.difference(sinceAt);
    final workElapsed = workStartAt == null || state == 'off'
        ? null
        : _now.difference(workStartAt);

    final workedMin = (summary['worked_minutes'] as num?)?.toInt() ?? 0;
    final breakMin = (summary['break_minutes'] as num?)?.toInt() ?? 0;
    final scheduledMin = (summary['scheduled_minutes'] as num?)?.toInt() ?? 0;
    final remaining = math.max(0, scheduledMin - workedMin);
    final progress = scheduledMin > 0 ? (workedMin / scheduledMin).clamp(0.0, 1.2) : 0.0;

    final shiftName = (summary['shift_name'] ?? '').toString().trim();
    final shiftStart = (summary['shift_start'] ?? '').toString().trim();
    final shiftEnd = (summary['shift_end'] ?? '').toString().trim();
    final shiftLine = [
      if (shiftName.isNotEmpty) shiftName,
      if (shiftStart.isNotEmpty && shiftEnd.isNotEmpty)
        AppCopy.fill('clock.shift_hours', {'start': shiftStart, 'end': shiftEnd}),
    ].join(' · ');

    final stateColor = _stateColor(state);
    final stateTitle = _stateTitle(state, status['label']?.toString());
    final canAct = !_actionBusy;

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
      children: [
        if (_loadError != null) ...[
          _errorBanner(
            theme: theme,
            message: _loadError!,
            onDismiss: () => setState(() => _loadError = null),
            onRetry: () => _load(),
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
        Row(
          children: [
            Expanded(
              child: Text(
                _fmtClock(_now),
                style: theme.textTheme.headlineMedium?.copyWith(
                  fontWeight: FontWeight.w700,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
            ),
            if (_actionBusy)
              const Padding(
                padding: EdgeInsets.only(right: 8),
                child: SizedBox(
                  width: 22,
                  height: 22,
                  child: CircularProgressIndicator(strokeWidth: 2.5),
                ),
              ),
            IconButton(
              tooltip: appText(context, 'common.refresh'),
              onPressed: _actionBusy ? null : () => _load(),
              icon: const Icon(Icons.refresh),
            ),
          ],
        ),
        const SizedBox(height: 8),
        Card(
          color: stateColor.withValues(alpha: 0.08),
          elevation: 0,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
            side: BorderSide(color: stateColor.withValues(alpha: 0.35)),
          ),
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      width: 44,
                      height: 44,
                      decoration: BoxDecoration(
                        color: stateColor.withValues(alpha: 0.15),
                        shape: BoxShape.circle,
                      ),
                      child: Icon(_stateIcon(state), color: stateColor, size: 26),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            stateTitle,
                            style: theme.textTheme.headlineSmall?.copyWith(
                              color: stateColor,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            _stateHint(state),
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: theme.colorScheme.onSurfaceVariant,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _StateChip(
                      selected: state == 'working',
                      label: appText(context, 'clock.working'),
                      color: _stateColor('working'),
                      icon: Icons.work_outline,
                    ),
                    _StateChip(
                      selected: state == 'break',
                      label: appText(context, 'clock.break'),
                      color: _stateColor('break'),
                      icon: Icons.coffee_outlined,
                    ),
                    _StateChip(
                      selected: state == 'off',
                      label: appText(context, 'clock.off'),
                      color: _stateColor('off'),
                      icon: Icons.logout,
                    ),
                  ],
                ),
                if (segmentElapsed != null) ...[
                  const SizedBox(height: 12),
                  Text(
                    appFill(
                      context,
                      state == 'break' ? 'clock.break_since' : 'clock.segment_since',
                      {'duration': _fmtDuration(segmentElapsed)},
                    ),
                    style: theme.textTheme.titleMedium,
                  ),
                ],
                if (workStartDisplay != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    '${appFill(context, 'clock.work_start', {'time': workStartDisplay})}'
                    '${workElapsed != null ? appFill(context, 'clock.work_total', {'duration': _fmtDuration(workElapsed)}) : ''}',
                    style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                  ),
                ] else if (status['since_display'] != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    appFill(context, 'clock.since', {'time': '${status['since_display']}'}),
                    style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                  ),
                ],
                if (shiftLine.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Icon(Icons.calendar_view_day, size: 18, color: theme.colorScheme.primary),
                      const SizedBox(width: 6),
                      Expanded(child: Text(shiftLine, style: theme.textTheme.bodyMedium)),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
        const SizedBox(height: 14),
        GridView.count(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          crossAxisCount: 2,
          mainAxisSpacing: 10,
          crossAxisSpacing: 10,
          childAspectRatio: 1.55,
          children: [
            _MetricTile(
              label: appText(context, 'clock.worked'),
              value: '${_fmtHm(workedMin)} h',
              icon: Icons.timer_outlined,
            ),
            _MetricTile(
              label: appText(context, 'clock.break'),
              value: '${_fmtHm(breakMin)} h',
              icon: Icons.coffee_outlined,
            ),
            _MetricTile(
              label: appText(context, 'clock.planned_today'),
              value: '${summary['scheduled_display'] ?? _fmtHm(scheduledMin)} h',
              icon: Icons.flag_outlined,
            ),
            _MetricTile(
              label: appText(
                context,
                scheduledMin > 0 && workedMin >= scheduledMin ? 'clock.over_plan' : 'clock.until_plan',
              ),
              value: scheduledMin < 1
                  ? '—'
                  : '${_fmtHm(workedMin >= scheduledMin ? workedMin - scheduledMin : remaining)} h',
              icon: Icons.hourglass_bottom,
            ),
          ],
        ),
        if (scheduledMin > 0) ...[
          const SizedBox(height: 12),
          Text(appText(context, 'clock.progress'), style: theme.textTheme.labelLarge),
          const SizedBox(height: 6),
          ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: LinearProgressIndicator(
              value: progress > 1 ? 1 : progress,
              minHeight: 10,
              backgroundColor: theme.colorScheme.surfaceContainerHighest,
              color: progress > 1 ? const Color(0xFFB45309) : theme.colorScheme.primary,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            '${_fmtHm(workedMin)} / ${_fmtHm(scheduledMin)} h'
            '${progress > 1 ? appFill(context, 'clock.over_plan_extra', {'duration': _fmtHm(workedMin - scheduledMin)}) : ''}',
            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
        ],
        if (warnings.isNotEmpty) ...[
          const SizedBox(height: 14),
          ...warnings.map((w) => Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: Material(
                  color: const Color(0xFFFFF7ED),
                  borderRadius: BorderRadius.circular(10),
                  child: ListTile(
                    dense: true,
                    leading: const Icon(Icons.info_outline, color: Color(0xFFC2410C)),
                    title: Text('$w', style: const TextStyle(fontSize: 13)),
                  ),
                ),
              )),
        ],
        const SizedBox(height: 18),
        if (state == 'off')
          FilledButton.icon(
            onPressed: canAct ? () => _event('clock_in') : null,
            icon: const Icon(Icons.login),
            label: Text(appText(context, 'clock.in')),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          ),
        if (state == 'working') ...[
          FilledButton.icon(
            onPressed: canAct ? () => _event('break_start') : null,
            icon: const Icon(Icons.coffee),
            label: Text(appText(context, 'clock.break_start')),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          ),
          const SizedBox(height: 8),
          FilledButton.tonalIcon(
            onPressed: canAct ? () => _event('clock_out') : null,
            icon: const Icon(Icons.logout),
            label: Text(appText(context, 'clock.out')),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          ),
        ],
        if (state == 'break')
          FilledButton.icon(
            onPressed: canAct ? () => _event('break_end') : null,
            icon: const Icon(Icons.play_arrow),
            label: Text(appText(context, 'clock.break_end')),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          ),
        const SizedBox(height: 22),
        Text(appText(context, 'clock.today'), style: theme.textTheme.titleMedium),
        const SizedBox(height: 8),
        if (events.isEmpty)
          Text(
            appText(context, 'clock.none_today'),
            style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          )
        else
          ...events.map((raw) {
            final e = Map<String, dynamic>.from(raw as Map);
            return Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                leading: Icon(_eventIcon(e['event_type']?.toString())),
                title: Text('${e['event_label'] ?? e['event_type']}'),
                subtitle: Text('${e['occurred_display'] ?? e['occurred_at']}'
                    '${e['source_label'] != null ? ' · ${e['source_label']}' : ''}'),
              ),
            );
          }),
      ],
    );
  }

  IconData _eventIcon(String? type) {
    switch (type) {
      case 'clock_in':
        return Icons.login;
      case 'clock_out':
        return Icons.logout;
      case 'break_start':
        return Icons.coffee;
      case 'break_end':
        return Icons.play_arrow;
      default:
        return Icons.schedule;
    }
  }
}

class _StateChip extends StatelessWidget {
  const _StateChip({
    required this.selected,
    required this.label,
    required this.color,
    required this.icon,
  });

  final bool selected;
  final String label;
  final Color color;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return AnimatedContainer(
      duration: const Duration(milliseconds: 180),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: selected ? color.withValues(alpha: 0.18) : theme.colorScheme.surfaceContainerHighest.withValues(alpha: 0.45),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(
          color: selected ? color : theme.colorScheme.outlineVariant,
          width: selected ? 1.5 : 1,
        ),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 16, color: selected ? color : theme.colorScheme.onSurfaceVariant),
          const SizedBox(width: 6),
          Text(
            label,
            style: theme.textTheme.labelMedium?.copyWith(
              color: selected ? color : theme.colorScheme.onSurfaceVariant,
              fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            ),
          ),
        ],
      ),
    );
  }
}

class _MetricTile extends StatelessWidget {
  const _MetricTile({required this.label, required this.value, required this.icon});
  final String label;
  final String value;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      elevation: 0,
      color: theme.colorScheme.surfaceContainerHighest.withValues(alpha: 0.55),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, size: 18, color: theme.colorScheme.primary),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    label,
                    style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
            const Spacer(),
            Text(
              value,
              style: theme.textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
