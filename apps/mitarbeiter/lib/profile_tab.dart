import 'package:flutter/material.dart';

import 'api_client.dart';
import 'app_locale.dart';
import 'format_de.dart';
import 'language_choice.dart';
import 'signature_page.dart';

String signatureCtaLabel({required bool hasActive}) =>
    AppCopy.t(hasActive ? 'signature.cta_change' : 'signature.cta_new');

String signatureStatusLine({
  required bool hasCrmUser,
  required bool hasActive,
  required String sinceDisplay,
}) {
  if (!hasCrmUser) {
    return AppCopy.t('signature.no_user');
  }
  if (hasActive) {
    return sinceDisplay.isEmpty
        ? AppCopy.t('signature.active')
        : AppCopy.fill('signature.active_since', {'since': sinceDisplay});
  }
  return AppCopy.t('signature.none');
}

class ProfileTab extends StatefulWidget {
  const ProfileTab({super.key, required this.client});
  final ApiClient client;
  @override
  State<ProfileTab> createState() => _ProfileTabState();
}

class _ProfileTabState extends State<ProfileTab> {
  Map<String, dynamic>? _data;
  String? _error;
  bool _loading = true;

  bool _sigLoading = true;
  String? _sigError;
  bool _hasCrmUser = true;
  Map<String, dynamic>? _activeSignature;

  @override
  void initState() {
    super.initState();
    _loadAll();
  }

  Future<void> _loadAll() async {
    await Future.wait([_loadProfile(), _loadSignatureStatus()]);
  }

  Future<void> _loadProfile() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/profile');
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res['ok'] == true) {
          _data = res['data'] as Map<String, dynamic>;
          _error = null;
        } else {
          _data = null;
          _error = res['error']?.toString() ?? AppCopy.t('profile.load_failed');
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _data = null;
        _error = ApiClient.userFacingError(e);
      });
    }
  }

  Future<void> _loadSignatureStatus() async {
    setState(() {
      _sigLoading = true;
      _sigError = null;
    });
    try {
      final res = await widget.client.get('/api/mobile/staff/signature');
      if (!mounted) return;
      setState(() {
        _sigLoading = false;
        if (res['ok'] == true) {
          final data = Map<String, dynamic>.from(res['data'] as Map? ?? {});
          _hasCrmUser = data['has_crm_user'] == true;
          _activeSignature = data['active'] is Map
              ? Map<String, dynamic>.from(data['active'] as Map)
              : null;
          _sigError = null;
        } else {
          _activeSignature = null;
          _sigError = res['error']?.toString() ?? AppCopy.t('profile.signature_load_failed');
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _sigLoading = false;
        _activeSignature = null;
        _sigError = ApiClient.userFacingError(e);
      });
    }
  }

  Future<void> _openSignature() async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => SignaturePage(client: widget.client),
      ),
    );
    if (!mounted) return;
    if (changed == true) {
      await _loadSignatureStatus();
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

  Widget _signatureStatusCard(ThemeData theme) {
    final hasActive = _activeSignature != null;
    final sinceRaw = (_activeSignature?['valid_from'] ?? '').toString().trim();
    final since = sinceRaw.isEmpty ? '' : formatDeDateTime(sinceRaw);
    final source = (_activeSignature?['source'] ?? '').toString().trim();

    final String statusText;
    final Color statusColor;
    final IconData statusIcon;
    if (_sigLoading) {
      statusText = appText(context, 'profile.signature_loading');
      statusColor = theme.colorScheme.onSurfaceVariant;
      statusIcon = Icons.hourglass_empty;
    } else if (!_hasCrmUser) {
      statusText = signatureStatusLine(hasCrmUser: false, hasActive: false, sinceDisplay: '');
      statusColor = theme.colorScheme.error;
      statusIcon = Icons.error_outline;
    } else if (hasActive) {
      statusText = signatureStatusLine(hasCrmUser: true, hasActive: true, sinceDisplay: since);
      statusColor = const Color(0xFF15803D);
      statusIcon = Icons.check_circle_outline;
    } else {
      statusText = signatureStatusLine(hasCrmUser: true, hasActive: false, sinceDisplay: '');
      statusColor = theme.colorScheme.onSurfaceVariant;
      statusIcon = Icons.draw_outlined;
    }

    final ctaLabel = signatureCtaLabel(hasActive: hasActive);
    final canOpen = _hasCrmUser && !_sigLoading;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(appText(context, 'profile.signature'), style: theme.textTheme.titleMedium),
            const SizedBox(height: 6),
            Text(
              appText(context, 'profile.signature_hint'),
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
            ),
            const SizedBox(height: 10),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(statusIcon, color: statusColor, size: 22),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    statusText,
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: statusColor,
                      fontWeight: hasActive ? FontWeight.w600 : FontWeight.w500,
                    ),
                  ),
                ),
              ],
            ),
            if (hasActive && source.isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(
                appFill(context, 'profile.source', {'source': source}),
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
              ),
            ],
            if (_sigError != null) ...[
              const SizedBox(height: 8),
              Text(_sigError!, style: TextStyle(color: theme.colorScheme.error, fontSize: 13)),
              TextButton(
                onPressed: _loadSignatureStatus,
                child: Text(appText(context, 'profile.signature_reload')),
              ),
            ],
            const SizedBox(height: 10),
            FilledButton.icon(
              onPressed: canOpen ? _openSignature : null,
              icon: const Icon(Icons.draw),
              label: Text(ctaLabel),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    if (_loading && _data == null && _error == null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: const [
          SizedBox(height: 160),
          Center(child: CircularProgressIndicator()),
        ],
      );
    }

    if (_error != null && _data == null) {
      return RefreshIndicator(
        onRefresh: _loadAll,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 80),
            Text(_error!, textAlign: TextAlign.center),
            const SizedBox(height: 12),
            Center(
              child: FilledButton(onPressed: _loadAll, child: Text(appText(context, 'common.retry_load'))),
            ),
          ],
        ),
      );
    }

    final c = Map<String, dynamic>.from(_data!['contact'] as Map? ?? {});
    final sections = (_data!['sections'] as List?) ?? const [];
    final banks = (_data!['bank_accounts'] as List?) ?? const [];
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
      onRefresh: _loadAll,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
        children: [
          Text('${c['label'] ?? appText(context, 'profile.employee')}', style: theme.textTheme.headlineSmall),
          if ('${c['login'] ?? ''}'.trim().isNotEmpty)
            Text(
              appFill(context, 'profile.login', {'login': '${c['login']}'}),
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
            ),
          const SizedBox(height: 12),
          const Card(
            child: Padding(
              padding: EdgeInsets.all(14),
              child: LanguageChoice(),
            ),
          ),
          const SizedBox(height: 12),
          _signatureStatusCard(theme),
          const SizedBox(height: 12),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(appText(context, 'profile.contact'), style: theme.textTheme.titleMedium),
                  _kv(appText(context, 'profile.salutation'), c['salutation']?.toString()),
                  _kv(appText(context, 'profile.first_name'), c['first_name']?.toString()),
                  _kv(appText(context, 'profile.last_name'), c['last_name']?.toString()),
                  _kv(appText(context, 'profile.display_name'), c['display_name']?.toString()),
                  _kv(appText(context, 'profile.email'), c['email']?.toString()),
                  _kv(appText(context, 'profile.email2'), c['email2']?.toString()),
                  _kv(appText(context, 'profile.phone'), c['phone']?.toString()),
                  _kv(appText(context, 'profile.phone2'), c['phone2']?.toString()),
                  _kv(appText(context, 'profile.number'), c['customer_number']?.toString()),
                  _kv(appText(context, 'profile.address'), addressLines.isEmpty ? null : addressLines.join('\n')),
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
                    Text(appText(context, 'profile.employee_data'), style: theme.textTheme.titleMedium),
                    ...(() {
                      final e = Map<String, dynamic>.from(_data!['employee'] as Map? ?? {});
                      return [
                        _kv(appText(context, 'profile.job'), e['job_type']?.toString()),
                        _kv(appText(context, 'profile.hours'), e['working_hours']?.toString()),
                        _kv(appText(context, 'profile.entry'), formatDeIfDate(e['entry_date'])),
                        _kv(appText(context, 'profile.contract'), formatDeIfDate(e['contract_start'])),
                        _kv(appText(context, 'profile.employment'), e['employment_relationship']?.toString()),
                        _kv(appText(context, 'profile.workplace'), e['work_location']?.toString()),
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
                        Text('${bank['type_label'] ?? appText(context, 'profile.bank')}', style: theme.textTheme.titleMedium),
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
            appText(context, 'profile.hr_hint'),
            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
        ],
      ),
    );
  }
}
