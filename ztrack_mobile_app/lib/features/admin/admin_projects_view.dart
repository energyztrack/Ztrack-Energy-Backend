import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ca_number_badge.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import '../../core/widgets/installer_checklist_badge.dart';
import '../../core/widgets/lazy_r2_image.dart';
import '../../core/widgets/wiring_video_card.dart';
import 'admin_models.dart';

class AdminProjectsView extends StatefulWidget {
  final String? initialStageFilter;

  const AdminProjectsView({super.key, this.initialStageFilter});

  @override
  State<AdminProjectsView> createState() => _AdminProjectsViewState();
}

class _AdminProjectsViewState extends State<AdminProjectsView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();

  List<dynamic> _projects = [];
  List<dynamic> _employees = [];
  String _stageFilter = '';
  String _bucketFilter = '';
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    _stageFilter = widget.initialStageFilter ?? '';
    _load();
  }

  @override
  void didUpdateWidget(covariant AdminProjectsView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.initialStageFilter != oldWidget.initialStageFilter && widget.initialStageFilter != null) {
      setState(() => _stageFilter = widget.initialStageFilter!);
      _load();
    }
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Map<String, dynamic> _buildQuery(int page) {
    final q = <String, dynamic>{'per_page': 25, 'page': page};
    if (_stageFilter.isNotEmpty) q['current_stage'] = _stageFilter;
    if (_bucketFilter.isNotEmpty) q['bucket'] = _bucketFilter;
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    return q;
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final futures = <Future<dynamic>>[
        _api.get('/admin/projects', query: _buildQuery(1)),
      ];
      if (_employees.isEmpty) {
        futures.add(_api.get('/admin/employees', query: {'per_page': 100}));
      }
      final results = await Future.wait(futures);
      final data = _api.unwrapData(results[0]);
      final pag = data['projects'] as Map?;
      if (results.length > 1) {
        final empData = _api.unwrapData(results[1]);
        final empPag = empData['employees'] as Map?;
        _employees = List<dynamic>.from(empPag?['data'] ?? const []);
      }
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
      final res = await _api.get('/admin/projects', query: _buildQuery(next));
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

  List<Map<String, dynamic>> _employeesForSubRole(String subRole) {
    return _employees
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .where((e) => e['sub_role'] == subRole && e['is_active'] != false)
        .toList();
  }

  Future<void> _openAssignDialog(Map<String, dynamic> project) async {
    if (_employees.isEmpty) {
      try {
        final empRes = await _api.get('/admin/employees', query: {'per_page': 100});
        final empPag = _api.unwrapData(empRes)['employees'] as Map?;
        _employees = List<dynamic>.from(empPag?['data'] ?? const []);
      } catch (_) {}
    }

    int? parseId(dynamic val) => (val is num) ? val.toInt() : int.tryParse(val?.toString() ?? '');

    int? teleSalesId = parseId(project['tele_sales_id']);
    int? salesExecId = parseId(project['sales_executive_id']);
    int? managerId = parseId(project['manager_id']);
    int? installerId = parseId(project['installer_id']);
    int? documentatorId = parseId(project['documentator_id']);
    int? subsidyId = parseId(project['subsidy_team_id']);
    int? collectionId = parseId(project['collection_team_id']);
    bool saving = false;

    if (!mounted) return;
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
                        'Assign / Reassign Team — ${project['project_code']}',
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                    ),
                    IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
                  ],
                ),
                Text(project['lead']?['consumer_name']?.toString() ?? '', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                const SizedBox(height: 12),
                _roleDropdown('Tele-Sales', 'tele_sales', teleSalesId, (v) => setS(() => teleSalesId = v)),
                _roleDropdown('Sales Executive', 'sales_executive', salesExecId, (v) => setS(() => salesExecId = v)),
                _roleDropdown('Operations Manager', 'manager', managerId, (v) => setS(() => managerId = v)),
                _roleDropdown('Installer', 'installer', installerId, (v) => setS(() => installerId = v)),
                _roleDropdown('Documentator', 'documentator', documentatorId, (v) => setS(() => documentatorId = v)),
                _roleDropdown('Subsidy Team', 'subsidy_team', subsidyId, (v) => setS(() => subsidyId = v)),
                _roleDropdown('Collection Team', 'collection_team', collectionId, (v) => setS(() => collectionId = v)),
                const SizedBox(height: 14),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: saving
                        ? null
                        : () async {
                            setS(() => saving = true);
                            try {
                              await _api.patch('/admin/projects/${project['id']}/assignments', data: {
                                'tele_sales_id': teleSalesId,
                                'sales_executive_id': salesExecId,
                                'manager_id': managerId,
                                'installer_id': installerId,
                                'documentator_id': documentatorId,
                                'subsidy_team_id': subsidyId,
                                'collection_team_id': collectionId,
                              });
                              if (ctx.mounted) Navigator.pop(ctx);
                              if (mounted) showAdminSnack(context, 'Team assignments updated!');
                              _load();
                            } catch (e) {
                              setS(() => saving = false);
                              if (ctx.mounted) showAdminSnack(ctx, ApiClient.extractErrorMessage(e), isError: true);
                            }
                          },
                    icon: const Icon(Icons.save),
                    label: Text(saving ? 'Saving...' : 'Save Team Assignments'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _roleDropdown(String label, String subRole, int? currentId, ValueChanged<int?> onChanged) {
    final options = _employeesForSubRole(subRole);
    final validCurrent = options.any((o) => o['id'] == currentId) ? currentId : null;
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: DropdownButtonFormField<int?>(
        initialValue: validCurrent,
        decoration: InputDecoration(labelText: label),
        items: [
          const DropdownMenuItem<int?>(value: null, child: Text('-- Unassigned --')),
          ...options.map((e) => DropdownMenuItem<int?>(
                value: (e['id'] as num).toInt(),
                child: Text('${e['name']} (${e['custom_id'] ?? ''})'),
              )),
        ],
        onChanged: onChanged,
      ),
    );
  }

  Future<void> _openEditProjectDialog(Map<String, dynamic> project) async {
    final lead = (project['lead'] as Map?) ?? const {};
    final nameCtrl = TextEditingController(text: lead['consumer_name']?.toString() ?? '');
    final phoneCtrl = TextEditingController(text: lead['phone']?.toString() ?? '');
    final caCtrl = TextEditingController(text: (project['ca_number'] ?? lead['ca_number'] ?? '').toString());
    final pinCtrl = TextEditingController(text: lead['pincode']?.toString() ?? '');
    final capCtrl = TextEditingController(text: (lead['capacity_kw'] ?? '').toString());
    final valueCtrl = TextEditingController(text: (project['total_value'] ?? '').toString());

    String stage = project['current_stage']?.toString() ?? 'installers_onsite';
    if (!kProjectStageOptions.any((s) => s['key'] == stage)) stage = 'installers_onsite';
    String team = project['active_team']?.toString() ?? 'installer';
    const teams = ['tele_sales', 'sales_executive', 'manager', 'installer', 'documentator', 'subsidy_team', 'collection_team', 'none'];
    if (!teams.contains(team)) team = 'none';
    String status = project['status']?.toString() ?? 'upcoming';
    if (!const {'upcoming', 'undergoing', 'completed'}.contains(status)) status = 'upcoming';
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
                    Text('Edit Project • ${project['project_code']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                    IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
                  ],
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: stage,
                  decoration: const InputDecoration(labelText: 'Active Stage'),
                  items: kProjectStageOptions.map((s) => DropdownMenuItem(value: s['key'], child: Text(s['label']!))).toList(),
                  onChanged: (v) => setS(() => stage = v ?? stage),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: team,
                        decoration: const InputDecoration(labelText: 'Active Team'),
                        items: teams.map((t) => DropdownMenuItem(value: t, child: Text(formatHumanLabel(t)))).toList(),
                        onChanged: (v) => setS(() => team = v ?? team),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: status,
                        decoration: const InputDecoration(labelText: 'Status Bucket'),
                        items: const [
                          DropdownMenuItem(value: 'upcoming', child: Text('Upcoming')),
                          DropdownMenuItem(value: 'undergoing', child: Text('Undergoing')),
                          DropdownMenuItem(value: 'completed', child: Text('Completed')),
                        ],
                        onChanged: (v) => setS(() => status = v ?? status),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: valueCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Total Value (INR)')),
                const SizedBox(height: 8),
                TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Consumer Name')),
                const SizedBox(height: 8),
                TextField(controller: caCtrl, decoration: const InputDecoration(labelText: 'CA Number (Consumer Account No.)')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Phone'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: pinCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Pincode'))),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW)')),
                const SizedBox(height: 14),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: saving
                        ? null
                        : () async {
                            setS(() => saving = true);
                            try {
                              await _api.put('/admin/projects/${project['id']}', data: {
                                'current_stage': stage,
                                'active_team': team,
                                'status': status,
                                if (double.tryParse(valueCtrl.text.trim()) != null) 'total_value': double.parse(valueCtrl.text.trim()),
                                if (nameCtrl.text.trim().isNotEmpty) 'consumer_name': nameCtrl.text.trim(),
                                if (phoneCtrl.text.trim().isNotEmpty) 'phone': phoneCtrl.text.trim(),
                                'ca_number': caCtrl.text.trim().isEmpty ? null : caCtrl.text.trim(),
                                if (pinCtrl.text.trim().isNotEmpty) 'pincode': pinCtrl.text.trim(),
                                if (double.tryParse(capCtrl.text.trim()) != null) 'capacity_kw': double.parse(capCtrl.text.trim()),
                              });
                              if (ctx.mounted) Navigator.pop(ctx);
                              if (mounted) showAdminSnack(context, 'Project updated.');
                              _load();
                            } catch (e) {
                              setS(() => saving = false);
                              if (ctx.mounted) showAdminSnack(ctx, ApiClient.extractErrorMessage(e), isError: true);
                            }
                          },
                    icon: const Icon(Icons.save),
                    label: Text(saving ? 'Saving...' : 'Update Project'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openGlobalSerialLookup() async {
    final barcodeCtrl = TextEditingController();
    Map<String, dynamic>? result;
    String? error;
    bool searching = false;

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Global Serial Lookup'),
          content: SizedBox(
            width: 360,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                TextField(
                  controller: barcodeCtrl,
                  textCapitalization: TextCapitalization.characters,
                  decoration: const InputDecoration(
                    labelText: 'Barcode / Serial No.',
                    hintText: 'Enter exact serial number',
                    prefixIcon: Icon(Icons.qr_code_scanner),
                  ),
                  onSubmitted: (_) async {
                    final code = barcodeCtrl.text.trim().toUpperCase();
                    if (code.isEmpty) return;
                    setS(() {
                      searching = true;
                      error = null;
                      result = null;
                    });
                    try {
                      final res = await _api.get('/admin/serials/${Uri.encodeComponent(code)}');
                      setS(() => result = _api.unwrapData(res));
                    } catch (e) {
                      setS(() => error = ApiClient.extractErrorMessage(e));
                    } finally {
                      setS(() => searching = false);
                    }
                  },
                ),
                const SizedBox(height: 10),
                if (searching)
                  const Center(child: Padding(padding: EdgeInsets.all(8), child: CircularProgressIndicator())),
                if (error != null)
                  Text(error!, style: TextStyle(color: Colors.red[700], fontSize: 12.5, fontWeight: FontWeight.w600)),
                if (result != null) ...[
                  Builder(
                    builder: (_) {
                      final sr = (result!['equipment_serial'] as Map?) ?? const {};
                      final proj = (result!['project'] as Map?) ?? (sr['project'] as Map?) ?? const {};
                      final lead = (proj['lead'] as Map?) ?? const {};
                      return Card(
                        color: const Color(0xFFF0FDF4),
                        child: Padding(
                          padding: const EdgeInsets.all(10),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${sr['serial_number'] ?? '-'}',
                                style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.bold, fontSize: 14),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${formatHumanLabel(sr['equipment_type']?.toString())}${sr['panel_capacity_wp'] != null ? ' • ${sr['panel_capacity_wp']} Wp' : ''}',
                                style: const TextStyle(fontSize: 12),
                              ),
                              Text(
                                'Project: ${proj['project_code'] ?? '-'} • ${lead['consumer_name'] ?? '-'}',
                                style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                              ),
                              if (sr['installer'] != null)
                                Text('Scanned by: ${sr['installer']['name']}', style: const TextStyle(fontSize: 11.5)),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Close')),
            ElevatedButton(
              onPressed: searching
                  ? null
                  : () async {
                      final code = barcodeCtrl.text.trim().toUpperCase();
                      if (code.isEmpty) {
                        setS(() => error = 'Enter a serial number.');
                        return;
                      }
                      setS(() {
                        searching = true;
                        error = null;
                        result = null;
                      });
                      try {
                        final res = await _api.get('/admin/serials/${Uri.encodeComponent(code)}');
                        setS(() => result = _api.unwrapData(res));
                      } catch (e) {
                        setS(() => error = ApiClient.extractErrorMessage(e));
                      } finally {
                        setS(() => searching = false);
                      }
                    },
              child: const Text('Lookup'),
            ),
            if (result?['project']?['id'] != null)
              ElevatedButton(
                onPressed: () {
                  final pid = (result!['project']['id'] as num).toInt();
                  Navigator.pop(ctx);
                  _openProjectDetail(pid);
                },
                child: const Text('Open Project'),
              ),
          ],
        ),
      ),
    );
    barcodeCtrl.dispose();
  }

  Future<void> _openProjectDetail(int projectId) async {
    final resFuture = _api.get('/admin/projects/$projectId');
    final projectFuture = resFuture.then((r) => _api.unwrapData(r));
    await AppRoutes.pushNamed<void>(
      context,
      AppRoutes.adminProjectDetail,
      arguments: AdminProjectDetailArgs(
        projectId: projectId,
        projectFuture: projectFuture,
        onAssignTeam: (proj) => _openAssignDialog(proj),
        onEditProject: (proj) => _openEditProjectDialog(proj),
      ),
      fallbackBuilder: (_) => AdminProjectDetailScreen(
        projectId: projectId,
        projectFuture: projectFuture,
        onAssignTeam: (proj) => _openAssignDialog(proj),
        onEditProject: (proj) => _openEditProjectDialog(proj),
      ),
    );
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final canViewLoc = context.watch<AuthProvider>().canViewConsumerLocationLink;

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
                    hintText: 'Search project, consumer, phone, serial...',
                    prefixIcon: Icon(Icons.search, size: 20),
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _load, icon: const Icon(Icons.search)),
              const SizedBox(width: 4),
              IconButton.outlined(
                tooltip: 'Lookup Barcode / Serial No.',
                onPressed: _openGlobalSerialLookup,
                icon: const Icon(Icons.qr_code_scanner),
              ),
            ],
          ),
        ),
        // Bucket Chips
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
          child: Row(
            children: [
              for (final b in const [('', 'All Buckets'), ('upcoming', 'Upcoming'), ('undergoing', 'Undergoing'), ('completed', 'Completed')])
                Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: ChoiceChip(
                    label: Text(b.$2, style: const TextStyle(fontSize: 12)),
                    selected: _bucketFilter == b.$1,
                    onSelected: (_) {
                      setState(() => _bucketFilter = b.$1);
                      _load();
                    },
                  ),
                ),
            ],
          ),
        ),
        // All 8 Active Stage Filter Chips
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
          child: Row(
            children: [
              Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: const Text('All Stages', style: TextStyle(fontSize: 12)),
                  selected: _stageFilter.isEmpty,
                  onSelected: (_) {
                    setState(() => _stageFilter = '');
                    _load();
                  },
                ),
              ),
              ...kProjectStageOptions.map((st) => Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: ChoiceChip(
                      label: Text(st['label']!, style: const TextStyle(fontSize: 12)),
                      selected: _stageFilter == st['key'],
                      onSelected: (_) {
                        setState(() => _stageFilter = st['key']!);
                        _load();
                      },
                    ),
                  )),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _projects.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.solar_power_outlined, message: 'No projects match these filters.')])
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
                            final loc = lead['whatsapp_location_link']?.toString();
                            final caNum = (p['ca_number'] ?? lead['ca_number'])?.toString() ?? '';

                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: InkWell(
                                borderRadius: BorderRadius.circular(16),
                                onTap: () => _openProjectDetail((p['id'] as num).toInt()),
                                child: Padding(
                                  padding: const EdgeInsets.all(14),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Expanded(
                                            child: Text(
                                              '${p['project_code']} • ${lead['consumer_name'] ?? '-'} (${lead['capacity_kw'] ?? '-'} kW)',
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                            ),
                                          ),
                                          AdminStatusBadge.stage(p['current_stage']?.toString()),
                                        ],
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        '${lead['phone'] ?? '-'} • ${caNum.isNotEmpty ? 'CA: $caNum • ' : ''}PIN ${lead['pincode'] ?? '-'} • Team: ${formatHumanLabel(p['active_team']?.toString())} • ${formatHumanLabel(p['status']?.toString())}',
                                        style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                      ),
                                      const SizedBox(height: 6),
                                      Text(
                                        'Tele: ${p['tele_sales']?['name'] ?? '-'} | Exec: ${p['sales_executive']?['name'] ?? '-'} | Mgr: ${p['manager']?['name'] ?? '-'}\nInst: ${p['installer']?['name'] ?? '-'} | Docs: ${p['documentator']?['name'] ?? '-'} | Sub: ${p['subsidy_team']?['name'] ?? '-'} | Coll: ${p['collection_team']?['name'] ?? '-'}',
                                        style: TextStyle(fontSize: 11, color: Colors.grey[600]),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        'Subsidy — Central: ${formatHumanLabel(sub['central_subsidy_status']?.toString())} • State: ${formatHumanLabel(sub['state_subsidy_status']?.toString())}',
                                        style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
                                      ),
                                      const SizedBox(height: 10),
                                      Wrap(
                                        spacing: 8,
                                        runSpacing: 6,
                                        children: [
                                          ElevatedButton.icon(
                                            onPressed: () => _openProjectDetail((p['id'] as num).toInt()),
                                            icon: const Icon(Icons.photo_library_outlined, size: 15),
                                            label: const Text('21 Proofs & Docs'),
                                          ),
                                          OutlinedButton.icon(
                                            onPressed: () => _openAssignDialog(p),
                                            icon: const Icon(Icons.group_add_outlined, size: 15),
                                            label: const Text('Assign / Reassign'),
                                          ),
                                          OutlinedButton.icon(
                                            onPressed: () => _openEditProjectDialog(p),
                                            icon: const Icon(Icons.edit, size: 15),
                                            label: const Text('Edit'),
                                          ),
                                          if (canViewLoc && loc != null && loc.isNotEmpty)
                                            TextButton.icon(
                                              onPressed: () => openAdminExternalUrl(context, loc),
                                              icon: const Icon(Icons.location_on_outlined, size: 16),
                                              label: const Text('Location'),
                                            ),
                                        ],
                                      ),
                                    ],
                                  ),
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
}

class AdminProjectDetailScreen extends StatefulWidget {
  final int projectId;
  final Future<Map<String, dynamic>> projectFuture;
  final Future<void> Function(Map<String, dynamic> project) onAssignTeam;
  final Future<void> Function(Map<String, dynamic> project) onEditProject;

  const AdminProjectDetailScreen({
    super.key,
    required this.projectId,
    required this.projectFuture,
    required this.onAssignTeam,
    required this.onEditProject,
  });

  @override
  State<AdminProjectDetailScreen> createState() => _AdminProjectDetailScreenState();
}

class _AdminProjectDetailScreenState extends State<AdminProjectDetailScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = widget.projectFuture;
  }

  void _reload() {
    setState(() {
      _future = ApiClient.instance
          .get('/admin/projects/${widget.projectId}')
          .then((r) => ApiClient.instance.unwrapData(r));
    });
  }

  @override
  Widget build(BuildContext context) {
    final canViewLoc = context.watch<AuthProvider>().canViewConsumerLocationLink;

    return Scaffold(
      appBar: AppBar(title: const Text('Project Oversight & Media')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snap) {
          if (snap.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snap.hasError) {
            return AdminEmptyState(icon: Icons.error_outline, message: ApiClient.extractErrorMessage(snap.error!));
          }
          final data = snap.data ?? const {};
          final project = Map<String, dynamic>.from((data['project'] as Map?) ?? const {});
          final badge = Map<String, dynamic>.from((data['stage_badge'] as Map?) ?? const {});
          final media = Map<String, dynamic>.from((data['media_summary'] as Map?) ?? const {});
          final perms = Map<String, dynamic>.from((data['edit_permissions'] as Map?) ?? const {});
          final lead = Map<String, dynamic>.from((project['lead'] as Map?) ?? const {});
          final quotes = List<dynamic>.from(lead['quotations'] ?? const []);
          final assessment = project['site_assessment_form'] is Map
              ? Map<String, dynamic>.from(project['site_assessment_form'] as Map)
              : null;
          final caNumber = (assessment?['ca_number'] ?? project['ca_number'] ?? lead['ca_number'])?.toString().trim() ?? '';
          final subsidy = project['subsidy_and_collection'] is Map
              ? Map<String, dynamic>.from(project['subsidy_and_collection'] as Map)
              : null;
          final kyc = media['kyc_documents'] is Map ? Map<String, dynamic>.from(media['kyc_documents'] as Map) : null;
          final serials = List<dynamic>.from(media['equipment_serials'] ?? const []);
          final rawProofs = List<dynamic>.from(media['installer_proofs'] ?? const []);
          final checklist = List<dynamic>.from(media['proof_checklist'] ?? const []);
          final installerChecklist = project['installer_checklist'] is Map
              ? Map<String, dynamic>.from(project['installer_checklist'] as Map)
              : null;
          final discrepancyPdfs = List<dynamic>.from(media['discrepancy_pdfs'] ?? const []);
          final updates = List<dynamic>.from(project['updates'] ?? const []);
          final kycSlots = parsePermissionStringList(perms['kyc_slots']);
          final editableQuoteIds = parsePermissionIntList(perms['quotation_ids']).toSet();
          final subsidyFields = parsePermissionStringList(perms['subsidy_fields']);

          final proofSlots = checklist.isNotEmpty
              ? checklist.map((e) => Map<String, dynamic>.from(e as Map)).toList()
              : kInstallerProofLabels.entries.map((entry) {
                  final match = rawProofs.cast<Map?>().firstWhere(
                        (p) => p?['proof_code'] == entry.key,
                        orElse: () => null,
                      );
                  return <String, dynamic>{
                    'proof_code': entry.key,
                    'label_en': entry.value,
                    'uploaded': match != null,
                    'proof': match,
                  };
                }).toList();

          final uploadedCount = proofSlots.where((s) => s['uploaded'] == true).length;

          final docButtons = <(String, String?)>[
            ('Site Assessment PDF', media['site_assessment_pdf_r2_url']?.toString()),
            for (int idx = 0; idx < discrepancyPdfs.length; idx++)
              ('Discrepancy PDF ${idx + 1}', discrepancyPdfs[idx]?.toString()),
            if (kyc != null) ...[
              ('Electricity Bill PDF', kyc['electricity_bill_pdf_r2_url']?.toString()),
              ('Vendor Agreement PDF', kyc['vendor_customer_agreement_pdf_r2_url']?.toString()),
              ('Compiled Compliance PDF', kyc['documentator_compiled_pdf_r2_url']?.toString()),
              ('Notary PDF', kyc['notary_document_pdf_r2_url']?.toString()),
            ],
          ].where((e) => e.$2 != null && e.$2!.trim().isNotEmpty).toList();

          final kycImages = kyc == null
              ? <(String, String?, String?)>[]
              : <(String, String?, String?)>[
                  ('Aadhaar Front', kyc['aadhaar_front_r2_url']?.toString(), kyc['location_map_url']?.toString()),
                  ('Aadhaar Back', kyc['aadhaar_back_r2_url']?.toString(), kyc['location_map_url']?.toString()),
                  ('PAN Front', kyc['pan_front_r2_url']?.toString(), kyc['location_map_url']?.toString()),
                  ('Cancelled Cheque', kyc['cancelled_cheque_image_r2_url']?.toString(), kyc['location_map_url']?.toString()),
                  ('Installation Site', kyc['installation_site_image_r2_url']?.toString(), kyc['location_map_url']?.toString()),
                  ('Consumer Signature', kyc['consumer_signature_image_r2_url']?.toString(), kyc['location_map_url']?.toString()),
                ].where((e) => e.$2 != null && e.$2!.trim().isNotEmpty).toList();

          return ListView(
            padding: const EdgeInsets.all(14),
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              '${project['project_code'] ?? ''} • ${lead['consumer_name'] ?? ''}',
                              style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                            ),
                          ),
                          AdminStatusBadge.stage(badge['current_stage']?.toString()),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        '${lead['phone'] ?? '-'} • ${lead['address'] ?? '-'} (PIN ${lead['pincode'] ?? '-'})',
                        style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                      ),
                      Text(
                        'Capacity: ${lead['capacity_kw'] ?? '-'} kW • Value: Rs. ${project['total_value'] ?? '-'} • Proofs: $uploadedCount/${proofSlots.length} (${badge['proof_progress_percent'] ?? 0}%)',
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                      ),
                      if (caNumber.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        CaNumberBadge(
                          caNumber: caNumber,
                          onCopied: (msg) => showAdminSnack(context, msg),
                        ),
                      ],
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          ElevatedButton.icon(
                            onPressed: () async {
                              await widget.onAssignTeam(project);
                              if (context.mounted) _reload();
                            },
                            icon: const Icon(Icons.group_add, size: 16),
                            label: const Text('Assign / Reassign Team'),
                          ),
                          OutlinedButton.icon(
                            onPressed: () async {
                              await widget.onEditProject(project);
                              if (context.mounted) _reload();
                            },
                            icon: const Icon(Icons.edit, size: 16),
                            label: const Text('Edit Project'),
                          ),
                          if (perms['lead'] == true && lead['id'] != null)
                            OutlinedButton.icon(
                              onPressed: () async {
                                final res = await showEditFormSheet(
                                  context,
                                  title: 'Edit Lead (${lead['reference_no'] ?? ''})',
                                  fields: leadEditFields(lead),
                                  onSubmit: (vals) => FormEditApi.updateLead((lead['id'] as num).toInt(), vals),
                                );
                                if (res != null) _reload();
                              },
                              icon: const Icon(Icons.person_outline, size: 16),
                              label: const Text('Edit Lead'),
                            ),
                          if (canViewLoc && (lead['whatsapp_location_link']?.toString().isNotEmpty ?? false))
                            OutlinedButton.icon(
                              onPressed: () => openAdminExternalUrl(context, lead['whatsapp_location_link']?.toString()),
                              icon: const Icon(Icons.location_on_outlined, size: 16),
                              label: const Text('Location'),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),

              const SizedBox(height: 12),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Assigned Team Members', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                      const SizedBox(height: 8),
                      Text('Tele-Sales: ${project['tele_sales']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                      Text('Sales Executive: ${project['sales_executive']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                      Text('Operations Manager: ${project['manager']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                      Text('Installer: ${project['installer']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                      Text('Documentator: ${project['documentator']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                      Text('Subsidy Team: ${project['subsidy_team']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                      Text('Collection Team: ${project['collection_team']?['name'] ?? 'Unassigned'}', style: const TextStyle(fontSize: 12)),
                    ],
                  ),
                ),
              ),

              if (assessment != null) ...[
                const SizedBox(height: 12),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text('Site Assessment Form', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                            if (perms['site_assessment'] == true)
                              TextButton.icon(
                                onPressed: () async {
                                  final res = await showEditFormSheet(
                                    context,
                                    title: 'Edit Site Assessment Form',
                                    fields: siteAssessmentEditFields(assessment, lead: lead),
                                    onSubmit: (vals) => FormEditApi.updateSiteAssessment((assessment['id'] as num).toInt(), vals),
                                  );
                                  if (res != null) _reload();
                                },
                                icon: const Icon(Icons.edit_outlined, size: 16),
                                label: const Text('Edit Details'),
                              ),
                          ],
                        ),
                        Text('CA Number: ${assessment['ca_number'] ?? (caNumber.isNotEmpty ? caNumber : '-')}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                        Text('Roof: ${assessment['roof_type'] ?? '-'} • Capacity: ${assessment['project_capacity'] ?? '-'} kW', style: const TextStyle(fontSize: 12)),
                        Text('Module: ${assessment['module_make'] ?? '-'} • Inverter: ${assessment['inverter_make'] ?? '-'}', style: const TextStyle(fontSize: 12)),
                      ],
                    ),
                  ),
                ),
              ],

              if (quotes.isNotEmpty) ...[
                const SizedBox(height: 12),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Quotations', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        const SizedBox(height: 6),
                        ...quotes.map((rawQ) {
                          final q = Map<String, dynamic>.from(rawQ as Map);
                          final qId = (q['id'] as num?)?.toInt();
                          return ListTile(
                            dense: true,
                            contentPadding: EdgeInsets.zero,
                            title: Text('${q['quote_number']} • ${q['capacity_kw']} kW • Rs. ${q['net_payable']}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                            trailing: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                IconButton(
                                  icon: const Icon(Icons.picture_as_pdf, size: 18, color: Colors.redAccent),
                                  onPressed: () => openAdminMediaUrl(context, q['pdf_r2_url']?.toString()),
                                ),
                                if (qId != null && editableQuoteIds.contains(qId))
                                  IconButton(
                                    icon: const Icon(Icons.edit_outlined, size: 18),
                                    onPressed: () async {
                                      final res = await showEditFormSheet(
                                        context,
                                        title: 'Edit Quotation (${q['quote_number'] ?? ''})',
                                        fields: quotationEditFields(q),
                                        onSubmit: (vals) => FormEditApi.updateQuotation(qId, vals),
                                      );
                                      if (res != null) _reload();
                                    },
                                  ),
                              ],
                            ),
                          );
                        }),
                      ],
                    ),
                  ),
                ),
              ],

              if (subsidy != null || subsidyFields.isNotEmpty) ...[
                const SizedBox(height: 12),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text('Subsidy & Collection Tracker', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                            if (subsidyFields.isNotEmpty)
                              TextButton.icon(
                                onPressed: () async {
                                  final res = await showEditFormSheet(
                                    context,
                                    title: 'Edit Subsidy & Collection',
                                    fields: subsidyEditFields(subsidy ?? const {}, allowedFields: subsidyFields),
                                    onSubmit: (vals) => FormEditApi.updateSubsidyDetails(widget.projectId, vals),
                                  );
                                  if (res != null) _reload();
                                },
                                icon: const Icon(Icons.edit_outlined, size: 16),
                                label: const Text('Edit Details'),
                              ),
                          ],
                        ),
                        Text('Central: ${subsidy?['central_app_no'] ?? '-'} (${subsidy?['central_subsidy_status'] ?? 'not_processed'}) • Rec: Rs. ${subsidy?['central_received_amount'] ?? 0}', style: const TextStyle(fontSize: 12)),
                        Text('State: ${subsidy?['state_app_no'] ?? '-'} (${subsidy?['state_subsidy_status'] ?? 'not_processed'}) • Rec: Rs. ${subsidy?['state_received_amount'] ?? 0}', style: const TextStyle(fontSize: 12)),
                      ],
                    ),
                  ),
                ),
              ],

              if (docButtons.isNotEmpty) ...[
                const SizedBox(height: 12),
                const Text('Compliance & Assessment Documents', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  children: docButtons.map((d) {
                    return ActionChip(
                      avatar: const Icon(Icons.picture_as_pdf, size: 16, color: Colors.redAccent),
                      label: Text(d.$1, style: const TextStyle(fontSize: 12)),
                      onPressed: () => openAdminMediaUrl(context, d.$2),
                    );
                  }).toList(),
                ),
              ],

              if (media['executive_selfie_r2_url'] != null) ...[
                const SizedBox(height: 12),
                const Text('Sales Executive GPS Selfie', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                const SizedBox(height: 6),
                Card(
                  child: ListTile(
                    leading: LazyR2Image(
                      url: media['executive_selfie_r2_url']?.toString(),
                      width: 60,
                      height: 60,
                      onTap: () => showAdminImagePreview(
                        context,
                        'Sales Executive Selfie',
                        media['executive_selfie_r2_url']?.toString(),
                        mapUrl: media['executive_selfie_map_url']?.toString(),
                      ),
                    ),
                    title: const Text('Site Visit Verification Selfie', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                    trailing: media['executive_selfie_map_url'] != null
                        ? IconButton(
                            icon: const Icon(Icons.location_on_outlined, color: Colors.blue),
                            onPressed: () => openAdminExternalUrl(context, media['executive_selfie_map_url']?.toString()),
                          )
                        : null,
                  ),
                ),
              ],

              if (kycImages.isNotEmpty || kycSlots.isNotEmpty) ...[
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('KYC & Site Photos', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                    if (kycSlots.isNotEmpty)
                      OutlinedButton.icon(
                        onPressed: () async {
                          final ok = await showReplaceDocumentsSheet(
                            context,
                            projectId: widget.projectId,
                            allowedSlots: kycSlots,
                          );
                          if (ok) _reload();
                        },
                        icon: const Icon(Icons.upload_file, size: 16),
                        label: const Text('Replace Files'),
                      ),
                  ],
                ),
                const SizedBox(height: 6),
                GridView.builder(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 3,
                    crossAxisSpacing: 8,
                    mainAxisSpacing: 8,
                    childAspectRatio: 0.85,
                  ),
                  itemCount: kycImages.length,
                  itemBuilder: (_, idx) {
                    final item = kycImages[idx];
                    return InkWell(
                      onTap: () => showAdminImagePreview(context, item.$1, item.$2, mapUrl: item.$3),
                      child: Card(
                        margin: EdgeInsets.zero,
                        child: Padding(
                          padding: const EdgeInsets.all(6),
                          child: Column(
                            children: [
                              Expanded(child: LazyR2Image(url: item.$2, width: double.infinity, height: 90)),
                              const SizedBox(height: 4),
                              Text(item.$1, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w600), maxLines: 1, overflow: TextOverflow.ellipsis),
                            ],
                          ),
                        ),
                      ),
                    );
                  },
                ),
              ],

              const SizedBox(height: 12),
              Text(
                'Equipment Serials & Installation (${serials.length})',
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
              ),
              const SizedBox(height: 6),
              if (serials.isEmpty)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Text(
                      'No equipment serials scanned yet.',
                      style: TextStyle(fontSize: 12.5, color: Colors.grey[600]),
                    ),
                  ),
                )
              else
                ...<({String key, String label})>[
                  (key: 'solar_panel', label: 'Solar Panels'),
                  (key: 'solar_inverter', label: 'Solar Inverter'),
                  (key: 'data_logger', label: 'Data Logger'),
                  (key: '__other__', label: 'Other Equipment'),
                ].expand((group) {
                  final matching = serials.where((raw) {
                    final t = (raw as Map)['equipment_type']?.toString() ?? '';
                    if (group.key == '__other__') {
                      return t != 'solar_panel' && t != 'solar_inverter' && t != 'data_logger';
                    }
                    return t == group.key;
                  }).toList();
                  if (matching.isEmpty) return const <Widget>[];

                  return <Widget>[
                    Padding(
                      padding: const EdgeInsets.only(top: 6, bottom: 4),
                      child: Text(
                        '${group.label} (${matching.length})',
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: Color(0xFF0F172A)),
                      ),
                    ),
                    ...matching.map((raw) {
                      final s = Map<String, dynamic>.from(raw as Map);
                      final serialNo = (s['serial_number'] ?? '').toString();
                      final photoUrl = s['equipment_photo_r2_url']?.toString();
                      final hasPhoto = photoUrl != null && photoUrl.trim().isNotEmpty;
                      final wp = s['panel_capacity_wp'];
                      final make = (s['make_and_type'] ?? '').toString().trim();

                      return Card(
                        margin: const EdgeInsets.only(bottom: 8),
                        child: ListTile(
                          leading: hasPhoto
                              ? LazyR2Image(
                                  url: photoUrl,
                                  width: 52,
                                  height: 52,
                                  onTap: () => showAdminImagePreview(
                                    context,
                                    'Serial $serialNo',
                                    photoUrl,
                                    mapUrl: s['location_map_url']?.toString(),
                                  ),
                                )
                              : const Icon(Icons.qr_code_2, size: 28, color: Color(0xFF059669)),
                          title: Text(
                            '$serialNo (${formatHumanLabel(s['equipment_type']?.toString())})',
                            style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.bold, fontSize: 13),
                          ),
                          subtitle: Text(
                            [
                              if (wp != null) '$wp Wp',
                              if (make.isNotEmpty) make,
                              'Qty: ${s['quantity_used'] ?? 1}',
                              'SKU: ${s['inventory_item']?['sku'] ?? '-'}',
                            ].join(' • '),
                            style: const TextStyle(fontSize: 12),
                          ),
                          trailing: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              IconButton(
                                icon: const Icon(Icons.copy, size: 18),
                                tooltip: 'Copy Serial',
                                onPressed: serialNo.isEmpty
                                    ? null
                                    : () async {
                                        await Clipboard.setData(ClipboardData(text: serialNo));
                                        if (context.mounted) {
                                          showAdminSnack(context, 'Serial copied: $serialNo');
                                        }
                                      },
                              ),
                              if (s['location_map_url'] != null && s['location_map_url'].toString().isNotEmpty)
                                IconButton(
                                  icon: const Icon(Icons.location_on_outlined, color: Colors.blue),
                                  onPressed: () => openAdminExternalUrl(context, s['location_map_url']?.toString()),
                                ),
                              if (perms['equipment_serials'] == true)
                                PopupMenuButton<String>(
                                  onSelected: (action) async {
                                    final sId = (s['id'] as num?)?.toInt();
                                    if (sId == null) return;
                                    if (action == 'edit') {
                                      final res = await showEditFormSheet(
                                        context,
                                        title: 'Edit Serial ($serialNo)',
                                        fields: serialEditFields(s),
                                        onSubmit: (vals) => FormEditApi.updateEquipmentSerial(widget.projectId, sId, vals),
                                      );
                                      if (res != null) _reload();
                                    } else if (action == 'delete') {
                                      final confirm = await showDialog<bool>(
                                        context: context,
                                        builder: (ctx) => AlertDialog(
                                          title: const Text('Delete Equipment Serial?'),
                                          content: Text('Delete $serialNo and restock ${s['quantity_used'] ?? 1} unit(s)?'),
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
                                      if (confirm == true) {
                                        try {
                                          await FormEditApi.deleteEquipmentSerial(widget.projectId, sId);
                                          if (context.mounted) {
                                            showAdminSnack(context, 'Serial deleted and stock restocked.');
                                            _reload();
                                          }
                                        } catch (e) {
                                          if (context.mounted) {
                                            showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
                                          }
                                        }
                                      }
                                    }
                                  },
                                  itemBuilder: (_) => const [
                                    PopupMenuItem(value: 'edit', child: Text('Edit Details')),
                                    PopupMenuItem(value: 'delete', child: Text('Delete Serial', style: TextStyle(color: Colors.red))),
                                  ],
                                ),
                            ],
                          ),
                        ),
                      );
                    }),
                  ];
                }),

              if ((media['wiring_video_r2_url'] ?? project['wiring_video_r2_url'])?.toString().trim().isNotEmpty ?? false) ...[
                const SizedBox(height: 12),
                WiringVideoProofCard(
                  videoUrl: (media['wiring_video_r2_url'] ?? project['wiring_video_r2_url'])?.toString(),
                  downloadUrl: (media['wiring_video_download_url'] ?? project['wiring_video_download_url'])?.toString(),
                  latitude: num.tryParse((media['wiring_video_lat'] ?? project['wiring_video_lat'])?.toString() ?? '')?.toDouble(),
                  longitude: num.tryParse((media['wiring_video_lng'] ?? project['wiring_video_lng'])?.toString() ?? '')?.toDouble(),
                  locationMapUrl: (media['wiring_video_location_map_url'] ?? project['wiring_video_location_map_url'])?.toString(),
                  capturedAt: (media['wiring_video_captured_at'] ?? project['wiring_video_captured_at'])?.toString(),
                ),
              ],

              const SizedBox(height: 12),
              Text('21-Point Installer Proofs ($uploadedCount / ${proofSlots.length})', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
              if (installerChecklist != null && installerChecklist['verified'] == true) ...[
                const SizedBox(height: 8),
                InstallerChecklistSignoffBadge(checklist: installerChecklist),
              ],
              const SizedBox(height: 6),
              GridView.builder(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                  crossAxisCount: 3,
                  crossAxisSpacing: 8,
                  mainAxisSpacing: 8,
                  childAspectRatio: 0.78,
                ),
                itemCount: proofSlots.length,
                itemBuilder: (_, idx) {
                  final slot = proofSlots[idx];
                  final proof = slot['proof'] is Map ? Map<String, dynamic>.from(slot['proof'] as Map) : null;
                  final uploaded = slot['uploaded'] == true && proof != null;
                  final label = (slot['label_en'] ?? formatHumanLabel(slot['proof_code']?.toString())).toString();
                  final photoUrl = proof?['photo_r2_url']?.toString();
                  final mapUrl = proof?['location_map_url']?.toString();

                  return InkWell(
                    onTap: uploaded
                        ? () => showAdminImagePreview(
                              context,
                              label,
                              photoUrl,
                              mapUrl: mapUrl,
                              subtitle: 'Code: ${slot['proof_code']} • ${formatDateShort(proof['stamped_at'])}',
                            )
                        : null,
                    child: Card(
                      margin: EdgeInsets.zero,
                      color: uploaded ? Colors.white : const Color(0xFFF8FAFC),
                      child: Padding(
                        padding: const EdgeInsets.all(6),
                        child: Column(
                          children: [
                            Expanded(
                              child: uploaded
                                  ? LazyR2Image(url: photoUrl, width: double.infinity, height: 86)
                                  : Container(
                                      width: double.infinity,
                                      decoration: BoxDecoration(
                                        color: const Color(0xFFE2E8F0),
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      alignment: Alignment.center,
                                      child: const Icon(Icons.hourglass_empty, size: 20, color: Color(0xFF64748B)),
                                    ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${idx + 1}. $label',
                              style: TextStyle(
                                fontSize: 10,
                                fontWeight: uploaded ? FontWeight.w700 : FontWeight.w500,
                                color: uploaded ? const Color(0xFF0F172A) : Colors.grey[600],
                              ),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              textAlign: TextAlign.center,
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                },
              ),

              if (updates.isNotEmpty) ...[
                const SizedBox(height: 14),
                const Text('Project Timeline Updates', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                const SizedBox(height: 6),
                ...updates.take(15).map((raw) {
                  final u = Map<String, dynamic>.from(raw as Map);
                  return ListTile(
                    dense: true,
                    leading: const Icon(Icons.history, size: 18),
                    title: Text(u['update_text']?.toString() ?? '', style: const TextStyle(fontSize: 12)),
                    subtitle: Text('${u['user']?['name'] ?? 'System'} • ${formatDateShort(u['created_at'])}', style: const TextStyle(fontSize: 11)),
                  );
                }),
              ],
            ],
          );
        },
      ),
    );
  }
}
