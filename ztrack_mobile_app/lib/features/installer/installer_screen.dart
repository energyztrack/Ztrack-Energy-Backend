import 'dart:io';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:video_compress/video_compress.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/utils/gps_prefetcher.dart';
import '../../core/utils/image_compressor.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import '../../core/widgets/lazy_r2_image.dart';
import '../../core/widgets/wiring_video_card.dart';
import '../../core/widgets/ztrack_scaffold.dart';
import 'installer_serial_scan_screen.dart';
import 'qa_sample_catalog.dart';

export 'installer_barcode_screen.dart';
export 'installer_serial_scan_screen.dart';

typedef ProofUploadHandler = Future<Map<String, dynamic>> Function(
  int projectId,
  String proofCode,
  File photoFile,
  double latitude,
  double longitude,
  DateTime capturedAt,
);

typedef GpsCoordinatesOverride = Future<({double latitude, double longitude})> Function();

typedef InstallerHomeScreen = InstallerScreen;

bool get _isFlutterWidgetTest =>
    WidgetsBinding.instance.runtimeType.toString().contains('TestWidgetsFlutterBinding');

Future<File> _compressWiringVideoSafe(File rawFile, {bool skip = false}) async {
  if (skip || _isFlutterWidgetTest) {
    return rawFile;
  }
  try {
    final info = await VideoCompress.compressVideo(
      rawFile.path,
      quality: VideoQuality.MediumQuality,
      deleteOrigin: false,
      includeAudio: true,
    );
    if (info?.file != null && await info!.file!.exists()) {
      return info.file!;
    }
  } catch (_) {}
  return rawFile;
}

Future<void> _cleanupWiringVideoCache({bool skip = false}) async {
  if (skip || _isFlutterWidgetTest) {
    return;
  }
  try {
    await VideoCompress.deleteAllCache();
  } catch (_) {}
}

class InstallerScreen extends StatefulWidget {
  final Future<List<dynamic>> Function()? fetchOverride;
  final Future<void> Function(int projectId)? forwardOverride;
  final Future<void> Function(int projectId, List<Map<String, dynamic>> checklistItems)?
      forwardWithChecklistOverride;

  const InstallerScreen({
    super.key,
    this.fetchOverride,
    this.forwardOverride,
    this.forwardWithChecklistOverride,
  });

  @override
  State<InstallerScreen> createState() => _InstallerScreenState();
}

class _InstallerScreenState extends State<InstallerScreen> {
  final _api = ApiClient.instance;
  final _gps = GpsPrefetcher();
  List<dynamic> _projects = [];
  bool _loading = true;
  bool _loadingMore = false;
  int _page = 1;
  int _lastPage = 1;
  int? _forwardingProjectId;

  Future<void> _markUnavailable(Map<String, dynamic> project) async {
    final projectId = (project['id'] as num).toInt();
    final reason = await showDialog<String?>(
      context: context,
      builder: (_) => _MarkUnavailableDialog(
        projectCode: project['project_code']?.toString() ?? '',
      ),
    );
    if (reason == null) return;

    try {
      await _api.post('/installer/projects/$projectId/unavailable', data: {
        if (reason.isNotEmpty) 'reason': reason,
      });
      if (!mounted) return;
      setState(() {
        _projects.removeWhere((e) => (e['id'] as num?)?.toInt() == projectId);
      });
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Returned to Manager for installer reassignment.')),
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e, bilingual: true)), backgroundColor: Colors.red[700]),
        );
      }
    }
  }

  @override
  void initState() {
    super.initState();
    _gps.prefetch();
    _loadProjects();
  }

  Future<void> _loadProjects({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      if (widget.fetchOverride != null) {
        final list = await widget.fetchOverride!();
        if (!mounted) return;
        setState(() {
          _projects = list;
          _page = 1;
          _lastPage = 1;
        });
        return;
      }

      final res = await _api.get('/installer/projects', query: {'per_page': 25, 'page': 1});
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      if (!mounted) return;
      setState(() {
        _projects = List<dynamic>.from(pag?['data'] ?? []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
      });
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e, bilingual: true))),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMoreProjects() async {
    if (_loadingMore || _page >= _lastPage || widget.fetchOverride != null) return;
    setState(() => _loadingMore = true);
    try {
      final nextPage = _page + 1;
      final res = await _api.get('/installer/projects', query: {'per_page': 25, 'page': nextPage});
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? []);
      if (!mounted) return;
      setState(() {
        final existingIds = _projects.map((p) => p['id']).toSet();
        for (final item in incoming) {
          if (!existingIds.contains(item['id'])) {
            _projects.add(item);
          }
        }
        _page = (pag?['current_page'] as num?)?.toInt() ?? nextPage;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? _lastPage;
      });
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e, bilingual: true))),
        );
      }
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _forwardProjectToDocumentation(
    Map<String, dynamic> project,
    List<Map<String, dynamic>> checklistItems,
  ) async {
    final projectId = project['id'] as int;
    if (_forwardingProjectId != null) return;

    setState(() => _forwardingProjectId = projectId);
    try {
      if (widget.forwardWithChecklistOverride != null) {
        await widget.forwardWithChecklistOverride!(projectId, checklistItems);
      } else if (widget.forwardOverride != null) {
        await widget.forwardOverride!(projectId);
      } else {
        await _api.post(
          '/installer/projects/$projectId/forward-to-documentation',
          data: {
            'checklist_verified': true,
            'checklist_items': checklistItems,
          },
        );
      }

      if (!mounted) return;
      setState(() {
        _projects.removeWhere((p) => p['id'] == projectId);
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${project['project_code']} submitted & forwarded to Documentation Team!')),
      );
      if (widget.fetchOverride == null) {
        _loadProjects(showLoader: false);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e, bilingual: true))),
        );
      }
    } finally {
      if (mounted) setState(() => _forwardingProjectId = null);
    }
  }

  Future<void> _openHomeChecklistGate(Map<String, dynamic> project, bool isHindi) async {
    final checkedItems = <int>{};
    final confirmedItems = await showDialog<List<Map<String, dynamic>>>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => Dialog(
          insetPadding: const EdgeInsets.all(14),
          clipBehavior: Clip.antiAlias,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxHeight: 620),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                AppBar(
                  title: Text(
                    '${project['project_code'] ?? ''} • 13-Point Final Check',
                    style: const TextStyle(fontSize: 15),
                  ),
                  automaticallyImplyLeading: false,
                  actions: [
                    IconButton(
                      icon: const Icon(Icons.close),
                      onPressed: () => Navigator.pop(ctx),
                    ),
                  ],
                ),
                Flexible(
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.all(12),
                    child: _InstallerFinalChecklistGate(
                      checkedItems: checkedItems,
                      isHindi: isHindi,
                      allPhotosComplete: true,
                      forwarding: false,
                      onToggleItem: (idx) {
                        setDialogState(() {
                          if (!checkedItems.add(idx)) {
                            checkedItems.remove(idx);
                          }
                        });
                      },
                      onForwardToDocumentation: () {
                        Navigator.pop(ctx, _buildVerifiedChecklistPayload(checkedItems));
                      },
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );

    if (confirmedItems != null && confirmedItems.length == 13 && mounted) {
      await _forwardProjectToDocumentation(project, confirmedItems);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);
    final canViewLocationLink = auth.canViewConsumerLocationLink;

    return ZtrackScaffold(
      title: s.myInstallations,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _loadProjects,
              child: _projects.isEmpty
                  ? ListView(
                      padding: const EdgeInsets.all(24),
                      children: [
                        const SizedBox(height: 40),
                        Center(child: Text('No active installation projects assigned.', style: TextStyle(color: Colors.grey[600]))),
                      ],
                    )
                  : ListView.builder(
                      padding: const EdgeInsets.all(14),
                      itemCount: _projects.length + (_page < _lastPage ? 1 : 0),
                      itemBuilder: (_, i) {
                        if (i >= _projects.length) {
                          return Padding(
                            padding: const EdgeInsets.symmetric(vertical: 12),
                            child: Center(
                              child: OutlinedButton(
                                onPressed: _loadingMore ? null : _loadMoreProjects,
                                child: Text(_loadingMore ? 'Loading...' : 'Load More Projects'),
                              ),
                            ),
                          );
                        }
                        final p = _projects[i] as Map<String, dynamic>;
                        final lead = p['lead'] as Map<String, dynamic>?;
                        final consumerLocLink = (p['whatsapp_location_link'] ?? lead?['whatsapp_location_link'])?.toString();
                        final uploadedCount = (p['uploaded_proofs_count'] as num?)?.toInt() ??
                            ((p['installer_proofs'] as List?)?.length ?? 0);
                        final totalRequired = (p['total_required_proofs_count'] as num?)?.toInt() ?? 21;
                        final progress = (p['proof_progress_percent'] as num?)?.toInt() ??
                            (totalRequired > 0 ? ((uploadedCount / totalRequired) * 100).round() : 0);
                        final allUploaded = p['all_proofs_uploaded'] == true ||
                            (totalRequired > 0 && uploadedCount >= totalRequired);
                        final hasWiringVideo = p['has_wiring_video'] == true ||
                            (p['wiring_video_r2_url']?.toString().trim().isNotEmpty ?? false);
                        final isForwarding = _forwardingProjectId == p['id'];

                        return Card(
                          margin: const EdgeInsets.only(bottom: 12),
                          child: InkWell(
                            borderRadius: BorderRadius.circular(16),
                            onTap: () async {
                              final projectId = p['id'] as int;
                              await AppRoutes.pushNamed<void>(
                                context,
                                AppRoutes.installerWorkOrder,
                                arguments: projectId,
                                fallbackBuilder: (_) => InstallerWorkOrderScreen(projectId: projectId),
                              );
                              _loadProjects(showLoader: false);
                            },
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      CircleAvatar(
                                        backgroundColor: allUploaded ? const Color(0xFF059669) : const Color(0xFF0F172A),
                                        foregroundColor: allUploaded ? Colors.white : const Color(0xFFFCD34D),
                                        child: Text('$progress%', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                                      ),
                                      const SizedBox(width: 12),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              '${p['project_code']} • ${lead?['consumer_name'] ?? ''}',
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                            ),
                                            const SizedBox(height: 2),
                                            Text(
                                              '${lead?['capacity_kw'] ?? '-'} kW | PIN ${lead?['pincode'] ?? '-'} | ${p['current_stage']}',
                                              style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                            ),
                                          ],
                                        ),
                                      ),
                                      const Icon(Icons.chevron_right),
                                    ],
                                  ),
                                  if (canViewLocationLink &&
                                      consumerLocLink != null &&
                                      consumerLocLink.trim().isNotEmpty) ...[
                                    const SizedBox(height: 8),
                                    OutlinedButton.icon(
                                      onPressed: () => _openExternalMapUrl(consumerLocLink),
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: Colors.blue[700],
                                        side: BorderSide(color: Colors.blue.shade200),
                                        backgroundColor: Colors.blue.shade50,
                                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                                        minimumSize: Size.zero,
                                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                        visualDensity: VisualDensity.compact,
                                      ),
                                      icon: const Icon(Icons.location_on, size: 16),
                                      label: Text(
                                        s.openSiteLocation,
                                        style: const TextStyle(
                                          fontSize: 12,
                                          fontWeight: FontWeight.w600,
                                        ),
                                      ),
                                    ),
                                  ],
                                  const SizedBox(height: 10),
                                  Row(
                                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        '$uploadedCount / $totalRequired Photos Submitted',
                                        style: TextStyle(
                                          fontSize: 12,
                                          fontWeight: FontWeight.bold,
                                          color: allUploaded ? const Color(0xFF059669) : const Color(0xFF0F172A),
                                        ),
                                      ),
                                      Text(
                                        allUploaded ? '100% Complete' : '${totalRequired - uploadedCount} remaining',
                                        style: TextStyle(fontSize: 11, color: Colors.grey[600]),
                                      ),
                                    ],
                                  ),
                                    const SizedBox(height: 6),
                                      ClipRRect(
                                        borderRadius: BorderRadius.circular(6),
                                        child: LinearProgressIndicator(
                                          value: totalRequired > 0 ? (uploadedCount / totalRequired).clamp(0.0, 1.0) : 0.0,
                                          minHeight: 7,
                                          backgroundColor: Colors.grey[200],
                                          valueColor: AlwaysStoppedAnimation<Color>(
                                            allUploaded ? const Color(0xFF059669) : const Color(0xFFF59E0B),
                                          ),
                                        ),
                                      ),
                                      const SizedBox(height: 6),
                                      Chip(
                                        visualDensity: VisualDensity.compact,
                                        backgroundColor: hasWiringVideo ? Colors.green[50] : Colors.amber[50],
                                        avatar: Icon(
                                          hasWiringVideo ? Icons.videocam : Icons.videocam_off,
                                          size: 16,
                                          color: hasWiringVideo ? const Color(0xFF059669) : const Color(0xFFB45309),
                                        ),
                                        label: Text(
                                          hasWiringVideo ? 'Wiring Video (60s) Ready' : 'Wiring Video (60s) Required',
                                          style: TextStyle(
                                            fontSize: 11,
                                            fontWeight: FontWeight.w600,
                                            color: hasWiringVideo ? const Color(0xFF065F46) : const Color(0xFF92400E),
                                          ),
                                        ),
                                      ),
                                    const SizedBox(height: 12),
                                    Column(
                                      crossAxisAlignment: CrossAxisAlignment.stretch,
                                      children: [
                                        OutlinedButton.icon(
                                          onPressed: () async {
                                            final projectId = p['id'] as int;
                                            final projectCode = p['project_code']?.toString();
                                            await AppRoutes.pushNamed<void>(
                                              context,
                                              AppRoutes.installerSerialScan,
                                              arguments: InstallerProjectRouteArgs(
                                                projectId: projectId,
                                                projectCode: projectCode,
                                              ),
                                              fallbackBuilder: (_) => InstallerSerialScanScreen(
                                                projectId: projectId,
                                                projectCode: projectCode,
                                              ),
                                            );
                                            if (widget.fetchOverride == null && mounted) {
                                              _loadProjects(showLoader: false);
                                            }
                                          },
                                          style: OutlinedButton.styleFrom(
                                            foregroundColor: const Color(0xFF92400E),
                                            side: const BorderSide(color: Color(0xFFF59E0B)),
                                            backgroundColor: const Color(0xFFFFFBEB),
                                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                                          ),
                                          icon: const Icon(Icons.qr_code_scanner, size: 18),
                                          label: const Text(
                                            'सीरियल नंबर स्कैन / Scan Serial No.',
                                            style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                                          ),
                                        ),
                                        if ((p['current_stage']?.toString() ?? 'installers_onsite') == 'installers_onsite') ...[
                                          const SizedBox(height: 8),
                                          OutlinedButton.icon(
                                            onPressed: () => _markUnavailable(p),
                                            style: OutlinedButton.styleFrom(
                                              foregroundColor: const Color(0xFF991B1B),
                                              side: const BorderSide(color: Color(0xFFFCA5A5)),
                                              backgroundColor: const Color(0xFFFEF2F2),
                                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                            ),
                                            icon: const Icon(Icons.person_off_outlined, size: 17),
                                            label: const Text(
                                              'Unavailable / असमर्थ',
                                              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                                            ),
                                          ),
                                        ],
                                      ],
                                    ),
                                    if (allUploaded && hasWiringVideo) ...[
                                    const SizedBox(height: 12),
                                    SizedBox(
                                      width: double.infinity,
                                      height: 44,
                                      child: ElevatedButton.icon(
                                        style: ElevatedButton.styleFrom(
                                          backgroundColor: const Color(0xFF0B63B6),
                                          foregroundColor: Colors.white,
                                        ),
                                        onPressed: isForwarding
                                            ? null
                                            : () => _openHomeChecklistGate(p, s.isHindi),
                                        icon: isForwarding
                                            ? const SizedBox(
                                                width: 16,
                                                height: 16,
                                                child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                              )
                                            : const Icon(Icons.fact_check_outlined, size: 18),
                                        label: Text(
                                          isForwarding
                                              ? 'Forwarding...'
                                              : 'Complete 13-Point Checklist & Submit',
                                        ),
                                      ),
                                    ),
                                  ],
                                ],
                              ),
                            ),
                          ),
                        );
                      },
                    ),
            ),
    );
  }
}

class _MarkUnavailableDialog extends StatefulWidget {
  final String projectCode;
  const _MarkUnavailableDialog({required this.projectCode});

  @override
  State<_MarkUnavailableDialog> createState() => _MarkUnavailableDialogState();
}

class _MarkUnavailableDialogState extends State<_MarkUnavailableDialog> {
  final TextEditingController _reasonController = TextEditingController();

  @override
  void dispose() {
    _reasonController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('Mark Unavailable — ${widget.projectCode}'),
      content: TextField(
        controller: _reasonController,
        maxLines: 2,
        decoration: const InputDecoration(
          labelText: 'Reason (optional)',
          hintText: 'e.g., Team occupied on another site',
        ),
      ),
      actions: [
        TextButton(
          onPressed: () {
            FocusManager.instance.primaryFocus?.unfocus();
            Navigator.of(context).pop(null);
          },
          child: const Text('Cancel'),
        ),
        ElevatedButton(
          style: ElevatedButton.styleFrom(backgroundColor: Colors.red[700], foregroundColor: Colors.white),
          onPressed: () {
            FocusManager.instance.primaryFocus?.unfocus();
            Navigator.of(context).pop(_reasonController.text.trim());
          },
          child: const Text('Confirm Unavailable'),
        ),
      ],
    );
  }
}

class InstallerWorkOrderScreen extends StatefulWidget {
  final int projectId;
  const InstallerWorkOrderScreen({super.key, required this.projectId});

  @override
  State<InstallerWorkOrderScreen> createState() => _InstallerWorkOrderScreenState();
}

class _InstallerWorkOrderScreenState extends State<InstallerWorkOrderScreen> with SingleTickerProviderStateMixin {
  static const Set<String> _chequeCodes = {
    'state_subsidy_security_cheque',
    'central_subsidy_security_cheque',
  };

  final _api = ApiClient.instance;
  final _gps = GpsPrefetcher();
  late final TabController _tabController;

  Map<String, dynamic>? _project;
  Map<String, dynamic> _editPerms = {};
  List<dynamic> _proofChecklist = [];
  List<dynamic> _serials = [];
  int _uploadedProofsCount = 0;
  int _totalRequiredProofsCount = 21;
  bool _loading = true;
  bool _forwarding = false;
  bool _uploadingWiringVideo = false;
  String? _wiringVideoUrl;
  String? _wiringVideoDownloadUrl;
  double? _wiringVideoLat;
  double? _wiringVideoLng;
  String? _wiringVideoMapUrl;
  String? _wiringVideoCapturedAt;
  final Set<int> _checkedChecklistItems = <int>{};

  bool get _hasWiringVideo => _wiringVideoUrl != null && _wiringVideoUrl!.trim().isNotEmpty;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    _gps.prefetch();
    _loadWorkOrder();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  void _showMsg(String msg, {bool isError = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(msg),
          backgroundColor: isError ? Colors.red[700] : null,
          duration: Duration(seconds: isError ? 6 : 3),
        ),
      );
  }

  Future<void> _openUrl(String? raw, {String title = 'Photo Preview'}) async {
    final resolved = ApiClient.resolveMediaUrl(raw);
    if (resolved == null) {
      _showMsg('Media URL is not available.', isError: true);
      return;
    }

    final lowerPath = Uri.tryParse(resolved)?.path.toLowerCase() ?? '';
    if (lowerPath.endsWith('.pdf')) {
      try {
        final ok = await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
        if (!ok) {
          _showMsg('Unable to open this document on your device.', isError: true);
        }
      } catch (e) {
        _showMsg('Unable to open this document on your device.', isError: true);
      }
      return;
    }

    if (!mounted) return;
    await showR2ImageViewer(context, url: resolved, title: title);
  }

  Future<void> _loadWorkOrder({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects/${widget.projectId}');
      final data = _api.unwrapData(res);
      final checklist = List<dynamic>.from(data['proof_checklist'] ?? []);
      if (!mounted) return;
      setState(() {
        _project = Map<String, dynamic>.from(data['project']);
        _editPerms = data['edit_permissions'] is Map
            ? Map<String, dynamic>.from(data['edit_permissions'] as Map)
            : <String, dynamic>{};
        _proofChecklist = checklist;
        _serials = List<dynamic>.from(_project?['equipment_serials'] ?? []);
        _uploadedProofsCount = (data['uploaded_proofs_count'] as num?)?.toInt() ??
            checklist.where((e) => (e as Map)['uploaded'] == true).length;
        _totalRequiredProofsCount = (data['total_required_proofs_count'] as num?)?.toInt() ??
            (checklist.isNotEmpty ? checklist.length : 21);
        _wiringVideoUrl = (data['wiring_video_r2_url'] ?? _project?['wiring_video_r2_url'])?.toString();
        _wiringVideoDownloadUrl = (data['wiring_video_download_url'] ?? _project?['wiring_video_download_url'])?.toString();
        _wiringVideoLat = (data['wiring_video_lat'] ?? _project?['wiring_video_lat']) != null
            ? num.tryParse((data['wiring_video_lat'] ?? _project?['wiring_video_lat']).toString())?.toDouble()
            : null;
        _wiringVideoLng = (data['wiring_video_lng'] ?? _project?['wiring_video_lng']) != null
            ? num.tryParse((data['wiring_video_lng'] ?? _project?['wiring_video_lng']).toString())?.toDouble()
            : null;
        _wiringVideoMapUrl = (data['wiring_video_location_map_url'] ?? _project?['wiring_video_location_map_url'])?.toString();
        _wiringVideoCapturedAt = (data['wiring_video_captured_at'] ?? _project?['wiring_video_captured_at'])?.toString();
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e, bilingual: true));
    } finally {
      if (mounted && _loading) setState(() => _loading = false);
    }
  }

  Future<void> _editSerial(Map<String, dynamic> serial) async {
    final sId = (serial['id'] as num?)?.toInt();
    if (sId == null) return;
    final res = await showEditFormSheet(
      context,
      title: 'Edit Serial (${serial['serial_number'] ?? ''})',
      fields: serialEditFields(serial),
      onSubmit: (vals) => FormEditApi.updateEquipmentSerial(widget.projectId, sId, vals),
    );
    if (res != null) {
      await _loadWorkOrder(showLoader: false);
    }
  }

  Future<void> _deleteSerial(Map<String, dynamic> serial) async {
    final sId = (serial['id'] as num?)?.toInt();
    if (sId == null) return;
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete Equipment Serial?'),
        content: Text('Delete ${serial['serial_number']} and restock ${serial['quantity_used'] ?? 1} unit(s)?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: Colors.red, foregroundColor: Colors.white),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirm != true) return;
    try {
      await FormEditApi.deleteEquipmentSerial(widget.projectId, sId);
      _showMsg('Equipment serial deleted and inventory restocked.');
      await _loadWorkOrder(showLoader: false);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e, bilingual: true));
    }
  }

  void _toggleChecklistItem(int index) {
    setState(() {
      if (!_checkedChecklistItems.add(index)) {
        _checkedChecklistItems.remove(index);
      }
    });
  }

  Future<void> _captureAndUploadWiringVideo() async {
    if (_uploadingWiringVideo) return;
    final picker = ImagePicker();
    final XFile? picked = await picker.pickVideo(
      source: ImageSource.camera,
      maxDuration: const Duration(seconds: 60),
    );
    if (picked == null) return;

    final captureTime = DateTime.now();
    setState(() => _uploadingWiringVideo = true);

    try {
      final rawFile = File(picked.path);
      final coords = await _acquireCoordsWithFallback(_gps);

      final uploadFile = await _compressWiringVideoSafe(rawFile);

      final fileSize = await uploadFile.length();
      if (fileSize > 35 * 1024 * 1024) {
        _showMsg('Compressed video exceeds 35 MB limit. Please record a shorter clip under 60s.', isError: true);
        return;
      }

      final res = await _api.postMultipart(
        '/installer/projects/${widget.projectId}/wiring-video',
        fields: {
          'latitude': coords.latitude.toString(),
          'longitude': coords.longitude.toString(),
          'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
          'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
        },
        files: {'video': uploadFile},
        sendTimeout: const Duration(seconds: 180),
        receiveTimeout: const Duration(seconds: 180),
      );
      final data = _api.unwrapData(res);
      if (!mounted) return;
      setState(() {
        _wiringVideoUrl = data['wiring_video_r2_url']?.toString();
        _wiringVideoDownloadUrl = data['wiring_video_download_url']?.toString();
        _wiringVideoLat = num.tryParse(data['wiring_video_lat']?.toString() ?? '')?.toDouble() ?? coords.latitude;
        _wiringVideoLng = num.tryParse(data['wiring_video_lng']?.toString() ?? '')?.toDouble() ?? coords.longitude;
        _wiringVideoMapUrl = data['wiring_video_location_map_url']?.toString();
        _wiringVideoCapturedAt = data['wiring_video_captured_at']?.toString() ??
            GpsPrefetcher.formatIsoWithOffset(captureTime);
      });
      _showMsg('Wiring Connection Video uploaded to Cloudflare R2!');
      await _loadWorkOrder(showLoader: false);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e, bilingual: true), isError: true);
    } finally {
      await _cleanupWiringVideoCache();
      if (mounted) setState(() => _uploadingWiringVideo = false);
    }
  }

  Future<void> _forwardToDocumentation() async {
    if (_forwarding) return;
    if (!_hasWiringVideo) {
      _showMsg(
        'Mandatory 60-second Wiring Connection Video must be recorded and uploaded before forwarding.',
        isError: true,
      );
      return;
    }
    if (_checkedChecklistItems.length < kInstallerFinalChecklist.length) {
      _showMsg(
        'Please complete all 13 final verification checks (${_checkedChecklistItems.length}/13 ticked).',
        isError: true,
      );
      return;
    }
    setState(() => _forwarding = true);
    try {
      await _api.post(
        '/installer/projects/${widget.projectId}/forward-to-documentation',
        data: {
          'checklist_verified': true,
          'checklist_items': _buildVerifiedChecklistPayload(_checkedChecklistItems),
        },
      );
      if (!mounted) return;
      _showMsg('Project ${_project?['project_code'] ?? ''} submitted & forwarded to Documentation Team!');
      Navigator.pop(context, true);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e, bilingual: true), isError: true);
    } finally {
      if (mounted) setState(() => _forwarding = false);
    }
  }

  Future<void> _openBarcodeScreen() async {
    final projectCode = _project?['project_code']?.toString();
    await AppRoutes.pushNamed<void>(
      context,
      AppRoutes.installerSerialScan,
      arguments: InstallerProjectRouteArgs(
        projectId: widget.projectId,
        projectCode: projectCode,
      ),
      fallbackBuilder: (_) => InstallerSerialScanScreen(
        projectId: widget.projectId,
        projectCode: projectCode,
      ),
    );
    await _loadWorkOrder(showLoader: false);
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);

    final workProofs = _proofChecklist
        .where((raw) => !_chequeCodes.contains((raw as Map<String, dynamic>)['proof_code'].toString()))
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    final securityCheques = _proofChecklist
        .where((raw) => _chequeCodes.contains((raw as Map<String, dynamic>)['proof_code'].toString()))
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();

    return Scaffold(
      appBar: AppBar(
        title: Text('${_project?['project_code'] ?? ''} • ${s.workOrderTitle}'),
        actions: [
          TextButton.icon(
            onPressed: () => auth.toggleLanguage(),
            icon: const Icon(Icons.translate, color: Color(0xFFFCD34D)),
            label: Text(s.languageToggle, style: const TextStyle(color: Colors.white)),
          ),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: const Color(0xFFFCD34D),
          unselectedLabelColor: Colors.white70,
          indicatorColor: const Color(0xFFF59E0B),
          tabs: [
            Tab(text: 'Work Proofs (${workProofs.length})'),
            Tab(text: 'Security Cheques (${securityCheques.length})'),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : TabBarView(
              controller: _tabController,
              children: [
                InstallerWorkProofScreen(
                  projectId: widget.projectId,
                  proofChecklist: workProofs,
                  serials: _serials,
                  totalUploadedCount: _uploadedProofsCount,
                  totalRequiredCount: _totalRequiredProofsCount,
                  forwarding: _forwarding,
                  checkedChecklistItems: _checkedChecklistItems,
                  onToggleChecklistItem: _toggleChecklistItem,
                  onForwardToDocumentation: _forwardToDocumentation,
                  wiringVideoUrl: _wiringVideoUrl,
                  wiringVideoDownloadUrl: _wiringVideoDownloadUrl,
                  wiringVideoLat: _wiringVideoLat,
                  wiringVideoLng: _wiringVideoLng,
                  wiringVideoLocationMapUrl: _wiringVideoMapUrl,
                  wiringVideoCapturedAt: _wiringVideoCapturedAt,
                  uploadingWiringVideo: _uploadingWiringVideo,
                  onCaptureWiringVideo: _captureAndUploadWiringVideo,
                  onOpenBarcode: _openBarcodeScreen,
                  canEditSerials: _editPerms['equipment_serials'] == true,
                  onEditSerial: _editSerial,
                  onDeleteSerial: _deleteSerial,
                  onOpenUrl: _openUrl,
                  onRefreshRequested: () => _loadWorkOrder(showLoader: false),
                ),
                InstallerSecurityChequeScreen(
                  projectId: widget.projectId,
                  chequeChecklist: securityCheques,
                  totalUploadedCount: _uploadedProofsCount,
                  totalRequiredCount: _totalRequiredProofsCount,
                  forwarding: _forwarding,
                  hasWiringVideo: _hasWiringVideo,
                  checkedChecklistItems: _checkedChecklistItems,
                  onToggleChecklistItem: _toggleChecklistItem,
                  onForwardToDocumentation: _forwardToDocumentation,
                  onOpenUrl: _openUrl,
                  onRefreshRequested: () => _loadWorkOrder(showLoader: false),
                ),
              ],
            ),
    );
  }
}

Future<({double latitude, double longitude})> _acquireCoordsWithFallback(
  GpsPrefetcher gps, {
  GpsCoordinatesOverride? override,
}) async {
  if (override != null) {
    return override();
  }
  try {
    final pos = await gps.acquireFast();
    return (latitude: pos.latitude, longitude: pos.longitude);
  } catch (_) {
    // Allow upload to continue when indoor/rooftop GPS lock is still warming up.
    return (latitude: 0.0, longitude: 0.0);
  }
}

Future<void> _openExternalMapUrl(String? url) async {
  final resolved = ApiClient.resolveExternalUrl(url);
  if (resolved == null) return;
  final uri = Uri.tryParse(resolved);
  if (uri != null) {
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

class _DirectProofController {
  final int projectId;
  final ApiClient api = ApiClient.instance;
  final ImagePicker picker = ImagePicker();
  final GpsPrefetcher gps = GpsPrefetcher();
  final Set<String> uploadingCodes = <String>{};

  _DirectProofController({required this.projectId});

  Future<void> captureAndUpload({
    required BuildContext context,
    required Map<String, dynamic> item,
    required VoidCallback onStateChanged,
    required void Function(Map<String, dynamic> data, bool newlyUploaded) onSuccess,
    Future<File?> Function(Map<String, dynamic> item)? pickFileOverride,
    GpsCoordinatesOverride? gpsOverride,
    ProofUploadHandler? uploadOverride,
    Future<void> Function()? onRefreshRequested,
  }) async {
    final code = item['proof_code'].toString();
    if (uploadingCodes.contains(code)) return;

    try {
      File? rawFile;
      if (pickFileOverride != null) {
        rawFile = await pickFileOverride(item);
      } else {
        final photo = await picker.pickImage(source: ImageSource.camera, imageQuality: 85);
        if (photo == null) return;
        rawFile = File(photo.path);
      }
      if (rawFile == null) return;
      final captureTime = DateTime.now();

      uploadingCodes.add(code);
      onStateChanged();

      final prep = await Future.wait<dynamic>([
        ImageCompressor.compressForUpload(
          rawFile,
          maxWidth: 1280,
          maxHeight: 1280,
          quality: 75,
        ),
        _acquireCoordsWithFallback(gps, override: gpsOverride),
      ]);
      final compressedFile = prep[0] as File;
      final coords = prep[1] as ({double latitude, double longitude});
      final double lat = coords.latitude;
      final double lng = coords.longitude;

      final Map<String, dynamic> data;
      if (uploadOverride != null) {
        data = await uploadOverride(projectId, code, compressedFile, lat, lng, captureTime);
      } else {
        final res = await api.postMultipart(
          '/installer/projects/$projectId/proofs/$code',
          fields: {
            'latitude': lat.toString(),
            'longitude': lng.toString(),
            'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
            'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
          },
          files: {'photo': compressedFile},
        );
        if (res.statusCode != 200 && res.statusCode != 201) {
          throw Exception('Unable to upload proof photo. Please try again.');
        }
        data = api.unwrapData(res);
      }

      final wasUploaded = item['uploaded'] == true;
      item['uploaded'] = true;
      if (data['proof'] is Map) {
        item['proof'] = Map<String, dynamic>.from(data['proof'] as Map);
      } else {
        item['proof'] = {
          if (data['photo_r2_url'] != null) 'photo_r2_url': data['photo_r2_url'],
          if (data['location_map_url'] != null) 'location_map_url': data['location_map_url'],
        };
      }

      uploadingCodes.remove(code);
      onSuccess(data, !wasUploaded);

      if (context.mounted) {
        final allDone = data['all_proofs_uploaded'] == true;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(allDone
                ? 'All 21 photos submitted — tap Submit & Forward to Documentation Team!'
                : 'Proof $code uploaded with GPS Map Card!'),
          ),
        );
      }
      await onRefreshRequested?.call();
    } catch (e) {
      uploadingCodes.remove(code);
      onStateChanged();
      if (context.mounted) {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text(ApiClient.extractErrorMessage(e, bilingual: true)),
              backgroundColor: Colors.red[700],
              duration: const Duration(seconds: 6),
            ),
          );
      }
    }
  }
}

List<Map<String, dynamic>> _buildVerifiedChecklistPayload(Set<int> checkedIndices) {
  return kInstallerFinalChecklist
      .map((item) => {
            'index': item.index,
            'en': item.en,
            'hi': item.hi,
            'checked': checkedIndices.contains(item.index),
          })
      .toList();
}

Future<void> _showQaSampleDialog(
  BuildContext context,
  QaSampleSpec sample, {
  required bool isHindi,
}) async {
  await showDialog<void>(
    context: context,
    builder: (ctx) => Dialog(
      insetPadding: const EdgeInsets.all(14),
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 480, maxHeight: 640),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(
                color: const Color(0xFF0B63B6),
                padding: const EdgeInsets.fromLTRB(14, 10, 8, 10),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            sample.headerEn,
                            style: const TextStyle(
                              color: Colors.white,
                              fontWeight: FontWeight.bold,
                              fontSize: 13,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            sample.headerHi,
                            style: const TextStyle(
                              color: Color(0xFFDBEAFE),
                              fontSize: 11,
                              fontWeight: FontWeight.w500,
                            ),
                          ),
                        ],
                      ),
                    ),
                    IconButton(
                      tooltip: 'Close',
                      icon: const Icon(Icons.close, color: Colors.white),
                      onPressed: () => Navigator.pop(ctx),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.all(12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFEFF6FF),
                        border: Border.all(color: const Color(0xFF93C5FD)),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'QA PHOTO REQUIREMENT',
                            style: TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.w800,
                              color: Color(0xFF0F172A),
                              letterSpacing: 0.4,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            sample.requirementEn,
                            style: const TextStyle(fontSize: 12, color: Color(0xFF1E293B)),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            sample.requirementHi,
                            style: const TextStyle(fontSize: 11.5, color: Color(0xFF334155)),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    Container(
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        border: Border.all(color: const Color(0xFF64748B), width: 1.2),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Column(
                        children: [
                          ClipRRect(
                            borderRadius: BorderRadius.circular(6),
                            child: ConstrainedBox(
                              constraints: const BoxConstraints(maxHeight: 280),
                              child: InteractiveViewer(
                                minScale: 1.0,
                                maxScale: 4.0,
                                child: Image.asset(
                                  sample.assetPath,
                                  fit: BoxFit.contain,
                                  width: double.infinity,
                                  errorBuilder: (_, __, ___) => Container(
                                    height: 180,
                                    color: const Color(0xFFF1F5F9),
                                    alignment: Alignment.center,
                                    child: const Icon(
                                      Icons.image_search,
                                      size: 42,
                                      color: Color(0xFF0B63B6),
                                    ),
                                  ),
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(height: 8),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                            decoration: BoxDecoration(
                              color: const Color(0xFFF8FAFC),
                              border: Border.all(color: const Color(0xFF0F172A)),
                              borderRadius: BorderRadius.circular(4),
                            ),
                            child: const Text(
                              'PHOTO REQUIRED',
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w800,
                                letterSpacing: 0.5,
                                color: Color(0xFF0F172A),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEF3C7),
                        border: Border.all(color: const Color(0xFFF59E0B)),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: const Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'IMPORTANT: Upload a LIVE photo of the actual site, not this reference image.',
                            style: TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.bold,
                              color: Color(0xFF78350F),
                            ),
                          ),
                          SizedBox(height: 3),
                          Text(
                            'महत्वपूर्ण: यह केवल उदाहरण फोटो है। कृपया वास्तविक साइट पर LIVE फोटो खींचकर अपलोड करें।',
                            style: TextStyle(fontSize: 11, color: Color(0xFF92400E)),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    Align(
                      alignment: Alignment.centerRight,
                      child: TextButton.icon(
                        onPressed: () => Navigator.pop(ctx),
                        icon: const Icon(Icons.close, size: 16),
                        label: Text(isHindi ? 'बंद करें (Close)' : 'Close / बंद करें'),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class _DirectProofItemCard extends StatelessWidget {
  final Map<String, dynamic> item;
  final bool isHindi;
  final bool uploading;
  final bool emphasized;
  final AppStrings strings;
  final VoidCallback onCapture;
  final ValueChanged<String?>? onOpenUrl;

  const _DirectProofItemCard({
    required this.item,
    required this.isHindi,
    required this.uploading,
    required this.strings,
    required this.onCapture,
    this.emphasized = false,
    this.onOpenUrl,
  });

  @override
  Widget build(BuildContext context) {
    final code = item['proof_code']?.toString() ?? '';
    final sample = kQaSampleCatalog[code];
    final done = item['uploaded'] == true;
    final proof = item['proof'] as Map?;
    final proofUrl = proof?['photo_r2_url']?.toString();
    final title = isHindi ? (item['label_hi'] ?? item['label_en']).toString() : item['label_en'].toString();
    final buttonLabel = done ? strings.retakePhoto : strings.captureGeoPhoto;

    return Card(
      margin: EdgeInsets.only(bottom: emphasized ? 10 : 8),
      child: Padding(
        padding: EdgeInsets.all(emphasized ? 14 : 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                if (uploading)
                  const SizedBox(
                    width: 48,
                    height: 48,
                    child: Center(
                      child: SizedBox(
                        width: 24,
                        height: 24,
                        child: CircularProgressIndicator(strokeWidth: 2.5),
                      ),
                    ),
                  )
                else if (done && proofUrl != null)
                  LazyR2Image(
                    url: proofUrl,
                    width: 48,
                    height: 48,
                    onTap: () => onOpenUrl != null
                        ? onOpenUrl!.call(proofUrl)
                        : showR2ImageViewer(context, url: proofUrl, title: title),
                  )
                else
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(
                      color: done ? Colors.green[50] : Colors.blue[50],
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Icon(
                      done ? Icons.check_circle : Icons.add_a_photo,
                      color: done ? Colors.green : Colors.blue,
                      size: 24,
                    ),
                  ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Text(
                              title,
                              style: TextStyle(fontWeight: FontWeight.bold, fontSize: emphasized ? 15 : 14),
                            ),
                          ),
                          if (sample != null) ...[
                            const SizedBox(width: 6),
                            Tooltip(
                              message: 'QA Sample / उदाहरण',
                              child: InkWell(
                                borderRadius: BorderRadius.circular(8),
                                onTap: () => _showQaSampleDialog(context, sample, isHindi: isHindi),
                                child: Container(
                                  width: 40,
                                  height: 40,
                                  decoration: BoxDecoration(
                                    color: const Color(0xFFEFF6FF),
                                    borderRadius: BorderRadius.circular(8),
                                    border: Border.all(color: const Color(0xFF0B63B6), width: 1.2),
                                  ),
                                  child: Stack(
                                    fit: StackFit.expand,
                                    children: [
                                      ClipRRect(
                                        borderRadius: BorderRadius.circular(7),
                                        child: Image.asset(
                                          sample.assetPath,
                                          fit: BoxFit.cover,
                                          errorBuilder: (_, __, ___) => const Icon(
                                            Icons.image_search,
                                            size: 18,
                                            color: Color(0xFF0B63B6),
                                          ),
                                        ),
                                      ),
                                      Positioned(
                                        right: 1,
                                        bottom: 1,
                                        child: Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 3, vertical: 1),
                                          decoration: BoxDecoration(
                                            color: const Color(0xFF0B63B6),
                                            borderRadius: BorderRadius.circular(4),
                                          ),
                                          child: const Text(
                                            'QA',
                                            style: TextStyle(
                                              color: Colors.white,
                                              fontSize: 7.5,
                                              fontWeight: FontWeight.bold,
                                            ),
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ],
                      ),
                      if (sample != null) ...[
                        const SizedBox(height: 2),
                        Text(
                          '${sample.stepCode}: ${isHindi ? sample.subtitleHi : sample.subtitleEn}',
                          style: TextStyle(fontSize: 11, color: Colors.grey[700]),
                        ),
                      ],
                      const SizedBox(height: 5),
                      Wrap(
                        spacing: 6,
                        runSpacing: 4,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            decoration: BoxDecoration(
                              color: uploading
                                  ? Colors.blue[50]
                                  : (done ? Colors.green[50] : Colors.amber[50]),
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(
                                color: uploading
                                    ? Colors.blue
                                    : (done ? Colors.green : Colors.amber),
                              ),
                            ),
                            child: Text(
                              uploading ? 'Uploading...' : (done ? 'Uploaded' : 'Pending'),
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                                color: uploading
                                    ? Colors.blue[800]
                                    : (done ? Colors.green[800] : Colors.amber[900]),
                              ),
                            ),
                          ),
                          if (sample != null)
                            InkWell(
                              borderRadius: BorderRadius.circular(12),
                              onTap: () => _showQaSampleDialog(context, sample, isHindi: isHindi),
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFEFF6FF),
                                  borderRadius: BorderRadius.circular(12),
                                  border: Border.all(color: const Color(0xFF93C5FD)),
                                ),
                                child: const Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(Icons.zoom_in, size: 12, color: Color(0xFF0B63B6)),
                                    SizedBox(width: 3),
                                    Text(
                                      'View Sample / उदाहरण देखें',
                                      style: TextStyle(
                                        fontSize: 10,
                                        fontWeight: FontWeight.w700,
                                        color: Color(0xFF0B63B6),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                ElevatedButton.icon(
                  onPressed: uploading ? null : onCapture,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: done ? const Color(0xFF0F172A) : null,
                    foregroundColor: done ? Colors.white : null,
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                  ),
                  icon: uploading
                      ? const SizedBox(
                          width: 14,
                          height: 14,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : Icon(done ? Icons.refresh : Icons.camera_alt, size: 16),
                  label: Text(buttonLabel),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _InstallerFinalChecklistGate extends StatelessWidget {
  final Set<int> checkedItems;
  final ValueChanged<int> onToggleItem;
  final bool allPhotosComplete;
  final bool hasWiringVideo;
  final bool forwarding;
  final VoidCallback? onForwardToDocumentation;
  final bool isHindi;

  const _InstallerFinalChecklistGate({
    required this.checkedItems,
    required this.onToggleItem,
    required this.allPhotosComplete,
    this.hasWiringVideo = true,
    required this.forwarding,
    required this.onForwardToDocumentation,
    required this.isHindi,
  });

  @override
  Widget build(BuildContext context) {
    final total = kInstallerFinalChecklist.length;
    final checkedCount = checkedItems.length.clamp(0, total);
    final allChecked = checkedCount == total;
    final canSubmit = allPhotosComplete && hasWiringVideo && allChecked && !forwarding && onForwardToDocumentation != null;

    return Card(
      margin: const EdgeInsets.only(top: 12, bottom: 16),
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: BorderSide(
          color: allChecked ? const Color(0xFF059669) : const Color(0xFF0B63B6),
          width: 1.5,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            color: allChecked ? const Color(0xFF059669) : const Color(0xFF0B63B6),
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            child: Row(
              children: [
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'FINAL PHOTO VERIFICATION BEFORE SUBMIT / सबमिट से पहले अंतिम जांच',
                        style: TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.bold,
                          fontSize: 13,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    '$checkedCount / $total',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w800,
                      color: allChecked ? const Color(0xFF059669) : const Color(0xFF0B63B6),
                    ),
                  ),
                ),
              ],
            ),
          ),
          ...kInstallerFinalChecklist.map((item) {
            final isChecked = checkedItems.contains(item.index);
            return InkWell(
              onTap: forwarding ? null : () => onToggleItem(item.index),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                decoration: BoxDecoration(
                  color: isChecked ? const Color(0xFFF0FDF4) : Colors.white,
                  border: const Border(bottom: BorderSide(color: Color(0xFFE2E8F0))),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: 10, right: 4),
                      child: SizedBox(
                        width: 22,
                        child: Text(
                          '${item.index}.',
                          style: const TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.bold,
                            color: Color(0xFF0F172A),
                          ),
                        ),
                      ),
                    ),
                    Checkbox(
                      value: isChecked,
                      activeColor: const Color(0xFF059669),
                      materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      visualDensity: VisualDensity.compact,
                      onChanged: forwarding ? null : (_) => onToggleItem(item.index),
                    ),
                    Expanded(
                      child: Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              item.en,
                              style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: isChecked ? FontWeight.w600 : FontWeight.w500,
                                color: const Color(0xFF0F172A),
                              ),
                            ),
                            const SizedBox(height: 1),
                            Text(
                              item.hi,
                              style: TextStyle(
                                fontSize: 11,
                                color: Colors.grey[700],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            );
          }),
          Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (!hasWiringVideo) ...[
                  Text(
                    isHindi
                        ? 'दस्तावेज़ टीम को भेजने के लिए ऊपर दिया गया 60 सेकंड का वायरिंग कनेक्शन वीडियो अपलोड करना अनिवार्य है।'
                        : 'Record & upload the mandatory 60s Wiring Connection Video above to unlock Submit & Forward.',
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFFB91C1C),
                    ),
                  ),
                  const SizedBox(height: 10),
                ] else if (!allChecked) ...[
                  Text(
                    isHindi
                        ? 'आगे सबमिट करने के लिए ऊपर दिए गए सभी 13 बिंदु (${total - checkedCount} शेष) टिक करें।'
                        : 'Tick all 13 verification checkboxes above (${total - checkedCount} remaining) to enable submission.',
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFFB45309),
                    ),
                  ),
                  const SizedBox(height: 10),
                ],
                SizedBox(
                  height: 48,
                  child: ElevatedButton.icon(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF059669),
                      foregroundColor: Colors.white,
                      disabledBackgroundColor: const Color(0xFFCBD5E1),
                      disabledForegroundColor: const Color(0xFF64748B),
                    ),
                    onPressed: canSubmit ? onForwardToDocumentation : null,
                    icon: forwarding
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : const Icon(Icons.send, size: 18),
                    label: Text(
                      forwarding ? 'Forwarding...' : 'Submit & Forward to Documentation Team',
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class InstallerWorkProofScreen extends StatefulWidget {
  final int projectId;
  final List<Map<String, dynamic>> proofChecklist;
  final List<dynamic> serials;
  final String? whatsappLocationLink;
  final bool uploadingEquipment;
  final int? totalUploadedCount;
  final int? totalRequiredCount;
  final bool forwarding;
  final Set<int>? checkedChecklistItems;
  final ValueChanged<int>? onToggleChecklistItem;
  final VoidCallback? onForwardToDocumentation;
  final VoidCallback? onScanEquipment;
  final VoidCallback? onOpenBarcode;
  final bool canEditSerials;
  final Future<void> Function(Map<String, dynamic> serial)? onEditSerial;
  final Future<void> Function(Map<String, dynamic> serial)? onDeleteSerial;
  final ValueChanged<String?>? onOpenUrl;
  final Future<void> Function()? onRefreshRequested;
  final String? wiringVideoUrl;
  final String? wiringVideoDownloadUrl;
  final double? wiringVideoLat;
  final double? wiringVideoLng;
  final String? wiringVideoLocationMapUrl;
  final String? wiringVideoCapturedAt;
  final bool uploadingWiringVideo;
  final Future<void> Function()? onCaptureWiringVideo;
  final Future<File?> Function()? pickVideoOverride;
  final Future<Map<String, dynamic>> Function(
    int projectId,
    File videoFile,
    double latitude,
    double longitude,
    DateTime capturedAt,
  )? uploadWiringVideoOverride;
  final Future<File?> Function(Map<String, dynamic> proofItem)? pickFileOverride;
  final GpsCoordinatesOverride? gpsOverride;
  final ProofUploadHandler? uploadOverride;

  const InstallerWorkProofScreen({
    super.key,
    required this.projectId,
    required this.proofChecklist,
    this.serials = const [],
    this.whatsappLocationLink,
    this.uploadingEquipment = false,
    this.totalUploadedCount,
    this.totalRequiredCount,
    this.forwarding = false,
    this.checkedChecklistItems,
    this.onToggleChecklistItem,
    this.onForwardToDocumentation,
    this.onScanEquipment,
    this.onOpenBarcode,
    this.canEditSerials = false,
    this.onEditSerial,
    this.onDeleteSerial,
    this.onOpenUrl,
    this.onRefreshRequested,
    this.wiringVideoUrl,
    this.wiringVideoDownloadUrl,
    this.wiringVideoLat,
    this.wiringVideoLng,
    this.wiringVideoLocationMapUrl,
    this.wiringVideoCapturedAt,
    this.uploadingWiringVideo = false,
    this.onCaptureWiringVideo,
    this.pickVideoOverride,
    this.uploadWiringVideoOverride,
    this.pickFileOverride,
    this.gpsOverride,
    this.uploadOverride,
  });

  @override
  State<InstallerWorkProofScreen> createState() => _InstallerWorkProofScreenState();
}

class _InstallerWorkProofScreenState extends State<InstallerWorkProofScreen> {
  late final _DirectProofController _controller;
  late List<Map<String, dynamic>> _items;
  final Set<int> _localCheckedItems = <int>{};
  final GlobalKey _checklistKey = GlobalKey();
  int _localUploadedDelta = 0;
  String? _localWiringVideoUrl;
  String? _localWiringVideoDownloadUrl;
  double? _localWiringVideoLat;
  double? _localWiringVideoLng;
  String? _localWiringVideoMapUrl;
  String? _localWiringVideoCapturedAt;
  bool _uploadingLocalVideo = false;

  @override
  void initState() {
    super.initState();
    _controller = _DirectProofController(projectId: widget.projectId);
    _controller.gps.prefetch();
    _items = widget.proofChecklist.map((e) => Map<String, dynamic>.from(e)).toList();
  }

  @override
  void didUpdateWidget(covariant InstallerWorkProofScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.proofChecklist != widget.proofChecklist ||
        oldWidget.totalUploadedCount != widget.totalUploadedCount) {
      _items = widget.proofChecklist.map((e) => Map<String, dynamic>.from(e)).toList();
      _localUploadedDelta = 0;
    }
  }

  Set<int> get _effectiveCheckedItems => widget.checkedChecklistItems ?? _localCheckedItems;

  void _toggleChecklistItem(int index) {
    if (widget.onToggleChecklistItem != null) {
      widget.onToggleChecklistItem!(index);
      return;
    }
    setState(() {
      if (!_localCheckedItems.add(index)) {
        _localCheckedItems.remove(index);
      }
    });
  }

  Future<void> _handleCaptureWiringVideo() async {
    if (widget.onCaptureWiringVideo != null && widget.pickVideoOverride == null && widget.uploadWiringVideoOverride == null) {
      await widget.onCaptureWiringVideo!();
      return;
    }

    if (_uploadingLocalVideo) return;
    File? rawFile;
    if (widget.pickVideoOverride != null) {
      rawFile = await widget.pickVideoOverride!();
    } else {
      final XFile? picked = await ImagePicker().pickVideo(
        source: ImageSource.camera,
        maxDuration: const Duration(seconds: 60),
      );
      if (picked == null) return;
      rawFile = File(picked.path);
    }
    if (rawFile == null) return;

    final captureTime = DateTime.now();
    setState(() => _uploadingLocalVideo = true);
    try {
      final coords = await _acquireCoordsWithFallback(_controller.gps, override: widget.gpsOverride);
      final uploadFile = await _compressWiringVideoSafe(
        rawFile,
        skip: widget.uploadWiringVideoOverride != null,
      );

      final Map<String, dynamic> data;
      if (widget.uploadWiringVideoOverride != null) {
        data = await widget.uploadWiringVideoOverride!(
          widget.projectId,
          uploadFile,
          coords.latitude,
          coords.longitude,
          captureTime,
        );
      } else {
        final res = await _controller.api.postMultipart(
          '/installer/projects/${widget.projectId}/wiring-video',
          fields: {
            'latitude': coords.latitude.toString(),
            'longitude': coords.longitude.toString(),
            'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
            'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
          },
          files: {'video': uploadFile},
          sendTimeout: const Duration(seconds: 180),
          receiveTimeout: const Duration(seconds: 180),
        );
        data = _controller.api.unwrapData(res);
      }

      if (!mounted) return;
      setState(() {
        _localWiringVideoUrl = data['wiring_video_r2_url']?.toString();
        _localWiringVideoDownloadUrl = data['wiring_video_download_url']?.toString();
        _localWiringVideoLat = num.tryParse(data['wiring_video_lat']?.toString() ?? '')?.toDouble() ?? coords.latitude;
        _localWiringVideoLng = num.tryParse(data['wiring_video_lng']?.toString() ?? '')?.toDouble() ?? coords.longitude;
        _localWiringVideoMapUrl = data['wiring_video_location_map_url']?.toString();
        _localWiringVideoCapturedAt = data['wiring_video_captured_at']?.toString() ??
            GpsPrefetcher.formatIsoWithOffset(captureTime);
      });
      await widget.onRefreshRequested?.call();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e, bilingual: true)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      await _cleanupWiringVideoCache(
        skip: widget.uploadWiringVideoOverride != null,
      );
      if (mounted) setState(() => _uploadingLocalVideo = false);
    }
  }

  Future<void> _captureAndUpload(Map<String, dynamic> item) {
    return _controller.captureAndUpload(
      context: context,
      item: item,
      onStateChanged: () {
        if (mounted) setState(() {});
      },
      onSuccess: (_, newlyUploaded) {
        if (!mounted) return;
        setState(() {
          if (newlyUploaded) {
            _localUploadedDelta += 1;
          }
        });
      },
      pickFileOverride: widget.pickFileOverride,
      gpsOverride: widget.gpsOverride,
      uploadOverride: widget.uploadOverride,
      onRefreshRequested: widget.onRefreshRequested,
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);
    final isHi = s.isHindi;

    final localUploaded = _items.where((e) => e['uploaded'] == true).length;
    final totalRequired = widget.totalRequiredCount ?? _items.length;
    final rawUploaded = widget.totalUploadedCount != null
        ? (widget.totalUploadedCount! + _localUploadedDelta)
        : localUploaded;
    final uploadedCount = totalRequired > 0 ? rawUploaded.clamp(0, totalRequired) : rawUploaded;
    final allPhotosComplete = totalRequired > 0 && uploadedCount >= totalRequired;
    final effectiveVideoUrl = _localWiringVideoUrl ?? widget.wiringVideoUrl;
    final hasWiringVideo = effectiveVideoUrl != null && effectiveVideoUrl.trim().isNotEmpty;

    return ListView(
      padding: const EdgeInsets.all(14),
      children: [
        Card(
          color: allPhotosComplete ? Colors.green[50] : Colors.blueGrey[50],
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
            side: BorderSide(color: allPhotosComplete ? const Color(0xFF059669) : Colors.blueGrey[200]!),
          ),
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      '$uploadedCount / $totalRequired Photos Submitted',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.bold,
                        color: allPhotosComplete ? const Color(0xFF065F46) : const Color(0xFF0F172A),
                      ),
                    ),
                    Text(
                      allPhotosComplete ? '100% Complete' : '${totalRequired - uploadedCount} remaining',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: allPhotosComplete ? const Color(0xFF059669) : Colors.grey[700],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(
                    value: totalRequired > 0 ? (uploadedCount / totalRequired).clamp(0.0, 1.0) : 0.0,
                    minHeight: 8,
                    backgroundColor: Colors.white,
                    valueColor: AlwaysStoppedAnimation<Color>(
                      allPhotosComplete ? const Color(0xFF059669) : const Color(0xFFF59E0B),
                    ),
                  ),
                ),
                if (allPhotosComplete) ...[
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          _effectiveCheckedItems.length == kInstallerFinalChecklist.length
                              ? 'All 13 final checks verified — ready to submit below.'
                              : 'All photos uploaded! Complete the 13-point checklist below to submit (${_effectiveCheckedItems.length}/13).',
                          style: const TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF065F46),
                          ),
                        ),
                      ),
                      TextButton.icon(
                        onPressed: () {
                          final ctx = _checklistKey.currentContext;
                          if (ctx != null) {
                            Scrollable.ensureVisible(
                              ctx,
                              duration: const Duration(milliseconds: 350),
                            );
                          }
                        },
                        icon: const Icon(Icons.arrow_downward, size: 14),
                        label: const Text('Go to Checklist', style: TextStyle(fontSize: 11.5)),
                      ),
                    ],
                  ),
                ] else ...[
                  const SizedBox(height: 6),
                  Text(
                    'Submit all $totalRequired mandatory photos (including State & Central security cheques) to unlock the 13-point final checklist.',
                    style: TextStyle(fontSize: 11, color: Colors.grey[700]),
                  ),
                ],
              ],
            ),
          ),
        ),
        const SizedBox(height: 10),
        if (widget.onOpenBarcode != null || widget.onScanEquipment != null) ...[
          Card(
            color: Colors.amber[50],
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      const Icon(Icons.qr_code_scanner, color: Color(0xFF0F172A)),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Equipment Serials (Scanned: ${widget.serials.length})',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  ElevatedButton.icon(
                    onPressed: widget.onOpenBarcode ?? widget.onScanEquipment,
                    icon: const Icon(Icons.qr_code_scanner, size: 18),
                    label: const Text('सीरियल नंबर स्कैन / Scan Serial No.'),
                  ),
                ],
              ),
            ),
          ),
          if (widget.serials.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Column(
                children: widget.serials.map((sr) {
                  final photoUrl = sr['equipment_photo_r2_url']?.toString();
                  final hasPhoto = photoUrl != null && photoUrl.trim().isNotEmpty;
                  return Card(
                    margin: const EdgeInsets.only(bottom: 6),
                    child: ListTile(
                      dense: true,
                      leading: hasPhoto
                          ? LazyR2Image(
                              url: photoUrl,
                              width: 40,
                              height: 40,
                              onTap: () => widget.onOpenUrl != null
                                  ? widget.onOpenUrl!.call(photoUrl)
                                  : showR2ImageViewer(
                                      context,
                                      url: photoUrl,
                                      title: '${sr['equipment_type']}: ${sr['serial_number']}',
                                    ),
                            )
                          : const Icon(Icons.qr_code_2, size: 24, color: Color(0xFF059669)),
                      title: Text('${sr['equipment_type']}: ${sr['serial_number']} (Qty: ${sr['quantity_used'] ?? 1})', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                      trailing: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (hasPhoto)
                            IconButton(
                              icon: const Icon(Icons.open_in_new, size: 18),
                              onPressed: () => widget.onOpenUrl != null
                                  ? widget.onOpenUrl!.call(photoUrl)
                                  : showR2ImageViewer(
                                      context,
                                      url: photoUrl,
                                      title: '${sr['equipment_type']}: ${sr['serial_number']}',
                                    ),
                            ),
                          if (widget.canEditSerials)
                            PopupMenuButton<String>(
                              onSelected: (action) {
                                final sMap = Map<String, dynamic>.from(sr as Map);
                                if (action == 'edit') {
                                  widget.onEditSerial?.call(sMap);
                                } else if (action == 'delete') {
                                  widget.onDeleteSerial?.call(sMap);
                                }
                              },
                              itemBuilder: (_) => const [
                                PopupMenuItem(value: 'edit', child: Text('Edit Serial')),
                                PopupMenuItem(value: 'delete', child: Text('Delete Serial', style: TextStyle(color: Colors.red))),
                              ],
                            ),
                        ],
                      ),
                    ),
                  );
                }).toList(),
              ),
            ),
          const SizedBox(height: 14),
        ],
        Text(s.stagesTitle, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
        const SizedBox(height: 8),
        WiringVideoProofCard(
          videoUrl: effectiveVideoUrl,
          downloadUrl: _localWiringVideoDownloadUrl ?? widget.wiringVideoDownloadUrl,
          latitude: _localWiringVideoLat ?? widget.wiringVideoLat,
          longitude: _localWiringVideoLng ?? widget.wiringVideoLng,
          locationMapUrl: _localWiringVideoMapUrl ?? widget.wiringVideoLocationMapUrl,
          capturedAt: _localWiringVideoCapturedAt ?? widget.wiringVideoCapturedAt,
          uploading: widget.uploadingWiringVideo || _uploadingLocalVideo,
          isHindi: isHi,
          onCaptureOrRetake: _handleCaptureWiringVideo,
        ),
        ..._items.map((st) {
          final code = st['proof_code'].toString();
          return _DirectProofItemCard(
            item: st,
            isHindi: isHi,
            uploading: _controller.uploadingCodes.contains(code),
            strings: s,
            onCapture: () => _captureAndUpload(st),
            onOpenUrl: widget.onOpenUrl,
          );
        }),
        if (allPhotosComplete)
          Container(
            key: _checklistKey,
            child: _InstallerFinalChecklistGate(
              checkedItems: _effectiveCheckedItems,
              onToggleItem: _toggleChecklistItem,
              allPhotosComplete: allPhotosComplete,
              hasWiringVideo: hasWiringVideo,
              forwarding: widget.forwarding,
              onForwardToDocumentation: widget.onForwardToDocumentation,
              isHindi: isHi,
            ),
          ),
      ],
    );
  }
}

class InstallerSecurityChequeScreen extends StatefulWidget {
  final int projectId;
  final List<Map<String, dynamic>> chequeChecklist;
  final int? totalUploadedCount;
  final int? totalRequiredCount;
  final bool forwarding;
  final bool hasWiringVideo;
  final Set<int>? checkedChecklistItems;
  final ValueChanged<int>? onToggleChecklistItem;
  final VoidCallback? onForwardToDocumentation;
  final ValueChanged<String?>? onOpenUrl;
  final Future<void> Function()? onRefreshRequested;
  final Future<File?> Function(Map<String, dynamic> chequeItem)? pickFileOverride;
  final GpsCoordinatesOverride? gpsOverride;
  final ProofUploadHandler? uploadOverride;

  const InstallerSecurityChequeScreen({
    super.key,
    required this.projectId,
    required this.chequeChecklist,
    this.totalUploadedCount,
    this.totalRequiredCount,
    this.forwarding = false,
    this.hasWiringVideo = true,
    this.checkedChecklistItems,
    this.onToggleChecklistItem,
    this.onForwardToDocumentation,
    this.onOpenUrl,
    this.onRefreshRequested,
    this.pickFileOverride,
    this.gpsOverride,
    this.uploadOverride,
  });

  @override
  State<InstallerSecurityChequeScreen> createState() => _InstallerSecurityChequeScreenState();
}

class _InstallerSecurityChequeScreenState extends State<InstallerSecurityChequeScreen> {
  late final _DirectProofController _controller;
  late List<Map<String, dynamic>> _items;
  final Set<int> _localCheckedItems = <int>{};
  int _localUploadedDelta = 0;

  @override
  void initState() {
    super.initState();
    _controller = _DirectProofController(projectId: widget.projectId);
    _controller.gps.prefetch();
    _items = widget.chequeChecklist.map((e) => Map<String, dynamic>.from(e)).toList();
  }

  @override
  void didUpdateWidget(covariant InstallerSecurityChequeScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.chequeChecklist != widget.chequeChecklist ||
        oldWidget.totalUploadedCount != widget.totalUploadedCount) {
      _items = widget.chequeChecklist.map((e) => Map<String, dynamic>.from(e)).toList();
      _localUploadedDelta = 0;
    }
  }

  Set<int> get _effectiveCheckedItems => widget.checkedChecklistItems ?? _localCheckedItems;

  void _toggleChecklistItem(int index) {
    if (widget.onToggleChecklistItem != null) {
      widget.onToggleChecklistItem!(index);
      return;
    }
    setState(() {
      if (!_localCheckedItems.add(index)) {
        _localCheckedItems.remove(index);
      }
    });
  }

  Future<void> _captureCheque(Map<String, dynamic> item) {
    return _controller.captureAndUpload(
      context: context,
      item: item,
      onStateChanged: () {
        if (mounted) setState(() {});
      },
      onSuccess: (_, newlyUploaded) {
        if (!mounted) return;
        setState(() {
          if (newlyUploaded) {
            _localUploadedDelta += 1;
          }
        });
      },
      pickFileOverride: widget.pickFileOverride,
      gpsOverride: widget.gpsOverride,
      uploadOverride: widget.uploadOverride,
      onRefreshRequested: widget.onRefreshRequested,
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);
    final isHi = s.isHindi;

    final localUploaded = _items.where((e) => e['uploaded'] == true).length;
    final totalRequired = widget.totalRequiredCount ?? _items.length;
    final rawUploaded = widget.totalUploadedCount != null
        ? (widget.totalUploadedCount! + _localUploadedDelta)
        : localUploaded;
    final uploadedCount = totalRequired > 0 ? rawUploaded.clamp(0, totalRequired) : rawUploaded;
    final allPhotosComplete = totalRequired > 0 && uploadedCount >= totalRequired;

    return ListView(
      padding: const EdgeInsets.all(14),
      children: [
        if (widget.totalRequiredCount != null) ...[
          Card(
            color: allPhotosComplete ? Colors.green[50] : Colors.blueGrey[50],
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(14),
              side: BorderSide(color: allPhotosComplete ? const Color(0xFF059669) : Colors.blueGrey[200]!),
            ),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Text(
                allPhotosComplete
                    ? '$uploadedCount / $totalRequired Photos Submitted — Complete 13-point checklist below to submit'
                    : '$uploadedCount / $totalRequired Photos Submitted',
                style: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.bold,
                  color: allPhotosComplete ? const Color(0xFF065F46) : const Color(0xFF0F172A),
                ),
              ),
            ),
          ),
          const SizedBox(height: 10),
        ],
        Text(s.securityChequeTitle, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
        const SizedBox(height: 4),
        const Text(
          'Tap Capture to photograph each signed Security Cheque for instant GPS Map Camera stamping & R2 upload.',
          style: TextStyle(fontSize: 12, color: Colors.black54),
        ),
        const SizedBox(height: 12),
        ..._items.map((st) {
          final code = st['proof_code'].toString();
          return _DirectProofItemCard(
            item: st,
            isHindi: isHi,
            uploading: _controller.uploadingCodes.contains(code),
            emphasized: true,
            strings: s,
            onCapture: () => _captureCheque(st),
            onOpenUrl: widget.onOpenUrl,
          );
        }),
        if (allPhotosComplete && (widget.totalRequiredCount != null || widget.onForwardToDocumentation != null))
          _InstallerFinalChecklistGate(
            checkedItems: _effectiveCheckedItems,
            onToggleItem: _toggleChecklistItem,
            allPhotosComplete: allPhotosComplete,
            hasWiringVideo: widget.hasWiringVideo,
            forwarding: widget.forwarding,
            onForwardToDocumentation: widget.onForwardToDocumentation,
            isHindi: isHi,
          ),
      ],
    );
  }
}
