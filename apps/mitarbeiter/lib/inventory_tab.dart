import 'package:flutter/material.dart';

import 'api_client.dart';
import 'app_locale.dart';
import 'format_de.dart';

List<Map<String, dynamic>> mapList(Object? raw) {
  if (raw is! List) return const [];
  return raw.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
}

/// Meldet den Ort eines Mittels. Liefert true, wenn die Meldung gespeichert wurde.
Future<bool> showLocationReport(
  BuildContext context, {
  required ApiClient client,
  required int assetId,
  required String title,
  required List<Map<String, dynamic>> places,
  required List<Map<String, dynamic>> vehicles,
}) async {
  final saved = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    builder: (context) => _LocationReportSheet(
      client: client,
      assetId: assetId,
      title: title,
      places: places,
      vehicles: vehicles.where((row) => (int.tryParse('${row['id'] ?? ''}') ?? 0) != assetId).toList(),
    ),
  );
  return saved == true;
}

class InventoryTab extends StatefulWidget {
  const InventoryTab({super.key, required this.client});
  final ApiClient client;

  @override
  State<InventoryTab> createState() => _InventoryTabState();
}

class _InventoryTabState extends State<InventoryTab> {
  List<Map<String, dynamic>> _items = [];
  List<Map<String, dynamic>> _places = [];
  List<Map<String, dynamic>> _vehicles = [];
  String? _loadError;
  String? _actionError;
  bool _loading = true;
  bool _busy = false;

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
      final res = await widget.client.get('/api/mobile/staff/inventory');
      if (!mounted) return;
      if (res['ok'] == true && res['data'] is Map) {
        final data = Map<String, dynamic>.from(res['data'] as Map);
        setState(() {
          _loading = false;
          _items = mapList(data['items']);
          _places = mapList(data['places']);
          _vehicles = mapList(data['vehicles']);
          _loadError = null;
        });
      } else {
        setState(() {
          _loading = false;
          _loadError = res['error']?.toString() ?? AppCopy.t('inventory.load_failed');
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadError = ApiClient.userFacingError(e);
      });
    }
  }

  Future<void> _report(Map<String, dynamic> item) async {
    final assetId = int.tryParse('${item['id'] ?? ''}') ?? 0;
    if (assetId < 1 || _busy) return;
    setState(() {
      _busy = true;
      _actionError = null;
    });
    try {
      final saved = await showLocationReport(
        context,
        client: widget.client,
        assetId: assetId,
        title: item['name']?.toString().trim().isNotEmpty == true ? item['name'].toString() : AppCopy.t('inventory.fallback'),
        places: _places,
        vehicles: _vehicles,
      );
      if (!mounted) return;
      if (saved) {
        await _load();
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_loadError != null) {
      return _InventoryMessage(text: _loadError!, onRetry: _load);
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_actionError != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Text(
              _actionError!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: _items.isEmpty
                ? ListView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    children: [
                      const SizedBox(height: 120),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 24),
                        child: Text(
                          appText(context, 'inventory.none'),
                          textAlign: TextAlign.center,
                        ),
                      ),
                    ],
                  )
                : ListView.separated(
                    physics: const AlwaysScrollableScrollPhysics(),
                    itemCount: _items.length,
                    separatorBuilder: (_, __) => const Divider(height: 1),
                    itemBuilder: (_, i) {
                      final item = _items[i];
                      final name = item['name']?.toString().trim().isNotEmpty == true
                          ? item['name'].toString()
                          : appText(context, 'inventory.fallback');
                      final kind = item['kind_label']?.toString().trim() ?? '';
                      final inventoryNo = item['inventory_no']?.toString().trim() ?? '';
                      final plate = item['license_plate']?.toString().trim() ?? '';
                      final hint = item['location_hint']?.toString().trim() ?? '';
                      final held = formatDeDate(item['held_from']);
                      final bits = <String>[
                        if (kind.isNotEmpty) kind,
                        if (inventoryNo.isNotEmpty)
                          appFill(context, 'inventory.number', {'number': inventoryNo}),
                        if (plate.isNotEmpty) appFill(context, 'inventory.plate', {'plate': plate}),
                        if (held.isNotEmpty) appFill(context, 'inventory.since', {'date': held}),
                        if (hint.isNotEmpty) hint else appText(context, 'inventory.location_unknown'),
                      ];
                      return Padding(
                        padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(name, style: Theme.of(context).textTheme.titleMedium),
                            const SizedBox(height: 4),
                            Text(bits.join(' · ')),
                            Align(
                              alignment: Alignment.centerLeft,
                              child: TextButton(
                                onPressed: _busy ? null : () => _report(item),
                                child: Text(appText(context, 'inventory.report')),
                              ),
                            ),
                          ],
                        ),
                      );
                    },
                  ),
          ),
        ),
      ],
    );
  }
}

class _LocationReportSheet extends StatefulWidget {
  const _LocationReportSheet({
    required this.client,
    required this.assetId,
    required this.title,
    required this.places,
    required this.vehicles,
  });

  final ApiClient client;
  final int assetId;
  final String title;
  final List<Map<String, dynamic>> places;
  final List<Map<String, dynamic>> vehicles;

  @override
  State<_LocationReportSheet> createState() => _LocationReportSheetState();
}

class _LocationReportSheetState extends State<_LocationReportSheet> {
  String _kind = 'holder';
  int? _placeId;
  int? _vehicleId;
  String? _error;
  bool _busy = false;

  Future<void> _save() async {
    if (_busy) return;
    if (_kind == 'warehouse' && (_placeId == null || _placeId! < 1)) {
      setState(() => _error = AppCopy.t('inventory.need_place'));
      return;
    }
    if (_kind == 'vehicle' && (_vehicleId == null || _vehicleId! < 1)) {
      setState(() => _error = AppCopy.t('inventory.need_vehicle'));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = <String, dynamic>{'location_kind': _kind};
      if (_kind == 'warehouse') body['stock_place_id'] = _placeId;
      if (_kind == 'vehicle') body['location_vehicle_id'] = _vehicleId;
      final res = await widget.client.post(
        '/api/mobile/staff/inventory/${widget.assetId}/location',
        body,
      );
      if (!mounted) return;
      if (res['ok'] == true) {
        Navigator.of(context).pop(true);
        return;
      }
      setState(() {
        _error = res['error']?.toString() ?? AppCopy.t('inventory.save_failed');
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = ApiClient.userFacingError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.of(context).viewInsets.bottom;
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 16, 16, 16 + bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(appText(context, 'inventory.report'), style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 4),
          Text(widget.title),
          const SizedBox(height: 12),
          RadioListTile<String>(
            contentPadding: EdgeInsets.zero,
            title: Text(appText(context, 'inventory.taken')),
            value: 'holder',
            groupValue: _kind,
            onChanged: _busy ? null : (value) => setState(() => _kind = value ?? 'holder'),
          ),
          RadioListTile<String>(
            contentPadding: EdgeInsets.zero,
            title: Text(appText(context, 'inventory.left_vehicle')),
            value: 'vehicle',
            groupValue: _kind,
            onChanged: _busy ? null : (value) => setState(() => _kind = value ?? 'vehicle'),
          ),
          if (_kind == 'vehicle')
            DropdownButtonFormField<int>(
              initialValue: _vehicleId,
              isExpanded: true,
              decoration: InputDecoration(labelText: appText(context, 'inventory.vehicle')),
              items: [
                for (final row in widget.vehicles)
                  if ((int.tryParse('${row['id'] ?? ''}') ?? 0) > 0)
                    DropdownMenuItem(
                      value: int.parse('${row['id']}'),
                      child: Text(
                        row['label']?.toString() ?? appText(context, 'inventory.vehicle'),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
              ],
              onChanged: _busy ? null : (value) => setState(() => _vehicleId = value),
            ),
          RadioListTile<String>(
            contentPadding: EdgeInsets.zero,
            title: Text(appText(context, 'inventory.return_place')),
            value: 'warehouse',
            groupValue: _kind,
            onChanged: _busy ? null : (value) => setState(() => _kind = value ?? 'warehouse'),
          ),
          if (_kind == 'warehouse')
            DropdownButtonFormField<int>(
              initialValue: _placeId,
              isExpanded: true,
              decoration: InputDecoration(labelText: appText(context, 'inventory.place')),
              items: [
                for (final row in widget.places)
                  if ((int.tryParse('${row['id'] ?? ''}') ?? 0) > 0)
                    DropdownMenuItem(
                      value: int.parse('${row['id']}'),
                      child: Text(
                        row['label']?.toString() ?? appText(context, 'inventory.place'),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
              ],
              onChanged: _busy ? null : (value) => setState(() => _placeId = value),
            ),
          if (_error != null) ...[
            const SizedBox(height: 8),
            Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          ],
          const SizedBox(height: 12),
          FilledButton(
            onPressed: _busy ? null : _save,
            child: Text(appText(context, 'inventory.save')),
          ),
        ],
      ),
    );
  }
}

class _InventoryMessage extends StatelessWidget {
  const _InventoryMessage({required this.text, required this.onRetry});
  final String text;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(text, textAlign: TextAlign.center),
            const SizedBox(height: 12),
            FilledButton(onPressed: onRetry, child: Text(appText(context, 'common.retry_try'))),
          ],
        ),
      ),
    );
  }
}
