import 'package:flutter/material.dart';

import 'api_client.dart';
import 'format_de.dart';

class ShiftsTab extends StatefulWidget {
  const ShiftsTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<ShiftsTab> createState() => _ShiftsTabState();
}

class _ShiftsTabState extends State<ShiftsTab> {
  List<dynamic> _shifts = [];

  @override
  void initState() {
    super.initState();
    widget.client.get('/api/mobile/staff/shifts').then((res) {
      if (res['ok'] == true) {
        setState(() => _shifts = (res['data']?['shifts'] as List?) ?? []);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    if (_shifts.isEmpty) {
      return const Center(child: Text('Keine Schichten diese Woche.'));
    }
    return ListView.builder(
      itemCount: _shifts.length,
      itemBuilder: (_, i) {
        final s = _shifts[i] as Map;
        return ListTile(
          title: Text('${formatDeDate(s['date'])} · ${s['template_name']}'),
          subtitle: Text('${s['start_time']} – ${s['end_time']} Uhr'),
        );
      },
    );
  }
}
