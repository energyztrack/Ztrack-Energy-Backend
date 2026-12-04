import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/l10n/app_strings.dart';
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

class AdminDrawer extends StatelessWidget {
  final AdminSection activeSection;
  final ValueChanged<AdminSection> onSelectSection;

  const AdminDrawer({
    super.key,
    required this.activeSection,
    required this.onSelectSection,
  });

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final strings = AppStrings(auth.language);
    final user = auth.user ?? const <String, dynamic>{};
    final isSuperAdmin = auth.effectiveRole == 'super_admin';

    return Drawer(
      backgroundColor: const Color(0xFF0F172A),
      child: SafeArea(
        child: Column(
          children: [
            // Branded Header matching Web Portal Sidebar
            Container(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 14),
              decoration: const BoxDecoration(
                border: Border(bottom: BorderSide(color: Color(0xFF1E293B))),
              ),
              child: Row(
                children: [
                  Container(
                    padding: const EdgeInsets.all(2),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(10),
                      child: Image.asset(
                        'assets/branding/ztrack_logo.png',
                        width: 42,
                        height: 42,
                        fit: BoxFit.contain,
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Ztrack Energy',
                          style: TextStyle(
                            color: Colors.white,
                            fontWeight: FontWeight.bold,
                            fontSize: 15,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          auth.effectiveRole.replaceAll('_', ' ').toUpperCase(),
                          style: const TextStyle(
                            color: Color(0xFFFBBF24),
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.8,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),

            // Scrollable Navigation Sections
            Expanded(
              child: ListView(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                children: [
                  if (isSuperAdmin) ...[
                    const _SectionHeader('SUPER ADMIN GOVERNANCE', accent: Color(0xFFFBBF24)),
                    _buildModuleItem(context, AdminSection.auditLogs),
                    _buildModuleItem(context, AdminSection.formDefinitions),
                    _buildModuleItem(context, AdminSection.adminAccounts),
                    const SizedBox(height: 10),
                  ],

                  const _SectionHeader('ADMIN OVERSIGHT'),
                  _buildModuleItem(context, AdminSection.overview),
                  _buildModuleItem(context, AdminSection.employees),
                  _buildModuleItem(context, AdminSection.inventory),
                  _buildModuleItem(context, AdminSection.leads),
                  _buildModuleItem(context, AdminSection.websiteData),
                  _buildModuleItem(context, AdminSection.projects),
                  _buildModuleItem(context, AdminSection.quotations),
                  _buildModuleItem(context, AdminSection.kycVault),
                  _buildModuleItem(context, AdminSection.subsidies),

                  const SizedBox(height: 12),
                  const _SectionHeader('TELE-SALES'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Data from Website',
                    icon: Icons.public_rounded,
                    routeName: AppRoutes.teleSalesWebsiteData,
                    builder: () => const WebsiteDataScreen(),
                  ),
                  _buildWorkspaceTile(
                    context,
                    title: 'Lead Queue & Visits',
                    icon: Icons.headset_mic_rounded,
                    routeName: AppRoutes.teleSalesHome,
                    routeArguments: 0,
                    builder: () => const TeleSalesScreen(initialTabIndex: 0),
                  ),
                  _buildWorkspaceTile(
                    context,
                    title: 'Follow-Ups Queue',
                    icon: Icons.phone_callback_rounded,
                    routeName: AppRoutes.teleSalesHome,
                    routeArguments: 1,
                    builder: () => const TeleSalesScreen(initialTabIndex: 1),
                  ),

                  const SizedBox(height: 8),
                  const _SectionHeader('SALES EXECUTIVE'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Assigned Site Visits',
                    icon: Icons.engineering_rounded,
                    routeName: AppRoutes.salesExecutiveHome,
                    routeArguments: 0,
                    builder: () => const SalesExecScreen(initialTabIndex: 0),
                  ),
                  _buildWorkspaceTile(
                    context,
                    title: 'Follow-Ups History',
                    icon: Icons.history_rounded,
                    routeName: AppRoutes.salesExecutiveHome,
                    routeArguments: 1,
                    builder: () => const SalesExecScreen(initialTabIndex: 1),
                  ),

                  const SizedBox(height: 8),
                  const _SectionHeader('OPERATIONS MANAGER'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Operations Manager Queue',
                    icon: Icons.manage_accounts_rounded,
                    routeName: AppRoutes.managerQueue,
                    builder: () => const ManagerQueueScreen(),
                  ),

                  const SizedBox(height: 8),
                  const _SectionHeader('INSTALLATION'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Installer App (21 Proofs)',
                    icon: Icons.build_circle_rounded,
                    routeName: AppRoutes.installerHome,
                    builder: () => const InstallerScreen(),
                  ),

                  const SizedBox(height: 8),
                  const _SectionHeader('DOCUMENTATION'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Documentator Desk',
                    icon: Icons.description_rounded,
                    routeName: AppRoutes.documentatorHome,
                    builder: () => const DocumentatorScreen(),
                  ),

                  const SizedBox(height: 8),
                  const _SectionHeader('SUBSIDY TEAM'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Dual Subsidy Tracker',
                    icon: Icons.account_balance_wallet_rounded,
                    routeName: AppRoutes.subsidyHome,
                    builder: () => const SubsidyScreen(),
                  ),

                  const SizedBox(height: 8),
                  const _SectionHeader('COLLECTION TEAM'),
                  _buildWorkspaceTile(
                    context,
                    title: 'Subsidy Reconciliation',
                    icon: Icons.payments_rounded,
                    routeName: AppRoutes.collectionHome,
                    builder: () => const CollectionScreen(),
                  ),
                  const SizedBox(height: 16),
                ],
              ),
            ),

            // Footer with User Info, Language Toggle & Sign Out
            Container(
              padding: const EdgeInsets.all(14),
              decoration: const BoxDecoration(
                border: Border(top: BorderSide(color: Color(0xFF1E293B))),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    (user['name'] ?? 'Admin').toString(),
                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13),
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 2),
                  Text(
                    '${user['custom_id'] ?? ''} • ${user['email'] ?? user['phone'] ?? ''}',
                    style: const TextStyle(color: Color(0xFF94A3B8), fontSize: 11),
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(
                            foregroundColor: const Color(0xFFFCD34D),
                            side: const BorderSide(color: Color(0xFF334155)),
                            padding: const EdgeInsets.symmetric(vertical: 8),
                          ),
                          onPressed: () => auth.toggleLanguage(),
                          icon: const Icon(Icons.translate, size: 15),
                          label: Text(strings.languageToggle, style: const TextStyle(fontSize: 12)),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: ElevatedButton.icon(
                          style: ElevatedButton.styleFrom(
                            backgroundColor: const Color(0xFF1E293B),
                            foregroundColor: Colors.white,
                            padding: const EdgeInsets.symmetric(vertical: 8),
                          ),
                          onPressed: auth.loggingOut
                              ? null
                              : () async {
                                  Navigator.pop(context);
                                  await auth.logout();
                                  if (!context.mounted) return;
                                  AppRoutes.resetToLogin(context);
                                },
                          icon: const Icon(Icons.logout_rounded, size: 15),
                          label: Text(strings.logout, style: const TextStyle(fontSize: 12)),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildModuleItem(BuildContext context, AdminSection section) {
    final selected = activeSection == section;
    return Padding(
      padding: const EdgeInsets.only(bottom: 3),
      child: ListTile(
        dense: true,
        visualDensity: const VisualDensity(vertical: -2),
        tileColor: selected ? const Color(0xFFF59E0B) : Colors.transparent,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        leading: Icon(
          section.icon,
          size: 19,
          color: selected ? const Color(0xFF0F172A) : const Color(0xFFCBD5E1),
        ),
        title: Text(
          section.title,
          style: TextStyle(
            fontSize: 13,
            fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            color: selected ? const Color(0xFF0F172A) : const Color(0xFFE2E8F0),
          ),
        ),
        onTap: () {
          Navigator.pop(context);
          onSelectSection(section);
        },
      ),
    );
  }

  Widget _buildWorkspaceTile(
    BuildContext context, {
    required String title,
    required IconData icon,
    required String routeName,
    Object? routeArguments,
    required Widget Function() builder,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 2),
      child: ListTile(
        dense: true,
        visualDensity: const VisualDensity(vertical: -2),
        leading: Icon(icon, size: 18, color: const Color(0xFFFBBF24)),
        title: Text(
          title,
          style: const TextStyle(fontSize: 13, color: Color(0xFFE2E8F0), fontWeight: FontWeight.w500),
        ),
        trailing: const Icon(Icons.open_in_new_rounded, size: 14, color: Color(0xFF64748B)),
        onTap: () {
          Navigator.pop(context);
          AppRoutes.pushNamed<void>(
            context,
            routeName,
            arguments: routeArguments,
            fallbackBuilder: (_) => builder(),
          );
        },
      ),
    );
  }
}

class _SectionHeader extends StatelessWidget {
  final String text;
  final Color accent;
  const _SectionHeader(this.text, {this.accent = const Color(0xFF94A3B8)});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 6, 12, 4),
      child: Text(
        text,
        style: TextStyle(
          fontSize: 10,
          fontWeight: FontWeight.w800,
          letterSpacing: 1.0,
          color: accent,
        ),
      ),
    );
  }
}
