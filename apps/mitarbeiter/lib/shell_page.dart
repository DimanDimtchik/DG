import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'absences_tab.dart';
import 'api_client.dart';
import 'bootstrap_page.dart';
import 'clock_tab.dart';
import 'konto_tab.dart';
import 'main.dart' show DocsTab, ProfileTab;
import 'shifts_tab.dart';

class ShellPage extends StatefulWidget {
  const ShellPage({super.key, required this.client});
  final ApiClient client;
  @override
  State<ShellPage> createState() => _ShellPageState();
}

class _ShellPageState extends State<ShellPage> {
  int _tab = 0;

  Future<void> _logout() async {
    try {
      await widget.client.post('/api/mobile/auth/logout', {});
    } catch (_) {}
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
