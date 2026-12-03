import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import 'admin_models.dart';

class AdminLeadsView extends StatefulWidget {
  const AdminLeadsView({super.key});

  @override
  State<AdminLeadsView> createState() => _AdminLeadsViewState();
}

class _AdminLeadsViewState extends State<AdminLeadsView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();
  final _pincodeCtrl = TextEditingController();

  List<dynamic> _leads = [];
  Map<String, dynamic> _analytics = const {};
  String _bucket = 'current';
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
    _pincodeCtrl.dispose();
    super.dispose();
  }

  Map<String, dynamic> _buildQuery(int page) {
    final q = <String, dynamic>{'per_page': 25, 'page': page};
    if (_bucket.isNotEmpty) q['bucket'] = _bucket;
    if (_pincodeCtrl.text.trim().isNotEmpty) q['pincode'] = _pincodeCtrl.text.trim();
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    return q;
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/admin/leads', query: _buildQuery(1));
      final data = _api.unwrapData(res);
      final pag = data['leads'] as Map?;
      if (!mounted) return;
      setState(() {
        _analytics = Map<String, dynamic>.from(data['analytics'] ?? const {});
        _leads = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag?['total'] as num?)?.toInt() ?? _leads.length;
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
      final res = await _api.get('/admin/leads', query: _buildQuery(next));
      final data = _api.unwrapData(res);
      final pag = data['leads'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _leads.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _leads.add(item);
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

  Future<void> _openLeadDetail(Map<String, dynamic> leadSummary) async {
    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (_) => const Center(child: CircularProgressIndicator()),
    );
    Map<String, dynamic> detail = leadSummary;
    try {
      final res = await _api.get('/telesales/leads/${leadSummary['id']}');
      final data = _api.unwrapData(res);
      if (data['lead'] is Map) {
        detail = Map<String, dynamic>.from(data['lead'] as Map);
      }
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) Navigator.pop(context);
    }

    if (!mounted) return;
    final followUps = List<dynamic>.from(detail['follow_ups'] ?? const []);
    final quotes = List<dynamic>.from(detail['quotations'] ?? const []);
    final canViewLoc = context.read<AuthProvider>().canViewConsumerLocationLink;

    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.78,
        maxChildSize: 0.95,
        builder: (ctx, scrollCtrl) => ListView(
          controller: scrollCtrl,
          padding: const EdgeInsets.all(16),
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Text(
                    '${detail['reference_no'] ?? ''} • ${detail['consumer_name'] ?? ''}',
                    style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                  ),
                ),
                IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
              ],
            ),
            const SizedBox(height: 6),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                AdminStatusBadge.stage(detail['current_stage']?.toString()),
                AdminStatusBadge(
                  label: 'Team: ${formatHumanLabel(detail['active_team']?.toString())}',
                  backgroundColor: const Color(0xFFF1F5F9),
                  textColor: const Color(0xFF0F172A),
                ),
                AdminStatusBadge(
                  label: '${detail['capacity_kw'] ?? '-'} kW • ${detail['payment_mode'] == 'post_connection' ? 'Post-Conn' : 'Pre-Pay'}',
                  backgroundColor: const Color(0xFFFEF3C7),
                  textColor: const Color(0xFF92400E),
                ),
              ],
            ),
            const Divider(height: 22),
            _kv('Phone', detail['phone']),
            _kv('CA Number', detail['ca_number'] ?? detail['site_assessment_form']?['ca_number']),
            _kv('Email', detail['email']),
            _kv('Address', detail['address']),
            _kv('City / State / PIN', '${detail['city'] ?? '-'}, ${detail['state'] ?? '-'} - ${detail['pincode'] ?? '-'}'),
            _kv('System / Property', '${detail['system_type'] ?? '-'} • ${detail['property_type'] ?? '-'} • ${detail['connection_type'] ?? '-'}'),
            _kv('Panel Capacity', '${detail['panel_capacity_wp'] ?? '-'} Wp'),
            _kv('Tele-Sales', detail['tele_sales']?['name']),
            _kv('Sales Executive', detail['sales_executive']?['name']),
            _kv('Scheduled Visit', '${formatDateShort(detail['scheduled_visit_date'])} ${detail['visit_slot'] ?? ''}'),
            _kv('Next Follow-Up', formatDateShort(detail['next_follow_up_at'])),
            _kv('Remarks', detail['follow_up_remarks']),
            if (detail['project'] != null) _kv('Linked Project', '${detail['project']['project_code']} (${detail['project']['current_stage']})'),
            if (canViewLoc && (detail['whatsapp_location_link']?.toString().isNotEmpty ?? false)) ...[
              const SizedBox(height: 8),
              OutlinedButton.icon(
                onPressed: () => openAdminExternalUrl(ctx, detail['whatsapp_location_link']?.toString()),
                icon: const Icon(Icons.location_on_outlined),
                label: const Text('Open Location Link'),
              ),
            ],
            if (quotes.isNotEmpty) ...[
              const SizedBox(height: 12),
              const Text('Quotations', style: TextStyle(fontWeight: FontWeight.bold)),
              const SizedBox(height: 6),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: quotes.map((q) {
                  return ActionChip(
                    avatar: const Icon(Icons.picture_as_pdf, size: 16),
                    label: Text('${q['quote_number']} (Rs. ${q['net_payable']})'),
                    onPressed: () => openAdminMediaUrl(ctx, q['pdf_r2_url']?.toString()),
                  );
                }).toList(),
              ),
            ],
            if (followUps.isNotEmpty) ...[
              const SizedBox(height: 12),
              const Text('Follow-Up History', style: TextStyle(fontWeight: FontWeight.bold)),
              const SizedBox(height: 6),
              ...followUps.map((f) => Card(
                    color: const Color(0xFFF8FAFC),
                    child: ListTile(
                      dense: true,
                      title: Text('${formatHumanLabel(f['reason']?.toString())} • Callback ${formatDateShort(f['callback_date'])}'),
                      subtitle: Text('${f['remarks'] ?? ''} (${f['status'] ?? ''})'),
                    ),
                  )),
            ],
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                onPressed: () {
                  Navigator.pop(ctx);
                  _openEditLead(detail);
                },
                icon: const Icon(Icons.edit),
                label: const Text('Edit Details'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openEditLead(Map<String, dynamic> lead) async {
    final nameCtrl = TextEditingController(text: lead['consumer_name']?.toString() ?? '');
    final phoneCtrl = TextEditingController(text: lead['phone']?.toString() ?? '');
    final emailCtrl = TextEditingController(text: lead['email']?.toString() ?? '');
    final addrCtrl = TextEditingController(text: lead['address']?.toString() ?? '');
    final cityCtrl = TextEditingController(text: lead['city']?.toString() ?? '');
    final stateCtrl = TextEditingController(text: lead['state']?.toString() ?? 'UP');
    final pinCtrl = TextEditingController(text: lead['pincode']?.toString() ?? '');
    final locCtrl = TextEditingController(text: lead['whatsapp_location_link']?.toString() ?? '');
    final capCtrl = TextEditingController(text: (lead['capacity_kw'] ?? 3).toString());
    final wpCtrl = TextEditingController(text: (lead['panel_capacity_wp'] ?? 550).toString());
    final remCtrl = TextEditingController(text: lead['follow_up_remarks']?.toString() ?? '');

    String connType = lead['connection_type']?.toString() ?? 'domestic';
    if (!const {'single_phase', 'three_phase', 'domestic', 'commercial'}.contains(connType)) connType = 'domestic';
    String sysType = lead['system_type']?.toString() ?? 'On-Grid';
    if (!const {'On-Grid', 'Off-Grid', 'Hybrid'}.contains(sysType)) sysType = 'On-Grid';
    String propType = lead['property_type']?.toString() ?? 'RESIDENTIAL';
    if (!const {'RESIDENTIAL', 'COMMERCIAL', 'RWA'}.contains(propType)) propType = 'RESIDENTIAL';

    const editableStages = {'lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned', 'lost'};
    final originalStage = lead['current_stage']?.toString() ?? 'lead';
    String stage = editableStages.contains(originalStage) ? originalStage : '';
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
                    Text('Edit Lead • ${lead['reference_no']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                    IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Consumer Name *')),
                const SizedBox(height: 8),
                TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Phone *')),
                const SizedBox(height: 8),
                TextField(controller: emailCtrl, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email')),
                const SizedBox(height: 8),
                TextField(controller: addrCtrl, decoration: const InputDecoration(labelText: 'Address *')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: cityCtrl, decoration: const InputDecoration(labelText: 'City'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: stateCtrl, decoration: const InputDecoration(labelText: 'State'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: pinCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Pincode *'))),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: locCtrl, decoration: const InputDecoration(labelText: 'WhatsApp Location Link')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW) *'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Panel Wp'))),
                  ],
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: sysType,
                        decoration: const InputDecoration(labelText: 'System Type'),
                        items: const [
                          DropdownMenuItem(value: 'On-Grid', child: Text('On-Grid')),
                          DropdownMenuItem(value: 'Off-Grid', child: Text('Off-Grid')),
                          DropdownMenuItem(value: 'Hybrid', child: Text('Hybrid')),
                        ],
                        onChanged: (v) => setS(() => sysType = v ?? 'On-Grid'),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: propType,
                        decoration: const InputDecoration(labelText: 'Property'),
                        items: const [
                          DropdownMenuItem(value: 'RESIDENTIAL', child: Text('Residential')),
                          DropdownMenuItem(value: 'COMMERCIAL', child: Text('Commercial')),
                          DropdownMenuItem(value: 'RWA', child: Text('RWA')),
                        ],
                        onChanged: (v) => setS(() => propType = v ?? 'RESIDENTIAL'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: connType,
                  decoration: const InputDecoration(labelText: 'Connection Type'),
                  items: const [
                    DropdownMenuItem(value: 'domestic', child: Text('Domestic')),
                    DropdownMenuItem(value: 'single_phase', child: Text('Single Phase')),
                    DropdownMenuItem(value: 'three_phase', child: Text('Three Phase')),
                    DropdownMenuItem(value: 'commercial', child: Text('Commercial')),
                  ],
                  onChanged: (v) => setS(() => connType = v ?? 'domestic'),
                ),
                if (stage.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  DropdownButtonFormField<String>(
                    initialValue: stage,
                    decoration: const InputDecoration(labelText: 'Lead Stage'),
                    items: editableStages
                        .map((st) => DropdownMenuItem(value: st, child: Text(formatHumanLabel(st))))
                        .toList(),
                    onChanged: (v) => setS(() => stage = v ?? stage),
                  ),
                ],
                const SizedBox(height: 8),
                TextField(controller: remCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Remarks')),
                const SizedBox(height: 14),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: saving
                        ? null
                        : () async {
                            setS(() => saving = true);
                            try {
                              await _api.put('/leads/${lead['id']}', data: {
                                'consumer_name': nameCtrl.text.trim(),
                                'phone': phoneCtrl.text.trim(),
                                'email': emailCtrl.text.trim().isEmpty ? null : emailCtrl.text.trim(),
                                'address': addrCtrl.text.trim(),
                                'city': cityCtrl.text.trim().isEmpty ? null : cityCtrl.text.trim(),
                                'state': stateCtrl.text.trim(),
                                'pincode': pinCtrl.text.trim(),
                                'whatsapp_location_link': locCtrl.text.trim().isEmpty ? null : locCtrl.text.trim(),
                                'capacity_kw': double.tryParse(capCtrl.text.trim()) ?? lead['capacity_kw'],
                                'panel_capacity_wp': int.tryParse(wpCtrl.text.trim()),
                                'connection_type': connType,
                                'system_type': sysType,
                                'property_type': propType,
                                if (stage.isNotEmpty && stage != originalStage) 'current_stage': stage,
                                'follow_up_remarks': remCtrl.text.trim().isEmpty ? null : remCtrl.text.trim(),
                              });
                              if (ctx.mounted) Navigator.pop(ctx);
                              if (mounted) showAdminSnack(context, 'Lead updated successfully.');
                              _load();
                            } catch (e) {
                              setS(() => saving = false);
                              if (ctx.mounted) showAdminSnack(ctx, ApiClient.extractErrorMessage(e), isError: true);
                            }
                          },
                    icon: const Icon(Icons.save),
                    label: Text(saving ? 'Saving...' : 'Save Lead'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _kv(String k, dynamic v) {
    final s = v?.toString().trim() ?? '';
    if (s.isEmpty || s == '-') return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 120, child: Text(k, style: TextStyle(fontSize: 12, color: Colors.grey[600], fontWeight: FontWeight.w600))),
          Expanded(child: Text(s, style: const TextStyle(fontSize: 12))),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final canViewLoc = context.watch<AuthProvider>().canViewConsumerLocationLink;
    final buckets = [
      ('current', 'Current (${_analytics['current'] ?? 0})'),
      ('follow_up', 'Follow-Up (${_analytics['follow_up'] ?? 0})'),
      ('converted', 'Converted (${_analytics['converted'] ?? 0})'),
      ('past', 'Past/Lost (${_analytics['past'] ?? _analytics['lost'] ?? 0})'),
      ('', 'All (${_analytics['total'] ?? 0})'),
    ];

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
          child: Row(
            children: [
              Expanded(
                flex: 3,
                child: TextField(
                  controller: _searchCtrl,
                  decoration: const InputDecoration(hintText: 'Search ref, name, phone...', prefixIcon: Icon(Icons.search, size: 20)),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                flex: 2,
                child: TextField(
                  controller: _pincodeCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(hintText: 'Pincode'),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 6),
              IconButton.filled(onPressed: _load, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
          child: Row(
            children: buckets.map((b) {
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(b.$2, style: const TextStyle(fontSize: 12)),
                  selected: _bucket == b.$1,
                  onSelected: (_) {
                    setState(() => _bucket = b.$1);
                    _load();
                  },
                ),
              );
            }).toList(),
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _leads.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.leaderboard_outlined, message: 'No leads found in this filter.')])
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _leads.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _leads.length) {
                              return AdminPaginationFooter(
                                currentPage: _page,
                                lastPage: _lastPage,
                                total: _total,
                                loadingMore: _loadingMore,
                                onLoadMore: _loadMore,
                              );
                            }
                            final l = Map<String, dynamic>.from(_leads[i] as Map);
                            final isPost = l['payment_mode'] == 'post_connection';
                            final loc = l['whatsapp_location_link']?.toString();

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
                                        children: [
                                          Expanded(
                                            child: Text(
                                              '${l['reference_no']} • ${l['consumer_name']}',
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                            ),
                                          ),
                                          AdminStatusBadge.stage(l['current_stage']?.toString()),
                                        ],
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        '${l['phone'] ?? '-'} • PIN ${l['pincode'] ?? '-'} • ${l['capacity_kw'] ?? '-'} kW (${isPost ? 'Post-Conn' : 'Pre-Pay'})',
                                        style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        'Team: ${formatHumanLabel(l['active_team']?.toString())} • Exec: ${l['sales_executive']?['name'] ?? 'Unassigned'}',
                                        style: TextStyle(fontSize: 11, color: Colors.grey[600]),
                                      ),
                                      const SizedBox(height: 8),
                                      Wrap(
                                        spacing: 8,
                                        children: [
                                          OutlinedButton.icon(
                                            onPressed: () => _openLeadDetail(l),
                                            icon: const Icon(Icons.visibility_outlined, size: 15),
                                            label: const Text('Inspect'),
                                          ),
                                          OutlinedButton.icon(
                                            onPressed: () => _openEditLead(l),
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
