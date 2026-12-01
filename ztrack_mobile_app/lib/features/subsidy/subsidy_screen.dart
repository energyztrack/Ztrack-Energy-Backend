import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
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

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _openUrl(String? raw) async {
    final resolved = ApiClient.resolveMediaUrl(raw);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/subsidy/projects');
      final data = _api.unwrapData(res);
      setState(() => _projects = List<dynamic>.from(data['projects']?['data'] ?? []));
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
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
                try {
                  await _api.patch('/subsidy/projects/$projectId/update-status', data: payload);
                  _showMsg('Subsidy updated & Collection Team alerted!');
                  _load();
                } catch (e) {
                  _showMsg(ApiClient.extractErrorMessage(e));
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
                  final kyc = p['kyc_documents'] as Map<String, dynamic>?;
                  final proofs = List<dynamic>.from(p['installer_proofs'] ?? []);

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
                          if (kyc?['documentator_compiled_pdf_r2_url'] != null || proofs.isNotEmpty)
                            Padding(
                              padding: const EdgeInsets.only(top: 6),
                              child: Wrap(
                                spacing: 6,
                                children: [
                                  if (kyc?['documentator_compiled_pdf_r2_url'] != null)
                                    ActionChip(
                                      label: const Text('Compiled PDF', style: TextStyle(fontSize: 11)),
                                      onPressed: () => _openUrl(kyc?['documentator_compiled_pdf_r2_url']?.toString()),
                                    ),
                                  ...proofs.map((pr) => ActionChip(
                                        label: Text(pr['proof_code'].toString(), style: const TextStyle(fontSize: 11)),
                                        onPressed: () => _openUrl(pr['photo_r2_url']?.toString()),
                                      )),
                                ],
                              ),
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
