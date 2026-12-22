import 'dart:async';

import 'package:app_links/app_links.dart';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'app_locale.dart';
import 'format_de.dart';
import 'login_page.dart';
import 'push_device.dart';
import 'shell_page.dart';

class BootstrapPage extends StatefulWidget {
  const BootstrapPage({super.key});
  @override
  State<BootstrapPage> createState() => _BootstrapPageState();
}

class _BootstrapPageState extends State<BootstrapPage> {
  final _url = TextEditingController();
  bool _loading = true;
  StreamSubscription<Uri>? _linkSub;

  @override
  void initState() {
    super.initState();
    _load();
    _listenDeepLinks();
  }

  @override
  void dispose() {
    _linkSub?.cancel();
    _url.dispose();
    super.dispose();
  }

  Future<void> _listenDeepLinks() async {
    final appLinks = AppLinks();
    try {
      final initial = await appLinks.getInitialLink();
      if (initial != null) {
        await _applyDeepLink(initial);
      }
    } catch (_) {}
    _linkSub = appLinks.uriLinkStream.listen((uri) {
      _applyDeepLink(uri);
    });
  }

  Future<void> _applyDeepLink(Uri uri) async {
    if (uri.scheme != 'dg-mitarbeiter') return;
    final baseRaw = uri.queryParameters['base'] ?? '';
    if (baseRaw.isEmpty) return;
    try {
      final normalized = normalizeBaseUrl(baseRaw);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(MobileAuthPrefs.baseUrl, normalized);
      if (!mounted) return;
      setState(() => _url.text = normalized);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(appFill(context, 'setup.connected', {'url': normalized}))),
      );
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => LoginPage(baseUrl: normalized)),
      );
    } catch (_) {}
  }

  Future<void> _load() async {
    final p = await SharedPreferences.getInstance();
    var saved = p.getString(MobileAuthPrefs.baseUrl) ?? '';
    final token = p.getString(MobileAuthPrefs.token);
    final expiresAt = ApiClient.parseExpiresAt(p.getString(MobileAuthPrefs.tokenExpiresAt));
    if (saved.isNotEmpty) {
      try {
        saved = normalizeBaseUrl(saved);
        await p.setString(MobileAuthPrefs.baseUrl, saved);
      } catch (_) {
        saved = '';
        await p.remove(MobileAuthPrefs.baseUrl);
      }
    }
    _url.text = saved;
    setState(() => _loading = false);
    if (saved.isNotEmpty && token != null && token.isNotEmpty) {
      final homeClient = ApiClient(saved, token: token, tokenExpiresAt: expiresAt);
      await registerPushDevice(homeClient);
      if (!mounted) return;
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(
          builder: (_) => ShellPage(client: homeClient),
        ),
      );
    } else if (saved.isNotEmpty) {
      if (!mounted) return;
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => LoginPage(baseUrl: saved)),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    return Scaffold(
      appBar: AppBar(title: Text(appText(context, 'app.setup_title'))),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: ClipRRect(
                borderRadius: BorderRadius.circular(24),
                child: Image.asset(
                  'assets/branding/app_icon.png',
                  width: 112,
                  height: 112,
                  fit: BoxFit.cover,
                ),
              ),
            ),
            const SizedBox(height: 12),
            Text(
              appText(context, 'app.name'),
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 4),
            Text(
              appText(context, 'app.tagline'),
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    color: Theme.of(context).colorScheme.onSurfaceVariant,
                  ),
            ),
            const SizedBox(height: 24),
            TextField(
              controller: _url,
              decoration: InputDecoration(
                labelText: appText(context, 'setup.address'),
                hintText: appText(context, 'setup.address_hint'),
                border: const OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () async {
                try {
                  final normalized = normalizeBaseUrl(_url.text);
                  final p = await SharedPreferences.getInstance();
                  await p.setString(MobileAuthPrefs.baseUrl, normalized);
                  if (!context.mounted) return;
                  Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => LoginPage(baseUrl: normalized)),
                  );
                } catch (e) {
                  if (!context.mounted) return;
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(
                      content: Text(
                        e.toString().replaceFirst('Invalid argument(s): ', ''),
                      ),
                    ),
                  );
                }
              },
              child: Text(appText(context, 'common.continue')),
            ),
          ],
        ),
      ),
    );
  }
}
