import 'package:flutter/material.dart';
import '../../core/routing/app_routes.dart';
import '../../core/widgets/ztrack_scaffold.dart';
import 'admin_drawer.dart';
import 'admin_employees_view.dart';
import 'admin_inventory_view.dart';
import 'admin_kyc_vault_view.dart';
import 'admin_leads_view.dart';
import 'admin_models.dart';
import 'admin_overview_view.dart';
import 'admin_projects_view.dart';
import 'admin_quotations_view.dart';
import 'admin_subsidy_overview_view.dart';
import 'admin_website_data_view.dart';
import 'super_admin_governance_views.dart';

class AdminDashboardScreen extends StatefulWidget {
  final AdminSection initialSection;
  final String? initialProjectStageFilter;
  final bool isSubPage;
  final Future<Map<String, dynamic>> Function()? overviewFetchOverride;

  const AdminDashboardScreen({
    super.key,
    this.initialSection = AdminSection.overview,
    this.initialProjectStageFilter,
    this.isSubPage = false,
    this.overviewFetchOverride,
  });

  @override
  State<AdminDashboardScreen> createState() => _AdminDashboardScreenState();
}

class _AdminDashboardScreenState extends State<AdminDashboardScreen> {
  late AdminSection _section;
  String? _projectsInitialStage;

  @override
  void initState() {
    super.initState();
    _section = widget.initialSection;
    _projectsInitialStage = widget.initialProjectStageFilter;
  }

  void _selectSection(AdminSection next, {String? projectStageFilter}) {
    if (!widget.isSubPage && _section == AdminSection.overview && next != AdminSection.overview) {
      AppRoutes.pushNamed<void>(
        context,
        AppRoutes.adminSection,
        arguments: AdminSectionArgs(
          section: next,
          projectStageFilter: projectStageFilter,
        ),
        fallbackBuilder: (_) => AdminDashboardScreen(
          initialSection: next,
          initialProjectStageFilter: projectStageFilter,
          isSubPage: true,
        ),
      );
      return;
    }
    setState(() {
      _section = next;
      _projectsInitialStage = projectStageFilter;
    });
  }

  @override
  Widget build(BuildContext context) {
    return ZtrackScaffold(
      title: _section.title,
      drawer: widget.isSubPage
          ? null
          : AdminDrawer(
              activeSection: _section,
              onSelectSection: (s) => _selectSection(s, projectStageFilter: ''),
            ),
      onRootBack: () {
        if (!widget.isSubPage && _section != AdminSection.overview) {
          _selectSection(AdminSection.overview, projectStageFilter: '');
          return true;
        }
        return false;
      },
      body: _buildActiveSection(),
    );
  }

  Widget _buildActiveSection() {
    switch (_section) {
      case AdminSection.overview:
        return AdminOverviewView(
          fetchOverride: widget.overviewFetchOverride,
          onNavigateSection: (s) => _selectSection(s, projectStageFilter: ''),
          onOpenProjectsStage: (stage) => _selectSection(AdminSection.projects, projectStageFilter: stage),
        );
      case AdminSection.employees:
        return const AdminEmployeesView();
      case AdminSection.inventory:
        return const AdminInventoryView();
      case AdminSection.leads:
        return const AdminLeadsView();
      case AdminSection.websiteData:
        return const AdminWebsiteDataView();
      case AdminSection.projects:
        return AdminProjectsView(initialStageFilter: _projectsInitialStage);
      case AdminSection.quotations:
        return const AdminQuotationsView();
      case AdminSection.kycVault:
        return const AdminKycVaultView();
      case AdminSection.subsidies:
        return const AdminSubsidyOverviewView();
      case AdminSection.auditLogs:
        return const SuperAdminAuditLogsView();
      case AdminSection.formDefinitions:
        return const SuperAdminFormDefsView();
      case AdminSection.adminAccounts:
        return const SuperAdminAdminsView();
    }
  }
}
