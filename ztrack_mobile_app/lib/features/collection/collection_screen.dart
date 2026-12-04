import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ca_number_badge.dart';
import '../../core/widgets/supervisor_assign_control.dart';
import '../../core/widgets/ztrack_scaffold.dart';

typedef CollectionScreen = CollectionQueueScreen;

class _CollectionProjectData {
  final int id;
  final String projectCode;
  final String consumerName;
  final String phone;
  final String state;
  final double capacityKw;
  final String fullAddress;
  final String pincode;
  final String caNumber;
  final String? locationLink;
  final String? compiledPdfUrl;
  final String currentStage;
  final bool isClosed;
  final String centralStatus;
  final String stateStatus;
  final num centralReimbursed;
  final num stateReimbursed;
  final num totalReimbursed;
  final num centralPending;
  final num statePending;
  final num totalPending;
  final num centralExpected;
  final num stateExpected;
  final num centralReceived;
  final num stateReceived;
  final String remarks;
  final int? collectionTeamId;
  final String? collectionTeamName;

  const _CollectionProjectData({
    required this.id,
    required this.projectCode,
    required this.consumerName,
    required this.phone,
    this.state = '',
    this.capacityKw = 3.0,
    required this.fullAddress,
    required this.pincode,
    required this.caNumber,
    required this.locationLink,
    required this.compiledPdfUrl,
    required this.currentStage,
    required this.isClosed,
    required this.centralStatus,
    required this.stateStatus,
    required this.centralReimbursed,
    required this.stateReimbursed,
    required this.totalReimbursed,
    required this.centralPending,
    required this.statePending,
    required this.totalPending,
    required this.centralExpected,
    required this.stateExpected,
    required this.centralReceived,
    required this.stateReceived,
    required this.remarks,
    this.collectionTeamId,
    this.collectionTeamName,
  });

  factory _CollectionProjectData.fromMap(Map<String, dynamic> p) {
    final lead = p['lead'] is Map ? Map<String, dynamic>.from(p['lead'] as Map) : const <String, dynamic>{};
    final sub = p['subsidy_and_collection'] is Map
        ? Map<String, dynamic>.from(p['subsidy_and_collection'] as Map)
        : const <String, dynamic>{};
    final summary = p['collection_alert_summary'] is Map
        ? Map<String, dynamic>.from(p['collection_alert_summary'] as Map)
        : const <String, dynamic>{};
    final assessment = p['site_assessment_form'] is Map
        ? Map<String, dynamic>.from(p['site_assessment_form'] as Map)
        : const <String, dynamic>{};
    final kyc = p['kyc_documents'] is Map
        ? Map<String, dynamic>.from(p['kyc_documents'] as Map)
        : const <String, dynamic>{};

    final rawPin = (summary['pincode'] ?? lead['pincode'] ?? '').toString().trim();
    final rawAddress = (summary['address'] ?? lead['address'] ?? '').toString().trim();
    final city = (lead['city'] ?? '').toString().trim();
    final state = (lead['state'] ?? '').toString().trim();

    String composedAddress = rawAddress;
    if (composedAddress.isEmpty || composedAddress == '-') {
      final parts = [
        if (city.isNotEmpty) city,
        if (state.isNotEmpty) state,
        if (rawPin.isNotEmpty) 'PIN $rawPin',
      ];
      composedAddress = parts.isNotEmpty ? parts.join(', ') : '-';
    } else if (rawPin.isNotEmpty && !composedAddress.contains(rawPin)) {
      composedAddress = '$composedAddress, PIN $rawPin';
    }

    final caNum = (summary['ca_number'] ?? p['ca_number'] ?? assessment['ca_number'] ?? lead['ca_number'] ?? '')
        .toString()
        .trim();
    final locLink = (summary['whatsapp_location_link'] ?? p['whatsapp_location_link'] ?? lead['whatsapp_location_link'])
        ?.toString()
        .trim();
    final pdfUrl = (p['compiled_pdf_download_url'] ?? kyc['documentator_compiled_pdf_r2_url'])?.toString().trim();

    num parseNum(dynamic val) => num.tryParse((val ?? '').toString()) ?? 0;

    final cReimbursed = parseNum(summary['central_reimbursed_amount'] ?? summary['central_disbursed_amount'] ?? sub['central_disbursed_amount']);
    final sReimbursed = parseNum(summary['state_reimbursed_amount'] ?? summary['state_disbursed_amount'] ?? sub['state_disbursed_amount']);
    final tReimbursed = parseNum(summary['total_reimbursed_amount'] ?? summary['total_disbursed_amount']);
    final cPending = parseNum(summary['central_pending_amount'] ?? sub['central_pending_amount']);
    final sPending = parseNum(summary['state_pending_amount'] ?? sub['state_pending_amount']);
    final tPending = parseNum(summary['total_pending_amount']);

    return _CollectionProjectData(
      id: (p['id'] as num?)?.toInt() ?? 0,
      projectCode: (p['project_code'] ?? summary['project_code'] ?? '').toString(),
      consumerName: (summary['consumer_name'] ?? lead['consumer_name'] ?? 'Consumer').toString(),
      phone: (summary['phone'] ?? lead['phone'] ?? '-').toString(),
      state: state,
      capacityKw: double.tryParse((summary['capacity_kw'] ?? lead['capacity_kw'] ?? '').toString()) ?? 3.0,
      fullAddress: composedAddress,
      pincode: rawPin,
      caNumber: caNum,
      locationLink: (locLink != null && locLink.isNotEmpty) ? locLink : null,
      compiledPdfUrl: (pdfUrl != null && pdfUrl.isNotEmpty) ? pdfUrl : null,
      currentStage: (p['current_stage'] ?? 'subsidy_collection').toString(),
      isClosed: p['current_stage'] == 'closed',
      centralStatus: (sub['central_subsidy_status'] ?? summary['central_subsidy_status'] ?? 'not_processed').toString(),
      stateStatus: (sub['state_subsidy_status'] ?? summary['state_subsidy_status'] ?? 'not_processed').toString(),
      centralReimbursed: cReimbursed,
      stateReimbursed: sReimbursed,
      totalReimbursed: tReimbursed > 0 ? tReimbursed : (cReimbursed + sReimbursed),
      centralPending: cPending,
      statePending: sPending,
      totalPending: tPending > 0 ? tPending : (cPending + sPending),
      centralExpected: parseNum(sub['central_expected_amount']),
      stateExpected: parseNum(sub['state_expected_amount']),
      centralReceived: parseNum(sub['central_received_amount']),
      stateReceived: parseNum(sub['state_received_amount']),
      remarks: (sub['collection_remarks'] ?? '').toString().trim(),
      collectionTeamId: (p['collection_team_id'] as num?)?.toInt(),
      collectionTeamName: (p['collection_team'] is Map) ? p['collection_team']['name']?.toString() : null,
    );
  }
}

Future<void> _callConsumerPhone(String phone) async {
  final clean = phone.trim();
  if (clean.isEmpty || clean == '-') return;
  await launchUrl(Uri(scheme: 'tel', path: clean));
}

Future<void> _openSiteLocationUrl(String? raw) async {
  final resolved = ApiClient.resolveExternalUrl(raw);
  if (resolved == null) return;
  final uri = Uri.tryParse(resolved);
  if (uri != null) {
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

Future<void> _openExternalMediaUrl(String? raw) async {
  final resolved = ApiClient.resolveMediaUrl(raw);
  if (resolved == null) return;
  final uri = Uri.tryParse(resolved);
  if (uri != null) {
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

Future<bool> _showCollectionReconcileDialog(
  BuildContext context,
  _CollectionProjectData item, {
  Future<void> Function(int projectId, Map<String, dynamic> payload)? reconcileOverride,
}) async {
  final stateNorm = item.state.trim().toLowerCase();
  final isUp = const {'up', 'u.p.', 'uttar pradesh'}.contains(stateNorm) && !item.fullAddress.toLowerCase().contains('delhi');
  final capKw = item.capacityKw > 0 ? item.capacityKw : 3.0;
  final defaultCentral = capKw <= 2
      ? (capKw * 30000).round()
      : (capKw < 3 ? (60000 + ((capKw - 2) * 18000)).round() : 78000);
  final defaultState = isUp
      ? (capKw * 15000).round().clamp(0, 30000)
      : (capKw * 26000).round().clamp(0, 78000);
  final centralDefault = item.centralReimbursed > 0 ? item.centralReimbursed : (item.centralExpected > 0 ? item.centralExpected : defaultCentral);
  final stateDefault = item.stateReimbursed > 0 ? item.stateReimbursed : (item.stateExpected > 0 ? item.stateExpected : defaultState);

  final centralCtrl = TextEditingController(text: centralDefault.toString());
  final stateCtrl = TextEditingController(text: stateDefault.toString());
  final remarksCtrl = TextEditingController(text: item.remarks);

  bool submitting = false;
  String? errorMsg;
  bool completed = false;

  await showDialog<void>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setS) => AlertDialog(
        title: Text('Close Project — ${item.projectCode}'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Confirm full subsidy collection received from ${item.consumerName} and close this project.',
                style: TextStyle(fontSize: 12, color: Colors.grey[700]),
              ),
              if (errorMsg != null && errorMsg!.isNotEmpty) ...[
                const SizedBox(height: 8),
                Text(errorMsg!, style: const TextStyle(color: Colors.red, fontSize: 12)),
              ],
              const SizedBox(height: 10),
              TextField(
                controller: centralCtrl,
                enabled: !submitting,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(labelText: 'Central Received Amount (Rs.)'),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: stateCtrl,
                enabled: !submitting,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(labelText: 'State Received Amount (Rs.)'),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: remarksCtrl,
                enabled: !submitting,
                maxLines: 2,
                decoration: const InputDecoration(labelText: 'Collection Remarks'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: submitting ? null : () => Navigator.pop(ctx),
            child: const Text('Cancel'),
          ),
          ElevatedButton.icon(
            style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
            onPressed: submitting
                ? null
                : () async {
                    final payload = <String, dynamic>{
                      'central_subsidy_status': 'received',
                      'state_subsidy_status': 'received',
                      'central_received_amount': double.tryParse(centralCtrl.text.trim()) ?? 0,
                      'state_received_amount': double.tryParse(stateCtrl.text.trim()) ?? 0,
                      if (remarksCtrl.text.trim().isNotEmpty) 'collection_remarks': remarksCtrl.text.trim(),
                    };
                    setS(() {
                      submitting = true;
                      errorMsg = null;
                    });
                    try {
                      if (reconcileOverride != null) {
                        await reconcileOverride(item.id, payload);
                      } else {
                        await ApiClient.instance.patch('/collection/projects/${item.id}/reconcile', data: payload);
                      }
                      completed = true;
                      if (ctx.mounted) Navigator.pop(ctx);
                    } catch (e) {
                      if (ctx.mounted) {
                        setS(() {
                          submitting = false;
                          errorMsg = ApiClient.extractErrorMessage(e);
                        });
                      }
                    }
                  },
            icon: submitting
                ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                : const Icon(Icons.task_alt, size: 16),
            label: Text(submitting ? 'Closing...' : 'Confirm & Close Project'),
          ),
        ],
      ),
    ),
  );

  return completed;
}

class CollectionQueueScreen extends StatefulWidget {
  final Future<List<dynamic>> Function()? fetchOverride;
  final Future<void> Function(int projectId, Map<String, dynamic> payload)? reconcileOverride;

  const CollectionQueueScreen({
    super.key,
    this.fetchOverride,
    this.reconcileOverride,
  });

  @override
  State<CollectionQueueScreen> createState() => _CollectionQueueScreenState();
}

class _CollectionQueueScreenState extends State<CollectionQueueScreen> {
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
      final res = await _api.get('/collection/projects', query: {'per_page': 25, 'page': 1});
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
      final res = await _api.get('/collection/projects', query: {'per_page': 25, 'page': nextPage});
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

  Future<void> _openDetail(Map<String, dynamic> rawProject) async {
    final changed = await AppRoutes.pushNamed<bool>(
      context,
      AppRoutes.collectionDetail,
      arguments: CollectionDetailArgs(
        project: rawProject,
        reconcileOverride: widget.reconcileOverride,
      ),
      fallbackBuilder: (_) => CollectionDetailScreen(
        project: rawProject,
        reconcileOverride: widget.reconcileOverride,
      ),
    );
    if (changed == true && widget.fetchOverride == null) {
      _load();
    }
  }

  Future<void> _reconcile(_CollectionProjectData item) async {
    final closed = await _showCollectionReconcileDialog(
      context,
      item,
      reconcileOverride: widget.reconcileOverride,
    );
    if (closed) {
      _showMsg('Collection completed & project ${item.projectCode} closed!');
      if (widget.fetchOverride == null) {
        _load();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);
    final canViewLocationLink = auth.canViewConsumerLocationLink;

    return ZtrackScaffold(
      title: s.collectionTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: _projects.isEmpty
                  ? ListView(
                      padding: const EdgeInsets.all(24),
                      children: [
                        const SizedBox(height: 60),
                        Icon(Icons.payments_outlined, size: 48, color: Colors.grey[400]),
                        const SizedBox(height: 12),
                        Text(
                          'No subsidy reimbursed projects awaiting collection right now.',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Colors.grey[600], fontSize: 14),
                        ),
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
                        final raw = Map<String, dynamic>.from(_projects[i] as Map);
                        final item = _CollectionProjectData.fromMap(raw);

                        return Card(
                          margin: const EdgeInsets.only(bottom: 12),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(16),
                            side: BorderSide(color: item.isClosed ? Colors.grey[300]! : Colors.green[400]!),
                          ),
                          child: InkWell(
                            borderRadius: BorderRadius.circular(16),
                            onTap: () => _openDetail(raw),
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
                                          '${item.projectCode} • ${item.consumerName}',
                                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                        ),
                                      ),
                                      Chip(
                                        backgroundColor: item.isClosed ? Colors.grey[200] : Colors.green[100],
                                        label: Text(
                                          item.isClosed ? 'CLOSED' : 'SUBSIDY REIMBURSED',
                                          style: TextStyle(
                                            fontSize: 10,
                                            fontWeight: FontWeight.bold,
                                            color: item.isClosed ? Colors.black87 : Colors.green[900],
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                  Padding(
                                    padding: const EdgeInsets.only(top: 4),
                                    child: Chip(
                                      visualDensity: VisualDensity.compact,
                                      materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                      backgroundColor: item.collectionTeamName != null ? Colors.green[50] : Colors.amber[50],
                                      label: Text(
                                        item.collectionTeamName != null
                                            ? 'Assigned: ${item.collectionTeamName}'
                                            : 'Pending Assignment',
                                        style: TextStyle(
                                          fontSize: 10,
                                          fontWeight: FontWeight.bold,
                                          color: item.collectionTeamName != null ? Colors.green[900] : Colors.amber[900],
                                        ),
                                      ),
                                    ),
                                  ),
                                  if (item.caNumber.isNotEmpty) ...[
                                    const SizedBox(height: 4),
                                    CaNumberBadge(caNumber: item.caNumber, onCopied: _showMsg),
                                  ],
                                  const SizedBox(height: 8),
                                  Text(
                                    'Address: ${item.fullAddress}',
                                    style: TextStyle(fontSize: 12, color: Colors.grey[800]),
                                  ),
                                  const SizedBox(height: 10),
                                  Wrap(
                                    spacing: 8,
                                    runSpacing: 8,
                                    children: [
                                      OutlinedButton.icon(
                                        onPressed: () => _callConsumerPhone(item.phone),
                                        icon: const Icon(Icons.call, size: 16, color: Colors.blue),
                                        label: Text(item.phone, style: const TextStyle(fontWeight: FontWeight.bold)),
                                      ),
                                      if (canViewLocationLink && item.locationLink != null)
                                        ElevatedButton.icon(
                                          style: ElevatedButton.styleFrom(
                                            backgroundColor: Colors.blue[700],
                                            foregroundColor: Colors.white,
                                          ),
                                          onPressed: () => _openSiteLocationUrl(item.locationLink),
                                          icon: const Icon(Icons.location_on, size: 16),
                                          label: Text(s.openSiteLocation),
                                        ),
                                      TextButton.icon(
                                        onPressed: () => _openDetail(raw),
                                        icon: const Icon(Icons.open_in_new, size: 16),
                                        label: const Text('Details'),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 10),
                                  Container(
                                    width: double.infinity,
                                    padding: const EdgeInsets.all(10),
                                    decoration: BoxDecoration(
                                      color: Colors.green[50],
                                      borderRadius: BorderRadius.circular(10),
                                      border: Border.all(color: Colors.green[200]!),
                                    ),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          'Reimbursed Subsidy Amount: Rs. ${item.totalReimbursed}',
                                          style: TextStyle(fontWeight: FontWeight.bold, color: Colors.green[900]),
                                        ),
                                        Text(
                                          'Central Reimbursed: Rs. ${item.centralReimbursed} | State Reimbursed: Rs. ${item.stateReimbursed}',
                                          style: const TextStyle(fontSize: 11),
                                        ),
                                        Text(
                                          'Pending — Central: Rs. ${item.centralPending} | State: Rs. ${item.statePending}',
                                          style: TextStyle(fontSize: 11, color: Colors.grey[700]),
                                        ),
                                      ],
                                    ),
                                  ),
                                  if (context.read<AuthProvider>().isSupervisor) ...[
                                    const SizedBox(height: 8),
                                    SizedBox(
                                      width: double.infinity,
                                      child: OutlinedButton.icon(
                                        onPressed: () async {
                                          final ok = await showSupervisorAssignMemberSheet(
                                            context,
                                            recordId: item.id,
                                            recordLabel: item.projectCode,
                                            currentAssigneeId: (raw['collection_team_id'] as num?)?.toInt(),
                                          );
                                          if (ok && mounted) _load();
                                        },
                                        icon: const Icon(Icons.supervisor_account, size: 16),
                                        label: const Text('Assign / Reassign Member'),
                                      ),
                                    ),
                                  ],
                                  if (!item.isClosed) ...[
                                    const SizedBox(height: 10),
                                    SizedBox(
                                      width: double.infinity,
                                      child: ElevatedButton.icon(
                                        style: ElevatedButton.styleFrom(
                                          backgroundColor: Colors.green[700],
                                          foregroundColor: Colors.white,
                                        ),
                                        onPressed: () => _reconcile(item),
                                        icon: const Icon(Icons.task_alt),
                                        label: const Text('Mark Collection Completed & Close Project'),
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

class CollectionDetailScreen extends StatefulWidget {
  final Map<String, dynamic> project;
  final Future<void> Function(int projectId, Map<String, dynamic> payload)? reconcileOverride;

  const CollectionDetailScreen({
    super.key,
    required this.project,
    this.reconcileOverride,
  });

  @override
  State<CollectionDetailScreen> createState() => _CollectionDetailScreenState();
}

class _CollectionDetailScreenState extends State<CollectionDetailScreen> {
  late _CollectionProjectData _item;
  bool _changed = false;

  @override
  void initState() {
    super.initState();
    _item = _CollectionProjectData.fromMap(widget.project);
  }

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _handleReconcile() async {
    final closed = await _showCollectionReconcileDialog(
      context,
      _item,
      reconcileOverride: widget.reconcileOverride,
    );
    if (closed && mounted) {
      _changed = true;
      _showMsg('Collection completed & project ${_item.projectCode} closed!');
      Navigator.pop(context, true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);
    final canViewLocationLink = auth.canViewConsumerLocationLink;

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Navigator.pop(context, _changed);
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text('${_item.projectCode} — Collection Detail'),
          leading: IconButton(
            icon: const Icon(Icons.arrow_back),
            onPressed: () => Navigator.pop(context, _changed),
          ),
        ),
        body: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Card(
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
                            _item.consumerName,
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
                          ),
                        ),
                        Chip(
                          backgroundColor: _item.isClosed ? Colors.grey[200] : Colors.green[100],
                          label: Text(
                            _item.isClosed ? 'CLOSED' : 'SUBSIDY REIMBURSED',
                            style: TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.bold,
                              color: _item.isClosed ? Colors.black87 : Colors.green[900],
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text('Project Code: ${_item.projectCode}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                    const SizedBox(height: 4),
                    Text(
                      'Assigned To: ${_item.collectionTeamName ?? 'Pending Assignment'}',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: _item.collectionTeamName != null ? Colors.green[800] : Colors.amber[900],
                      ),
                    ),
                    if (auth.isSupervisor) ...[
                      const SizedBox(height: 8),
                      SizedBox(
                        width: double.infinity,
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final ok = await showSupervisorAssignMemberSheet(
                              context,
                              recordId: _item.id,
                              recordLabel: _item.projectCode,
                              currentAssigneeId: _item.collectionTeamId,
                            );
                            if (ok && mounted) {
                              _changed = true;
                              _showMsg('Collection team member assigned.');
                              if (context.mounted) {
                                Navigator.pop(context, true);
                              }
                            }
                          },
                          icon: const Icon(Icons.supervisor_account, size: 16),
                          label: const Text('Assign / Reassign Member'),
                        ),
                      ),
                    ],
                    if (_item.caNumber.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      CaNumberBadge(caNumber: _item.caNumber, onCopied: _showMsg),
                    ],
                    const SizedBox(height: 10),
                    Text('Full Address: ${_item.fullAddress}', style: TextStyle(fontSize: 13, color: Colors.grey[800])),
                    if (_item.pincode.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text('Pincode: ${_item.pincode}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                    ],
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF0F172A), foregroundColor: Colors.white),
                            onPressed: () => _callConsumerPhone(_item.phone),
                            icon: const Icon(Icons.call, size: 18),
                            label: Text('Call ${_item.phone}', overflow: TextOverflow.ellipsis),
                          ),
                        ),
                        if (canViewLocationLink && _item.locationLink != null) ...[
                          const SizedBox(width: 8),
                          Expanded(
                            child: ElevatedButton.icon(
                              style: ElevatedButton.styleFrom(backgroundColor: Colors.blue[700], foregroundColor: Colors.white),
                              onPressed: () => _openSiteLocationUrl(_item.locationLink),
                              icon: const Icon(Icons.location_on, size: 18),
                              label: Text(s.openSiteLocation, overflow: TextOverflow.ellipsis),
                            ),
                          ),
                        ],
                      ],
                    ),
                    if (_item.compiledPdfUrl != null) ...[
                      const SizedBox(height: 8),
                      SizedBox(
                        width: double.infinity,
                        child: OutlinedButton.icon(
                          onPressed: () => _openExternalMediaUrl(_item.compiledPdfUrl),
                          icon: const Icon(Icons.picture_as_pdf, size: 18),
                          label: const Text('View Compliance Document (PDF)'),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            Card(
              color: Colors.green[50],
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Reimbursed Subsidy Breakdown',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Colors.green[900]),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Total Reimbursed: Rs. ${_item.totalReimbursed}',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                    ),
                    Text(
                      'Total Pending: Rs. ${_item.totalPending}',
                      style: TextStyle(fontSize: 13, color: Colors.grey[800]),
                    ),
                    const Divider(height: 18),
                    Text(
                      'Central Subsidy (${_item.centralStatus}): Reimbursed Rs. ${_item.centralReimbursed} | Expected Rs. ${_item.centralExpected} | Pending Rs. ${_item.centralPending}',
                      style: const TextStyle(fontSize: 12),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'State Subsidy (${_item.stateStatus}): Reimbursed Rs. ${_item.stateReimbursed} | Expected Rs. ${_item.stateExpected} | Pending Rs. ${_item.statePending}',
                      style: const TextStyle(fontSize: 12),
                    ),
                    if (_item.remarks.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text('Remarks: ${_item.remarks}', style: TextStyle(fontSize: 12, color: Colors.grey[800])),
                    ],
                  ],
                ),
              ),
            ),
            if (!_item.isClosed) ...[
              const SizedBox(height: 16),
              SizedBox(
                height: 48,
                child: ElevatedButton.icon(
                  style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                  onPressed: _handleReconcile,
                  icon: const Icon(Icons.task_alt),
                  label: const Text('Mark Collection Completed & Close Project', style: TextStyle(fontWeight: FontWeight.bold)),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
