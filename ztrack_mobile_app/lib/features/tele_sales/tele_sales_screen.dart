import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import '../../core/widgets/supervisor_assign_control.dart';
import '../../core/widgets/ztrack_scaffold.dart';
import 'website_data_screen.dart';

bool canTeleSalesAssignVisit(Map<String, dynamic> lead) {
  final stage = (lead['current_stage'] ?? '').toString().toLowerCase();
  return const {'lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up'}.contains(stage);
}

String formatLeadVisitDate(dynamic raw) {
  if (raw == null) return '';
  final s = raw.toString().trim();
  if (s.length >= 10) return s.substring(0, 10);
  return s;
}

class TeleSalesScreen extends StatefulWidget {
  final int initialTabIndex;
  final Future<Map<String, dynamic>> Function()? fetchOverride;
  final Future<Map<String, dynamic>> Function(
    int leadId,
    String callbackDate,
    String reason,
    String remarks,
  )? logFollowUpOverride;
  final Future<Map<String, dynamic>> Function(int leadId)? forwardToSalesOverride;

  const TeleSalesScreen({
    super.key,
    this.initialTabIndex = 0,
    this.fetchOverride,
    this.logFollowUpOverride,
    this.forwardToSalesOverride,
  });

  @override
  State<TeleSalesScreen> createState() => _TeleSalesScreenState();
}

class _TeleSalesScreenState extends State<TeleSalesScreen> with SingleTickerProviderStateMixin {
  final _api = ApiClient.instance;
  late TabController _tabController;
  List<dynamic> _currentLeads = [];
  List<dynamic> _followUpLeads = [];
  List<dynamic> _assignedLeads = [];
  int _currentPage = 1;
  int _currentLastPage = 1;
  int _followUpPage = 1;
  int _followUpLastPage = 1;
  int _assignedPage = 1;
  int _assignedLastPage = 1;
  bool _loadingMore = false;
  bool _loading = true;
  int? _forwardingLeadId;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(
      length: 4,
      vsync: this,
      initialIndex: widget.initialTabIndex.clamp(0, 3),
    );
    _fetchData();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _openExternalUrl(String? rawUrl) async {
    final resolved = ApiClient.resolveMediaUrl(rawUrl);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  void _sortFollowUpLeads() {
    _followUpLeads.sort((a, b) {
      final da = (a as Map)['next_follow_up_at']?.toString() ?? '9999-12-31';
      final db = (b as Map)['next_follow_up_at']?.toString() ?? '9999-12-31';
      return da.compareTo(db);
    });
  }

  Future<void> _fetchData({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      if (widget.fetchOverride != null) {
        final data = await widget.fetchOverride!();
        if (!mounted) return;
        setState(() {
          _currentLeads = List<dynamic>.from(data['current'] ?? []);
          _followUpLeads = List<dynamic>.from(data['follow_up'] ?? []);
          _assignedLeads = List<dynamic>.from(data['visit_assigned'] ?? []);
          _sortFollowUpLeads();
        });
        return;
      }

      final results = await Future.wait([
        _api.get('/telesales/leads', query: {'tab': 'current', 'per_page': 25, 'page': 1}),
        _api.get('/telesales/leads', query: {'tab': 'follow_up', 'per_page': 25, 'page': 1}),
        _api.get('/telesales/leads', query: {'tab': 'visit_assigned', 'per_page': 25, 'page': 1}),
      ]);
      final currentData = _api.unwrapData(results[0]);
      final followUpData = _api.unwrapData(results[1]);
      final assignedData = _api.unwrapData(results[2]);
      final currentPag = currentData['leads'] as Map?;
      final followPag = followUpData['leads'] as Map?;
      final assignedPag = assignedData['leads'] as Map?;
      if (!mounted) return;
      setState(() {
        _currentLeads = List<dynamic>.from(currentPag?['data'] ?? []);
        _followUpLeads = List<dynamic>.from(followPag?['data'] ?? []);
        _assignedLeads = List<dynamic>.from(assignedPag?['data'] ?? []);
        _currentPage = (currentPag?['current_page'] as num?)?.toInt() ?? 1;
        _currentLastPage = (currentPag?['last_page'] as num?)?.toInt() ?? 1;
        _followUpPage = (followPag?['current_page'] as num?)?.toInt() ?? 1;
        _followUpLastPage = (followPag?['last_page'] as num?)?.toInt() ?? 1;
        _assignedPage = (assignedPag?['current_page'] as num?)?.toInt() ?? 1;
        _assignedLastPage = (assignedPag?['last_page'] as num?)?.toInt() ?? 1;
        _sortFollowUpLeads();
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMoreTab(String tab) async {
    if (_loadingMore || widget.fetchOverride != null) return;
    final int currentPage = tab == 'follow_up'
        ? _followUpPage
        : (tab == 'visit_assigned' ? _assignedPage : _currentPage);
    final int lastPage = tab == 'follow_up'
        ? _followUpLastPage
        : (tab == 'visit_assigned' ? _assignedLastPage : _currentLastPage);
    if (currentPage >= lastPage) return;

    setState(() => _loadingMore = true);
    try {
      final nextPage = currentPage + 1;
      final res = await _api.get('/telesales/leads', query: {'tab': tab, 'per_page': 25, 'page': nextPage});
      final data = _api.unwrapData(res);
      final pag = data['leads'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? []);
      if (!mounted) return;
      setState(() {
        final target = tab == 'follow_up'
            ? _followUpLeads
            : (tab == 'visit_assigned' ? _assignedLeads : _currentLeads);
        final existingIds = target.map((x) => x['id']).toSet();
        for (final item in incoming) {
          if (!existingIds.contains(item['id'])) {
            target.add(item);
          }
        }
        final resolvedPage = (pag?['current_page'] as num?)?.toInt() ?? nextPage;
        final resolvedLast = (pag?['last_page'] as num?)?.toInt() ?? lastPage;
        if (tab == 'follow_up') {
          _followUpPage = resolvedPage;
          _followUpLastPage = resolvedLast;
          _sortFollowUpLeads();
        } else if (tab == 'visit_assigned') {
          _assignedPage = resolvedPage;
          _assignedLastPage = resolvedLast;
        } else {
          _currentPage = resolvedPage;
          _currentLastPage = resolvedLast;
        }
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _createDirectLead() async {
    final nameCtrl = TextEditingController();
    final phoneCtrl = TextEditingController();
    final addrCtrl = TextEditingController();
    final pinCtrl = TextEditingController();
    final capCtrl = TextEditingController(text: '3');
    final wpCtrl = TextEditingController(text: '550');
    final waLocCtrl = TextEditingController();
    String connType = 'residential';

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('New Direct Call Lead'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Consumer Name *')),
                const SizedBox(height: 8),
                TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Mobile (10 digits) *')),
                const SizedBox(height: 8),
                TextField(controller: pinCtrl, keyboardType: TextInputType.number, maxLength: 6, decoration: const InputDecoration(labelText: 'Pincode *', counterText: '')),
                const SizedBox(height: 8),
                TextField(controller: addrCtrl, decoration: const InputDecoration(labelText: 'Address *')),
                const SizedBox(height: 8),
                TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW) *')),
                const SizedBox(height: 8),
                TextField(controller: wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Panel Capacity (Wp)')),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: connType,
                  items: const [
                    DropdownMenuItem(value: 'residential', child: Text('Residential')),
                    DropdownMenuItem(value: 'commercial', child: Text('Commercial')),
                    DropdownMenuItem(value: 'rwa_society', child: Text('RWA/Society')),
                  ],
                  onChanged: (v) => setS(() => connType = v!),
                  decoration: const InputDecoration(labelText: 'Connection Type'),
                ),
                const SizedBox(height: 8),
                TextField(controller: waLocCtrl, decoration: const InputDecoration(labelText: 'WhatsApp Location Link (opt)')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                try {
                  final res = await _api.post('/telesales/leads', data: {
                    'consumer_name': nameCtrl.text.trim(),
                    'phone': phoneCtrl.text.trim(),
                    'pincode': pinCtrl.text.trim(),
                    'address': addrCtrl.text.trim(),
                    'capacity_kw': double.tryParse(capCtrl.text) ?? 3,
                    'panel_capacity_wp': int.tryParse(wpCtrl.text) ?? 550,
                    'connection_type': connType,
                    if (waLocCtrl.text.trim().isNotEmpty) 'whatsapp_location_link': waLocCtrl.text.trim(),
                  });
                  final data = _api.unwrapData(res);
                  _showMsg('Lead ${data['reference_no'] ?? ''} created!');
                  _fetchData();
                } catch (e) {
                  _showMsg(ApiClient.extractErrorMessage(e));
                }
              },
              child: const Text('Create Lead'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _generateQuote(Map<String, dynamic> lead) async {
    final rateCtrl = TextEditingController(text: '55000');
    final capCtrl = TextEditingController(text: (lead['capacity_kw'] ?? 3).toString());
    final wpCtrl = TextEditingController(text: (lead['panel_capacity_wp'] ?? 550).toString());
    final leadState = (lead['state'] ?? '').toString().trim().toLowerCase();
    String selectedState = const {'up', 'u.p.', 'uttar pradesh'}.contains(leadState) ? 'UP' : 'Delhi';

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: Text('Quote for ${lead['consumer_name']}'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW)')),
              const SizedBox(height: 8),
              TextField(controller: wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Panel Capacity (Wp)')),
              const SizedBox(height: 8),
              TextField(controller: rateCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Rate per kW (INR)')),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                initialValue: selectedState,
                decoration: const InputDecoration(labelText: 'State (Subsidy Scheme)'),
                items: const [
                  DropdownMenuItem(value: 'Delhi', child: Text('Delhi (Rs. 1,56,000)')),
                  DropdownMenuItem(value: 'UP', child: Text('Uttar Pradesh (Rs. 1,08,000)')),
                ],
                onChanged: (v) => setS(() => selectedState = v ?? 'Delhi'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                try {
                  final res = await _api.post('/telesales/leads/${lead['id']}/quotation', data: {
                    'capacity': double.tryParse(capCtrl.text) ?? lead['capacity_kw'],
                    'panel_capacity_wp': int.tryParse(wpCtrl.text) ?? 550,
                    'rate': double.tryParse(rateCtrl.text) ?? 55000,
                    'state': selectedState,
                    'statesubsidy': 'Yes',
                    'centralsubsidy': 'Yes',
                  });
                final data = _api.unwrapData(res);
                final pdfUrl = ApiClient.resolveMediaUrl(data['pdf_r2_url']?.toString());
                final wa = data['whatsapp_share_url']?.toString();
                if (mounted) {
                  showDialog(
                    context: context,
                    builder: (dCtx) => AlertDialog(
                      title: Text('Quotation ${data['quote_number'] ?? ''} Ready'),
                      content: Text('Net Payable: Rs. ${data['calculations']?['net_payable'] ?? '-'}'),
                      actions: [
                        if (pdfUrl != null)
                          TextButton.icon(
                            onPressed: () => _openExternalUrl(pdfUrl),
                            icon: const Icon(Icons.picture_as_pdf),
                            label: const Text('Open R2 PDF'),
                          ),
                        if (wa != null)
                          ElevatedButton.icon(
                            onPressed: () => _openExternalUrl(wa),
                            icon: const Icon(Icons.share),
                            label: const Text('WhatsApp'),
                          ),
                      ],
                    ),
                  );
                  _fetchData();
                }
              } catch (e) {
                _showMsg(ApiClient.extractErrorMessage(e));
              }
            },
            child: const Text('Generate PDF'),
          ),
        ],
        ),
      ),
    );
  }

  Future<void> _logFollowUp(Map<String, dynamic> lead) async {
    final remarksCtrl = TextEditingController();
    String reason = 'need_time';
    String callbackDate = DateTime.now().add(const Duration(days: 1)).toIso8601String().substring(0, 10);

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: Text('Log Follow-Up — ${lead['consumer_name']}'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              InkWell(
                onTap: () async {
                  final picked = await showDatePicker(
                    context: ctx,
                    initialDate: DateTime.tryParse(callbackDate) ?? DateTime.now().add(const Duration(days: 1)),
                    firstDate: DateTime.now(),
                    lastDate: DateTime.now().add(const Duration(days: 365)),
                  );
                  if (picked != null) {
                    setS(() => callbackDate = picked.toIso8601String().substring(0, 10));
                  }
                },
                child: InputDecorator(
                  decoration: const InputDecoration(
                    labelText: 'Callback Date',
                    suffixIcon: Icon(Icons.calendar_today, size: 18),
                  ),
                  child: Text(callbackDate),
                ),
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<String>(
                initialValue: reason,
                items: const [
                  DropdownMenuItem(value: 'need_time', child: Text('Need Time')),
                  DropdownMenuItem(value: 'price_concern', child: Text('Price Concern')),
                  DropdownMenuItem(value: 'not_reachable', child: Text('Not Reachable')),
                  DropdownMenuItem(value: 'site_issue', child: Text('Site Issue')),
                  DropdownMenuItem(value: 'other', child: Text('Other')),
                ],
                onChanged: (v) => setS(() => reason = v!),
                decoration: const InputDecoration(labelText: 'Reason'),
              ),
              const SizedBox(height: 10),
              TextField(controller: remarksCtrl, maxLines: 3, decoration: const InputDecoration(labelText: 'Remarks *')),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                final remarks = remarksCtrl.text.trim().isEmpty
                    ? 'Follow-up logged by Tele-Sales'
                    : remarksCtrl.text.trim();
                try {
                  Map<String, dynamic> data;
                  if (widget.logFollowUpOverride != null) {
                    data = await widget.logFollowUpOverride!(
                      lead['id'] as int,
                      callbackDate,
                      reason,
                      remarks,
                    );
                  } else {
                    final res = await _api.post('/telesales/leads/${lead['id']}/follow-up', data: {
                      'callback_date': callbackDate,
                      'reason': reason,
                      'remarks': remarks,
                    });
                    data = _api.unwrapData(res);
                  }

                  final updatedLead = data['lead'] is Map
                      ? Map<String, dynamic>.from(data['lead'] as Map)
                      : {
                          ...lead,
                          'current_stage': 'tele_follow_up',
                          'next_follow_up_at': '$callbackDate 10:00:00',
                          'follow_up_remarks': remarks,
                          'can_assign_visit': true,
                        };

                  if (!mounted) return;
                  setState(() {
                    _currentLeads.removeWhere((x) => x['id'] == lead['id']);
                    _assignedLeads.removeWhere((x) => x['id'] == lead['id']);
                    _followUpLeads.removeWhere((x) => x['id'] == lead['id']);
                    _followUpLeads.add(updatedLead);
                    _sortFollowUpLeads();
                  });

                  _showMsg('Moved to Follow-Ups — Assign Visit re-enabled.');
                  if (widget.fetchOverride == null) {
                    _fetchData(showLoader: false);
                  }
                } catch (e) {
                  _showMsg(ApiClient.extractErrorMessage(e));
                }
              },
              child: const Text('Save Follow-Up'),
            ),
          ],
        ),
      ),
    );
  }

  Future<Map<String, dynamic>?> _forwardToSales(Map<String, dynamic> lead) async {
    if (!canTeleSalesAssignVisit(lead)) return null;
    final leadId = (lead['id'] as num).toInt();
    if (_forwardingLeadId == leadId) return null;
    if (mounted) setState(() => _forwardingLeadId = leadId);
    try {
      final Map<String, dynamic> data;
      if (widget.forwardToSalesOverride != null) {
        data = await widget.forwardToSalesOverride!(leadId);
      } else {
        final res = await _api.post('/telesales/leads/$leadId/forward-to-sales');
        data = _api.unwrapData(res);
      }
      final rawUpdated = data['lead'] is Map ? data['lead'] : data;
      final updatedLead = rawUpdated is Map ? Map<String, dynamic>.from(rawUpdated) : null;
      if (mounted) {
        setState(() {
          _currentLeads.removeWhere((x) => x['id'] == leadId);
          _followUpLeads.removeWhere((x) => x['id'] == leadId);
          if (updatedLead != null) {
            _assignedLeads.removeWhere((x) => x['id'] == leadId);
            _assignedLeads.insert(0, updatedLead);
          }
        });
      }
      _showMsg('Lead forwarded to Sales Executive Team!');
      if (widget.fetchOverride == null && widget.forwardToSalesOverride == null) {
        _fetchData(showLoader: false);
      }
      return updatedLead;
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
      return null;
    } finally {
      if (mounted) setState(() => _forwardingLeadId = null);
    }
  }

  Future<void> _markLost(Map<String, dynamic> lead) async {
    try {
      await _api.put('/leads/${lead['id']}', data: {'current_stage': 'lost'});
      if (!mounted) return;
      setState(() {
        _currentLeads.removeWhere((x) => x['id'] == lead['id']);
        _followUpLeads.removeWhere((x) => x['id'] == lead['id']);
      });
      _showMsg('Lead marked lost.');
      _fetchData(showLoader: false);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    }
  }

  Future<void> _openLeadDetail(Map<String, dynamic> lead) async {
    await AppRoutes.pushNamed<void>(
      context,
      AppRoutes.teleSalesLeadDetail,
      arguments: TeleSalesLeadDetailArgs(
        lead: lead,
        fetchOnInit: true,
        onGenerateQuote: () => _generateQuote(lead),
        onAssignVisit: () => _forwardToSales(lead),
        onForwardToSales: () => _forwardToSales(lead),
        onLogFollowUp: () => _logFollowUp(lead),
        onOpenUrl: _openExternalUrl,
      ),
      fallbackBuilder: (_) => TeleSalesLeadDetailScreen(
        lead: lead,
        fetchOnInit: true,
        onGenerateQuote: () => _generateQuote(lead),
        onAssignVisit: () => _forwardToSales(lead),
        onForwardToSales: () => _forwardToSales(lead),
        onLogFollowUp: () => _logFollowUp(lead),
        onOpenUrl: _openExternalUrl,
      ),
    );
    _fetchData();
  }

  Widget _buildLeadList(
    List<dynamic> items, {
    required String tabKey,
    required int currentPage,
    required int lastPage,
    required String emptyMessage,
    bool showLostAction = false,
  }) {
    if (items.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetchData,
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 40),
            Center(child: Text(emptyMessage, style: TextStyle(color: Colors.grey[600]))),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _fetchData,
      child: ListView.builder(
        padding: const EdgeInsets.all(12),
        itemCount: items.length + (currentPage < lastPage ? 1 : 0),
        itemBuilder: (_, i) {
          if (i >= items.length) {
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Center(
                child: OutlinedButton(
                  onPressed: _loadingMore ? null : () => _loadMoreTab(tabKey),
                  child: Text(_loadingMore ? 'Loading...' : 'Load More Leads'),
                ),
              ),
            );
          }
          final l = items[i] as Map<String, dynamic>;
          final isPost = l['payment_mode'] == 'post_connection';
          final isWebsite = l['source'] == 'website_form';
          final quotes = List<dynamic>.from(l['quotations'] ?? []);
          final canAssign = canTeleSalesAssignVisit(l);
          final execName = l['sales_executive']?['name']?.toString();
          final teleMemberName = l['tele_sales']?['name']?.toString();
          final isSupervisor = context.read<AuthProvider>().isSupervisor;
          final isForwarding = _forwardingLeadId == l['id'];
          final visitDate = formatLeadVisitDate(l['scheduled_visit_date']);
          final followUpDate = formatLeadVisitDate(l['next_follow_up_at'] ?? l['latest_follow_up']?['callback_date']);
          final followUpRemarks = (l['follow_up_remarks'] ?? l['latest_follow_up']?['remarks'])?.toString();

          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () => _openLeadDetail(l),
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
                            '${l['reference_no']} • ${l['consumer_name']}',
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                        ),
                        Chip(
                          backgroundColor: isPost ? Colors.green[50] : Colors.amber[50],
                          label: Text(
                            '${l['capacity_kw']} kW • ${isPost ? 'Post-Conn' : 'Pre-Pay'}',
                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                          ),
                        ),
                      ],
                    ),
                    Text(
                      '${l['phone']} | PIN ${l['pincode']} | Stage: ${l['current_stage']}',
                      style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                    ),
                    if ((l['remark'] ?? '').toString().trim().isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          'Website Remark: ${l['remark']}',
                          style: TextStyle(fontSize: 12, color: Colors.amber[900], fontWeight: FontWeight.w600),
                        ),
                      ),
                    Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: Wrap(
                        spacing: 6,
                        runSpacing: 4,
                        children: [
                          Chip(
                            visualDensity: VisualDensity.compact,
                            materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                            backgroundColor: isWebsite ? Colors.lightBlue[50] : Colors.deepPurple[50],
                            label: Text(
                              isWebsite ? 'Website Inquiry' : 'Direct Call',
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w600,
                                color: isWebsite ? Colors.lightBlue[900] : Colors.deepPurple[900],
                              ),
                            ),
                          ),
                          if (isSupervisor)
                            Chip(
                              visualDensity: VisualDensity.compact,
                              materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                              backgroundColor: teleMemberName != null ? Colors.teal[50] : Colors.amber[50],
                              label: Text(
                                teleMemberName != null ? 'Member: $teleMemberName' : 'Unassigned (Supervisor)',
                                style: TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w600,
                                  color: teleMemberName != null ? Colors.teal[900] : Colors.amber[900],
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                    if (followUpDate.isNotEmpty || (followUpRemarks != null && followUpRemarks.isNotEmpty))
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          '${followUpDate.isNotEmpty ? 'Follow-Up: $followUpDate' : ''}${followUpDate.isNotEmpty && followUpRemarks != null ? ' • ' : ''}${followUpRemarks ?? ''}',
                          style: TextStyle(fontSize: 12, color: Colors.blue[800], fontWeight: FontWeight.w600),
                        ),
                      ),
                    if (quotes.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Wrap(
                          spacing: 6,
                          children: quotes.map((q) {
                            return ActionChip(
                              avatar: const Icon(Icons.picture_as_pdf, size: 14),
                              label: Text('${q['quote_number']} PDF', style: const TextStyle(fontSize: 11)),
                              onPressed: () => _openExternalUrl(q['pdf_r2_url']?.toString()),
                            );
                          }).toList(),
                        ),
                      ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        OutlinedButton.icon(
                          onPressed: () => _generateQuote(l),
                          icon: const Icon(Icons.picture_as_pdf, size: 16),
                          label: const Text('Quote'),
                        ),
                        if (!const {'closed', 'lost'}.contains(l['current_stage']))
                          OutlinedButton.icon(
                            onPressed: () => _logFollowUp(l),
                            icon: const Icon(Icons.phone_callback, size: 16),
                            label: const Text('Follow-Up'),
                          ),
                        if (isSupervisor)
                          OutlinedButton.icon(
                            onPressed: () async {
                              final ok = await showSupervisorAssignMemberSheet(
                                context,
                                recordId: l['id'] as int,
                                recordLabel: l['reference_no']?.toString() ?? 'Lead',
                                isLead: true,
                                currentAssigneeId: (l['tele_sales_id'] as num?)?.toInt(),
                              );
                              if (ok && mounted) _fetchData(showLoader: false);
                            },
                            icon: const Icon(Icons.supervisor_account, size: 16),
                            label: const Text('Assign Member'),
                          ),
                        if (canAssign)
                          ElevatedButton.icon(
                            onPressed: isForwarding ? null : () => _forwardToSales(l),
                            icon: const Icon(Icons.send, size: 16),
                            label: Text(isForwarding ? 'Forwarding...' : 'Forward to Sales Executive Team'),
                          )
                        else
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
                            decoration: BoxDecoration(
                              color: Colors.green[50],
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(color: Colors.green[200]!),
                            ),
                            child: Text(
                              execName != null
                                  ? 'Assigned: $execName${visitDate.isNotEmpty ? ' ($visitDate)' : ''}'
                                  : (l['current_stage'] == 'visit_assigned'
                                      ? 'Forwarded to Sales Exec Team (Pending Assignment)'
                                      : 'Stage: ${l['current_stage']}'),
                              style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Colors.green[900]),
                            ),
                          ),
                        if (showLostAction)
                          TextButton(
                            onPressed: () => _markLost(l),
                            child: const Text('Mark Lost', style: TextStyle(color: Colors.red, fontSize: 12)),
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
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.teleSalesTitle,
      extraActions: [
        IconButton(
          tooltip: 'Data from Website',
          icon: const Icon(Icons.public_rounded),
          onPressed: () async {
            await AppRoutes.pushNamed<void>(
              context,
              AppRoutes.teleSalesWebsiteData,
              fallbackBuilder: (_) => const WebsiteDataScreen(),
            );
            if (mounted && widget.fetchOverride == null) {
              _fetchData(showLoader: false);
            }
          },
        ),
      ],
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _createDirectLead,
        icon: const Icon(Icons.add_call),
        label: const Text('New Lead'),
      ),
      body: Column(
        children: [
          TabBar(
            controller: _tabController,
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            tabs: [
              Tab(text: 'Current (${_currentLeads.length})'),
              Tab(text: 'Follow-Ups (${_followUpLeads.length})'),
              Tab(text: 'Assigned (${_assignedLeads.length})'),
              const Tab(text: 'Data from Website'),
            ],
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : TabBarView(
                    controller: _tabController,
                    children: [
                      _buildLeadList(
                        _currentLeads,
                        tabKey: 'current',
                        currentPage: _currentPage,
                        lastPage: _currentLastPage,
                        emptyMessage: 'No current / new prospects waiting.',
                      ),
                      _buildLeadList(
                        _followUpLeads,
                        tabKey: 'follow_up',
                        currentPage: _followUpPage,
                        lastPage: _followUpLastPage,
                        emptyMessage: 'No prospects in Follow-Ups queue.',
                        showLostAction: true,
                      ),
                      _buildLeadList(
                        _assignedLeads,
                        tabKey: 'visit_assigned',
                        currentPage: _assignedPage,
                        lastPage: _assignedLastPage,
                        emptyMessage: 'No active site visits assigned.',
                      ),
                      WebsiteDataBody(
                        onClaimed: (claimedLead) {
                          setState(() {
                            _currentLeads.removeWhere((x) => x['id'] == claimedLead['id']);
                            _currentLeads.insert(0, claimedLead);
                          });
                          if (widget.fetchOverride == null) {
                            _fetchData(showLoader: false);
                          }
                        },
                        onOpenMyLeads: () => _tabController.animateTo(0),
                      ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

class TeleSalesLeadDetailScreen extends StatefulWidget {
  final Map<String, dynamic> lead;
  final VoidCallback onGenerateQuote;
  final VoidCallback onAssignVisit;
  final Future<Map<String, dynamic>?> Function()? onForwardToSales;
  final VoidCallback onLogFollowUp;
  final ValueChanged<String?> onOpenUrl;
  final bool fetchOnInit;

  const TeleSalesLeadDetailScreen({
    super.key,
    required this.lead,
    required this.onGenerateQuote,
    required this.onAssignVisit,
    this.onForwardToSales,
    required this.onLogFollowUp,
    required this.onOpenUrl,
    this.fetchOnInit = false,
  });

  @override
  State<TeleSalesLeadDetailScreen> createState() => _TeleSalesLeadDetailScreenState();
}

class _TeleSalesLeadDetailScreenState extends State<TeleSalesLeadDetailScreen> {
  late Map<String, dynamic> _lead;
  Map<String, dynamic> _editPerms = {};
  bool _forwarding = false;

  @override
  void initState() {
    super.initState();
    _lead = Map<String, dynamic>.from(widget.lead);
    if (widget.fetchOnInit) {
      _refreshDetail();
    }
  }

  Future<void> _refreshDetail() async {
    final id = _lead['id'];
    if (id == null) return;
    try {
      final res = await ApiClient.instance.get('/telesales/leads/$id');
      final data = ApiClient.instance.unwrapData(res);
      if (!mounted) return;
      setState(() {
        if (data['lead'] is Map) {
          _lead = Map<String, dynamic>.from(data['lead'] as Map);
        }
        if (data['edit_permissions'] is Map) {
          _editPerms = Map<String, dynamic>.from(data['edit_permissions'] as Map);
        }
      });
    } catch (_) {}
  }

  Future<void> _editLead() async {
    final id = (_lead['id'] as num?)?.toInt();
    if (id == null) return;
    final res = await showEditFormSheet(
      context,
      title: 'Edit Lead (${_lead['reference_no'] ?? ''})',
      fields: leadEditFields(_lead),
      onSubmit: (values) => FormEditApi.updateLead(id, values),
    );
    if (res != null) {
      await _refreshDetail();
    }
  }

  Future<void> _editQuote(Map<String, dynamic> quote) async {
    final qId = (quote['id'] as num?)?.toInt();
    if (qId == null) return;
    final res = await showEditFormSheet(
      context,
      title: 'Edit Quotation (${quote['quote_number'] ?? ''})',
      fields: quotationEditFields(quote),
      onSubmit: (values) => FormEditApi.updateQuotation(qId, values),
    );
    if (res != null) {
      await _refreshDetail();
    }
  }

  @override
  Widget build(BuildContext context) {
    final canAssign = canTeleSalesAssignVisit(_lead);
    final execName = _lead['sales_executive']?['name']?.toString();
    final visitDate = formatLeadVisitDate(_lead['scheduled_visit_date']);
    final quotes = List<dynamic>.from(_lead['quotations'] ?? []);
    final canEditLead = _editPerms['lead'] == true;
    final editableQuoteIds = parsePermissionIntList(_editPerms['quotation_ids']).toSet();

    return Scaffold(
      appBar: AppBar(
        title: Text('${_lead['reference_no'] ?? ''} • Lead Detail'),
        actions: [
          if (canEditLead)
            IconButton(
              icon: const Icon(Icons.edit_outlined),
              tooltip: 'Edit Details',
              onPressed: _editLead,
            ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${_lead['consumer_name'] ?? ''}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 4),
                  Chip(
                    visualDensity: VisualDensity.compact,
                    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                    backgroundColor: _lead['source'] == 'website_form' ? Colors.lightBlue[50] : Colors.deepPurple[50],
                    label: Text(
                      _lead['source'] == 'website_form' ? 'Website Inquiry' : 'Direct Call',
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        color: _lead['source'] == 'website_form' ? Colors.lightBlue[900] : Colors.deepPurple[900],
                      ),
                    ),
                  ),
                  const SizedBox(height: 6),
                  Text('Phone: ${_lead['phone'] ?? '-'}'),
                  if ((_lead['ca_number'] ?? _lead['site_assessment_form']?['ca_number'])?.toString().trim().isNotEmpty ?? false)
                    Text('CA Number: ${_lead['ca_number'] ?? _lead['site_assessment_form']?['ca_number']}'),
                  Text('Address: ${_lead['address'] ?? '-'} (PIN ${_lead['pincode'] ?? '-'})'),
                  Text('Capacity: ${_lead['capacity_kw'] ?? '-'} kW | Mode: ${_lead['payment_mode'] ?? '-'}'),
                  Text('Stage: ${_lead['current_stage'] ?? '-'}'),
                  if ((_lead['remark'] ?? '').toString().trim().isNotEmpty)
                    Text('Website Remark: ${_lead['remark']}', style: TextStyle(fontWeight: FontWeight.w600, color: Colors.amber[900])),
                  if (execName != null) Text('Assigned Exec: $execName${visitDate.isNotEmpty ? ' ($visitDate)' : ''}'),
                ],
              ),
            ),
          ),
          if (quotes.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Text('Quotations', style: TextStyle(fontWeight: FontWeight.bold)),
            const SizedBox(height: 6),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              children: quotes.map((raw) {
                final q = Map<String, dynamic>.from(raw as Map);
                final qId = (q['id'] as num?)?.toInt();
                final canEditQuote = qId != null && editableQuoteIds.contains(qId);
                return Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    ActionChip(
                      avatar: const Icon(Icons.picture_as_pdf, size: 16),
                      label: Text('${q['quote_number']} PDF'),
                      onPressed: () => widget.onOpenUrl(q['pdf_r2_url']?.toString()),
                    ),
                    if (canEditQuote)
                      IconButton(
                        icon: const Icon(Icons.edit_outlined, size: 18),
                        tooltip: 'Edit Quotation',
                        onPressed: () => _editQuote(q),
                      ),
                  ],
                );
              }).toList(),
            ),
          ],
          const SizedBox(height: 18),
          if (!canAssign)
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: Colors.green[50],
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: Colors.green[300]!),
              ),
              child: Text(
                execName != null
                    ? 'Visit Assigned: $execName${visitDate.isNotEmpty ? ' • $visitDate' : ''}'
                    : (_lead['current_stage'] == 'visit_assigned'
                        ? 'Forwarded to Sales Executive Team (Pending Supervisor Assignment)'
                        : 'Active Stage: ${_lead['current_stage']}'),
                style: TextStyle(fontWeight: FontWeight.bold, color: Colors.green[900]),
              ),
            ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 10,
            runSpacing: 10,
            children: [
              OutlinedButton.icon(
                onPressed: widget.onGenerateQuote,
                icon: const Icon(Icons.picture_as_pdf),
                label: const Text('Generate Quote'),
              ),
              if (!const {'closed', 'lost'}.contains(_lead['current_stage']))
                OutlinedButton.icon(
                  onPressed: widget.onLogFollowUp,
                  icon: const Icon(Icons.phone_callback),
                  label: const Text('Log Follow-Up'),
                ),
              if (canAssign)
                ElevatedButton.icon(
                  onPressed: _forwarding
                      ? null
                      : () async {
                          if (widget.onForwardToSales != null) {
                            setState(() => _forwarding = true);
                            final updated = await widget.onForwardToSales!();
                            if (!mounted) return;
                            setState(() {
                              _forwarding = false;
                              if (updated != null) {
                                _lead = updated;
                              }
                            });
                            await _refreshDetail();
                          } else {
                            widget.onAssignVisit();
                          }
                        },
                  icon: const Icon(Icons.send),
                  label: Text(_forwarding ? 'Forwarding...' : 'Forward to Sales Executive Team'),
                ),
            ],
          ),
        ],
      ),
    );
  }
}
