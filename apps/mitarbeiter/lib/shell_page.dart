import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'absences_tab.dart';
import 'api_client.dart';
import 'bootstrap_page.dart';
import 'clock_tab.dart';
import 'docs_tab.dart';
import 'konto_tab.dart';
import 'profile_tab.dart';
import 'shifts_tab.dart';

class ShellPage extends StatefulWidget {
  const ShellPage({super.key, required this.client});
  final ApiClient client;
  @override
  State<ShellPage> createState() => _ShellPageState();
}

class _ShellPageState extends State<ShellPage> {
  int _tab = 0;
  bool _endingSession = false;

  @override
  void initState() {
    super.initState();
    widget.client.onUnauthorized = _onUnauthorized;
  }

  @override
  void didUpdateWidget(covariant ShellPage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.client != widget.client) {
      oldWidget.client.onUnauthorized = null;
      widget.client.onUnauthorized = _onUnauthorized;
    }
  }

  @override
  void dispose() {
    if (widget.client.onUnauthorized == _onUnauthorized) {
      widget.client.onUnauthorized = null;
    }
    super.dispose();
  }

  void _onUnauthorized() {
    _endSession(callLogoutApi: false);
  }

  Future<void> _logout() async {
    await _endSession(callLogoutApi: true);
  }

  Future<void> _endSession({required bool callLogoutApi}) async {
    if (_endingSession) return;
    _endingSession = true;
    widget.client.onUnauthorized = null;
    if (callLogoutApi) {
      try {
        await widget.client.post('/api/mobile/auth/logout', {});
      } catch (_) {}
    }
    widget.client.token = null;
    final p = await SharedPreferences.getInstance();
    await p.remove('token');
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const BootstrapPage()),
      (_) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      ClockTab(client: widget.client),
      KontoTab(client: widget.client),
      AbsencesTab(client: widget.client),
      ShiftsTab(client: widget.client),
      DocsTab(client: widget.client),
      ProfileTab(client: widget.client),
    ];
    return Scaffold(
      appBar: AppBar(
        title: const Text('DG Mitarbeiter'),
        actions: [IconButton(onPressed: _logout, icon: const Icon(Icons.logout))],
      ),
      body: pages[_tab],
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.fingerprint), label: 'Stempel'),
          NavigationDestination(icon: Icon(Icons.account_balance_wallet), label: 'Konto'),
          NavigationDestination(icon: Icon(Icons.beach_access), label: 'Abwesend'),
          NavigationDestination(icon: Icon(Icons.calendar_view_week), label: 'Schicht'),
          NavigationDestination(icon: Icon(Icons.folder), label: 'Akte'),
          NavigationDestination(icon: Icon(Icons.person), label: 'Profil'),
        ],
      ),
    );
  }
}
