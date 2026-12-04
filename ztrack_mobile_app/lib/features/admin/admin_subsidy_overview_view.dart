import 'package:flutter/material.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/widgets/ca_number_badge.dart';
import '../collection/collection_screen.dart';
import 'admin_models.dart';

class AdminSubsidyOverviewView extends StatefulWidget {
  const AdminSubsidyOverviewView({super.key});

  @override
  State<AdminSubsidyOverviewView> createState() => _AdminSubsidyOverviewViewState();
}

class _AdminSubsidyOverviewViewState extends State<AdminSubsidyOverviewView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();

  List<dynamic> _projects = [];
  String _stageFilter = '';
  String _centralStatusFilter = '';
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Map<String, dynamic> _buildQuery(int page) {
    final q = <String, dynamic>{'per_page': 25, 'page': page};
    if (_stageFilter.isNotEmpty) q['current_stage'] = _stageFilter;
    if (_centralStatusFilter.isNotEmpty) q['central_subsidy_status'] = _centralStatusFilter;
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    return q;
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/admin/subsidies', query: _buildQuery(1));
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      if (!mounted) return;
      setState(() {
        _projects = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag?['total'] as num?)?.toInt() ?? _projects.length;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage) return;
    setState(() => _loadingMore = true);
    try {
      final next = _page + 1;
      final res = await _api.get('/admin/subsidies', query: _buildQuery(next));
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _projects.map((p) => p['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _projects.add(item);
        }
        _page = (pag?['current_page'] as num?)?.toInt() ?? next;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? _lastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _openEditSubsidyDialog(Map<String, dynamic> project) async {
    final sub = (project['subsidy_and_collection'] as Map?) ?? const {};
    String cStatus = normalizeSubsidyStatus(sub['central_subsidy_status']?.toString());
    String sStatus = normalizeSubsidyStatus(sub['state_subsidy_status']?.toString());
    String cPortal = sub['central_portal_stage']?.toString() ?? 'not_started';
    String sPortal = sub['state_portal_stage']?.toString() ?? 'not_started';
    if (!kPortalStageOptions.any((o) => o['key'] == cPortal)) cPortal = 'not_started';
    if (!kPortalStageOptions.any((o) => o['key'] == sPortal)) sPortal = 'not_started';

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
    final cAppCtrl = TextEditingController(text: sub['central_app_no']?.toString() ?? '');
    final cExpCtrl = TextEditingController(text: (sub['central_expected_amount'] ?? defaultCentralExp).toString());
    final cRecCtrl = TextEditingController(text: (sub['central_received_amount'] ?? 0).toString());
    final sAppCtrl = TextEditingController(text: sub['state_app_no']?.toString() ?? '');
    final sExpCtrl = TextEditingController(text: (sub['state_expected_amount'] ?? defaultStateExp).toString());
    final sRecCtrl = TextEditingController(text: (sub['state_received_amount'] ?? 0).toString());
    final remCtrl = TextEditingController(text: sub['collection_remarks']?.toString() ?? '');

    bool triggerWorkflowAlert = true;
    bool saving = false;

    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => Padding(
          padding: EdgeInsets.only(left: 16, right: 16, top: 16, bottom: MediaQuery.of(ctx).viewInsets.bottom + 16),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(
                      child: Text(
                        'Edit Subsidies • ${project['project_code']}',
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                    ),
                    IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
                  ],
                ),
                Text(project['lead']?['consumer_name']?.toString() ?? '', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                const SizedBox(height: 10),

                const Text('Central PM Surya Ghar Subsidy', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                const SizedBox(height: 6),
                TextField(controller: cAppCtrl, decoration: const InputDecoration(labelText: 'Central Application No')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: cStatus,
                        decoration: const InputDecoration(labelText: 'Central Status'),
                        items: kSubsidyStatusOptions.map((o) => DropdownMenuItem(value: o['key'], child: Text(o['label']!))).toList(),
                        onChanged: (v) => setS(() => cStatus = v ?? cStatus),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: cPortal,
                        decoration: const InputDecoration(labelText: 'Portal Stage'),
                        items: kPortalStageOptions.map((o) => DropdownMenuItem(value: o['key'], child: Text(o['label']!))).toList(),
                        onChanged: (v) => setS(() => cPortal = v ?? cPortal),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: cExpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Central Expected (Rs.)'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: cRecCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Central Received (Rs.)'))),
                  ],
                ),

                const SizedBox(height: 14),
                const Text('State Subsidy', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                const SizedBox(height: 6),
                TextField(controller: sAppCtrl, decoration: const InputDecoration(labelText: 'State Application No')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: sStatus,
                        decoration: const InputDecoration(labelText: 'State Status'),
                        items: kSubsidyStatusOptions.map((o) => DropdownMenuItem(value: o['key'], child: Text(o['label']!))).toList(),
                        onChanged: (v) => setS(() => sStatus = v ?? sStatus),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: sPortal,
                        decoration: const InputDecoration(labelText: 'Portal Stage'),
                        items: kPortalStageOptions.map((o) => DropdownMenuItem(value: o['key'], child: Text(o['label']!))).toList(),
                        onChanged: (v) => setS(() => sPortal = v ?? sPortal),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: sExpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'State Expected (Rs.)'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: sRecCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'State Received (Rs.)'))),
                  ],
                ),

                const SizedBox(height: 10),
                TextField(controller: remCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Collection Remarks')),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Trigger Collection Team Alert when Disbursed', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                  subtitle: const Text('Off = Direct Admin override without changing project stage', style: TextStyle(fontSize: 11)),
                  value: triggerWorkflowAlert,
                  onChanged: (v) => setS(() => triggerWorkflowAlert = v),
                ),
                const SizedBox(height: 8),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: saving
                        ? null
                        : () async {
                            setS(() => saving = true);
                            try {
                              final cExp = double.tryParse(cExpCtrl.text.trim()) ?? 0;
                              final cRec = double.tryParse(cRecCtrl.text.trim()) ?? 0;
                              final sExp = double.tryParse(sExpCtrl.text.trim()) ?? 0;
                              final sRec = double.tryParse(sRecCtrl.text.trim()) ?? 0;

                              bool alertTriggered = false;
                              if (triggerWorkflowAlert) {
                                final res = await _api.patch('/subsidy/projects/${project['id']}/update-status', data: {
                                  'central_app_no': cAppCtrl.text.trim().isEmpty ? null : cAppCtrl.text.trim(),
                                  'central_subsidy_status': cStatus,
                                  'central_portal_stage': cPortal,
                                  'central_expected_amount': cExp,
                                  'central_received_amount': cRec,
                                  if (cStatus == 'disbursed' || cStatus == 'subsidy_reimbursed') 'central_disbursed_amount': cExp,
                                  'state_app_no': sAppCtrl.text.trim().isEmpty ? null : sAppCtrl.text.trim(),
                                  'state_subsidy_status': sStatus,
                                  'state_portal_stage': sPortal,
                                  'state_expected_amount': sExp,
                                  'state_received_amount': sRec,
                                  if (sStatus == 'disbursed' || sStatus == 'subsidy_reimbursed') 'state_disbursed_amount': sExp,
                                  'collection_remarks': remCtrl.text.trim().isEmpty ? null : remCtrl.text.trim(),
                                });
                                alertTriggered = _api.unwrapData(res)['collection_alert_triggered'] == true;
                              } else {
                                await _api.put('/admin/projects/${project['id']}', data: {
                                  'central_app_no': cAppCtrl.text.trim().isEmpty ? null : cAppCtrl.text.trim(),
                                  'central_subsidy_status': cStatus,
                                  'central_portal_stage': cPortal,
                                  'central_expected_amount': cExp,
                                  'central_received_amount': cRec,
                                  'state_app_no': sAppCtrl.text.trim().isEmpty ? null : sAppCtrl.text.trim(),
                                  'state_subsidy_status': sStatus,
                                  'state_portal_stage': sPortal,
                                  'state_expected_amount': sExp,
                                  'state_received_amount': sRec,
                                  'collection_remarks': remCtrl.text.trim().isEmpty ? null : remCtrl.text.trim(),
                                });
                              }

                              if (ctx.mounted) Navigator.pop(ctx);
                              if (mounted) {
                                showAdminSnack(
                                  context,
                                  alertTriggered
                                      ? 'Subsidy Disbursed — Collection Team alerted!'
                                      : 'Subsidy details updated.',
                                );
                              }
                              _load();
                            } catch (e) {
                              setS(() => saving = false);
                              if (ctx.mounted) showAdminSnack(ctx, ApiClient.extractErrorMessage(e), isError: true);
                            }
                          },
                    icon: const Icon(Icons.save),
                    label: Text(saving ? 'Saving...' : 'Save Subsidy Details'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  double _sumField(String key) {
    double sum = 0;
    for (final raw in _projects) {
      final sub = (raw as Map)['subsidy_and_collection'] as Map?;
      final val = double.tryParse((sub?[key] ?? 0).toString()) ?? 0;
      sum += val;
    }
    return sum;
  }

  @override
  Widget build(BuildContext context) {
    final totalExpected = _sumField('central_expected_amount') + _sumField('state_expected_amount');
    final totalReceived = _sumField('central_received_amount') + _sumField('state_received_amount');
    final totalPending = _sumField('central_pending_amount') + _sumField('state_pending_amount');

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _searchCtrl,
                  decoration: const InputDecoration(
                    hintText: 'Search project, consumer, app no...',
                    prefixIcon: Icon(Icons.search, size: 20),
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _load, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
          child: Row(
            children: [
              for (final opt in const [
                ('', 'All Stages'),
                ('subsidy_processing', 'Subsidy Processing'),
                ('subsidy_collection', 'Collection Alert Active'),
                ('closed', 'Closed'),
              ])
                Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: ChoiceChip(
                    label: Text(opt.$2, style: const TextStyle(fontSize: 12)),
                    selected: _stageFilter == opt.$1,
                    onSelected: (_) {
                      setState(() => _stageFilter = opt.$1);
                      _load();
                    },
                  ),
                ),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
          child: Row(
            children: [
              Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: const Text('All Central Statuses', style: TextStyle(fontSize: 11)),
                  selected: _centralStatusFilter.isEmpty,
                  onSelected: (_) {
                    setState(() => _centralStatusFilter = '');
                    _load();
                  },
                ),
              ),
              ...kSubsidyStatusOptions.map((st) => Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: ChoiceChip(
                      label: Text('Central: ${st['label']}', style: const TextStyle(fontSize: 11)),
                      selected: _centralStatusFilter == st['key'],
                      onSelected: (_) {
                        setState(() => _centralStatusFilter = st['key']!);
                        _load();
                      },
                    ),
                  )),
            ],
          ),
        ),
        if (_projects.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 4, 12, 4),
            child: Card(
              color: const Color(0xFF0F172A),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    _summaryCol('Expected', 'Rs. ${totalExpected.toStringAsFixed(0)}', Colors.white),
                    _summaryCol('Received', 'Rs. ${totalReceived.toStringAsFixed(0)}', const Color(0xFF34D399)),
                    _summaryCol('Pending', 'Rs. ${totalPending.toStringAsFixed(0)}', const Color(0xFFFCD34D)),
                  ],
                ),
              ),
            ),
          ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _projects.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.account_balance_outlined, message: 'No subsidy projects match these filters.')])
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _projects.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _projects.length) {
                              return AdminPaginationFooter(
                                currentPage: _page,
                                lastPage: _lastPage,
                                total: _total,
                                loadingMore: _loadingMore,
                                onLoadMore: _loadMore,
                              );
                            }
                            final p = Map<String, dynamic>.from(_projects[i] as Map);
                            final lead = (p['lead'] as Map?) ?? const {};
                            final sub = (p['subsidy_and_collection'] as Map?) ?? const {};
                            final stage = (p['current_stage'] ?? '').toString();
                            final isCollectionAlert = stage == 'subsidy_collection';

                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: Padding(
                                padding: const EdgeInsets.all(14),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            '${p['project_code']} • ${lead['consumer_name'] ?? '-'}',
                                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                          ),
                                        ),
                                        AdminStatusBadge.stage(stage),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Phone: ${lead['phone'] ?? '-'} • ${lead['capacity_kw'] ?? '-'} kW • PIN ${lead['pincode'] ?? '-'}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                    ),
                                    if ((p['site_assessment_form']?['ca_number'] ?? lead['ca_number'])?.toString().trim().isNotEmpty ?? false) ...[
                                      const SizedBox(height: 6),
                                      CaNumberBadge(
                                        caNumber: (p['site_assessment_form']?['ca_number'] ?? lead['ca_number'])?.toString(),
                                        onCopied: (msg) => showAdminSnack(context, msg),
                                      ),
                                    ],
                                    if (isCollectionAlert) ...[
                                      const SizedBox(height: 6),
                                      const AdminStatusBadge(
                                        label: 'COLLECTION ALERT ACTIVE',
                                        backgroundColor: Color(0xFFDBEAFE),
                                        textColor: Color(0xFF1E40AF),
                                      ),
                                    ],
                                    const Divider(height: 16),
                                    _portalRow(
                                      'Central',
                                      sub['central_subsidy_status']?.toString(),
                                      sub['central_app_no']?.toString(),
                                      sub['central_expected_amount'],
                                      sub['central_received_amount'],
                                      sub['central_pending_amount'],
                                    ),
                                    const SizedBox(height: 6),
                                    _portalRow(
                                      'State',
                                      sub['state_subsidy_status']?.toString(),
                                      sub['state_app_no']?.toString(),
                                      sub['state_expected_amount'],
                                      sub['state_received_amount'],
                                      sub['state_pending_amount'],
                                    ),
                                    if (sub['collection_remarks'] != null && sub['collection_remarks'].toString().isNotEmpty) ...[
                                      const SizedBox(height: 6),
                                      Text('Remarks: ${sub['collection_remarks']}', style: TextStyle(fontSize: 11, color: Colors.grey[700])),
                                    ],
                                    const SizedBox(height: 10),
                                    Wrap(
                                      spacing: 8,
                                      runSpacing: 6,
                                      children: [
                                        ElevatedButton.icon(
                                          onPressed: () => _openEditSubsidyDialog(p),
                                          icon: const Icon(Icons.edit_note, size: 16),
                                          label: const Text('Edit & Trigger Alert'),
                                        ),
                                        if (isCollectionAlert)
                                          OutlinedButton.icon(
                                            onPressed: () {
                                              AppRoutes.pushNamed<void>(
                                                context,
                                                AppRoutes.collectionHome,
                                                fallbackBuilder: (_) => const CollectionScreen(),
                                              ).then((_) => _load());
                                            },
                                            icon: const Icon(Icons.payments_outlined, size: 15),
                                            label: const Text('Collection Desk'),
                                          ),
                                      ],
                                    ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                ),
        ),
      ],
    );
  }

  Widget _summaryCol(String label, String val, Color color) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: const TextStyle(color: Color(0xFF94A3B8), fontSize: 10, fontWeight: FontWeight.w700)),
        const SizedBox(height: 2),
        Text(val, style: TextStyle(color: color, fontSize: 14, fontWeight: FontWeight.w900)),
      ],
    );
  }

  Widget _portalRow(String portal, String? status, String? appNo, dynamic exp, dynamic rec, dynamic pend) {
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                '$portal${appNo != null && appNo.isNotEmpty ? ' ($appNo)' : ''}',
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
              ),
              Text(
                'Exp: Rs.${exp ?? 0} | Recv: Rs.${rec ?? 0} | Pend: Rs.${pend ?? 0}',
                style: TextStyle(fontSize: 11, color: Colors.grey[700]),
              ),
            ],
          ),
        ),
        AdminStatusBadge.stage(status ?? 'not_processed'),
      ],
    );
  }
}
