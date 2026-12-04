import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/network/api_client.dart';
import '../../core/widgets/lazy_r2_image.dart';

enum AdminSection {
  overview,
  employees,
  inventory,
  leads,
  websiteData,
  projects,
  quotations,
  kycVault,
  subsidies,
  auditLogs,
  formDefinitions,
  adminAccounts,
}

extension AdminSectionMeta on AdminSection {
  String get title {
    switch (this) {
      case AdminSection.overview:
        return 'Overview & Occupancy';
      case AdminSection.employees:
        return 'Employees & PINs';
      case AdminSection.inventory:
        return 'Warehouse & Resupply';
      case AdminSection.leads:
        return 'All Leads';
      case AdminSection.websiteData:
        return 'Website Form Data';
      case AdminSection.projects:
        return 'Projects & Assignments';
      case AdminSection.quotations:
        return 'Quotations Browser';
      case AdminSection.kycVault:
        return 'KYC Document Vault';
      case AdminSection.subsidies:
        return 'Subsidy Overview';
      case AdminSection.auditLogs:
        return 'System Audit Logs';
      case AdminSection.formDefinitions:
        return 'Dynamic Form Fields';
      case AdminSection.adminAccounts:
        return 'Admin Accounts';
    }
  }

  String get subtitle {
    switch (this) {
      case AdminSection.overview:
        return 'KPIs, daily occupancy & stage breakdown';
      case AdminSection.employees:
        return 'Staff, pincodes, 4-digit PINs & visits';
      case AdminSection.inventory:
        return 'Stock SKUs, resupply batches & serials';
      case AdminSection.leads:
        return 'Current, Follow-Up, Converted & Past/Lost';
      case AdminSection.websiteData:
        return 'Website inquiries, occupancy & Excel export';
      case AdminSection.projects:
        return '8 stages, 21 proofs & team assignments';
      case AdminSection.quotations:
        return 'Tele-Sales & On-Site PDF quotations';
      case AdminSection.kycVault:
        return 'KYC docs, assessments, agreements & PDFs';
      case AdminSection.subsidies:
        return 'Central & State statuses, amounts & alerts';
      case AdminSection.auditLogs:
        return 'Immutable system action audit trail';
      case AdminSection.formDefinitions:
        return 'Self-adjustable dynamic form schemas';
      case AdminSection.adminAccounts:
        return 'Create & manage admin login accounts';
    }
  }

  IconData get icon {
    switch (this) {
      case AdminSection.overview:
        return Icons.dashboard_rounded;
      case AdminSection.employees:
        return Icons.badge_rounded;
      case AdminSection.inventory:
        return Icons.warehouse_rounded;
      case AdminSection.leads:
        return Icons.leaderboard_rounded;
      case AdminSection.websiteData:
        return Icons.web_rounded;
      case AdminSection.projects:
        return Icons.solar_power_rounded;
      case AdminSection.quotations:
        return Icons.request_quote_rounded;
      case AdminSection.kycVault:
        return Icons.folder_shared_rounded;
      case AdminSection.subsidies:
        return Icons.account_balance_rounded;
      case AdminSection.auditLogs:
        return Icons.policy_rounded;
      case AdminSection.formDefinitions:
        return Icons.tune_rounded;
      case AdminSection.adminAccounts:
        return Icons.admin_panel_settings_rounded;
    }
  }
}

const List<Map<String, String>> kProjectStageOptions = [
  {'key': 'lead', 'label': 'Lead'},
  {'key': 'follow_up', 'label': 'Follow Up'},
  {'key': 'visit_assigned', 'label': 'Visit Assigned'},
  {'key': 'manager_review', 'label': 'Manager Review'},
  {'key': 'installers_onsite', 'label': 'Installers On-Site'},
  {'key': 'documentation', 'label': 'Documentation'},
  {'key': 'subsidy_processing', 'label': 'Subsidy Processing'},
  {'key': 'subsidy_collection', 'label': 'Subsidy Collection'},
  {'key': 'closed', 'label': 'Closed'},
];

const List<Map<String, String>> kSubRoleOptions = [
  {'key': 'tele_sales', 'label': 'Tele-Sales'},
  {'key': 'sales_executive', 'label': 'Sales Executive'},
  {'key': 'manager', 'label': 'Manager'},
  {'key': 'installer', 'label': 'Installer'},
  {'key': 'documentator', 'label': 'Documentator'},
  {'key': 'subsidy_team', 'label': 'Subsidy Team'},
  {'key': 'collection_team', 'label': 'Collection Team'},
];

const List<Map<String, String>> kInventoryCategories = [
  {'key': 'solar_panel', 'label': 'Solar Panel'},
  {'key': 'solar_inverter', 'label': 'Solar Inverter'},
  {'key': 'data_logger', 'label': 'Data Logger'},
  {'key': 'acdb_box', 'label': 'ACDB Box'},
  {'key': 'dcdb_box', 'label': 'DCDB Box'},
  {'key': 'dc_wire', 'label': 'DC Wire'},
  {'key': 'earthing_wire', 'label': 'Earthing Wire'},
  {'key': 'ac_cable_1', 'label': 'AC Cable 1'},
  {'key': 'ac_cable_2', 'label': 'AC Cable 2'},
  {'key': 'structure', 'label': 'Structure'},
  {'key': 'base_plate', 'label': 'Base Plate'},
  {'key': 'fastener', 'label': 'Fastener'},
  {'key': 'nut_bolt_washer', 'label': 'Nut Bolt Washer'},
  {'key': 'end_middle_clamp', 'label': 'End / Middle Clamp'},
  {'key': 'mc4_connector', 'label': 'MC4 Connector'},
  {'key': 'earthing_rod', 'label': 'Earthing Rod'},
  {'key': 'earthing_la_bag', 'label': 'Earthing / LA Bag'},
  {'key': 'cable_tray', 'label': 'Cable Tray'},
  {'key': 'pvc_pipe', 'label': 'PVC Pipe'},
  {'key': 'pvc_band', 'label': 'PVC Band'},
  {'key': 'name_plate', 'label': 'Name Plate'},
];

const List<Map<String, String>> kSubsidyStatusOptions = [
  {'key': 'not_processed', 'label': 'Not Processed'},
  {'key': 'pending', 'label': 'Pending'},
  {'key': 'in_progress', 'label': 'In Progress'},
  {'key': 'disbursed', 'label': 'Subsidy Disbursed'},
  {'key': 'subsidy_reimbursed', 'label': 'Subsidy Reimbursed'},
  {'key': 'received', 'label': 'Received'},
];

const List<Map<String, String>> kPortalStageOptions = [
  {'key': 'not_started', 'label': 'Not Started'},
  {'key': 'application_submitted', 'label': 'Application Submitted'},
  {'key': 'feasibility_approved', 'label': 'Feasibility Approved'},
  {'key': 'installation_uploaded', 'label': 'Installation Uploaded'},
  {'key': 'inspection_scheduled', 'label': 'Inspection Scheduled'},
  {'key': 'inspection_approved', 'label': 'Inspection Approved'},
  {'key': 'redeemed_claimed', 'label': 'Redeemed / Claimed'},
  {'key': 'disbursed', 'label': 'Disbursed'},
  {'key': 'rejected', 'label': 'Rejected'},
];

const Map<String, String> kInstallerProofLabels = {
  'clamp_tightness': 'Clamp Tightness',
  'mc4_connector_panel': 'MC4 Connector (Panel)',
  'inverter_mc4_tightness': 'Inverter MC4 Tightness',
  'inverter_make_type': 'Inverter Make & Type',
  'inverter_serial_photo': 'Inverter Serial Photo',
  'inverter_with_acdb_dcdb': 'Inverter with ACDB & DCDB',
  'inverter_earthing': 'Inverter Earthing',
  'structure_earthing': 'Structure Earthing',
  'panel_to_panel_earthing': 'Panel to Panel Earthing',
  'earthing_pit_photo': 'Earthing Pit Photo',
  'earthing_pit_connection': 'Earthing Pit Connection',
  'la_earthing_connection': 'LA Earthing Connection',
  'la_with_solar_modules': 'LA with Solar Modules',
  'wire_to_earthing_pit': 'Wire to Earthing Pit',
  'acdb_termination': 'ACDB Termination',
  'acdb_spd_earthing': 'ACDB SPD Earthing',
  'dcdb_spd_earthing': 'DCDB SPD Earthing',
  'data_logger_photo': 'Data Logger Photo',
  'data_logger_serial_photo': 'Data Logger Serial Photo',
  'state_subsidy_security_cheque': 'State Subsidy Security Cheque',
  'central_subsidy_security_cheque': 'Central Subsidy Security Cheque',
};

String formatHumanLabel(String? raw) {
  if (raw == null || raw.trim().isEmpty) return '-';
  return raw
      .trim()
      .split('_')
      .map((part) => part.isEmpty ? '' : '${part[0].toUpperCase()}${part.substring(1)}')
      .join(' ');
}

String formatDateShort(dynamic raw) {
  if (raw == null) return '-';
  final s = raw.toString().trim();
  if (s.isEmpty) return '-';
  return s.length >= 10 ? s.substring(0, 10) : s;
}

String normalizeSubsidyStatus(String? raw) {
  if (raw == null || raw.isEmpty) return 'not_processed';
  if (raw == 'subsidy_disbursed') return 'disbursed';
  return raw;
}

void showAdminSnack(BuildContext context, String msg, {bool isError = false}) {
  if (!context.mounted) return;
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      content: Text(msg),
      backgroundColor: isError ? Colors.red[700] : null,
    ),
  );
}

Future<void> openAdminMediaUrl(BuildContext context, String? rawUrl) async {
  final resolved = ApiClient.resolveMediaUrl(rawUrl);
  if (resolved == null || resolved.isEmpty) {
    showAdminSnack(context, 'File URL not available.', isError: true);
    return;
  }
  final uri = Uri.tryParse(resolved);
  if (uri == null || !await launchUrl(uri, mode: LaunchMode.externalApplication)) {
    if (context.mounted) {
      showAdminSnack(context, 'Could not open $resolved', isError: true);
    }
  }
}

Future<void> openAdminExternalUrl(BuildContext context, String? rawUrl) async {
  final resolved = ApiClient.resolveExternalUrl(rawUrl);
  if (resolved == null || resolved.isEmpty) {
    showAdminSnack(context, 'Link not available.', isError: true);
    return;
  }
  final uri = Uri.tryParse(resolved);
  if (uri == null || !await launchUrl(uri, mode: LaunchMode.externalApplication)) {
    if (context.mounted) {
      showAdminSnack(context, 'Could not open link.', isError: true);
    }
  }
}

Future<void> showAdminImagePreview(
  BuildContext context,
  String title,
  String? rawUrl, {
  String? mapUrl,
  String? subtitle,
}) async {
  final resolved = ApiClient.resolveMediaUrl(rawUrl);
  if (resolved == null) {
    showAdminSnack(context, 'Image not available.', isError: true);
    return;
  }
  await showDialog(
    context: context,
    builder: (ctx) => Dialog(
      insetPadding: const EdgeInsets.all(16),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          AppBar(
            title: Text(title, style: const TextStyle(fontSize: 15)),
            automaticallyImplyLeading: false,
            actions: [
              IconButton(
                icon: const Icon(Icons.open_in_new),
                tooltip: 'Open / Download',
                onPressed: () => openAdminMediaUrl(ctx, resolved),
              ),
              IconButton(
                icon: const Icon(Icons.close),
                onPressed: () => Navigator.pop(ctx),
              ),
            ],
          ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                ConstrainedBox(
                  constraints: const BoxConstraints(maxHeight: 420),
                  child: InteractiveViewer(
                    child: LazyR2Image(
                      url: resolved,
                      width: double.infinity,
                      height: 320,
                      memCacheWidth: 960,
                      fit: BoxFit.contain,
                    ),
                  ),
                ),
                if (subtitle != null && subtitle.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(subtitle, style: const TextStyle(fontSize: 12)),
                ],
                const SizedBox(height: 10),
                Wrap(
                  spacing: 8,
                  children: [
                    ElevatedButton.icon(
                      onPressed: () => openAdminMediaUrl(ctx, resolved),
                      icon: const Icon(Icons.download, size: 16),
                      label: const Text('Open / Download'),
                    ),
                    if (mapUrl != null && mapUrl.isNotEmpty)
                      OutlinedButton.icon(
                        onPressed: () => openAdminExternalUrl(ctx, mapUrl),
                        icon: const Icon(Icons.location_on_outlined, size: 16),
                        label: const Text('Location Link'),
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

Future<bool> confirmAdminAction(
  BuildContext context, {
  required String title,
  required String message,
  String confirmLabel = 'Confirm',
  bool destructive = false,
}) async {
  final result = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(title),
      content: Text(message),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
        ElevatedButton(
          style: destructive
              ? ElevatedButton.styleFrom(backgroundColor: Colors.red[700], foregroundColor: Colors.white)
              : null,
          onPressed: () => Navigator.pop(ctx, true),
          child: Text(confirmLabel),
        ),
      ],
    ),
  );
  return result ?? false;
}

class AdminStatusBadge extends StatelessWidget {
  final String label;
  final Color backgroundColor;
  final Color textColor;

  const AdminStatusBadge({
    super.key,
    required this.label,
    required this.backgroundColor,
    required this.textColor,
  });

  factory AdminStatusBadge.stage(String? stage) {
    final s = (stage ?? '').toLowerCase();
    Color bg = const Color(0xFFE2E8F0);
    Color fg = const Color(0xFF0F172A);
    if (s == 'closed' || s == 'completed' || s == 'verified' || s == 'received') {
      bg = const Color(0xFFD1FAE5);
      fg = const Color(0xFF065F46);
    } else if (s == 'lost' || s == 'rejected') {
      bg = const Color(0xFFFEE2E2);
      fg = const Color(0xFF991B1B);
    } else if (s == 'subsidy_collection' ||
        s == 'disbursed' ||
        s == 'subsidy_disbursed' ||
        s == 'subsidy_reimbursed' ||
        s == 'in_progress') {
      bg = const Color(0xFFDBEAFE);
      fg = const Color(0xFF1E40AF);
    } else if (s.contains('follow') ||
        s == 'pending' ||
        s == 'visit_assigned' ||
        s == 'manager_review' ||
        s == 'installers_onsite') {
      bg = const Color(0xFFFEF3C7);
      fg = const Color(0xFF92400E);
    }
    return AdminStatusBadge(
      label: formatHumanLabel(stage),
      backgroundColor: bg,
      textColor: fg,
    );
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: backgroundColor,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: textColor),
      ),
    );
  }
}

class AdminPaginationFooter extends StatelessWidget {
  final int currentPage;
  final int lastPage;
  final int total;
  final bool loadingMore;
  final VoidCallback onLoadMore;

  const AdminPaginationFooter({
    super.key,
    required this.currentPage,
    required this.lastPage,
    required this.total,
    required this.loadingMore,
    required this.onLoadMore,
  });

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 12),
      child: Column(
        children: [
          if (currentPage < lastPage)
            OutlinedButton.icon(
              onPressed: loadingMore ? null : onLoadMore,
              icon: loadingMore
                  ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Icon(Icons.expand_more),
              label: Text(loadingMore ? 'Loading...' : 'Load More (Page $currentPage of $lastPage)'),
            ),
          if (total > 0)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                'Total records: $total',
                style: TextStyle(fontSize: 11, color: Colors.grey[600]),
              ),
            ),
        ],
      ),
    );
  }
}

class AdminEmptyState extends StatelessWidget {
  final IconData icon;
  final String message;

  const AdminEmptyState({super.key, required this.icon, required this.message});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 48, horizontal: 24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 42, color: Colors.grey[400]),
            const SizedBox(height: 10),
            Text(
              message,
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.grey[600], fontSize: 14),
            ),
          ],
        ),
      ),
    );
  }
}
