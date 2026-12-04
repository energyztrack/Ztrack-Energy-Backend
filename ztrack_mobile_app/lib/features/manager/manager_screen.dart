import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

typedef ManagerQueueScreenHome = ManagerQueueScreen;

class ManagerQueueScreen extends StatefulWidget {
  final Future<Map<String, dynamic>> Function(String tab, int page)? fetchOverride;

  const ManagerQueueScreen({
    super.key,
    this.fetchOverride,
  });

  @override
  State<ManagerQueueScreen> createState() => _ManagerQueueScreenState();
}

class _ManagerQueueScreenState extends State<ManagerQueueScreen> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();

  String _tab = 'pending';
  bool _loading = true;
  bool _loadingMore = false;
  int _page = 1;
  int _lastPage = 1;
  Map<String, int> _counts = {'pending': 0, 'ongoing': 0, 'dispatched': 0, 'all': 0};
  List<dynamic> _projects = [];

  @override
  void initState() {
    super.initState();
    _loadProjects();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadProjects({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      if (widget.fetchOverride != null) {
        final data = await widget.fetchOverride!(_tab, 1);
        final pag = data['projects'] as Map?;
        final list = pag != null
            ? List<dynamic>.from(pag['data'] ?? const [])
            : List<dynamic>.from(data['projects'] ?? const []);
        final rawCounts = data['counts'] as Map?;
        if (!mounted) return;
        setState(() {
          _projects = list;
          _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
          _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
          if (rawCounts != null) {
            _counts = {
              'pending': (rawCounts['pending'] as num?)?.toInt() ?? 0,
              'ongoing': (rawCounts['ongoing'] as num?)?.toInt() ?? 0,
              'dispatched': (rawCounts['dispatched'] as num?)?.toInt() ?? 0,
              'all': (rawCounts['all'] as num?)?.toInt() ?? 0,
            };
          }
        });
        return;
      }

      final query = <String, dynamic>{'tab': _tab, 'per_page': 25, 'page': 1};
      final q = _searchCtrl.text.trim();
      if (q.isNotEmpty) query['search'] = q;

      final res = await _api.get('/manager/projects', query: query);
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      final rawCounts = data['counts'] as Map?;
      if (!mounted) return;
      setState(() {
        _projects = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _counts = {
          'pending': (rawCounts?['pending'] as num?)?.toInt() ?? 0,
          'ongoing': (rawCounts?['ongoing'] as num?)?.toInt() ?? 0,
          'dispatched': (rawCounts?['dispatched'] as num?)?.toInt() ?? 0,
          'all': (rawCounts?['all'] as num?)?.toInt() ?? 0,
        };
      });
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage || widget.fetchOverride != null) return;
    setState(() => _loadingMore = true);
    try {
      final query = <String, dynamic>{'tab': _tab, 'per_page': 25, 'page': _page + 1};
      final q = _searchCtrl.text.trim();
      if (q.isNotEmpty) query['search'] = q;

      final res = await _api.get('/manager/projects', query: query);
      final data = _api.unwrapData(res);
      final pag = data['projects'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final seen = _projects.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!seen.contains(item['id'])) _projects.add(item);
        }
        _page = (pag?['current_page'] as num?)?.toInt() ?? (_page + 1);
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? _lastPage;
      });
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.managerTitle,
      extraActions: [
        IconButton(
          icon: const Icon(Icons.refresh),
          onPressed: () => _loadProjects(),
        ),
      ],
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _searchCtrl,
                    decoration: const InputDecoration(
                      hintText: 'Search project, consumer, CA no, pincode...',
                      prefixIcon: Icon(Icons.search, size: 20),
                      isDense: true,
                    ),
                    onSubmitted: (_) => _loadProjects(),
                  ),
                ),
                const SizedBox(width: 8),
                IconButton.filled(onPressed: _loadProjects, icon: const Icon(Icons.search)),
              ],
            ),
          ),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            child: Row(
              children: [
                _tabChip('pending', 'Pending Material & Installer (${_counts['pending']})'),
                const SizedBox(width: 6),
                _tabChip('ongoing', 'Ongoing Installations (${_counts['ongoing'] ?? 0})'),
                const SizedBox(width: 6),
                _tabChip('dispatched', 'Dispatched (${_counts['dispatched']})'),
                const SizedBox(width: 6),
                _tabChip('all', 'All (${_counts['all']})'),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : RefreshIndicator(
                    onRefresh: () => _loadProjects(),
                    child: _projects.isEmpty
                        ? ListView(
                            children: const [
                              SizedBox(height: 120),
                              Center(child: Text('No projects in this Manager queue.')),
                            ],
                          )
                        : ListView.builder(
                            padding: const EdgeInsets.all(12),
                            itemCount: _projects.length + (_page < _lastPage ? 1 : 0),
                            itemBuilder: (_, i) {
                              if (i >= _projects.length) {
                                return Padding(
                                  padding: const EdgeInsets.symmetric(vertical: 12),
                                  child: Center(
                                    child: OutlinedButton(
                                      onPressed: _loadingMore ? null : _loadMore,
                                      child: Text(_loadingMore ? 'Loading...' : 'Load More'),
                                    ),
                                  ),
                                );
                              }

                              final p = Map<String, dynamic>.from(_projects[i] as Map);
                              final lead = (p['lead'] as Map?) ?? const {};
                              final caNumber = (p['ca_number'] ?? lead['ca_number'])?.toString() ?? '-';
                              final materialsCount = (p['materials_count'] as num?)?.toInt() ?? 0;
                              final panelsCount = (p['solar_panel_quantity_taken'] as num?)?.toInt() ?? 0;
                              final hasMismatch = p['has_discrepancy'] == true;
                              final installerName = p['installer']?['name']?.toString();
                              final stage = p['current_stage']?.toString() ?? '';
                              final isOngoing = stage == 'installers_onsite';
                              final isPendingReview = stage == 'manager_review';
                              final returnedByInstaller = p['returned_by_installer'] == true;
                              final unavailableReason = p['installer_unavailable_reason']?.toString().trim() ?? '';

                              Future<void> openDetail() async {
                                final pid = (p['id'] as num).toInt();
                                final changed = await AppRoutes.pushNamed<bool>(
                                  context,
                                  AppRoutes.managerDetail,
                                  arguments: pid,
                                  fallbackBuilder: (_) => ManagerDetailScreen(projectId: pid),
                                );
                                if (changed == true && mounted) {
                                  _loadProjects(showLoader: false);
                                }
                              }

                              return Card(
                                margin: const EdgeInsets.only(bottom: 10),
                                child: InkWell(
                                  borderRadius: BorderRadius.circular(16),
                                  onTap: openDetail,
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
                                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14.5),
                                              ),
                                            ),
                                            const Icon(Icons.chevron_right),
                                          ],
                                        ),
                                        const SizedBox(height: 4),
                                        Text(
                                          '${lead['phone'] ?? '-'} • CA: $caNumber • PIN ${lead['pincode'] ?? '-'}',
                                          style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                        ),
                                        const SizedBox(height: 6),
                                        Wrap(
                                          spacing: 6,
                                          runSpacing: 4,
                                          children: [
                                            Chip(
                                              visualDensity: VisualDensity.compact,
                                              label: Text(
                                                materialsCount > 0
                                                    ? '$materialsCount SKU(s) • $panelsCount Panels'
                                                    : 'Materials Pending',
                                                style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
                                              ),
                                              backgroundColor: materialsCount > 0 ? Colors.green[50] : Colors.amber[50],
                                            ),
                                            Chip(
                                              visualDensity: VisualDensity.compact,
                                              label: Text(
                                                installerName != null ? 'Installer: $installerName' : 'Needs Installer',
                                                style: const TextStyle(fontSize: 11),
                                              ),
                                            ),
                                            if (hasMismatch)
                                              Chip(
                                                visualDensity: VisualDensity.compact,
                                                backgroundColor: Colors.red[50],
                                                label: const Text(
                                                  'Detail Mismatch',
                                                  style: TextStyle(fontSize: 11, color: Color(0xFF991B1B), fontWeight: FontWeight.bold),
                                                ),
                                              ),
                                          ],
                                        ),
                                          if (returnedByInstaller || unavailableReason.isNotEmpty) ...[
                                            const SizedBox(height: 8),
                                            Container(
                                              width: double.infinity,
                                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
                                              decoration: BoxDecoration(
                                                color: const Color(0xFFFFF7ED),
                                                border: Border.all(color: const Color(0xFFFDBA74)),
                                                borderRadius: BorderRadius.circular(10),
                                              ),
                                              child: Row(
                                                crossAxisAlignment: CrossAxisAlignment.start,
                                                children: [
                                                  const Icon(Icons.assignment_return_outlined, size: 16, color: Color(0xFFC2410C)),
                                                  const SizedBox(width: 6),
                                                  Expanded(
                                                    child: Text(
                                                      _formatReturnedByInstallerText(unavailableReason),
                                                      style: const TextStyle(
                                                        fontSize: 12,
                                                        fontWeight: FontWeight.w600,
                                                        color: Color(0xFF9A3412),
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ],
                                          if (isOngoing || isPendingReview)
                                            Chip(
                                              visualDensity: VisualDensity.compact,
                                              backgroundColor: isOngoing ? Colors.blue[50] : Colors.amber[50],
                                              label: Text(
                                                isOngoing ? 'Ongoing Installation' : 'Pending Assignment',
                                                style: TextStyle(
                                                  fontSize: 11,
                                                  fontWeight: FontWeight.w600,
                                                  color: isOngoing ? const Color(0xFF1E40AF) : const Color(0xFF92400E),
                                                ),
                                              ),
                                            ),
                                          if (isOngoing || isPendingReview) ...[
                                            const SizedBox(height: 8),
                                            SizedBox(
                                              width: double.infinity,
                                              child: OutlinedButton.icon(
                                                onPressed: openDetail,
                                                icon: Icon(
                                                  isOngoing ? Icons.swap_horiz : Icons.engineering_outlined,
                                                  size: 16,
                                                ),
                                                label: Text(
                                                  isOngoing ? 'Monitor / Reassign Installer' : 'Issue Materials & Assign Installer',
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
          ),
        ],
      ),
    );
  }

  Widget _tabChip(String key, String label) {
    return ChoiceChip(
      label: Text(label, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
      selected: _tab == key,
      onSelected: (_) {
        setState(() => _tab = key);
        _loadProjects();
      },
    );
  }
}

class _ManagerInvRow {
  int? itemId;
  final TextEditingController qtyCtrl = TextEditingController(text: '1');

  void dispose() => qtyCtrl.dispose();
}

String _formatReturnedByInstallerText(String reason) {
  final trimmed = reason.trim();
  return trimmed.isNotEmpty
      ? 'Returned by Installer — Reason: $trimmed'
      : 'Returned by Installer';
}

class ManagerDetailScreen extends StatefulWidget {
  final int projectId;
  final bool skipInitialFetch;
  final Map<String, dynamic>? initialData;
  final List<Map<String, dynamic>>? initialInstallers;
  final Future<Map<String, dynamic>> Function(List<Map<String, dynamic>> items)? submitInventoryOverride;
  final Future<Map<String, dynamic>> Function(int transactionId, int qty)? updateInventoryOverride;
  final Future<Map<String, dynamic>> Function(int transactionId)? deleteInventoryOverride;
  final Future<List<Map<String, dynamic>>> Function()? fetchInstallersOverride;
  final Future<void> Function(int installerId, String? remarks)? assignInstallerOverride;

  const ManagerDetailScreen({
    super.key,
    required this.projectId,
    this.skipInitialFetch = false,
    this.initialData,
    this.initialInstallers,
    this.submitInventoryOverride,
    this.updateInventoryOverride,
    this.deleteInventoryOverride,
    this.fetchInstallersOverride,
    this.assignInstallerOverride,
  });

  @override
  State<ManagerDetailScreen> createState() => _ManagerDetailScreenState();
}

class _ManagerDetailScreenState extends State<ManagerDetailScreen> {
  final _api = ApiClient.instance;
  final _remarksCtrl = TextEditingController();

  bool _loading = true;
  bool _issuing = false;
  bool _dispatching = false;
  bool _loadingInstallers = false;

  Map<String, dynamic> _data = {};
  List<Map<String, dynamic>> _skus = [];
  List<Map<String, dynamic>> _issuedEntries = [];
  final List<_ManagerInvRow> _rows = [];

  List<Map<String, dynamic>> _installers = [];
  int? _selectedInstallerId;
  int? _expandedTooltipInstallerId;

  @override
  void initState() {
    super.initState();
    _rows.add(_ManagerInvRow());
    if (widget.skipInitialFetch) {
      _loading = false;
      if (widget.initialData != null) {
        _applyPacketData(widget.initialData!);
      }
      if (widget.initialInstallers != null) {
        _installers = widget.initialInstallers!;
      }
    } else {
      _loadDetail();
    }
  }

  @override
  void dispose() {
    _remarksCtrl.dispose();
    for (final r in _rows) {
      r.dispose();
    }
    super.dispose();
  }

  void _applyPacketData(Map<String, dynamic> raw) {
    _data = Map<String, dynamic>.from(raw);
    _skus = List<dynamic>.from(raw['available_inventory_skus'] ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    _issuedEntries = List<dynamic>.from(raw['inventory_issue_entries'] ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    final currentInst = raw['project']?['installer_id'];
    if (currentInst is num && _selectedInstallerId == null) {
      _selectedInstallerId = currentInst.toInt();
    }
  }

  Future<void> _loadDetail({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/manager/projects/${widget.projectId}');
      final raw = _api.unwrapData(res);
      if (!mounted) return;
      setState(() => _applyPacketData(raw));
      final pin = raw['consumer_details']?['pincode']?.toString();
      await _loadInstallers(pincode: pin);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadInstallers({String? pincode}) async {
    if (mounted) setState(() => _loadingInstallers = true);
    try {
      if (widget.fetchInstallersOverride != null) {
        final list = await widget.fetchInstallersOverride!();
        if (!mounted) return;
        setState(() => _installers = list);
        return;
      }

      final query = <String, dynamic>{};
      if (pincode != null && pincode.isNotEmpty) query['pincode'] = pincode;
      final res = await _api.get('/manager/installers/available', query: query);
      final data = _api.unwrapData(res);
      final list = List<dynamic>.from(data['installers'] ?? const [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      if (!mounted) return;
      setState(() => _installers = list);
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loadingInstallers = false);
    }
  }

  Future<void> _submitMaterials() async {
    final items = <Map<String, dynamic>>[];
    for (final row in _rows) {
      final qty = int.tryParse(row.qtyCtrl.text.trim()) ?? 0;
      if (row.itemId != null && qty > 0) {
        items.add({'inventory_item_id': row.itemId, 'quantity_used': qty});
      }
    }
    if (items.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Select at least one SKU and quantity.')),
      );
      return;
    }

    setState(() => _issuing = true);
    try {
      final Map<String, dynamic> respData;
      if (widget.submitInventoryOverride != null) {
        respData = await widget.submitInventoryOverride!(items);
      } else {
        final res = await _api.post('/manager/projects/${widget.projectId}/inventory-quantities', data: {'items': items});
        respData = _api.unwrapData(res);
      }

      if (!mounted) return;
      setState(() {
        _applyInvSummaryResponse(respData);
        for (final r in _rows) {
          r.dispose();
        }
        _rows
          ..clear()
          ..add(_ManagerInvRow());
      });
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Materials issued & warehouse stock deducted!')),
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      if (mounted) setState(() => _issuing = false);
    }
  }

  void _applyInvSummaryResponse(Map<String, dynamic> respData) {
    if (respData.containsKey('inventory_issue_entries')) {
      _issuedEntries = List<dynamic>.from(respData['inventory_issue_entries'] ?? const [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
    }
    if (respData.containsKey('solar_panel_quantity_taken')) {
      _data['solar_panel_quantity_taken'] = respData['solar_panel_quantity_taken'];
    }
    if (respData.containsKey('available_inventory_skus')) {
      _skus = List<dynamic>.from(respData['available_inventory_skus'] ?? const [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
    }
  }

  Future<void> _editIssuedEntry(Map<String, dynamic> entry) async {
    final txId = (entry['transaction_id'] as num?)?.toInt();
    if (txId == null) return;
    final ctrl = TextEditingController(text: (entry['quantity_used'] ?? 1).toString());
    final nextQty = await showDialog<int>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Edit ${entry['item_name'] ?? 'Material'} Qty'),
        content: TextField(
          controller: ctrl,
          keyboardType: TextInputType.number,
          decoration: const InputDecoration(labelText: 'Quantity Used'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () {
              final val = int.tryParse(ctrl.text.trim());
              if (val != null && val > 0) Navigator.pop(ctx, val);
            },
            child: const Text('Update'),
          ),
        ],
      ),
    );
    ctrl.dispose();
    if (nextQty == null) return;

    try {
      final respData = widget.updateInventoryOverride != null
          ? await widget.updateInventoryOverride!(txId, nextQty)
          : _api.unwrapData(await _api.put('/manager/projects/${widget.projectId}/inventory-quantities/$txId', data: {'quantity_used': nextQty}));
      if (!mounted) return;
      setState(() => _applyInvSummaryResponse(respData));
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Issued quantity updated.')));
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    }
  }

  Future<void> _deleteIssuedEntry(Map<String, dynamic> entry) async {
    final txId = (entry['transaction_id'] as num?)?.toInt();
    if (txId == null) return;
    try {
      final respData = widget.deleteInventoryOverride != null
          ? await widget.deleteInventoryOverride!(txId)
          : _api.unwrapData(await _api.delete('/manager/projects/${widget.projectId}/inventory-quantities/$txId'));
      if (!mounted) return;
      setState(() => _applyInvSummaryResponse(respData));
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Material restocked to inventory.')));
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    }
  }

  Future<void> _assignAndDispatch() async {
    if (_selectedInstallerId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Please select an Installer team first.')),
      );
      return;
    }

    setState(() => _dispatching = true);
    try {
      final remarks = _remarksCtrl.text.trim();
      if (widget.assignInstallerOverride != null) {
        await widget.assignInstallerOverride!(_selectedInstallerId!, remarks.isEmpty ? null : remarks);
      } else {
        await _api.post('/manager/projects/${widget.projectId}/assign-installer', data: {
          'installer_id': _selectedInstallerId,
          if (remarks.isNotEmpty) 'remarks': remarks,
        });
      }
      if (!mounted) return;
      final isReassign = _data['project']?['current_stage'] == 'installers_onsite';
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            isReassign
                ? 'Installer reassigned on ongoing installation!'
                : 'Installer assigned & Project dispatched!',
          ),
        ),
      );
      if (Navigator.of(context).canPop()) {
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      if (mounted) setState(() => _dispatching = false);
    }
  }

  Future<void> _openMedia(String? url) async {
    final resolved = ApiClient.resolveMediaUrl(url);
    if (resolved == null || resolved.isEmpty) return;
    final uri = Uri.tryParse(resolved);
    if (uri != null) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  @override
  Widget build(BuildContext context) {
    final proj = (_data['project'] as Map?) ?? const {};
    final consumer = (_data['consumer_details'] as Map?) ?? const {};
    final discrepancy = (_data['discrepancy'] as Map?) ?? const {};
    final assessment = (_data['site_assessment_form'] as Map?) ?? const {};
    final files = (_data['sales_executive_files'] as Map?) ?? const {};
    final quotes = List<dynamic>.from(_data['quotations'] ?? const []);
    final panelQty = (_data['solar_panel_quantity_taken'] as num?)?.toInt() ?? 0;
    final returnedByInstaller = _data['returned_by_installer'] == true || proj['returned_by_installer'] == true;
    final unavailableReason = (_data['installer_unavailable_reason'] ?? proj['installer_unavailable_reason'])
            ?.toString()
            .trim() ??
        '';
    final returnedByName = (_data['returned_by_installer_name'] ?? proj['returned_by_installer_name'])
        ?.toString()
        .trim();
    final stage = proj['current_stage']?.toString() ?? '';
    final isOngoing = stage == 'installers_onsite';
    final canAssignInstaller = stage.isEmpty || stage == 'manager_review' || isOngoing;
    final currentInstallerName = proj['installer']?['name']?.toString();

    return Scaffold(
      appBar: AppBar(
        title: Text('${proj['project_code'] ?? 'Project #${widget.projectId}'} • Manager'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(14),
              children: [
                if (returnedByInstaller || unavailableReason.isNotEmpty) ...[
                  Card(
                    color: const Color(0xFFFFF7ED),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                      side: const BorderSide(color: Color(0xFFFDBA74)),
                    ),
                    child: ListTile(
                      leading: const Icon(Icons.assignment_return_outlined, color: Color(0xFFC2410C)),
                      title: Text(
                        _formatReturnedByInstallerText(unavailableReason),
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5, color: Color(0xFF9A3412)),
                      ),
                      subtitle: Text(
                        (returnedByName != null && returnedByName.isNotEmpty)
                            ? 'Installer: $returnedByName • Reassignment needed'
                            : 'Reassignment needed',
                        style: const TextStyle(fontSize: 12, color: Color(0xFF7C2D12)),
                      ),
                    ),
                  ),
                  const SizedBox(height: 10),
                ],
                if (discrepancy['has_mismatch'] == true) ...[
                  Card(
                    color: Colors.red[50],
                    child: ListTile(
                      leading: const Icon(Icons.warning_amber_rounded, color: Colors.red),
                      title: const Text('Consumer Detail Discrepancy', style: TextStyle(fontWeight: FontWeight.bold, color: Color(0xFF991B1B))),
                      subtitle: Text('Mismatched: ${List<dynamic>.from(discrepancy['mismatched_fields'] ?? const []).join(', ')}'),
                      trailing: (discrepancy['download_url'] ?? discrepancy['discrepancy_pdf_r2_url']) != null
                          ? TextButton(
                              onPressed: () => _openMedia((discrepancy['download_url'] ?? discrepancy['discrepancy_pdf_r2_url'])?.toString()),
                              child: const Text('PDF'),
                            )
                          : null,
                    ),
                  ),
                  const SizedBox(height: 10),
                ],
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Consumer & Site Packet', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                        const SizedBox(height: 8),
                        Text('Name: ${consumer['consumer_name'] ?? '-'} (${consumer['capacity_kw'] ?? '-'} kW)', style: const TextStyle(fontSize: 13)),
                        Text('Phone: ${consumer['phone'] ?? '-'} • CA No: ${consumer['ca_number'] ?? '-'}', style: const TextStyle(fontSize: 12)),
                        Text('Address: ${consumer['address'] ?? '-'} (PIN ${consumer['pincode'] ?? '-'})', style: const TextStyle(fontSize: 12)),
                        if (assessment.isNotEmpty) ...[
                          const Divider(height: 16),
                          Text('Roof: ${assessment['roof_type'] ?? '-'} • Modules: ${assessment['no_of_modules'] ?? '-'} x ${assessment['module_wp'] ?? '-'} Wp', style: const TextStyle(fontSize: 12)),
                          Text('Make: ${assessment['inverter_make'] ?? '-'} / ${assessment['module_make'] ?? '-'}', style: const TextStyle(fontSize: 12)),
                        ],
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          runSpacing: 6,
                          children: [
                            if (files['site_assessment_download_url'] != null || files['site_assessment_pdf_r2_url'] != null)
                              OutlinedButton(
                                onPressed: () => _openMedia((files['site_assessment_download_url'] ?? files['site_assessment_pdf_r2_url'])?.toString()),
                                child: const Text('Assessment PDF'),
                              ),
                            if (files['agreement_download_url'] != null || files['vendor_customer_agreement_pdf_r2_url'] != null)
                              OutlinedButton(
                                onPressed: () => _openMedia((files['agreement_download_url'] ?? files['vendor_customer_agreement_pdf_r2_url'])?.toString()),
                                child: const Text('Vendor Agreement'),
                              ),
                            for (final q in quotes)
                              if ((q['download_url'] ?? q['pdf_r2_url']) != null)
                                OutlinedButton(
                                  onPressed: () => _openMedia((q['download_url'] ?? q['pdf_r2_url'])?.toString()),
                                  child: Text('Quote ${q['quote_number'] ?? ''}'),
                                ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // Materials Taken from Inventory Card
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Expanded(
                              child: Text('Materials Taken from Inventory', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(color: Colors.amber[100], borderRadius: BorderRadius.circular(12)),
                              child: Text('Panels: $panelQty', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        if (_issuedEntries.isNotEmpty) ...[
                          const Text('Issued Materials', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12.5, color: Color(0xFF065F46))),
                          const SizedBox(height: 6),
                          for (final entry in _issuedEntries)
                            ListTile(
                              dense: true,
                              contentPadding: EdgeInsets.zero,
                              title: Text('${entry['item_name']} (${entry['sku']})', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                              subtitle: Text('Issued: ${entry['quantity_used']} ${entry['unit'] ?? 'nos'}'),
                              trailing: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  IconButton(
                                    tooltip: 'Edit Qty',
                                    icon: const Icon(Icons.edit_outlined, size: 18),
                                    onPressed: () => _editIssuedEntry(entry),
                                  ),
                                  IconButton(
                                    tooltip: 'Remove & Restock',
                                    icon: const Icon(Icons.delete_outline, size: 18, color: Colors.red),
                                    onPressed: () => _deleteIssuedEntry(entry),
                                  ),
                                ],
                              ),
                            ),
                          const Divider(),
                        ],
                        for (int i = 0; i < _rows.length; i++) ...[
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Expanded(
                                flex: 3,
                                child: DropdownButtonFormField<int>(
                                  key: ValueKey('manager_inventory_dropdown_$i'),
                                  initialValue: _rows[i].itemId,
                                  isExpanded: true,
                                  decoration: const InputDecoration(labelText: 'Warehouse SKU', isDense: true),
                                  items: _skus.map((sku) {
                                    final id = (sku['id'] as num).toInt();
                                    final avail = (sku['available_quantity'] as num?)?.toInt() ?? 0;
                                    final unit = sku['unit']?.toString() ?? 'nos';
                                    final availSuffix = unit == 'meters' ? '${avail}m' : '$avail';
                                    return DropdownMenuItem<int>(
                                      value: id,
                                      child: Text(
                                        '${sku['item_name']} (Avail: $availSuffix)',
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(fontSize: 12.5),
                                      ),
                                    );
                                  }).toList(),
                                  onChanged: (v) => setState(() => _rows[i].itemId = v),
                                ),
                              ),
                              const SizedBox(width: 8),
                              SizedBox(
                                width: 76,
                                child: TextField(
                                  key: ValueKey('manager_inventory_qty_$i'),
                                  controller: _rows[i].qtyCtrl,
                                  keyboardType: TextInputType.number,
                                  decoration: const InputDecoration(labelText: 'Qty', isDense: true),
                                ),
                              ),
                              if (_rows.length > 1)
                                IconButton(
                                  key: ValueKey('manager_remove_inventory_row_$i'),
                                  icon: const Icon(Icons.close, color: Colors.red),
                                  onPressed: () {
                                    setState(() {
                                      _rows[i].dispose();
                                      _rows.removeAt(i);
                                    });
                                  },
                                ),
                            ],
                          ),
                          const SizedBox(height: 10),
                        ],
                        OutlinedButton.icon(
                          onPressed: () => setState(() => _rows.add(_ManagerInvRow())),
                          icon: const Icon(Icons.add),
                          label: const Text('+ Add Item'),
                        ),
                        const SizedBox(height: 10),
                        ElevatedButton.icon(
                          onPressed: _issuing ? null : _submitMaterials,
                          icon: const Icon(Icons.inventory_2_outlined),
                          label: Text(_issuing ? 'Deducting Stock...' : 'Issue & Deduct Materials'),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // Assign Installer Team Card
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Text(
                                isOngoing ? 'Monitor / Reassign Installer Team' : 'Assign Installer Team',
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                              ),
                            ),
                            IconButton(
                              tooltip: 'Refresh Availability',
                              onPressed: _loadingInstallers
                                  ? null
                                  : () => _loadInstallers(pincode: consumer['pincode']?.toString()),
                              icon: const Icon(Icons.refresh),
                            ),
                          ],
                        ),
                        if (currentInstallerName != null && currentInstallerName.isNotEmpty) ...[
                          const SizedBox(height: 6),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                            decoration: BoxDecoration(
                              color: const Color(0xFFEFF6FF),
                              border: Border.all(color: const Color(0xFFBFDBFE)),
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              'Currently Assigned: $currentInstallerName • ${isOngoing ? 'Ongoing Installation' : stage}',
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF1E3A8A)),
                            ),
                          ),
                        ],
                        const SizedBox(height: 6),
                        const Text(
                          'Sorted by lowest active installation workload first. Tap workload info to inspect assigned sites.',
                          style: TextStyle(fontSize: 11.5, color: Colors.black54),
                        ),
                        const SizedBox(height: 8),
                        if (_loadingInstallers && _installers.isEmpty)
                          const Center(child: Padding(padding: EdgeInsets.all(12), child: CircularProgressIndicator()))
                        else if (_installers.isEmpty)
                          const Text('No active installers available.', style: TextStyle(color: Colors.red))
                        else
                          RadioGroup<int>(
                            groupValue: _selectedInstallerId,
                            onChanged: (v) => setState(() => _selectedInstallerId = v),
                            child: Column(
                              children: _installers.map((inst) {
                                final id = (inst['id'] as num).toInt();
                                final activeCount = (inst['active_projects_count'] as num?)?.toInt() ??
                                    ((inst['active_installations_count'] as num?)?.toInt() ?? 0);
                                final upcoming = (inst['upcoming_count'] as num?)?.toInt() ?? 0;
                                final undergoing = (inst['undergoing_count'] as num?)?.toInt() ?? 0;
                                final activeSites = List<dynamic>.from(inst['active_projects'] ?? const []);
                                final isTooltipExpanded = _expandedTooltipInstallerId == id;

                                return Column(
                                  crossAxisAlignment: CrossAxisAlignment.stretch,
                                  children: [
                                    RadioListTile<int>(
                                      value: id,
                                      contentPadding: EdgeInsets.zero,
                                      title: Row(
                                        children: [
                                          Expanded(
                                            child: Text(
                                              inst['name']?.toString() ?? 'Installer #$id',
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5),
                                            ),
                                          ),
                                          Tooltip(
                                            message: '$activeCount active ($upcoming upcoming, $undergoing undergoing)',
                                            child: InkWell(
                                              onTap: () => setState(() {
                                                _expandedTooltipInstallerId = isTooltipExpanded ? null : id;
                                              }),
                                              child: Container(
                                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                                decoration: BoxDecoration(
                                                  color: activeCount == 0 ? Colors.green[100] : Colors.amber[100],
                                                  borderRadius: BorderRadius.circular(12),
                                                ),
                                                child: Row(
                                                  mainAxisSize: MainAxisSize.min,
                                                  children: [
                                                    Text(
                                                      activeCount == 0 ? 'Available' : '$activeCount Active',
                                                      style: TextStyle(
                                                        fontSize: 11,
                                                        fontWeight: FontWeight.bold,
                                                        color: activeCount == 0 ? const Color(0xFF065F46) : const Color(0xFF92400E),
                                                      ),
                                                    ),
                                                    const SizedBox(width: 4),
                                                    const Icon(Icons.info_outline, size: 14),
                                                  ],
                                                ),
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                      subtitle: Text(
                                        '${inst['employee_code'] ?? 'NO-CODE'} • $activeCount Active ($upcoming Upcoming, $undergoing Undergoing)',
                                        style: const TextStyle(fontSize: 11.5),
                                      ),
                                    ),
                                    if (isTooltipExpanded)
                                      Container(
                                        margin: const EdgeInsets.only(bottom: 8, left: 12, right: 8),
                                        padding: const EdgeInsets.all(10),
                                        decoration: BoxDecoration(
                                          color: const Color(0xFF0F172A),
                                          borderRadius: BorderRadius.circular(10),
                                        ),
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              '${inst['name']} — Live Workload',
                                              style: const TextStyle(color: Color(0xFFFCD34D), fontWeight: FontWeight.bold, fontSize: 12),
                                            ),
                                            const SizedBox(height: 4),
                                            Text(
                                              'Upcoming: $upcoming • Undergoing: $undergoing • Total: $activeCount',
                                              style: const TextStyle(color: Colors.white70, fontSize: 11.5),
                                            ),
                                            if (activeSites.isNotEmpty) ...[
                                              const SizedBox(height: 4),
                                              for (final site in activeSites)
                                                Text(
                                                  '• ${site['project_code']}: ${site['consumer_name'] ?? '-'} (${site['status']})',
                                                  style: const TextStyle(color: Colors.white, fontSize: 11),
                                                ),
                                            ] else
                                              const Padding(
                                                padding: EdgeInsets.only(top: 4),
                                                child: Text(
                                                  'Free now — ready for immediate assignment.',
                                                  style: TextStyle(color: Colors.greenAccent, fontSize: 11),
                                                ),
                                              ),
                                          ],
                                        ),
                                      ),
                                  ],
                                );
                              }).toList(),
                            ),
                          ),
                        if (canAssignInstaller) ...[
                          const SizedBox(height: 8),
                          TextField(
                            controller: _remarksCtrl,
                            decoration: const InputDecoration(
                              labelText: 'Optional Dispatch / Reassignment Remarks',
                              isDense: true,
                            ),
                          ),
                          const SizedBox(height: 12),
                          SizedBox(
                            height: 48,
                            child: ElevatedButton.icon(
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFFF59E0B),
                                foregroundColor: const Color(0xFF0F172A),
                              ),
                              onPressed: _dispatching ? null : _assignAndDispatch,
                              icon: const Icon(Icons.send_rounded),
                              label: Text(
                                _dispatching
                                    ? 'Saving...'
                                    : (isOngoing ? 'Reassign Installer' : 'Assign Installer & Dispatch'),
                                style: const TextStyle(fontWeight: FontWeight.bold),
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ),
              ],
            ),
    );
  }
}
