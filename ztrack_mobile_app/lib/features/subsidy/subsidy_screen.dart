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
    const statuses = [
      'application_submitted',
      'feasibility_approved',
      'installation_uploaded',
      'inspection_approved',
      'redeemed_claimed',
      'disbursed',
    ];
    String selected = statuses.first;
    final refCtrl = TextEditingController();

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
              TextField(controller: refCtrl, decoration: const InputDecoration(labelText: 'Portal Reference ID')),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                await _api.put('/subsidy/projects/$projectId/$portalType', data: {
                  'current_status': selected,
                  'portal_reference_id': refCtrl.text.isNotEmpty ? refCtrl.text.trim() : null,
                });
                _load();
              },
              child: const Text('Save'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _closeProject(int projectId) async {
    try {
      await _api.post('/subsidy/projects/$projectId/close');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Project closed!')));
        _load();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(backgroundColor: Colors.red, content: Text('Both Central & State must be disbursed: $e')));
      }
    }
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
                              Text('${p['custom_id']} • ${p['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                              Chip(label: Text(p['status'].toString())),
                            ],
                          ),
                          const SizedBox(height: 8),
                          Row(
                            children: [
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: () => _updatePortal(p['id'] as int, 'central'),
                                  child: Text('Central: ${p['central_subsidy_status']}', style: const TextStyle(fontSize: 11)),
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: () => _updatePortal(p['id'] as int, 'state'),
                                  child: Text('State: ${p['state_subsidy_status']}', style: const TextStyle(fontSize: 11)),
                                ),
                              ),
                            ],
                          ),
                          if (p['status'] != 'completed') ...[
                            const SizedBox(height: 8),
                            SizedBox(
                              width: double.infinity,
                              child: ElevatedButton.icon(
                                onPressed: () => _closeProject(p['id'] as int),
                                icon: const Icon(Icons.task_alt),
                                label: const Text('Close Project'),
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
