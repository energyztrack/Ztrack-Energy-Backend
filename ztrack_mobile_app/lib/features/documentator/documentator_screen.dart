import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ca_number_badge.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import '../../core/widgets/installer_checklist_badge.dart';
import '../../core/widgets/lazy_r2_image.dart';
import '../../core/widgets/supervisor_assign_control.dart';
import '../../core/widgets/wiring_video_card.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class DocumentatorScreen extends StatefulWidget {
  const DocumentatorScreen({super.key});

  @override
  State<DocumentatorScreen> createState() => _DocumentatorScreenState();
}

class _DocumentatorScreenState extends State<DocumentatorScreen> {
  final _api = ApiClient.instance;
  List<dynamic> _projects = [];
  bool _loading = true;
  bool _loadingMore = false;
  int _page = 1;
  int _lastPage = 1;

  @override
  void initState() {
    super.initState();
    _load();
  }

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/documentator/projects', query: {'per_page': 25, 'page': 1});
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      if (!mounted) return;
      setState(() {
        _projects = List<dynamic>.from(pag?['data'] ?? []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage) return;
    setState(() => _loadingMore = true);
    try {
      final nextPage = _page + 1;
      final res = await _api.get('/documentator/projects', query: {'per_page': 25, 'page': nextPage});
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
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _openDetail(int projectId) async {
    final forwarded = await AppRoutes.pushNamed<bool>(
      context,
      AppRoutes.documentatorDetail,
      arguments: projectId,
      fallbackBuilder: (_) => DocumentatorDetailScreen(projectId: projectId),
    );
    if (forwarded == true && mounted) {
      setState(() {
        _projects.removeWhere((p) => p['id'] == projectId);
      });
    }
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.documentatorTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: _projects.isEmpty
                  ? ListView(
                      padding: const EdgeInsets.all(24),
                      children: [
                        const SizedBox(height: 40),
                        Center(child: Text('No projects waiting in Documentation Desk.', style: TextStyle(color: Colors.grey[600]))),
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
                          onPressed: _loadingMore ? null : _loadMore,
                          child: Text(_loadingMore ? 'Loading...' : 'Load More Projects'),
                        ),
                      ),
                    );
                  }
                  final p = _projects[i] as Map<String, dynamic>;
                  final consumer = p['consumer_details'] as Map<String, dynamic>?;
                  final hasMismatch = p['discrepancy']?['has_mismatch'] == true;
                  final panelsCount = (p['panel_serials'] as List?)?.length ?? 0;
                  final invertersCount = (p['inverter_serials'] as List?)?.length ?? 0;
                  final loggersCount = (p['data_logger_serials'] as List?)?.length ?? 0;
                  final earthingCount = (p['earthing_pit_connection_photos'] as List?)?.length ?? 0;
                  final hasCompiled = p['documentator_files']?['documentator_compiled_pdf_r2_url'] != null;
                  final docName = p['documentator']?['name']?.toString();

                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(16),
                      onTap: () => _openDetail(p['id'] as int),
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Expanded(
                                  child: Text(
                                    '${p['project_code']} • ${consumer?['consumer_name'] ?? ''}',
                                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                  ),
                                ),
                                Chip(label: Text((p['current_stage'] ?? '').toString(), style: const TextStyle(fontSize: 11))),
                              ],
                            ),
                            const SizedBox(height: 4),
                            if ((p['ca_number'] ?? consumer?['ca_number'])?.toString().trim().isNotEmpty ?? false)
                              Padding(
                                padding: const EdgeInsets.only(bottom: 4),
                                child: Text(
                                  'CA No: ${(p['ca_number'] ?? consumer?['ca_number']).toString().trim()}',
                                  style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF78350F)),
                                ),
                              ),
                            Text(
                              'Panels: $panelsCount | Inverters: $invertersCount | Data Loggers: $loggersCount | Earthing: $earthingCount',
                              style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                            ),
                            const SizedBox(height: 6),
                            Wrap(
                              spacing: 6,
                              runSpacing: 4,
                              children: [
                                Chip(
                                  backgroundColor: docName != null ? Colors.green[50] : Colors.amber[50],
                                  label: Text(
                                    docName != null ? 'Assigned: $docName' : 'Pending Assignment',
                                    style: TextStyle(
                                      fontSize: 10,
                                      fontWeight: FontWeight.bold,
                                      color: docName != null ? Colors.green[900] : Colors.amber[900],
                                    ),
                                  ),
                                ),
                                if (hasMismatch)
                                  Chip(
                                    backgroundColor: Colors.red[50],
                                    label: Text('MISMATCH PDF', style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Colors.red[800])),
                                  ),
                                if (hasCompiled)
                                  Chip(
                                    backgroundColor: Colors.green[50],
                                    label: Text('COMPILED PDF READY', style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Colors.green[800])),
                                  ),
                                if (p['installer_checklist'] is Map && p['installer_checklist']['verified'] == true)
                                  InstallerChecklistSignoffBadge(
                                    checklist: Map<String, dynamic>.from(p['installer_checklist'] as Map),
                                    compact: true,
                                  ),
                              ],
                            ),
                            const SizedBox(height: 10),
                            if (context.read<AuthProvider>().isSupervisor) ...[
                              SizedBox(
                                width: double.infinity,
                                child: OutlinedButton.icon(
                                  onPressed: () async {
                                    final ok = await showSupervisorAssignMemberSheet(
                                      context,
                                      recordId: p['id'] as int,
                                      recordLabel: p['project_code']?.toString() ?? 'Project',
                                      currentAssigneeId: (p['documentator_id'] as num?)?.toInt(),
                                    );
                                    if (ok && mounted) _load();
                                  },
                                  icon: const Icon(Icons.supervisor_account, size: 16),
                                  label: const Text('Assign / Reassign Member'),
                                ),
                              ),
                              const SizedBox(height: 6),
                            ],
                            SizedBox(
                              width: double.infinity,
                              child: ElevatedButton.icon(
                                onPressed: () => _openDetail(p['id'] as int),
                                icon: const Icon(Icons.folder_open, size: 16),
                                label: const Text('Open Project Packet & Upload PDF'),
                              ),
                            ),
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

class DocumentatorDetailScreen extends StatefulWidget {
  final int projectId;
  final Map<String, dynamic>? initialProject;
  final File? initialSelectedPdf;
  final Future<Map<String, dynamic>> Function(int projectId, File pdfFile, File? notaryFile, String? remarks)? uploadPdfOverride;
  final Future<void> Function(int projectId)? forwardOverride;

  const DocumentatorDetailScreen({
    super.key,
    required this.projectId,
    this.initialProject,
    this.initialSelectedPdf,
    this.uploadPdfOverride,
    this.forwardOverride,
  });

  @override
  State<DocumentatorDetailScreen> createState() => _DocumentatorDetailScreenState();
}

class _DocumentatorDetailScreenState extends State<DocumentatorDetailScreen> {
  final _api = ApiClient.instance;
  final _remarksCtrl = TextEditingController();

  Map<String, dynamic>? _project;
  Map<String, dynamic> _editPerms = {};
  bool _loading = true;
  bool _uploading = false;
  bool _forwarding = false;
  File? _compiledPdfFile;
  File? _notaryFile;

  @override
  void initState() {
    super.initState();
    _compiledPdfFile = widget.initialSelectedPdf;
    if (widget.initialProject != null) {
      _project = Map<String, dynamic>.from(widget.initialProject!);
      _loading = false;
    } else {
      _fetchDetail();
    }
  }

  @override
  void dispose() {
    _remarksCtrl.dispose();
    super.dispose();
  }

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _openUrl(String? raw) async {
    final resolved = ApiClient.resolveMediaUrl(raw);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  Future<void> _fetchDetail() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/documentator/projects/${widget.projectId}');
      final data = _api.unwrapData(res);
      setState(() {
        _project = Map<String, dynamic>.from(data['project']);
        _editPerms = data['edit_permissions'] is Map
            ? Map<String, dynamic>.from(data['edit_permissions'] as Map)
            : <String, dynamic>{};
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _pickCompiledPdf() async {
    final res = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf']);
    if (res.isNotEmpty && res.first.path != null && mounted) {
      setState(() => _compiledPdfFile = File(res.first.path!));
    }
  }

  Future<void> _pickNotaryFile() async {
    final res = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png']);
    if (res.isNotEmpty && res.first.path != null && mounted) {
      setState(() => _notaryFile = File(res.first.path!));
    }
  }

  Future<void> _uploadCompliancePdf() async {
    if (_compiledPdfFile == null) {
      _showMsg('Please select a Compiled Compliance PDF file first.');
      return;
    }
    setState(() => _uploading = true);
    try {
      Map<String, dynamic> data;
      final remarks = _remarksCtrl.text.trim().isNotEmpty ? _remarksCtrl.text.trim() : null;
      if (widget.uploadPdfOverride != null) {
        data = await widget.uploadPdfOverride!(widget.projectId, _compiledPdfFile!, _notaryFile, remarks);
      } else {
        final files = <String, File>{
          'documentator_compiled_pdf': _compiledPdfFile!,
          if (_notaryFile != null) 'notary_document_pdf': _notaryFile!,
        };
        final fields = <String, dynamic>{
          if (remarks != null) 'remarks': remarks,
        };

        final res = await _api.postMultipart(
          '/documentator/projects/${widget.projectId}/upload-pdf',
          fields: fields,
          files: files,
        );
        data = _api.unwrapData(res);
      }

      if (!mounted) return;
      setState(() {
        if (data['project'] is Map) {
          _project = Map<String, dynamic>.from(data['project'] as Map);
        } else if (_project != null) {
          final existingDocFiles = _asMap(_project!['documentator_files']);
          existingDocFiles['documentator_compiled_pdf_r2_url'] = data['documentator_compiled_pdf_r2_url'];
          existingDocFiles['documentator_compiled_pdf_filename'] =
              data['documentator_compiled_pdf_filename'] ?? _compiledPdfFile!.uri.pathSegments.last;
          existingDocFiles['compiled_download_url'] = data['compiled_download_url'];
          _project!['documentator_files'] = existingDocFiles;
        }
        _compiledPdfFile = null;
        _notaryFile = null;
      });
      _showMsg('Compliance PDF saved! You may now Submit & Forward to Subsidy Team.');
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _forwardToSubsidy() async {
    if (_forwarding) return;
    setState(() => _forwarding = true);
    try {
      if (widget.forwardOverride != null) {
        await widget.forwardOverride!(widget.projectId);
      } else {
        await _api.post('/documentator/projects/${widget.projectId}/forward-to-subsidy');
      }
      if (!mounted) return;
      _showMsg('Project forwarded to Subsidy Team!');
      Navigator.pop(context, true);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _forwarding = false);
    }
  }

  Map<String, dynamic> _asMap(dynamic val) =>
      val is Map ? Map<String, dynamic>.from(val) : <String, dynamic>{};

  Future<void> _copySerial(String serial, String label) async {
    await Clipboard.setData(ClipboardData(text: serial));
    _showMsg('$label copied: $serial');
  }

  String _formatSerialExportText(
    String projectCode,
    List<dynamic> panels,
    List<dynamic> inverters,
    List<dynamic> loggers,
  ) {
    final buf = StringBuffer('Project: $projectCode\n');
    void writeGroup(String title, List<dynamic> items) {
      buf.writeln('\n$title (${items.length}):');
      if (items.isEmpty) {
        buf.writeln('  (None)');
        return;
      }
      for (int i = 0; i < items.length; i++) {
        final s = items[i] as Map;
        final wp = s['panel_capacity_wp'] != null ? ' | ${s['panel_capacity_wp']} Wp' : '';
        final make = (s['make_and_type'] ?? '').toString().trim();
        buf.writeln('  ${i + 1}. ${s['serial_number'] ?? ''}$wp${make.isNotEmpty ? ' | $make' : ''}');
      }
    }

    writeGroup('Solar Panel Serials', panels);
    writeGroup('Inverter Serial No.', inverters);
    writeGroup('Data Logger Serial No.', loggers);
    return buf.toString();
  }

  Future<void> _copyAllSerials(
    String projectCode,
    List<dynamic> panels,
    List<dynamic> inverters,
    List<dynamic> loggers,
  ) async {
    final text = _formatSerialExportText(projectCode, panels, inverters, loggers);
    await Clipboard.setData(ClipboardData(text: text));
    _showMsg('All scanned serials copied for portal entry.');
  }

  Future<void> _downloadSerialsCsv(
    String projectCode,
    List<dynamic> panels,
    List<dynamic> inverters,
    List<dynamic> loggers,
  ) async {
    final rows = <String>['equipment_type,serial_number,panel_capacity_wp,make_and_type,quantity_used,scanned_at'];
    void addRows(String type, List<dynamic> list) {
      for (final raw in list) {
        final s = Map<String, dynamic>.from(raw as Map);
        String esc(dynamic v) => '"${(v ?? '').toString().replaceAll('"', '""')}"';
        rows.add([
          esc(s['equipment_type'] ?? type),
          esc(s['serial_number']),
          esc(s['panel_capacity_wp']),
          esc(s['make_and_type']),
          esc(s['quantity_used'] ?? 1),
          esc(s['scanned_at']),
        ].join(','));
      }
    }

    addRows('solar_panel', panels);
    addRows('solar_inverter', inverters);
    addRows('data_logger', loggers);
    final csv = rows.join('\n');
    await Clipboard.setData(ClipboardData(text: csv));

    try {
      final dir = await getApplicationDocumentsDirectory();
      final safeCode = projectCode.replaceAll(RegExp(r'[^A-Za-z0-9_-]'), '_');
      final file = File('${dir.path}${Platform.pathSeparator}${safeCode}_equipment_serials.csv');
      await file.writeAsString(csv);
      _showMsg('Serials CSV saved (${file.path.split(Platform.pathSeparator).last}) & copied!');
    } catch (_) {
      _showMsg('Serials CSV copied to clipboard for portal entry.');
    }
  }

  List<Widget> _buildSerialGroup({
    required String title,
    required List<dynamic> items,
    required String emptyMessage,
    bool showPanelFormat = false,
  }) {
    return [
      const SizedBox(height: 8),
      Text('$title (${items.length})', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5)),
      const SizedBox(height: 4),
      if (items.isEmpty)
        Card(
          child: Padding(
            padding: const EdgeInsets.all(10),
            child: Text(emptyMessage, style: TextStyle(fontSize: 12, color: Colors.grey[600])),
          ),
        )
      else
        ...items.map((raw) {
          final s = Map<String, dynamic>.from(raw as Map);
          final serial = (s['serial_number'] ?? '').toString();
          final photoUrl = s['equipment_photo_r2_url']?.toString();
          final hasPhoto = photoUrl != null && photoUrl.trim().isNotEmpty;
          final downloadUrl = (s['download_url'] ?? photoUrl)?.toString();
          final wp = s['panel_capacity_wp'];
          final make = (s['make_and_type'] ?? '').toString().trim();
          final qty = s['quantity_used'] ?? 1;
          final subtitleText = [
            if (wp != null) '$wp Wp',
            if (make.isNotEmpty) make,
          ].join(' • ');

          return Card(
            margin: const EdgeInsets.only(bottom: 6),
            child: ListTile(
              dense: true,
              leading: hasPhoto
                  ? LazyR2Image(url: photoUrl, width: 42, height: 42)
                  : const Icon(Icons.qr_code_2, color: Color(0xFF059669)),
              title: Text(
                showPanelFormat ? '$serial (Qty $qty)' : (make.isNotEmpty && !showPanelFormat ? '$serial ($make)' : serial),
                style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.bold, fontSize: 13),
              ),
              subtitle: subtitleText.isNotEmpty ? Text(subtitleText, style: const TextStyle(fontSize: 11.5)) : null,
              trailing: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  IconButton(
                    icon: const Icon(Icons.copy, size: 18),
                    tooltip: 'Copy Serial',
                    onPressed: serial.isEmpty ? null : () => _copySerial(serial, title),
                  ),
                  if (hasPhoto && downloadUrl != null && downloadUrl.isNotEmpty)
                    IconButton(
                      icon: const Icon(Icons.photo, size: 18),
                      tooltip: 'Open Photo',
                      onPressed: () => _openUrl(downloadUrl),
                    ),
                ],
              ),
              onTap: serial.isEmpty ? null : () => _copySerial(serial, title),
            ),
          );
        }),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final p = _project;
    final consumer = _asMap(p?['consumer_details']);
    final discrepancy = _asMap(p?['discrepancy']);
    final allRawSerials = List<dynamic>.from(p?['all_equipment_serials'] ?? []);
    final panelSerials = List<dynamic>.from(
      p?['panel_serials'] ?? allRawSerials.where((s) => s['equipment_type'] == 'solar_panel'),
    );
    final inverterSerials = List<dynamic>.from(
      p?['inverter_serials'] ?? allRawSerials.where((s) => s['equipment_type'] == 'solar_inverter'),
    );
    final dataLoggerSerials = List<dynamic>.from(
      p?['data_logger_serials'] ?? allRawSerials.where((s) => s['equipment_type'] == 'data_logger'),
    );
    final earthing = List<dynamic>.from(p?['earthing_pit_connection_photos'] ?? []);
    final cheques = _asMap(p?['security_cheques']);
    final salesFiles = _asMap(p?['sales_executive_files']);
    final docFiles = _asMap(p?['documentator_files']);
    final installerChecklist = p?['installer_checklist'] is Map
        ? Map<String, dynamic>.from(p!['installer_checklist'] as Map)
        : null;
    final compiledPdfUrl = docFiles['documentator_compiled_pdf_r2_url']?.toString();
    final hasUploadedPdf = compiledPdfUrl != null && compiledPdfUrl.isNotEmpty;
    final compiledFilename = docFiles['documentator_compiled_pdf_filename']?.toString() ??
        (hasUploadedPdf ? Uri.tryParse(compiledPdfUrl)?.pathSegments.lastOrNull : null) ??
        'compliance.pdf';

    final docSlots = parsePermissionStringList(_editPerms['kyc_slots']);
    final canReplaceDocs = docSlots.contains('documentator_compiled_pdf') || docSlots.contains('notary_document_pdf');

    return Scaffold(
      appBar: AppBar(
        title: Text('${p?['project_code'] ?? 'Project'} • Compliance Packet'),
        actions: [
          if (canReplaceDocs)
            IconButton(
              icon: const Icon(Icons.edit_document),
              tooltip: 'Replace Documents',
              onPressed: () async {
                final ok = await showReplaceDocumentsSheet(
                  context,
                  projectId: widget.projectId,
                  allowedSlots: docSlots,
                );
                if (ok) {
                  await _fetchDetail();
                }
              },
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : p == null
              ? const Center(child: Text('Project not found'))
              : ListView(
                  padding: const EdgeInsets.fromLTRB(14, 14, 14, 84),
                  children: [
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${p['project_code']} • ${consumer['consumer_name'] ?? ''}',
                              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                            ),
                            const SizedBox(height: 6),
                            Text('Phone: ${consumer['phone'] ?? '-'} | PIN: ${consumer['pincode'] ?? '-'}'),
                            if ((p['ca_number'] ?? consumer['ca_number'])?.toString().trim().isNotEmpty ?? false) ...[
                              const SizedBox(height: 4),
                              CaNumberBadge(
                                caNumber: (p['ca_number'] ?? consumer['ca_number'])?.toString(),
                                onCopied: _showMsg,
                              ),
                            ],
                            Text('Address: ${consumer['address'] ?? '-'}'),
                            Text('Capacity: ${consumer['capacity_kw'] ?? '-'} kW | Stage: ${p['current_stage'] ?? '-'}'),
                            Text(
                              'Assigned To: ${p['documentator']?['name'] ?? 'Pending Assignment'}',
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: p['documentator']?['name'] != null ? Colors.green[800] : Colors.amber[900],
                              ),
                            ),
                            if (context.watch<AuthProvider>().isSupervisor) ...[
                              const SizedBox(height: 8),
                              SizedBox(
                                width: double.infinity,
                                child: OutlinedButton.icon(
                                  onPressed: () async {
                                    final ok = await showSupervisorAssignMemberSheet(
                                      context,
                                      recordId: widget.projectId,
                                      recordLabel: p['project_code']?.toString() ?? 'Project',
                                      currentAssigneeId: (p['documentator_id'] as num?)?.toInt(),
                                    );
                                    if (ok && mounted) {
                                      await _fetchDetail();
                                    }
                                  },
                                  icon: const Icon(Icons.supervisor_account, size: 16),
                                  label: const Text('Assign / Reassign Member'),
                                ),
                              ),
                            ],
                            if (installerChecklist != null && installerChecklist['verified'] == true) ...[
                              const SizedBox(height: 10),
                              InstallerChecklistSignoffBadge(checklist: installerChecklist),
                            ],
                          ],
                        ),
                      ),
                    ),

                    if (discrepancy['has_mismatch'] == true)
                      Card(
                        color: Colors.red[50],
                        child: ListTile(
                          leading: const Icon(Icons.warning, color: Colors.red),
                          title: const Text('Consumer Mismatch Discrepancy PDF', style: TextStyle(fontWeight: FontWeight.bold)),
                          subtitle: Text('Mismatched: ${(discrepancy['mismatched_fields'] as List? ?? []).join(', ')}'),
                          trailing: IconButton(
                            icon: const Icon(Icons.open_in_new),
                            onPressed: () => _openUrl((discrepancy['download_url'] ?? discrepancy['discrepancy_pdf_r2_url'])?.toString()),
                          ),
                        ),
                      ),

                    const SizedBox(height: 10),
                    const Text('Security Cheque Images', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                    Card(
                      child: Column(
                        children: [
                          if (cheques['state_subsidy_security_cheque']?['photo_r2_url'] != null)
                            ListTile(
                              leading: LazyR2Image(
                                url: cheques['state_subsidy_security_cheque']?['photo_r2_url']?.toString(),
                                width: 46,
                                height: 46,
                              ),
                              title: const Text('State Subsidy Security Cheque'),
                              trailing: const Icon(Icons.open_in_new),
                              onTap: () => _openUrl(
                                (cheques['state_subsidy_security_cheque']?['download_url'] ??
                                        cheques['state_subsidy_security_cheque']?['photo_r2_url'])
                                    ?.toString(),
                              ),
                            ),
                          if (cheques['central_subsidy_security_cheque']?['photo_r2_url'] != null)
                            ListTile(
                              leading: LazyR2Image(
                                url: cheques['central_subsidy_security_cheque']?['photo_r2_url']?.toString(),
                                width: 46,
                                height: 46,
                              ),
                              title: const Text('Central Subsidy Security Cheque'),
                              trailing: const Icon(Icons.open_in_new),
                              onTap: () => _openUrl(
                                (cheques['central_subsidy_security_cheque']?['download_url'] ??
                                        cheques['central_subsidy_security_cheque']?['photo_r2_url'])
                                    ?.toString(),
                              ),
                            ),
                        ],
                      ),
                    ),

                    if ((p['wiring_video_r2_url'] ?? p['wiring_video']?['video_r2_url'])?.toString().trim().isNotEmpty ?? false) ...[
                      const SizedBox(height: 12),
                      WiringVideoProofCard(
                        videoUrl: (p['wiring_video_r2_url'] ?? p['wiring_video']?['video_r2_url'])?.toString(),
                        downloadUrl: (p['wiring_video_download_url'] ?? p['wiring_video']?['download_url'])?.toString(),
                        latitude: num.tryParse((p['wiring_video_lat'] ?? p['wiring_video']?['lat'])?.toString() ?? '')?.toDouble(),
                        longitude: num.tryParse((p['wiring_video_lng'] ?? p['wiring_video']?['lng'])?.toString() ?? '')?.toDouble(),
                        locationMapUrl: (p['wiring_video_location_map_url'] ?? p['wiring_video']?['location_map_url'])?.toString(),
                        capturedAt: (p['wiring_video_captured_at'] ?? p['wiring_video']?['captured_at'])?.toString(),
                      ),
                    ],

                    const SizedBox(height: 12),
                    Row(
                      children: [
                        const Expanded(
                          child: Text(
                            'Scanned Equipment Serials',
                            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15.5),
                          ),
                        ),
                        TextButton.icon(
                          onPressed: (panelSerials.isEmpty && inverterSerials.isEmpty && dataLoggerSerials.isEmpty)
                              ? null
                              : () => _copyAllSerials(
                                    (p['project_code'] ?? 'Project').toString(),
                                    panelSerials,
                                    inverterSerials,
                                    dataLoggerSerials,
                                  ),
                          icon: const Icon(Icons.copy_all, size: 16),
                          label: const Text('Copy All', style: TextStyle(fontSize: 12)),
                        ),
                        TextButton.icon(
                          onPressed: (panelSerials.isEmpty && inverterSerials.isEmpty && dataLoggerSerials.isEmpty)
                              ? null
                              : () => _downloadSerialsCsv(
                                    (p['project_code'] ?? 'Project').toString(),
                                    panelSerials,
                                    inverterSerials,
                                    dataLoggerSerials,
                                  ),
                          icon: const Icon(Icons.download, size: 16),
                          label: const Text('CSV', style: TextStyle(fontSize: 12)),
                        ),
                      ],
                    ),
                    ..._buildSerialGroup(
                      title: 'Solar Panel Serials',
                      items: panelSerials,
                      emptyMessage: 'No solar panel serials logged.',
                      showPanelFormat: true,
                    ),
                    ..._buildSerialGroup(
                      title: 'Inverter Serial No.',
                      items: inverterSerials,
                      emptyMessage: 'No solar inverter serial logged.',
                    ),
                    ..._buildSerialGroup(
                      title: 'Data Logger Serial No.',
                      items: dataLoggerSerials,
                      emptyMessage: 'No data logger serial logged.',
                    ),

                    const SizedBox(height: 8),
                    Text('Earthing Pit Connection Photos (${earthing.length})', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                    ...earthing.map((e) => Card(
                          child: ListTile(
                            leading: e['photo_r2_url'] != null
                                ? LazyR2Image(url: e['photo_r2_url']?.toString(), width: 44, height: 44)
                                : null,
                            title: Text(e['proof_code'].toString()),
                            trailing: const Icon(Icons.photo),
                            onTap: () => _openUrl((e['download_url'] ?? e['photo_r2_url'])?.toString()),
                          ),
                        )),

                    const SizedBox(height: 10),
                    const Text('Sales Executive KYC & Site Assessment Files', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: [
                        ...salesFiles.entries
                            .where((e) => e.key.endsWith('_r2_url') && e.value != null)
                            .map((e) => ActionChip(
                                  avatar: const Icon(Icons.download, size: 14),
                                  label: Text(e.key.replaceAll('_r2_url', ''), style: const TextStyle(fontSize: 11)),
                                  onPressed: () => _openUrl(e.value.toString()),
                                )),
                      ],
                    ),

                    const SizedBox(height: 16),
                    Card(
                      color: hasUploadedPdf ? Colors.green[50] : Colors.amber[50],
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16),
                        side: BorderSide(color: hasUploadedPdf ? Colors.green[300]! : Colors.amber[300]!),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                const Expanded(
                                  child: Text(
                                    'Dedicated Project PDF Upload & Gate',
                                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                                  ),
                                ),
                                Chip(
                                  backgroundColor: hasUploadedPdf ? Colors.green[100] : Colors.amber[100],
                                  label: Text(
                                    hasUploadedPdf ? 'PDF Saved' : 'PDF Required',
                                    style: TextStyle(
                                      fontSize: 11,
                                      fontWeight: FontWeight.bold,
                                      color: hasUploadedPdf ? Colors.green[900] : Colors.amber[900],
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              'Uploading for [${p['project_code']}] ${consumer['consumer_name'] ?? ''}',
                              style: const TextStyle(fontSize: 12, color: Colors.black54),
                            ),
                            if (hasUploadedPdf) ...[
                              const SizedBox(height: 10),
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                                decoration: BoxDecoration(
                                  color: Colors.white,
                                  borderRadius: BorderRadius.circular(12),
                                  border: Border.all(color: Colors.green[300]!),
                                ),
                                child: Row(
                                  children: [
                                    const Icon(Icons.picture_as_pdf, color: Color(0xFF059669)),
                                    const SizedBox(width: 8),
                                    Expanded(
                                      child: Text(
                                        compiledFilename,
                                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ),
                                    TextButton(
                                      onPressed: () => _openUrl((docFiles['compiled_download_url'] ?? compiledPdfUrl)?.toString()),
                                      child: const Text('Preview PDF'),
                                    ),
                                  ],
                                ),
                              ),
                            ],
                            const SizedBox(height: 12),
                            OutlinedButton.icon(
                              onPressed: (_uploading || _forwarding) ? null : _pickCompiledPdf,
                              icon: const Icon(Icons.picture_as_pdf),
                              label: Text(
                                _compiledPdfFile == null
                                    ? (hasUploadedPdf ? 'Replace Compiled Compliance PDF' : 'Select Compiled Compliance PDF *')
                                    : 'Selected: ${_compiledPdfFile!.uri.pathSegments.last}',
                              ),
                            ),
                            const SizedBox(height: 8),
                            OutlinedButton.icon(
                              onPressed: (_uploading || _forwarding) ? null : _pickNotaryFile,
                              icon: const Icon(Icons.attach_file),
                              label: Text(
                                _notaryFile == null
                                    ? 'Attach Notary Document (Optional)'
                                    : 'Notary: ${_notaryFile!.uri.pathSegments.last}',
                              ),
                            ),
                            const SizedBox(height: 10),
                            TextField(
                              controller: _remarksCtrl,
                              decoration: const InputDecoration(labelText: 'Compliance Remarks (Optional)'),
                            ),
                            const SizedBox(height: 12),
                            SizedBox(
                              height: 44,
                              child: OutlinedButton.icon(
                                onPressed: (_uploading || _forwarding) ? null : _uploadCompliancePdf,
                                icon: _uploading
                                    ? const SizedBox(
                                        width: 16,
                                        height: 16,
                                        child: CircularProgressIndicator(strokeWidth: 2),
                                      )
                                    : const Icon(Icons.cloud_upload),
                                label: Text(_uploading ? 'Uploading PDF...' : 'Upload & Save Compliance PDF'),
                              ),
                            ),
                            const SizedBox(height: 12),
                            if (!hasUploadedPdf)
                              Container(
                                padding: const EdgeInsets.all(10),
                                decoration: BoxDecoration(
                                  color: Colors.white70,
                                  borderRadius: BorderRadius.circular(10),
                                  border: Border.all(color: Colors.amber[300]!),
                                ),
                                child: const Text(
                                  'Upload and save the compliance PDF above to unlock the Submit & Forward to Subsidy Team button.',
                                  style: TextStyle(fontSize: 12, color: Colors.black87),
                                ),
                              )
                            else
                              SizedBox(
                                height: 48,
                                child: ElevatedButton.icon(
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: Theme.of(context).colorScheme.primary,
                                    foregroundColor: Colors.white,
                                  ),
                                  onPressed: (_forwarding || _uploading) ? null : _forwardToSubsidy,
                                  icon: _forwarding
                                      ? const SizedBox(
                                          width: 18,
                                          height: 18,
                                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                        )
                                      : const Icon(Icons.send),
                                  label: Text(
                                    _forwarding ? 'Forwarding...' : 'Submit & Forward to Subsidy Team',
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
    );
  }
}
