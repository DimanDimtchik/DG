import 'package:flutter/material.dart';

import 'api_client.dart';
import 'format_de.dart';
import 'signature_page.dart';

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
    try {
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
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = ApiClient.userFacingError(e));
    }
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
