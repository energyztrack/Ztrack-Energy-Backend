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

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/collection/projects');
      setState(() => _projects = List<dynamic>.from(res.data['projects']['data'] ?? []));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _reconcile(int projectId) async {
    await _api.patch('/collection/projects/$projectId/reconcile', data: {
      'central_subsidy_status': 'received',
      'state_subsidy_status': 'received',
    });
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Subsidy reconciled & project closed!')));
      _load();
    }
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
                              Text('${p['project_code']} • ${lead?['consumer_name'] ?? ''}',
                                  style: const TextStyle(fontWeight: FontWeight.bold)),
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
                                onPressed: () => _reconcile(p['id'] as int),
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
