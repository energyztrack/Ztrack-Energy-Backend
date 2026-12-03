import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import 'admin_models.dart';

class SuperAdminAuditLogsView extends StatefulWidget {
  const SuperAdminAuditLogsView({super.key});

  @override
  State<SuperAdminAuditLogsView> createState() => _SuperAdminAuditLogsViewState();
}

class _SuperAdminAuditLogsViewState extends State<SuperAdminAuditLogsView> {
  final _api = ApiClient.instance;
  final _actionCtrl = TextEditingController();
  List<dynamic> _logs = [];
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _actionCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final q = <String, dynamic>{'per_page': 25, 'page': 1};
      if (_actionCtrl.text.trim().isNotEmpty) q['action'] = _actionCtrl.text.trim();
      final res = await _api.get('/super-admin/audit-logs', query: q);
      final data = _api.unwrapData(res);
      final pag = data['audit_logs'] as Map?;
      if (!mounted) return;
      setState(() {
        _logs = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag?['total'] as num?)?.toInt() ?? _logs.length;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage) return;
    setState(() => _loadingMore = true);
    try {
      final next = _page + 1;
      final q = <String, dynamic>{'per_page': 25, 'page': next};
      if (_actionCtrl.text.trim().isNotEmpty) q['action'] = _actionCtrl.text.trim();
      final res = await _api.get('/super-admin/audit-logs', query: q);
      final data = _api.unwrapData(res);
      final pag = data['audit_logs'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _logs.map((l) => l['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _logs.add(item);
        }
        _page = (pag?['current_page'] as num?)?.toInt() ?? next;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? _lastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _actionCtrl,
                  decoration: const InputDecoration(hintText: 'Filter exact action (e.g. CREATED_ADMIN)', prefixIcon: Icon(Icons.filter_list, size: 20)),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _load, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _logs.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.policy_outlined, message: 'No audit logs found.')])
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _logs.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _logs.length) {
                              return AdminPaginationFooter(
                                currentPage: _page,
                                lastPage: _lastPage,
                                total: _total,
                                loadingMore: _loadingMore,
                                onLoadMore: _loadMore,
                              );
                            }
                            final log = Map<String, dynamic>.from(_logs[i] as Map);
                            return Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                title: Text(
                                  '${log['action'] ?? '-'} • ${log['target_table'] ?? ''}#${log['target_id'] ?? ''}',
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                                ),
                                subtitle: Text(
                                  '${log['user']?['name'] ?? 'System'} (${log['role'] ?? '-'}) • ${formatDateShort(log['created_at'])}',
                                  style: const TextStyle(fontSize: 12),
                                ),
                                trailing: const Icon(Icons.chevron_right, size: 18),
                                onTap: () {
                                  showDialog(
                                    context: context,
                                    builder: (ctx) => AlertDialog(
                                      title: Text('${log['action']}'),
                                      content: SingleChildScrollView(
                                        child: Text(
                                          const JsonEncoder.withIndent('  ').convert(log['metadata'] ?? log),
                                          style: const TextStyle(fontFamily: 'monospace', fontSize: 11),
                                        ),
                                      ),
                                      actions: [TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Close'))],
                                    ),
                                  );
                                },
                              ),
                            );
                          },
                        ),
                ),
        ),
      ],
    );
  }
}

class SuperAdminFormDefsView extends StatefulWidget {
  const SuperAdminFormDefsView({super.key});

  @override
  State<SuperAdminFormDefsView> createState() => _SuperAdminFormDefsViewState();
}

class _SuperAdminFormDefsViewState extends State<SuperAdminFormDefsView> {
  final _api = ApiClient.instance;
  List<dynamic> _defs = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/super-admin/form-definitions');
      final data = _api.unwrapData(res);
      if (!mounted) return;
      setState(() => _defs = List<dynamic>.from(data['form_definitions'] ?? const []));
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _toggleField(Map<String, dynamic> def, String field) async {
    try {
      await _api.put('/super-admin/form-definitions/${def['id']}', data: {field: !(def[field] == true)});
      if (mounted) showAdminSnack(context, 'Dynamic field updated.');
      _load();
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    }
  }

  Future<void> _addField() async {
    String formName = 'site_assessment_form';
    String fieldType = 'text';
    bool isRequired = false;
    final keyCtrl = TextEditingController();
    final labelCtrl = TextEditingController();
    final optionsCtrl = TextEditingController();

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Add Dynamic Form Field'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  initialValue: formName,
                  decoration: const InputDecoration(labelText: 'Form Name'),
                  items: const [
                    DropdownMenuItem(value: 'site_assessment_form', child: Text('Site Assessment Form')),
                    DropdownMenuItem(value: 'lead_form', child: Text('Lead Form')),
                  ],
                  onChanged: (v) => setS(() => formName = v ?? 'site_assessment_form'),
                ),
                const SizedBox(height: 8),
                TextField(controller: keyCtrl, decoration: const InputDecoration(labelText: 'field_key * (snake_case)')),
                const SizedBox(height: 8),
                TextField(controller: labelCtrl, decoration: const InputDecoration(labelText: 'Field Label *')),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: fieldType,
                  decoration: const InputDecoration(labelText: 'Field Type'),
                  items: const [
                    DropdownMenuItem(value: 'text', child: Text('Text')),
                    DropdownMenuItem(value: 'number', child: Text('Number')),
                    DropdownMenuItem(value: 'select', child: Text('Select')),
                    DropdownMenuItem(value: 'boolean', child: Text('Boolean')),
                    DropdownMenuItem(value: 'date', child: Text('Date')),
                    DropdownMenuItem(value: 'textarea', child: Text('Textarea')),
                  ],
                  onChanged: (v) => setS(() => fieldType = v ?? 'text'),
                ),
                if (fieldType == 'select') ...[
                  const SizedBox(height: 8),
                  TextField(controller: optionsCtrl, decoration: const InputDecoration(labelText: 'Options CSV (e.g. A, B, C)')),
                ],
                CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Required', style: TextStyle(fontSize: 13)),
                  value: isRequired,
                  onChanged: (v) => setS(() => isRequired = v ?? false),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                final key = keyCtrl.text.trim();
                final label = labelCtrl.text.trim();
                if (key.isEmpty || label.isEmpty) {
                  showAdminSnack(ctx, 'Key and Label are required.', isError: true);
                  return;
                }
                Navigator.pop(ctx);
                try {
                  final opts = optionsCtrl.text
                      .split(',')
                      .map((e) => e.trim())
                      .where((e) => e.isNotEmpty)
                      .toList();
                  await _api.post('/super-admin/form-definitions', data: {
                    'form_name': formName,
                    'field_key': key,
                    'field_label': label,
                    'field_type': fieldType,
                    if (opts.isNotEmpty) 'options_json': opts,
                    'is_required': isRequired,
                  });
                  if (mounted) showAdminSnack(context, 'Dynamic form field added!');
                  _load();
                } catch (e) {
                  if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
                }
              },
              child: const Text('Create Field'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _addField,
        icon: const Icon(Icons.add),
        label: const Text('Add Field'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: _defs.isEmpty
                  ? ListView(children: const [AdminEmptyState(icon: Icons.tune, message: 'No dynamic form fields configured.')])
                  : ListView.builder(
                      padding: const EdgeInsets.fromLTRB(12, 12, 12, 84),
                      itemCount: _defs.length,
                      itemBuilder: (_, i) {
                        final def = Map<String, dynamic>.from(_defs[i] as Map);
                        final required = def['is_required'] == true;
                        final active = def['is_active'] == true;
                        return Card(
                          margin: const EdgeInsets.only(bottom: 8),
                          child: ListTile(
                            title: Text('${def['field_label']} (${def['field_key']})', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                            subtitle: Text('${def['form_name']} • ${def['field_type']}', style: const TextStyle(fontSize: 12)),
                            trailing: Wrap(
                              spacing: 6,
                              children: [
                                ActionChip(
                                  label: Text(required ? 'Req' : 'Opt', style: const TextStyle(fontSize: 11)),
                                  onPressed: () => _toggleField(def, 'is_required'),
                                ),
                                ActionChip(
                                  backgroundColor: active ? const Color(0xFFD1FAE5) : const Color(0xFFF1F5F9),
                                  label: Text(active ? 'Active' : 'Off', style: const TextStyle(fontSize: 11)),
                                  onPressed: () => _toggleField(def, 'is_active'),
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

class SuperAdminAdminsView extends StatefulWidget {
  const SuperAdminAdminsView({super.key});

  @override
  State<SuperAdminAdminsView> createState() => _SuperAdminAdminsViewState();
}

class _SuperAdminAdminsViewState extends State<SuperAdminAdminsView> {
  final _api = ApiClient.instance;
  List<dynamic> _admins = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/super-admin/admins', query: {'per_page': 50});
      final pag = _api.unwrapData(res)['admins'] as Map?;
      if (!mounted) return;
      setState(() => _admins = List<dynamic>.from(pag?['data'] ?? const []));
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _createAdmin() async {
    final nameCtrl = TextEditingController();
    final emailCtrl = TextEditingController();
    final phoneCtrl = TextEditingController();
    final passCtrl = TextEditingController(text: 'AdminPass@123');

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Create Admin Account'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Name *')),
              const SizedBox(height: 8),
              TextField(controller: emailCtrl, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email')),
              const SizedBox(height: 8),
              TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: '10-digit Phone *')),
              const SizedBox(height: 8),
              TextField(controller: passCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Password *')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              try {
                await _api.post('/super-admin/admins', data: {
                  'name': nameCtrl.text.trim(),
                  'email': emailCtrl.text.trim().isEmpty ? null : emailCtrl.text.trim(),
                  'phone': phoneCtrl.text.trim(),
                  'password': passCtrl.text.trim(),
                });
                if (mounted) showAdminSnack(context, 'Admin account created!');
                _load();
              } catch (e) {
                if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
              }
            },
            child: const Text('Create Admin'),
          ),
        ],
      ),
    );
  }

  Future<void> _deleteAdmin(Map<String, dynamic> admin) async {
    final ok = await confirmAdminAction(
      context,
      title: 'Delete Admin Account',
      message: 'Deactivate and remove ${admin['name']}?',
      confirmLabel: 'Delete',
      destructive: true,
    );
    if (!ok) return;
    try {
      await _api.delete('/super-admin/admins/${admin['id']}');
      if (mounted) showAdminSnack(context, 'Admin removed.');
      _load();
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final selfId = context.watch<AuthProvider>().user?['id'];

    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _createAdmin,
        icon: const Icon(Icons.admin_panel_settings),
        label: const Text('Add Admin'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView.builder(
                padding: const EdgeInsets.fromLTRB(12, 12, 12, 84),
                itemCount: _admins.length,
                itemBuilder: (_, i) {
                  final a = Map<String, dynamic>.from(_admins[i] as Map);
                  final isSuper = a['role'] == 'super_admin';
                  final isSelf = a['id'] == selfId;
                  return Card(
                    margin: const EdgeInsets.only(bottom: 8),
                    child: ListTile(
                      title: Text('${a['custom_id'] ?? ''} • ${a['name']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                      subtitle: Text('${a['phone'] ?? '-'} • ${a['email'] ?? '-'}', style: const TextStyle(fontSize: 12)),
                      trailing: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          AdminStatusBadge.stage(a['role']?.toString()),
                          if (!isSuper && !isSelf)
                            IconButton(
                              icon: const Icon(Icons.delete_outline, color: Colors.red),
                              onPressed: () => _deleteAdmin(a),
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
