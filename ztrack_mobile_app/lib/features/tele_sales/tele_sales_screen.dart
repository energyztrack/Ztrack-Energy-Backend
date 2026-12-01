import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class TeleSalesScreen extends StatefulWidget {
  const TeleSalesScreen({super.key});

  @override
  State<TeleSalesScreen> createState() => _TeleSalesScreenState();
}

class _TeleSalesScreenState extends State<TeleSalesScreen> with SingleTickerProviderStateMixin {
  final _api = ApiClient.instance;
  late TabController _tabController;
  List<dynamic> _leads = [];
  List<dynamic> _followUps = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    _fetchData();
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

  Future<void> _fetchData() async {
    setState(() => _loading = true);
    try {
      final results = await Future.wait([
        _api.get('/telesales/leads'),
        _api.get('/telesales/follow-ups'),
      ]);
      final leadsData = _api.unwrapData(results[0]);
      final followUpsData = _api.unwrapData(results[1]);
      setState(() {
        _leads = List<dynamic>.from(leadsData['leads']?['data'] ?? []);
        _followUps = List<dynamic>.from(followUpsData['follow_ups']?['data'] ?? []);
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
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
    String connType = 'domestic';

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
                    DropdownMenuItem(value: 'domestic', child: Text('Domestic')),
                    DropdownMenuItem(value: 'commercial', child: Text('Commercial')),
                    DropdownMenuItem(value: 'single_phase', child: Text('Single Phase')),
                    DropdownMenuItem(value: 'three_phase', child: Text('Three Phase')),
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

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Quote for ${lead['consumer_name']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW)')),
            const SizedBox(height: 8),
            TextField(controller: wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Panel Capacity (Wp)')),
            const SizedBox(height: 8),
            TextField(controller: rateCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Rate per kW (INR)')),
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
    );
  }

  Future<void> _assignVisit(Map<String, dynamic> lead) async {
    final today = DateTime.now().toIso8601String().substring(0, 10);
    List<dynamic> execs = [];
    try {
      final res = await _api.get('/telesales/executives/available', query: {
        'pincode': lead['pincode'],
        'visit_date': today,
      });
      execs = List<dynamic>.from(_api.unwrapData(res)['sales_executives'] ?? []);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
      return;
    }
    if (!mounted) return;

    if (execs.isEmpty) {
      _showMsg('No Sales Executive mapped to pincode ${lead['pincode']}');
      return;
    }

    int selectedId = execs.first['id'] as int;
    await showModalBottomSheet(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Assign Visit — PIN ${lead['pincode']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                initialValue: selectedId,
                items: execs
                    .map((e) => DropdownMenuItem<int>(
                          value: e['id'] as int,
                          child: Text('${e['name']} (${e['remaining_slots']}/${e['max_daily_visits']} slots)'),
                        ))
                    .toList(),
                onChanged: (v) => setSheet(() => selectedId = v!),
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  onPressed: () async {
                    Navigator.pop(ctx);
                    try {
                      await _api.post('/telesales/leads/${lead['id']}/assign-visit', data: {
                        'sales_executive_id': selectedId,
                        'scheduled_visit_date': today,
                      });
                      _showMsg('Visit assigned & FCM notification sent!');
                      _fetchData();
                    } catch (e) {
                      _showMsg(ApiClient.extractErrorMessage(e));
                    }
                  },
                  icon: const Icon(Icons.send),
                  label: const Text('Confirm Visit Assignment'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _updateFollowUp(int followUpId, String status) async {
    try {
      await _api.put('/telesales/follow-ups/$followUpId', data: {'status': status});
      _showMsg('Follow-up marked $status');
      _fetchData();
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.teleSalesTitle,
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _createDirectLead,
        icon: const Icon(Icons.add_call),
        label: const Text('New Lead'),
      ),
      body: Column(
        children: [
          TabBar(
            controller: _tabController,
            tabs: [
              Tab(text: 'Leads (${_leads.length})'),
              Tab(text: 'Follow-Ups (${_followUps.length})'),
            ],
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : TabBarView(
                    controller: _tabController,
                    children: [
                      RefreshIndicator(
                        onRefresh: _fetchData,
                        child: ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _leads.length,
                          itemBuilder: (_, i) {
                            final l = _leads[i] as Map<String, dynamic>;
                            final isPost = l['payment_mode'] == 'post_connection';
                            final quotes = List<dynamic>.from(l['quotations'] ?? []);
                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: Padding(
                                padding: const EdgeInsets.all(14),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                      children: [
                                        Expanded(child: Text('${l['reference_no']} • ${l['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold))),
                                        Chip(
                                          backgroundColor: isPost ? Colors.green[50] : Colors.amber[50],
                                          label: Text(
                                            '${l['capacity_kw']} kW • ${isPost ? 'Post-Conn' : 'Pre-Pay'}',
                                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                                          ),
                                        ),
                                      ],
                                    ),
                                    Text('${l['phone']} | PIN ${l['pincode']} | Stage: ${l['current_stage']}', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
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
                                    Row(
                                      children: [
                                        OutlinedButton.icon(
                                          onPressed: () => _generateQuote(l),
                                          icon: const Icon(Icons.picture_as_pdf, size: 16),
                                          label: const Text('Quote'),
                                        ),
                                        const SizedBox(width: 8),
                                        ElevatedButton.icon(
                                          onPressed: () => _assignVisit(l),
                                          icon: const Icon(Icons.person_pin_circle, size: 16),
                                          label: const Text('Assign Visit'),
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
                      ListView.builder(
                        padding: const EdgeInsets.all(12),
                        itemCount: _followUps.length,
                        itemBuilder: (_, i) {
                          final f = _followUps[i] as Map<String, dynamic>;
                          return Card(
                            child: ListTile(
                              leading: const Icon(Icons.assignment_return, color: Colors.red),
                              title: Text(f['lead']?['consumer_name'] ?? 'Lead #${f['lead_id']}'),
                              subtitle: Text('Reason: ${f['reason']} | Callback: ${f['callback_date']}\n${f['remarks']}'),
                              trailing: PopupMenuButton<String>(
                                onSelected: (val) => _updateFollowUp(f['id'] as int, val),
                                itemBuilder: (_) => const [
                                  PopupMenuItem(value: 'contacted', child: Text('Mark Contacted')),
                                  PopupMenuItem(value: 'resolved', child: Text('Mark Resolved')),
                                  PopupMenuItem(value: 'lost', child: Text('Mark Lost')),
                                ],
                                child: Chip(label: Text(f['status'].toString())),
                              ),
                            ),
                          );
                        },
                      ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}
