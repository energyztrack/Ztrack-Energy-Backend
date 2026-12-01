import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class SubsidyScreen extends StatefulWidget {
  const SubsidyScreen({super.key});

  @override
  State<SubsidyScreen> createState() => _SubsidyScreenState();
}

class _SubsidyScreenState extends State<SubsidyScreen> {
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
      final res = await _api.get('/subsidy/projects');
      setState(() => _projects = List<dynamic>.from(res.data['projects']['data'] ?? []));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _updatePortal(int projectId, String portalType) async {
    const statuses = ['not_processed', 'pending', 'received'];
    String selected = 'pending';
    final appNoCtrl = TextEditingController();
    final amountCtrl = TextEditingController();

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: Text('Update ${portalType.toUpperCase()} Subsidy'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: selected,
                items: statuses.map((st) => DropdownMenuItem(value: st, child: Text(st))).toList(),
                onChanged: (v) => setS(() => selected = v!),
              ),
              const SizedBox(height: 10),
              TextField(controller: appNoCtrl, decoration: const InputDecoration(labelText: 'Application No')),
              const SizedBox(height: 10),
              TextField(controller: amountCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Expected Amount (Rs.)')),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                final payload = <String, dynamic>{
                  '${portalType}_subsidy_status': selected,
                };
                if (appNoCtrl.text.isNotEmpty) {
                  payload['${portalType}_app_no'] = appNoCtrl.text.trim();
                }
                if (amountCtrl.text.isNotEmpty) {
                  payload['${portalType}_expected_amount'] = double.tryParse(amountCtrl.text) ?? 0;
                }
                await _api.patch('/subsidy/projects/$projectId/update-status', data: payload);
                if (mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Subsidy updated & Collection Team alerted!')));
                  _load();
                }
              },
              child: const Text('Save & Alert Collection'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.subsidyTitle,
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
                              Text('${p['project_code']} • ${lead?['consumer_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.bold)),
                              Chip(label: Text((p['current_stage'] ?? '').toString())),
                            ],
                          ),
                          const SizedBox(height: 8),
                          Row(
                            children: [
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: () => _updatePortal(p['id'] as int, 'central'),
                                  child: Text('Central: ${sub?['central_subsidy_status'] ?? 'not_processed'}', style: const TextStyle(fontSize: 11)),
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: () => _updatePortal(p['id'] as int, 'state'),
                                  child: Text('State: ${sub?['state_subsidy_status'] ?? 'not_processed'}', style: const TextStyle(fontSize: 11)),
                                ),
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
    );
  }
}
