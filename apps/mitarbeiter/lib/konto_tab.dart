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
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final res = await widget.client.get('/api/mobile/staff/konto');
      if (!mounted) return;
      if (res['ok'] == true) {
        setState(() {
          _data = res['data'] as Map<String, dynamic>;
          _error = null;
        });
      } else {
        setState(() => _error = res['error']?.toString() ?? 'Konto nicht ladbar');
      }
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = ApiClient.userFacingError(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null && _data == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text(_error!, textAlign: TextAlign.center),
        ),
      );
    }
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
