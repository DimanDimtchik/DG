import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'app_locale.dart';
import 'language_choice.dart';
import 'push_device.dart';
import 'shell_page.dart';

class LoginPage extends StatefulWidget {
  const LoginPage({super.key, required this.baseUrl});
  final String baseUrl;
  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final _id = TextEditingController();
  final _pin = TextEditingController();
  String? _error;
  bool _busy = false;

  Future<void> _login() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final client = ApiClient(widget.baseUrl);
      final res = await client.post('/api/mobile/auth/staff/login', {
        'identifier': _id.text.trim(),
        'pin': _pin.text.trim(),
      });
      if (res['ok'] != true) {
        setState(() => _error = ApiClient.humanMessage(body: res));
        return;
      }
      final data = Map<String, dynamic>.from(res['data'] as Map);
      final token = data['token'] as String;
      final p = await SharedPreferences.getInstance();
      await p.setString(MobileAuthPrefs.baseUrl, client.baseUrl);
      await client.applySession(
        newToken: token,
        expiresAt: data['expires_at']?.toString(),
      );
      final homeClient = ApiClient(
        client.baseUrl,
        token: client.token,
        tokenExpiresAt: client.tokenExpiresAt,
      );
      await registerPushDevice(homeClient);
      if (!mounted) return;
      Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute(
          builder: (_) => ShellPage(client: homeClient),
        ),
        (_) => false,
      );
    } catch (e) {
      setState(() => _error = ApiClient.userFacingError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(appText(context, 'login.title'))),
      body: ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const LanguageChoice(),
          const SizedBox(height: 16),
          TextField(
            controller: _id,
            decoration: InputDecoration(
              labelText: appText(context, 'login.identifier'),
            ),
          ),
          TextField(
            controller: _pin,
            decoration: InputDecoration(labelText: appText(context, 'login.pin')),
            obscureText: true,
            keyboardType: TextInputType.number,
          ),
          if (_error != null) Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          const SizedBox(height: 16),
          FilledButton(onPressed: _busy ? null : _login, child: Text(_busy ? '…' : appText(context, 'login.submit'))),
        ],
      ),
    );
  }
}
