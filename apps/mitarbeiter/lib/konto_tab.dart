import 'package:flutter/material.dart';

import 'api_client.dart';
import 'format_de.dart';

class KontoTab extends StatefulWidget {
  const KontoTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<KontoTab> createState() => _KontoTabState();
}

class _KontoTabState extends State<KontoTab> {
  Map<String, dynamic>? _data;

  @override
  void initState() {
    super.initState();
    widget.client.get('/api/mobile/staff/konto').then((res) {
      if (res['ok'] == true) setState(() => _data = res['data'] as Map<String, dynamic>);
    });
  }

  @override
  Widget build(BuildContext context) {
    if (_data == null) return const Center(child: CircularProgressIndicator());
    final lots = (_data!['lots'] as List?) ?? [];
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text('Saldo: ${_data!['balance_display']} h', style: Theme.of(context).textTheme.headlineSmall),
        const SizedBox(height: 12),
        ...lots.map((l) {
          final m = l as Map;
          return ListTile(
            title: Text('${m['remaining_display']} h'),
            subtitle: Text(
              'Ang. ${formatDeDate(m['accrued_date'])} · bis ${formatDeDate(m['expires_at'])}',
            ),
          );
        }),
      ],
    );
  }
}
