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

  Future<void> _fetchData() async {
    setState(() => _loading = true);
    try {
      final results = await Future.wait([
        _api.get('/tele-sales/leads'),
        _api.get('/tele-sales/follow-ups'),
      ]);
      setState(() {
        _leads = List<dynamic>.from(results[0].data['leads']['data'] ?? []);
        _followUps = List<dynamic>.from(results[1].data['follow_ups']['data'] ?? []);
      });
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _generateQuote(Map<String, dynamic> lead) async {
    final rateCtrl = TextEditingController(text: '55000');
    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Quote for ${lead['consumer_name']}'),
        content: TextField(
          controller: rateCtrl,
          keyboardType: TextInputType.number,
          decoration: const InputDecoration(labelText: 'Rate per kW (INR)'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              final res = await _api.post('/tele-sales/leads/${lead['id']}/quotation', data: {
                'rate': double.tryParse(rateCtrl.text) ?? 55000,
                'statesubsidy': 'Yes',
                'centralsubsidy': 'Yes',
              });
              final wa = res.data['whatsapp_share_url']?.toString();
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: const Text('Quotation generated!'),
                    action: wa != null
                        ? SnackBarAction(
                            label: 'WhatsApp',
                            onPressed: () => launchUrl(Uri.parse(wa), mode: LaunchMode.externalApplication),
                          )
                        : null,
                  ),
                );
                _fetchData();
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
    final res = await _api.get('/tele-sales/sales-executives/available', query: {
      'pincode': lead['pincode'],
      'visit_date': today,
    });
    final execs = List<dynamic>.from(res.data['sales_executives'] ?? []);
    if (!mounted) return;

    if (execs.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('No Sales Executive mapped to pincode ${lead['pincode']}')),
      );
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
                    await _api.post('/tele-sales/leads/${lead['id']}/assign-visit', data: {
                      'sales_executive_id': selectedId,
                      'visit_scheduled_date': today,
                    });
                    if (mounted) {
                      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Visit assigned & FCM notification sent!')));
                      _fetchData();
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

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.teleSalesTitle,
      body: Column(
        children: [
          TabBar(
            controller: _tabController,
            tabs: [
              Tab(text: 'Leads (${_leads.length})'),
              Tab(text: 'Reverted (${_followUps.length})'),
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
                                        Text('${l['custom_id']} • ${l['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                                        Chip(
                                          backgroundColor: isPost ? Colors.green[50] : Colors.amber[50],
                                          label: Text(
                                            '${l['capacity_kw']} kW • ${isPost ? 'Post-Conn' : 'Pre-Pay'}',
                                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                                          ),
                                        ),
                                      ],
                                    ),
                                    Text('${l['consumer_phone']} | PIN ${l['pincode']} | Status: ${l['status']}', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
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
                              trailing: Chip(label: Text(f['status'].toString())),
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
