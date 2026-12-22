import 'package:flutter/material.dart';

import 'api_client.dart';
import 'app_locale.dart';
import 'format_de.dart';

class ShiftsTab extends StatefulWidget {
  const ShiftsTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<ShiftsTab> createState() => _ShiftsTabState();
}

class _ShiftsTabState extends State<ShiftsTab> {
  List<dynamic> _shifts = [];
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final res = await widget.client.get('/api/mobile/staff/shifts');
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res['ok'] == true) {
          _shifts = (res['data']?['shifts'] as List?) ?? [];
          _error = null;
        } else {
          _error = res['error']?.toString() ?? AppCopy.t('shift.load_failed');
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

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text(_error!, textAlign: TextAlign.center),
        ),
      );
    }
    if (_shifts.isEmpty) {
      return Center(child: Text(appText(context, 'shift.none')));
    }
    return ListView.builder(
      itemCount: _shifts.length,
      itemBuilder: (_, i) {
        final s = _shifts[i] as Map;
        return ListTile(
          title: Text('${formatDeDate(s['date'])} · ${s['template_name']}'),
          subtitle: Text(appFill(context, 'shift.hours', {
            'start': '${s['start_time']}',
            'end': '${s['end_time']}',
          })),
        );
      },
    );
  }
}
