import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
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

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/documentator/projects');
      setState(() => _projects = List<dynamic>.from(res.data['projects']['data'] ?? []));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submitCompiledPdf(int projectId) async {
    final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf']);
    if (files.isEmpty || files.first.path == null) return;

    await _api.postMultipart(
      '/documentator/projects/$projectId/submit-pdf',
      fields: {},
      files: {'compiled_pdf': File(files.first.path!)},
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Compiled PDF uploaded & forwarded to Subsidy Team!')));
      _load();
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
                          ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                            onPressed: () => _submitCompiledPdf(p['id'] as int),
                            icon: const Icon(Icons.upload_file, size: 16),
                            label: const Text('Upload Compiled PDF & Forward'),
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
