import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../collection/collection_screen.dart';
import '../documentator/documentator_screen.dart';
import '../installer/installer_screen.dart';
import '../manager/manager_screen.dart';
import '../sales_executive/sales_exec_screen.dart';
import '../subsidy/subsidy_screen.dart';
import '../tele_sales/tele_sales_screen.dart';
import '../tele_sales/website_data_screen.dart';
import 'admin_models.dart';

class AdminOverviewView extends StatefulWidget {
  final ValueChanged<AdminSection> onNavigateSection;
  final void Function(String stageKey) onOpenProjectsStage;
  final Future<Map<String, dynamic>> Function()? fetchOverride;

  const AdminOverviewView({
    super.key,
    required this.onNavigateSection,
    required this.onOpenProjectsStage,
    this.fetchOverride,
  });

  @override
  State<AdminOverviewView> createState() => _AdminOverviewViewState();
}

class _AdminOverviewViewState extends State<AdminOverviewView> {
  final _api = ApiClient.instance;
  Map<String, dynamic>? _kpis;
  Map<String, dynamic>? _occupancy;
  Map<String, dynamic>? _reports;
  String _selectedDate = DateTime.now().toIso8601String().substring(0, 10);
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  Future<void> _loadData({bool refreshCache = false}) async {
    if (mounted) setState(() => _loading = true);
    try {
      if (widget.fetchOverride != null) {
        final data = await widget.fetchOverride!();
        if (!mounted) return;
        setState(() {
          _kpis = data['overview'] is Map ? Map<String, dynamic>.from(data['overview'] as Map) : null;
          _occupancy = data['occupancy'] is Map ? Map<String, dynamic>.from(data['occupancy'] as Map) : null;
          _reports = data['reports'] is Map ? Map<String, dynamic>.from(data['reports'] as Map) : null;
        });
        return;
      }

      final results = await Future.wait([
        _api.get('/admin/overview', query: refreshCache ? {'refresh': 1} : null),
        _api.get('/admin/daily-occupancy', query: {'date': _selectedDate}),
        _api.get('/admin/reports'),
      ]);

      final ovData = _api.unwrapData(results[0]);
      final occData = _api.unwrapData(results[1]);
      final repData = _api.unwrapData(results[2]);

      if (!mounted) return;
      setState(() {
        _kpis = ovData['overview'] is Map ? Map<String, dynamic>.from(ovData['overview'] as Map) : null;
        _occupancy = occData;
        _reports = repData;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _pickOccupancyDate() async {
    final initial = DateTime.tryParse(_selectedDate) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2024),
      lastDate: DateTime.now().add(const Duration(days: 90)),
    );
    if (picked != null) {
      setState(() => _selectedDate = picked.toIso8601String().substring(0, 10));
      _loadData();
    }
  }

  @override
  Widget build(BuildContext context) {
    final isSuperAdmin = context.watch<AuthProvider>().effectiveRole == 'super_admin';

    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    final leads = (_kpis?['leads'] as Map?) ?? const {};
    final projects = (_kpis?['projects'] as Map?) ?? const {};
    final inventory = (_kpis?['inventory'] as Map?) ?? const {};
    final employees = (_kpis?['employees'] as Map?) ?? const {};
    final subsidies = (_kpis?['subsidies'] as Map?) ?? const {};
    final byStage = (projects['by_stage'] as Map?) ?? const {};
    final salesExecs = List<dynamic>.from(_occupancy?['sales_executives'] ?? const []);
    final installers = List<dynamic>.from(_occupancy?['installers'] ?? const []);

    const oversightModules = [
      AdminSection.overview,
      AdminSection.employees,
      AdminSection.inventory,
      AdminSection.leads,
      AdminSection.websiteData,
      AdminSection.projects,
      AdminSection.quotations,
      AdminSection.kycVault,
      AdminSection.subsidies,
    ];

    return RefreshIndicator(
      onRefresh: () => _loadData(refreshCache: true),
      child: ListView(
        padding: const EdgeInsets.all(14),
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Expanded(
                child: Text(
                  'Master Operations Overview',
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                ),
              ),
              TextButton.icon(
                onPressed: () => _loadData(refreshCache: true),
                icon: const Icon(Icons.refresh, size: 18),
                label: const Text('Refresh KPIs'),
              ),
            ],
          ),
          const SizedBox(height: 8),

          if (_kpis != null)
            GridView.count(
              crossAxisCount: 2,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              crossAxisSpacing: 10,
              mainAxisSpacing: 10,
              childAspectRatio: 1.32,
              children: [
                _KpiCard(
                  label: 'Total Leads',
                  value: '${leads['total'] ?? 0}',
                  sub: 'Today: ${leads['today_inquiries'] ?? 0} • Visits: ${employees['total_visits_assigned'] ?? 0}',
                  icon: Icons.leaderboard_rounded,
                ),
                _KpiCard(
                  label: 'Projects Pipeline',
                  value: '${projects['total'] ?? 0}',
                  sub: '${projects['upcoming'] ?? 0} Up • ${projects['undergoing'] ?? 0} Active • ${projects['completed'] ?? 0} Done',
                  icon: Icons.solar_power_rounded,
                ),
                _KpiCard(
                  label: 'Solar Capacity',
                  value: '${projects['total_capacity_kw'] ?? 0} kW',
                  sub: 'Post: ${leads['post_connection_count'] ?? 0} | Pre: ${leads['pre_payment_count'] ?? 0}',
                  icon: Icons.bolt_rounded,
                  accent: Colors.amber[700],
                ),
                _KpiCard(
                  label: 'Warehouse & Subsidies',
                  value: '${inventory['total_units_available'] ?? 0} Units',
                  sub: 'Low Stock: ${inventory['low_stock_count'] ?? 0} | Sub Recv: ${subsidies['received'] ?? 0}',
                  icon: Icons.inventory_2_rounded,
                ),
              ],
            ),

          if (_reports != null) ...[
            const SizedBox(height: 10),
            Card(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      'Conversion Rate: ${_reports!['lead_conversion_rate_percent'] ?? 0}%',
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                    ),
                    Text(
                      'Quotations: ${_kpis?['quotations_total'] ?? 0}',
                      style: TextStyle(fontWeight: FontWeight.w600, fontSize: 12, color: Colors.grey[700]),
                    ),
                  ],
                ),
              ),
            ),
          ],

          const SizedBox(height: 16),
          const Text('Active Project Stage Breakdown', style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: kProjectStageOptions.map((st) {
              final key = st['key']!;
              final count = byStage[key] ?? 0;
              return ActionChip(
                avatar: CircleAvatar(
                  backgroundColor: const Color(0xFF0F172A),
                  child: Text('$count', style: const TextStyle(fontSize: 10, color: Color(0xFFFCD34D), fontWeight: FontWeight.bold)),
                ),
                label: Text(st['label']!, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                onPressed: () => widget.onOpenProjectsStage(key),
              );
            }).toList(),
          ),

          const SizedBox(height: 18),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Expanded(
                child: Text(
                  'Sales Executive Daily Visit Occupancy',
                  style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                ),
              ),
              OutlinedButton.icon(
                onPressed: _pickOccupancyDate,
                icon: const Icon(Icons.calendar_today, size: 15),
                label: Text(_occupancy?['date']?.toString() ?? _selectedDate, style: const TextStyle(fontSize: 12)),
              ),
            ],
          ),
          const SizedBox(height: 6),
          if (salesExecs.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(14),
                child: Text('No active Sales Executives found.', style: TextStyle(fontSize: 13)),
              ),
            )
          else
            ...salesExecs.map((raw) {
              final se = Map<String, dynamic>.from(raw as Map);
              final pincodes = List<dynamic>.from(se['assigned_pincodes'] ?? const []).join(', ');
              final visits = List<dynamic>.from(se['visits'] ?? const []);
              return Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ExpansionTile(
                  tilePadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 2),
                  title: Text(
                    '${se['name']} (${se['custom_id'] ?? ''})',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                  ),
                  subtitle: Text(
                    'Today: ${se['booked_visits'] ?? 0} / ${se['max_daily_visits'] ?? 5} • Total Assigned: ${se['total_visits_assigned'] ?? 0} • ${se['total_capacity_kw'] ?? 0} kW\nPincodes: ${pincodes.isEmpty ? 'None' : pincodes}',
                    style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                  ),
                  trailing: AdminStatusBadge(
                    label: '${se['booked_visits'] ?? 0}/${se['max_daily_visits'] ?? 5}',
                    backgroundColor: ((se['remaining_slots'] as num?)?.toInt() ?? 0) > 0
                        ? const Color(0xFFFEF3C7)
                        : const Color(0xFFFEE2E2),
                    textColor: ((se['remaining_slots'] as num?)?.toInt() ?? 0) > 0
                        ? const Color(0xFF92400E)
                        : const Color(0xFF991B1B),
                  ),
                  children: visits.isEmpty
                      ? [
                          const Padding(
                            padding: EdgeInsets.fromLTRB(16, 0, 16, 12),
                            child: Align(
                              alignment: Alignment.centerLeft,
                              child: Text('No visits scheduled for this date.', style: TextStyle(fontSize: 12)),
                            ),
                          )
                        ]
                      : visits.map((v) {
                          final vm = Map<String, dynamic>.from(v as Map);
                          return ListTile(
                            dense: true,
                            title: Text('${vm['reference_no'] ?? ''} • ${vm['consumer_name'] ?? ''}', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                            subtitle: Text('PIN ${vm['pincode'] ?? '-'} • ${vm['capacity_kw'] ?? '-'} kW • ${vm['visit_slot'] ?? '-'}', style: const TextStyle(fontSize: 11)),
                            trailing: AdminStatusBadge.stage(vm['current_stage']?.toString()),
                          );
                        }).toList(),
                ),
              );
            }),

          if (installers.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Text('Active Installers On-Site', style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold)),
            const SizedBox(height: 6),
            ...installers.map((raw) {
              final inst = Map<String, dynamic>.from(raw as Map);
              return Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  leading: const CircleAvatar(
                    backgroundColor: Color(0xFF0F172A),
                    child: Icon(Icons.build_circle, color: Color(0xFFFCD34D), size: 20),
                  ),
                  title: Text('${inst['name']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                  subtitle: Text(
                    'Active Sites: ${inst['active_installations'] ?? 0} • ${inst['total_capacity_kw'] ?? 0} kW',
                    style: const TextStyle(fontSize: 12),
                  ),
                ),
              );
            }),
          ],

          const SizedBox(height: 18),
          const Text('Admin Oversight Quick-Access Grid', style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          GridView.count(
            crossAxisCount: 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            crossAxisSpacing: 10,
            mainAxisSpacing: 10,
            childAspectRatio: 1.55,
            children: [
              ...oversightModules.skip(1).map((sec) => _QuickModuleTile(
                    title: sec.title,
                    subtitle: sec.subtitle,
                    icon: sec.icon,
                    onTap: () => widget.onNavigateSection(sec),
                  )),
              if (isSuperAdmin) ...[
                _QuickModuleTile(
                  title: AdminSection.auditLogs.title,
                  subtitle: AdminSection.auditLogs.subtitle,
                  icon: AdminSection.auditLogs.icon,
                  onTap: () => widget.onNavigateSection(AdminSection.auditLogs),
                ),
                _QuickModuleTile(
                  title: AdminSection.formDefinitions.title,
                  subtitle: AdminSection.formDefinitions.subtitle,
                  icon: AdminSection.formDefinitions.icon,
                  onTap: () => widget.onNavigateSection(AdminSection.formDefinitions),
                ),
                _QuickModuleTile(
                  title: AdminSection.adminAccounts.title,
                  subtitle: AdminSection.adminAccounts.subtitle,
                  icon: AdminSection.adminAccounts.icon,
                  onTap: () => widget.onNavigateSection(AdminSection.adminAccounts),
                ),
              ],
            ],
          ),

          const SizedBox(height: 18),
          const Text('Departmental Workspaces (God-Mode)', style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          _workspaceCard(context, 'Tele-Sales — Data from Website', 'Shared landing page inquiries & atomic claim lock', Icons.public, AppRoutes.teleSalesWebsiteData, null, () => const WebsiteDataScreen()),
          _workspaceCard(context, 'Tele-Sales — Lead Queue & Visits', 'New leads, quotes & pincode visit routing', Icons.headset_mic, AppRoutes.teleSalesHome, 0, () => const TeleSalesScreen(initialTabIndex: 0)),
          _workspaceCard(context, 'Tele-Sales — Follow-Ups Queue', 'Pending callbacks & lost lead controls', Icons.phone_callback, AppRoutes.teleSalesHome, 1, () => const TeleSalesScreen(initialTabIndex: 1)),
          _workspaceCard(context, 'Sales Executive — Assigned Site Visits', 'GPS selfies, assessments, KYC & agreements', Icons.engineering, AppRoutes.salesExecutiveHome, 0, () => const SalesExecScreen(initialTabIndex: 0)),
          _workspaceCard(context, 'Sales Executive — Follow-Ups History', 'Reverted site visit history', Icons.history, AppRoutes.salesExecutiveHome, 1, () => const SalesExecScreen(initialTabIndex: 1)),
          _workspaceCard(context, 'Operations Manager — Queue', 'Review packets, issue inventory & assign Installers', Icons.manage_accounts, AppRoutes.managerQueue, null, () => const ManagerQueueScreen()),
          _workspaceCard(context, 'Installer App (21 Proofs & Serials)', 'Bilingual 21-point proofs & equipment scans', Icons.build_circle, AppRoutes.installerHome, null, () => const InstallerScreen()),
          _workspaceCard(context, 'Documentation — Documentator Desk', 'Compiled compliance PDFs & discrepancies', Icons.description, AppRoutes.documentatorHome, null, () => const DocumentatorScreen()),
          _workspaceCard(context, 'Subsidy — Dual Subsidy Tracker', 'Central PM Surya Ghar & State tracker', Icons.account_balance, AppRoutes.subsidyHome, null, () => const SubsidyScreen()),
          _workspaceCard(context, 'Collection — Subsidy Reconciliation', 'Reconcile disbursements & close projects', Icons.payments, AppRoutes.collectionHome, null, () => const CollectionScreen()),
        ],
      ),
    );
  }

  Widget _workspaceCard(
    BuildContext context,
    String title,
    String sub,
    IconData icon,
    String routeName,
    Object? routeArguments,
    Widget Function() builder,
  ) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        leading: CircleAvatar(
          backgroundColor: const Color(0xFF0F172A),
          child: Icon(icon, color: const Color(0xFFFCD34D), size: 20),
        ),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
        subtitle: Text(sub, style: const TextStyle(fontSize: 12)),
        trailing: const Icon(Icons.arrow_forward_ios, size: 15),
        onTap: () => AppRoutes.pushNamed<void>(
          context,
          routeName,
          arguments: routeArguments,
          fallbackBuilder: (_) => builder(),
        ),
      ),
    );
  }
}

class _KpiCard extends StatelessWidget {
  final String label;
  final String value;
  final String sub;
  final IconData icon;
  final Color? accent;

  const _KpiCard({
    required this.label,
    required this.value,
    required this.sub,
    required this.icon,
    this.accent,
  });

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Text(
                    label.toUpperCase(),
                    style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: Colors.grey[600]),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                Icon(icon, color: accent ?? const Color(0xFFF59E0B), size: 20),
              ],
            ),
            Text(value, style: TextStyle(fontSize: 21, fontWeight: FontWeight.w900, color: accent ?? const Color(0xFF0F172A))),
            Text(sub, style: TextStyle(fontSize: 11, color: Colors.grey[700]), maxLines: 2, overflow: TextOverflow.ellipsis),
          ],
        ),
      ),
    );
  }
}

class _QuickModuleTile extends StatelessWidget {
  final String title;
  final String subtitle;
  final IconData icon;
  final VoidCallback onTap;

  const _QuickModuleTile({
    required this.title,
    required this.subtitle,
    required this.icon,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  CircleAvatar(
                    radius: 16,
                    backgroundColor: const Color(0xFF0F172A),
                    child: Icon(icon, color: const Color(0xFFFCD34D), size: 17),
                  ),
                  const Icon(Icons.arrow_forward_ios, size: 13, color: Colors.grey),
                ],
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13), maxLines: 1, overflow: TextOverflow.ellipsis),
                  const SizedBox(height: 2),
                  Text(subtitle, style: TextStyle(fontSize: 10, color: Colors.grey[600]), maxLines: 2, overflow: TextOverflow.ellipsis),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
