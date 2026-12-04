import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ca_number_badge.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import '../../core/widgets/supervisor_assign_control.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class SubsidyScreen extends StatefulWidget {
  final Future<List<dynamic>> Function()? fetchOverride;

  const SubsidyScreen({super.key, this.fetchOverride});

  @override
  State<SubsidyScreen> createState() => _SubsidyScreenState();
}

class _SubsidyScreenState extends State<SubsidyScreen> {
  static const Map<String, String> _statusLabels = {
    'not_processed': 'Not Processed',
    'pending': 'Pending',
    'in_progress': 'In Progress',
    'disbursed': 'Subsidy Disbursed',
    'subsidy_disbursed': 'Subsidy Disbursed',
    'subsidy_reimbursed': 'Subsidy Reimbursed',
    'received': 'Received',
  };

  static bool _isReimbursedOrDisbursed(String status) =>
      status == 'disbursed' || status == 'subsidy_disbursed' || status == 'subsidy_reimbursed';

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

  Future<void> _openUrl(String? raw) async {
    final resolved = ApiClient.resolveMediaUrl(raw);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  Future<void> _load() async {
    setState(() => _loading = true);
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
      final res = await _api.get('/subsidy/projects', query: {'per_page': 25, 'page': 1});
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
    if (_loadingMore || _page >= _lastPage || widget.fetchOverride != null) return;
    setState(() => _loadingMore = true);
    try {
      final nextPage = _page + 1;
      final res = await _api.get('/subsidy/projects', query: {'per_page': 25, 'page': nextPage});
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

  String _normalizeForDropdown(String? raw) {
    if (raw == 'subsidy_disbursed') return 'disbursed';
    if (raw == null || raw.isEmpty || !_statusLabels.containsKey(raw)) return 'not_processed';
    return raw;
  }

  Future<void> _updatePortal(Map<String, dynamic> project, String portalType) async {
    final sub = project['subsidy_and_collection'] as Map<String, dynamic>?;
    final currentStatus = _normalizeForDropdown(sub?['${portalType}_subsidy_status']?.toString());
    final statuses = <String>[
      'not_processed',
      'pending',
      'in_progress',
      'disbursed',
      'subsidy_reimbursed',
      if (currentStatus == 'received') 'received',
    ];

    String selected = currentStatus;
    final leadMap = project['lead'] is Map ? project['lead'] as Map : const {};
    final leadState = (leadMap['state'] ?? '').toString().trim().toLowerCase();
    final isUp = const {'up', 'u.p.', 'uttar pradesh'}.contains(leadState);
    final capKw = double.tryParse((leadMap['capacity_kw'] ?? '').toString()) ?? 3.0;
    final defaultCentralExpected = capKw <= 2
        ? (capKw * 30000).round()
        : (capKw < 3 ? (60000 + ((capKw - 2) * 18000)).round() : 78000);
    final defaultStateExpected = isUp
        ? (capKw * 15000).round().clamp(0, 30000)
        : (capKw * 26000).round().clamp(0, 78000);
    final defaultExpected = portalType == 'central' ? defaultCentralExpected : defaultStateExpected;
    final appNoCtrl = TextEditingController(text: (sub?['${portalType}_app_no'] ?? '').toString());
    final expectedCtrl = TextEditingController(
      text: (sub?['${portalType}_expected_amount'] ?? defaultExpected).toString(),
    );
    final disbursedCtrl = TextEditingController(
      text: ((sub?['${portalType}_disbursed_amount'] != null && num.tryParse(sub!['${portalType}_disbursed_amount'].toString()) != 0)
              ? sub['${portalType}_disbursed_amount']
              : (sub?['${portalType}_expected_amount'] ?? defaultExpected))
          .toString(),
    );

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: Text('Update ${portalType.toUpperCase()} Subsidy'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  initialValue: selected,
                  items: statuses
                      .map((st) => DropdownMenuItem(
                            value: st,
                            child: Text(_statusLabels[st] ?? st),
                          ))
                      .toList(),
                  onChanged: (v) => setS(() => selected = v!),
                  decoration: const InputDecoration(labelText: 'Subsidy Status'),
                ),
                const SizedBox(height: 10),
                TextField(controller: appNoCtrl, decoration: const InputDecoration(labelText: 'Application No')),
                const SizedBox(height: 10),
                TextField(
                  controller: expectedCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: 'Expected Amount (Rs.)'),
                ),
                if (_isReimbursedOrDisbursed(selected)) ...[
                  const SizedBox(height: 10),
                  TextField(
                    controller: disbursedCtrl,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(labelText: 'Reimbursed / Disbursed Amount (Rs.)'),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                final payload = <String, dynamic>{
                  '${portalType}_subsidy_status': selected,
                };
                if (appNoCtrl.text.trim().isNotEmpty) {
                  payload['${portalType}_app_no'] = appNoCtrl.text.trim();
                }
                if (expectedCtrl.text.trim().isNotEmpty) {
                  payload['${portalType}_expected_amount'] = double.tryParse(expectedCtrl.text) ?? 0;
                }
                if (_isReimbursedOrDisbursed(selected)) {
                  payload['${portalType}_disbursed_amount'] =
                      double.tryParse(disbursedCtrl.text) ?? double.tryParse(expectedCtrl.text) ?? 0;
                }

                try {
                  final res = await _api.patch('/subsidy/projects/${project['id']}/update-status', data: payload);
                  final data = _api.unwrapData(res);
                  final alerted = data['collection_alert_triggered'] == true;
                  _showMsg(alerted
                      ? 'Subsidy Reimbursed! Collection Team alerted with consumer details.'
                      : 'Subsidy status updated (stays in Subsidy queue).');
                  _load();
                } catch (e) {
                  _showMsg(ApiClient.extractErrorMessage(e));
                }
              },
              child: Text(selected == 'subsidy_reimbursed'
                  ? 'Mark Reimbursed & Alert Collection'
                  : (selected == 'disbursed' ? 'Mark Disbursed & Alert Collection' : 'Save Status')),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _markOverallReimbursed(Map<String, dynamic> project) async {
    final sub = project['subsidy_and_collection'] as Map<String, dynamic>?;
    final leadMap = project['lead'] is Map ? project['lead'] as Map : const {};
    final leadState = (leadMap['state'] ?? '').toString().trim().toLowerCase();
    final isUp = const {'up', 'u.p.', 'uttar pradesh'}.contains(leadState);
    final capKw = double.tryParse((leadMap['capacity_kw'] ?? '').toString()) ?? 3.0;
    final defaultCentralExp = capKw <= 2
        ? (capKw * 30000).round()
        : (capKw < 3 ? (60000 + ((capKw - 2) * 18000)).round() : 78000);
    final defaultStateExp = isUp
        ? (capKw * 15000).round().clamp(0, 30000)
        : (capKw * 26000).round().clamp(0, 78000);
    final centralExp = num.tryParse((sub?['central_expected_amount'] ?? '').toString()) ?? defaultCentralExp;
    final stateExp = num.tryParse((sub?['state_expected_amount'] ?? '').toString()) ?? defaultStateExp;
    final centralCtrl = TextEditingController(
      text: ((num.tryParse((sub?['central_disbursed_amount'] ?? '').toString()) ?? 0) > 0
              ? sub!['central_disbursed_amount']
              : centralExp)
          .toString(),
    );
    final stateCtrl = TextEditingController(
      text: ((num.tryParse((sub?['state_disbursed_amount'] ?? '').toString()) ?? 0) > 0
              ? sub!['state_disbursed_amount']
              : stateExp)
          .toString(),
    );

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Mark Subsidy Reimbursed — ${project['project_code']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text(
              'Transition project to Collection Team and notify them with Consumer Details, Site Location & Reimbursed Amount.',
              style: TextStyle(fontSize: 12),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: centralCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Central Reimbursed Amount (Rs.)'),
            ),
            const SizedBox(height: 8),
            TextField(
              controller: stateCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'State Reimbursed Amount (Rs.)'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
            onPressed: () async {
              Navigator.pop(ctx);
              final centralAmt = double.tryParse(centralCtrl.text.trim()) ?? centralExp.toDouble();
              final stateAmt = double.tryParse(stateCtrl.text.trim()) ?? stateExp.toDouble();
              try {
                final res = await _api.patch('/subsidy/projects/${project['id']}/update-status', data: {
                  'central_subsidy_status': 'subsidy_reimbursed',
                  'central_expected_amount': centralExp,
                  'central_disbursed_amount': centralAmt,
                  'state_subsidy_status': 'subsidy_reimbursed',
                  'state_expected_amount': stateExp,
                  'state_disbursed_amount': stateAmt,
                });
                final data = _api.unwrapData(res);
                final alerted = data['collection_alert_triggered'] == true;
                _showMsg(alerted
                    ? 'Subsidy Reimbursed! Collection Team notified with consumer details.'
                    : 'Subsidy status updated.');
                _load();
              } catch (e) {
                _showMsg(ApiClient.extractErrorMessage(e));
              }
            },
            child: const Text('Confirm Subsidy Reimbursed'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.subsidyTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView.builder(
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
                  final lead = p['lead'] as Map<String, dynamic>?;
                  final sub = p['subsidy_and_collection'] as Map<String, dynamic>?;
                  final kyc = p['kyc_documents'] as Map<String, dynamic>?;
                  final taggedPdf = p['tagged_compliance_pdf'] as Map<String, dynamic>?;
                  final proofs = List<dynamic>.from(p['installer_proofs'] ?? []);
                  final pdfUrl = (taggedPdf?['download_url'] ?? taggedPdf?['url'] ?? kyc?['documentator_compiled_pdf_r2_url'])?.toString();
                  final pdfLabel = taggedPdf?['label']?.toString() ??
                      '[${p['project_code']}] ${lead?['consumer_name'] ?? 'Consumer'} — Compliance Document.pdf';

                  final centralLabel = _statusLabels[sub?['central_subsidy_status']?.toString()] ?? 'Not Processed';
                  final stateLabel = _statusLabels[sub?['state_subsidy_status']?.toString()] ?? 'Not Processed';

                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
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
                                  '${p['project_code']} • ${lead?['consumer_name'] ?? ''}',
                                  style: const TextStyle(fontWeight: FontWeight.bold),
                                ),
                              ),
                              Chip(label: Text((p['current_stage'] ?? '').toString(), style: const TextStyle(fontSize: 11))),
                            ],
                          ),
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Chip(
                              visualDensity: VisualDensity.compact,
                              materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                              backgroundColor: p['subsidy_team']?['name'] != null ? Colors.green[50] : Colors.amber[50],
                              label: Text(
                                p['subsidy_team']?['name'] != null
                                    ? 'Assigned: ${p['subsidy_team']['name']}'
                                    : 'Pending Assignment',
                                style: TextStyle(
                                  fontSize: 10,
                                  fontWeight: FontWeight.bold,
                                  color: p['subsidy_team']?['name'] != null ? Colors.green[900] : Colors.amber[900],
                                ),
                              ),
                            ),
                          ),
                          if ((p['ca_number'] ?? lead?['ca_number'])?.toString().trim().isNotEmpty ?? false) ...[
                            const SizedBox(height: 6),
                            CaNumberBadge(
                              caNumber: (p['ca_number'] ?? lead?['ca_number'])?.toString(),
                              onCopied: _showMsg,
                            ),
                          ],
                          if (pdfUrl != null) ...[
                            const SizedBox(height: 8),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                              decoration: BoxDecoration(
                                color: Colors.amber[50],
                                borderRadius: BorderRadius.circular(10),
                                border: Border.all(color: Colors.amber[300]!),
                              ),
                              child: Row(
                                children: [
                                  const Icon(Icons.picture_as_pdf, color: Color(0xFFB45309), size: 20),
                                  const SizedBox(width: 8),
                                  Expanded(
                                    child: Text(
                                      pdfLabel,
                                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                                    ),
                                  ),
                                  TextButton(
                                    onPressed: () => _openUrl(pdfUrl),
                                    child: const Text('View / Download'),
                                  ),
                                ],
                              ),
                            ),
                          ],
                          if (proofs.isNotEmpty)
                            Padding(
                              padding: const EdgeInsets.only(top: 6),
                              child: Wrap(
                                spacing: 6,
                                runSpacing: 4,
                                children: [
                                  for (final pr in proofs) ...[
                                    ActionChip(
                                      label: Text(pr['proof_code'].toString(), style: const TextStyle(fontSize: 11)),
                                      onPressed: () => _openUrl(pr['photo_r2_url']?.toString()),
                                    ),
                                  ],
                                ],
                              ),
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
                                    currentAssigneeId: (p['subsidy_team_id'] as num?)?.toInt(),
                                  );
                                  if (ok && mounted) _load();
                                },
                                icon: const Icon(Icons.supervisor_account, size: 16),
                                label: const Text('Assign / Reassign Member'),
                              ),
                            ),
                            const SizedBox(height: 8),
                          ],
                          Row(
                            children: [
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: () => _updatePortal(p, 'central'),
                                  child: Text('Central: $centralLabel', style: const TextStyle(fontSize: 11), overflow: TextOverflow.ellipsis),
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: () => _updatePortal(p, 'state'),
                                  child: Text('State: $stateLabel', style: const TextStyle(fontSize: 11), overflow: TextOverflow.ellipsis),
                                ),
                              ),
                            ],
                          ),
                          if (p['current_stage'] == 'subsidy_processing') ...[
                            const SizedBox(height: 8),
                            SizedBox(
                              width: double.infinity,
                              child: ElevatedButton.icon(
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: Colors.green[700],
                                  foregroundColor: Colors.white,
                                ),
                                onPressed: () => _markOverallReimbursed(p),
                                icon: const Icon(Icons.notifications_active_outlined, size: 16),
                                label: const Text('Mark Subsidy Reimbursed & Notify Collection'),
                              ),
                            ),
                          ],
                          if (parsePermissionStringList(p['edit_permissions']?['subsidy_fields']).isNotEmpty) ...[
                            const SizedBox(height: 8),
                            Align(
                              alignment: Alignment.centerRight,
                              child: OutlinedButton.icon(
                                onPressed: () async {
                                  final allowed = parsePermissionStringList(p['edit_permissions']?['subsidy_fields']);
                                  final res = await showEditFormSheet(
                                    context,
                                    title: 'Edit Details (${p['project_code'] ?? ''})',
                                    fields: subsidyEditFields(sub ?? const {}, allowedFields: allowed),
                                    onSubmit: (vals) => FormEditApi.updateSubsidyDetails((p['id'] as num).toInt(), vals),
                                  );
                                  if (res != null) {
                                    _load();
                                  }
                                },
                                icon: const Icon(Icons.edit_outlined, size: 16),
                                label: const Text('Edit Details'),
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
    );
  }
}
