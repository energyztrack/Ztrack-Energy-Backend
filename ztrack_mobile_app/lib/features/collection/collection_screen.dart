import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class CollectionScreen extends StatefulWidget {
  const CollectionScreen({super.key});

  @override
  State<CollectionScreen> createState() => _CollectionScreenState();
}

class _CollectionScreenState extends State<CollectionScreen> {
  final _api = ApiClient.instance;
  List<dynamic> _projects = [];
  bool _loading = true;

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
      final res = await _api.get('/collection/projects');
      final data = _api.unwrapData(res);
      setState(() => _projects = List<dynamic>.from(data['projects']?['data'] ?? []));
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _reconcile(Map<String, dynamic> project) async {
    final sub = project['subsidy_and_collection'] as Map<String, dynamic>?;
    final centralCtrl = TextEditingController(text: (sub?['central_expected_amount'] ?? 78000).toString());
    final stateCtrl = TextEditingController(text: (sub?['state_expected_amount'] ?? 30000).toString());
    final remarksCtrl = TextEditingController();

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Reconcile ${project['project_code']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: centralCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Central Received Amount (Rs.)')),
            const SizedBox(height: 8),
            TextField(controller: stateCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'State Received Amount (Rs.)')),
            const SizedBox(height: 8),
            TextField(controller: remarksCtrl, decoration: const InputDecoration(labelText: 'Collection Remarks')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              try {
                await _api.patch('/collection/projects/${project['id']}/reconcile', data: {
                  'central_subsidy_status': 'received',
                  'state_subsidy_status': 'received',
                  'central_received_amount': double.tryParse(centralCtrl.text) ?? 0,
                  'state_received_amount': double.tryParse(stateCtrl.text) ?? 0,
                  if (remarksCtrl.text.trim().isNotEmpty) 'collection_remarks': remarksCtrl.text.trim(),
                });
                _showMsg('Subsidy reconciled & project closed!');
                _load();
              } catch (e) {
                _showMsg(ApiClient.extractErrorMessage(e));
              }
            },
            child: const Text('Reconcile & Close'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.collectionTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView.builder(
                padding: const EdgeInsets.all(14),
                itemCount: _projects.length,
                itemBuilder: (_, i) {
                  final p = _projects[i] as Map<String, dynamic>;
                  final lead = p['lead'] as Map<String, dynamic>?;
                  final sub = p['subsidy_and_collection'] as Map<String, dynamic>?;
                  final isClosed = p['current_stage'] == 'closed';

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
                              Expanded(child: Text('${p['project_code']} • ${lead?['consumer_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.bold))),
                              Chip(label: Text((p['current_stage'] ?? '').toString())),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text(
                            'Central Pending: Rs. ${sub?['central_pending_amount'] ?? 0} | State Pending: Rs. ${sub?['state_pending_amount'] ?? 0}',
                            style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                          ),
                          if (!isClosed) ...[
                            const SizedBox(height: 10),
                            SizedBox(
                              width: double.infinity,
                              child: ElevatedButton.icon(
                                onPressed: () => _reconcile(p),
                                icon: const Icon(Icons.task_alt),
                                label: const Text('Reconcile & Close Project'),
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
