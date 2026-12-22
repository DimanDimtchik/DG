import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'absences_tab.dart';
import 'api_client.dart';
import 'bootstrap_page.dart';
import 'clock_tab.dart';
import 'docs_tab.dart';
import 'inventory_tab.dart';
import 'jobs_tab.dart';
import 'konto_tab.dart';
import 'profile_tab.dart';
import 'push_device.dart';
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
  bool _pushEnabled = true;

  @override
  void initState() {
    super.initState();
    widget.client.onUnauthorized = _onUnauthorized;
    _loadPushPref();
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

  Future<void> _loadPushPref() async {
    final p = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() => _pushEnabled = p.getBool(MobilePushPrefs.enabled) ?? true);
  }

  Future<void> _togglePush(bool enabled) async {
    final p = await SharedPreferences.getInstance();
    if (enabled) {
      await p.setBool(MobilePushPrefs.enabled, true);
      await registerPushDevice(widget.client);
      if (!mounted) return;
      setState(() => _pushEnabled = true);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Benachrichtigungen aktiviert.')),
      );
    } else {
      await unregisterPushDevice(widget.client);
      await p.setBool(MobilePushPrefs.enabled, false);
      if (!mounted) return;
      setState(() => _pushEnabled = false);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Benachrichtigungen aus.')),
      );
    }
  }

  Future<void> _logout() async {
    await _endSession(callLogoutApi: true);
  }

  Future<void> _endSession({required bool callLogoutApi}) async {
    if (_endingSession) return;
    _endingSession = true;
    widget.client.onUnauthorized = null;
    await unregisterPushDevice(widget.client);
    if (callLogoutApi) {
      try {
        await widget.client.post('/api/mobile/auth/logout', {});
      } catch (_) {}
    }
    widget.client.token = null;
    widget.client.tokenExpiresAt = null;
    await MobileAuthPrefs.clearSession();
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
      JobsTab(client: widget.client),
      InventoryTab(client: widget.client),
      DocsTab(client: widget.client),
      ProfileTab(client: widget.client),
    ];
    return Scaffold(
      appBar: AppBar(
        title: const Text('DG Mitarbeiter'),
        actions: [
          IconButton(
            onPressed: () => _togglePush(!_pushEnabled),
            icon: Icon(
              _pushEnabled ? Icons.notifications_active_rounded : Icons.notifications_off_outlined,
            ),
            tooltip: _pushEnabled ? 'Benachrichtigungen aus' : 'Benachrichtigungen an',
          ),
          IconButton(onPressed: _logout, icon: const Icon(Icons.logout)),
        ],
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
          NavigationDestination(icon: Icon(Icons.assignment_outlined), label: 'Aufträge'),
          NavigationDestination(icon: Icon(Icons.inventory_2_outlined), label: 'Inventar'),
          NavigationDestination(icon: Icon(Icons.folder), label: 'Akte'),
          NavigationDestination(icon: Icon(Icons.person), label: 'Profil'),
        ],
      ),
    );
  }
}
