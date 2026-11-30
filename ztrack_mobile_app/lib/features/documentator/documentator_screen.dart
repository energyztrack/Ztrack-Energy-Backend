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

  Future<void> _uploadPdf(int projectId, String docType) async {
    final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'jpg', 'png']);
    if (files.isEmpty || files.first.path == null) return;

    await _api.postMultipart(
      '/documentator/projects/$projectId/documents',
      fields: {'doc_type': docType},
      files: {'file': File(files.first.path!)},
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$docType uploaded!')));
      _load();
    }
  }

  Future<void> _forwardToSubsidy(int projectId) async {
    try {
      await _api.post('/documentator/projects/$projectId/forward-subsidy');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Forwarded to Subsidy Team!')));
        _load();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(backgroundColor: Colors.red, content: Text('Upload Agreement & Notary first: $e')));
      }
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
                  final docs = List<dynamic>.from(p['documents'] ?? []);
                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('${p['custom_id']} • ${p['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                          Text('Uploaded Docs: ${docs.length} | Cheque: ${p['security_cheque']?['cheque_number'] ?? '-'}',
                              style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                          const SizedBox(height: 10),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: [
                              OutlinedButton.icon(
                                onPressed: () => _uploadPdf(p['id'] as int, 'agreement'),
                                icon: const Icon(Icons.upload_file, size: 16),
                                label: const Text('Agreement PDF'),
                              ),
                              OutlinedButton.icon(
                                onPressed: () => _uploadPdf(p['id'] as int, 'notary'),
                                icon: const Icon(Icons.gavel, size: 16),
                                label: const Text('Notary PDF'),
                              ),
                              ElevatedButton.icon(
                                style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                                onPressed: () => _forwardToSubsidy(p['id'] as int),
                                icon: const Icon(Icons.forward, size: 16),
                                label: const Text('Forward to Subsidy'),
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
