import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';
import '../collection/collection_screen.dart';
import '../documentator/documentator_screen.dart';
import '../installer/installer_screen.dart';
import '../sales_executive/sales_exec_screen.dart';
import '../subsidy/subsidy_screen.dart';
import '../tele_sales/tele_sales_screen.dart';

class AdminDashboardScreen extends StatefulWidget {
  const AdminDashboardScreen({super.key});

  @override
  State<AdminDashboardScreen> createState() => _AdminDashboardScreenState();
}

class _AdminDashboardScreenState extends State<AdminDashboardScreen> {
  final _api = ApiClient.instance;
  Map<String, dynamic>? _kpis;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadKpis();
  }

  Future<void> _loadKpis() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/admin/overview');
      final data = _api.unwrapData(res);
      setState(() => _kpis = Map<String, dynamic>.from(data['overview']));
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e))),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.adminTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _loadKpis,
              child: ListView(
                padding: const EdgeInsets.all(14),
                children: [
                  if (_kpis != null)
                    GridView.count(
                      crossAxisCount: 2,
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      crossAxisSpacing: 10,
                      mainAxisSpacing: 10,
                      childAspectRatio: 1.5,
                      children: [
                        _KpiTile('Total Leads', '${_kpis!['leads']['total']}', Icons.leaderboard),
                        _KpiTile('Projects', '${_kpis!['projects']['total']}', Icons.solar_power),
                        _KpiTile('Total Capacity', '${_kpis!['projects']['total_capacity_kw']} kW', Icons.bolt),
                        _KpiTile('Warehouse Units', '${_kpis!['inventory']['total_units_available']}', Icons.inventory_2),
                      ],
                    ),
                  const SizedBox(height: 18),
                  const Text('Team Oversight Workspaces', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 8),
                  _navCard('Tele-Sales Desk', 'Lead queue, quotes & pincode visits', Icons.headset_mic, () => const TeleSalesScreen()),
                  _navCard('Sales Executive', 'Site selfies, KYC & assessments', Icons.engineering, () => const SalesExecScreen()),
                  _navCard('Installer App', 'Bilingual 21-point proofs & serials', Icons.build_circle, () => const InstallerScreen()),
                  _navCard('Documentator', 'Compiled compliance PDFs & discrepancies', Icons.description, () => const DocumentatorScreen()),
                  _navCard('Subsidy Team', 'Central PM Surya Ghar & State tracker', Icons.account_balance, () => const SubsidyScreen()),
                  _navCard('Collection Team', 'Subsidy collection reconciliation', Icons.payments, () => const CollectionScreen()),
                ],
              ),
            ),
    );
  }

  Widget _navCard(String title, String sub, IconData icon, Widget Function() builder) {
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: ListTile(
        leading: CircleAvatar(backgroundColor: const Color(0xFF0F172A), child: Icon(icon, color: const Color(0xFFFCD34D))),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.bold)),
        subtitle: Text(sub, style: const TextStyle(fontSize: 12)),
        trailing: const Icon(Icons.arrow_forward_ios, size: 16),
        onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => builder())),
      ),
    );
  }
}

class _KpiTile extends StatelessWidget {
  final String label;
  final String value;
  final IconData icon;
  const _KpiTile(this.label, this.value, this.icon);

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Icon(icon, color: const Color(0xFFF59E0B)),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(value, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
                Text(label, style: TextStyle(fontSize: 12, color: Colors.grey[600])),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
