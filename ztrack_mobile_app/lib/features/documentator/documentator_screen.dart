import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class DocumentatorScreen extends StatefulWidget {
  const DocumentatorScreen({super.key});

  @override
  State<DocumentatorScreen> createState() => _DocumentatorScreenState();
}

class _DocumentatorScreenState extends State<DocumentatorScreen> {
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
      final res = await _api.get('/documentator/projects');
      final data = _api.unwrapData(res);
      setState(() => _projects = List<dynamic>.from(data['projects']?['data'] ?? []));
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openPacketDetails(int projectId) async {
    try {
      final res = await _api.get('/documentator/projects/$projectId');
      final p = Map<String, dynamic>.from(_api.unwrapData(res)['project']);
      if (!mounted) return;

      final panelSerials = List<dynamic>.from(p['panel_serials'] ?? []);
      final inverterSerials = List<dynamic>.from(p['inverter_serials'] ?? []);
      final earthing = List<dynamic>.from(p['earthing_pit_connection_photos'] ?? []);
      final cheques = (p['security_cheques'] as Map<String, dynamic>?) ?? {};
      final salesFiles = (p['sales_executive_files'] as Map<String, dynamic>?) ?? {};
      final discrepancy = (p['discrepancy'] as Map<String, dynamic>?) ?? {};

      await showModalBottomSheet(
        context: context,
        isScrollControlled: true,
        builder: (ctx) => DraggableScrollableSheet(
          expand: false,
          initialChildSize: 0.78,
          builder: (_, scrollCtrl) => ListView(
            controller: scrollCtrl,
            padding: const EdgeInsets.all(18),
            children: [
              Text('R2 Packet — ${p['project_code']}', style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold)),
              const SizedBox(height: 10),
              if (discrepancy['discrepancy_pdf_r2_url'] != null)
                ListTile(
                  leading: const Icon(Icons.warning, color: Colors.red),
                  title: const Text('Consumer Mismatch Discrepancy PDF'),
                  trailing: const Icon(Icons.open_in_new),
                  onTap: () => _openUrl(discrepancy['discrepancy_pdf_r2_url']?.toString()),
                ),
              const Divider(),
              const Text('Security Cheques (R2)', style: TextStyle(fontWeight: FontWeight.bold)),
              if (cheques['state_subsidy_security_cheque']?['photo_r2_url'] != null)
                ListTile(
                  title: const Text('State Subsidy Security Cheque'),
                  trailing: const Icon(Icons.open_in_new),
                  onTap: () => _openUrl(cheques['state_subsidy_security_cheque']?['photo_r2_url']?.toString()),
                ),
              if (cheques['central_subsidy_security_cheque']?['photo_r2_url'] != null)
                ListTile(
                  title: const Text('Central Subsidy Security Cheque'),
                  trailing: const Icon(Icons.open_in_new),
                  onTap: () => _openUrl(cheques['central_subsidy_security_cheque']?['photo_r2_url']?.toString()),
                ),
              const Divider(),
              Text('Panel Serials (${panelSerials.length})', style: const TextStyle(fontWeight: FontWeight.bold)),
              ...panelSerials.map((s) => ListTile(
                    title: Text('${s['serial_number']} (Qty ${s['quantity_used']})'),
                    trailing: const Icon(Icons.photo),
                    onTap: () => _openUrl(s['equipment_photo_r2_url']?.toString()),
                  )),
              Text('Inverter Serials (${inverterSerials.length})', style: const TextStyle(fontWeight: FontWeight.bold)),
              ...inverterSerials.map((s) => ListTile(
                    title: Text('${s['serial_number']} (${s['make_and_type'] ?? ''})'),
                    trailing: const Icon(Icons.photo),
                    onTap: () => _openUrl(s['equipment_photo_r2_url']?.toString()),
                  )),
              Text('Earthing Pit Photos (${earthing.length})', style: const TextStyle(fontWeight: FontWeight.bold)),
              ...earthing.map((e) => ListTile(
                    title: Text(e['proof_code'].toString()),
                    trailing: const Icon(Icons.photo),
                    onTap: () => _openUrl(e['photo_r2_url']?.toString()),
                  )),
              const Divider(),
              const Text('Sales Executive KYC & Assessment Files (R2)', style: TextStyle(fontWeight: FontWeight.bold)),
              Wrap(
                spacing: 6,
                children: salesFiles.entries
                    .where((e) => e.key.endsWith('_r2_url') && e.value != null)
                    .map((e) => ActionChip(
                          label: Text(e.key.replaceAll('_r2_url', ''), style: const TextStyle(fontSize: 11)),
                          onPressed: () => _openUrl(e.value.toString()),
                        ))
                    .toList(),
              ),
            ],
          ),
        ),
      );
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    }
  }

  Future<void> _submitCompiledPdf(int projectId) async {
    final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf']);
    if (files.isEmpty || files.first.path == null) return;

    try {
      await _api.postMultipart(
        '/documentator/projects/$projectId/submit-pdf',
        fields: {},
        files: {'documentator_compiled_pdf': File(files.first.path!)},
      );

      _showMsg('Compiled PDF uploaded to R2 & forwarded to Subsidy Team!');
      _load();
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.documentatorTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView.builder(
                padding: const EdgeInsets.all(14),
                itemCount: _projects.length,
                itemBuilder: (_, i) {
                  final p = _projects[i] as Map<String, dynamic>;
                  final consumer = p['consumer_details'] as Map<String, dynamic>?;
                  final hasMismatch = p['discrepancy']?['has_mismatch'] == true;
                  final panelsCount = (p['panel_serials'] as List?)?.length ?? 0;

                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('${p['project_code']} • ${consumer?['consumer_name'] ?? ''}',
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                          Text('Panels: $panelsCount | Stage: ${p['current_stage']}${hasMismatch ? ' • MISMATCH PDF' : ''}',
                              style: TextStyle(fontSize: 12, color: hasMismatch ? Colors.red[700] : Colors.grey[700])),
                          const SizedBox(height: 10),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: [
                              OutlinedButton.icon(
                                onPressed: () => _openPacketDetails(p['id'] as int),
                                icon: const Icon(Icons.folder_open, size: 16),
                                label: const Text('Inspect R2 Packet'),
                              ),
                              ElevatedButton.icon(
                                style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                                onPressed: () => _submitCompiledPdf(p['id'] as int),
                                icon: const Icon(Icons.upload_file, size: 16),
                                label: const Text('Upload Compiled PDF'),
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
