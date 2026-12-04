import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import 'admin_models.dart';

const Set<String> _kSupervisorEligibleSubRoles = {
  'tele_sales',
  'sales_executive',
  'documentator',
  'subsidy_team',
  'collection_team',
};

class AdminEmployeesView extends StatefulWidget {
  const AdminEmployeesView({super.key});

  @override
  State<AdminEmployeesView> createState() => _AdminEmployeesViewState();
}

class _AdminEmployeesViewState extends State<AdminEmployeesView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();
  List<dynamic> _employees = [];
  String _subRoleFilter = '';
  String _activeFilter = '';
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
    _searchCtrl.dispose();
    super.dispose();
  }

  Map<String, dynamic> _buildQuery(int page) {
    final q = <String, dynamic>{'per_page': 25, 'page': page};
    if (_subRoleFilter.isNotEmpty) q['sub_role'] = _subRoleFilter;
    if (_activeFilter.isNotEmpty) q['is_active'] = _activeFilter;
    final term = _searchCtrl.text.trim();
    if (term.isNotEmpty) q['search'] = term;
    return q;
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/admin/employees', query: _buildQuery(1));
      final data = _api.unwrapData(res);
      final pag = data['employees'] as Map?;
      if (!mounted) return;
      setState(() {
        _employees = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag?['total'] as num?)?.toInt() ?? _employees.length;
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
      final nextPage = _page + 1;
      final res = await _api.get('/admin/employees', query: _buildQuery(nextPage));
      final data = _api.unwrapData(res);
      final pag = data['employees'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final existing = _employees.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!existing.contains(item['id'])) _employees.add(item);
        }
        _page = (pag?['current_page'] as num?)?.toInt() ?? nextPage;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? _lastPage;
        _total = (pag?['total'] as num?)?.toInt() ?? _total;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _openEmployeeForm({Map<String, dynamic>? existing}) async {
    final isEdit = existing != null;
    final isSuperAdmin = context.read<AuthProvider>().effectiveRole == 'super_admin';
    final profile = (existing?['employee_profile'] as Map?) ?? const {};

    final nameCtrl = TextEditingController(text: existing?['name']?.toString() ?? '');
    final emailCtrl = TextEditingController(text: existing?['email']?.toString() ?? '');
    final phoneCtrl = TextEditingController(text: existing?['phone']?.toString() ?? '');
    final passwordCtrl = TextEditingController(text: isEdit ? '' : 'Ztrack@123');
    final pinCtrl = TextEditingController();
    final pincodesCtrl = TextEditingController(
      text: List<dynamic>.from(existing?['assigned_pincodes'] ?? profile['assigned_pincodes'] ?? const []).join(', '),
    );
    final maxVisitsCtrl = TextEditingController(
      text: (existing?['max_daily_visits'] ?? profile['max_daily_visits'] ?? 5).toString(),
    );
    final codeCtrl = TextEditingController(text: profile['employee_code']?.toString() ?? '');
    final designationCtrl = TextEditingController(text: profile['designation']?.toString() ?? '');

    String role = (existing?['role']?.toString() ?? 'employee');
    String subRole = (existing?['sub_role']?.toString() ?? 'sales_executive');
    String lang = (existing?['preferred_language']?.toString() ?? 'en');
    bool isActive = existing?['is_active'] != false;
    bool isSupervisor = _kSupervisorEligibleSubRoles.contains(subRole) && existing?['is_supervisor'] == true;
    bool clearPin = false;
    bool saving = false;

    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => Padding(
          padding: EdgeInsets.only(
            left: 16,
            right: 16,
            top: 16,
            bottom: MediaQuery.of(ctx).viewInsets.bottom + 16,
          ),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      isEdit ? 'Edit Employee • ${existing['custom_id'] ?? ''}' : 'Add Employee / Login ID & PIN',
                      style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                    ),
                    IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
                  ],
                ),
                const SizedBox(height: 10),
                TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Full Name *')),
                const SizedBox(height: 8),
                TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: '10-digit Phone *')),
                const SizedBox(height: 8),
                TextField(controller: emailCtrl, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Work Email (Login ID)')),
                const SizedBox(height: 8),
                TextField(
                  controller: passwordCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: isEdit ? 'New Password (optional, min 8 chars)' : 'Login Password * (min 8 chars)',
                  ),
                ),
                const SizedBox(height: 8),
                if (isSuperAdmin)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: DropdownButtonFormField<String>(
                      initialValue: const {'super_admin', 'admin', 'employee'}.contains(role) ? role : 'employee',
                      decoration: const InputDecoration(labelText: 'Account Role'),
                      items: [
                        const DropdownMenuItem(value: 'employee', child: Text('Employee')),
                        const DropdownMenuItem(value: 'admin', child: Text('Admin')),
                        if (isEdit && role == 'super_admin')
                          const DropdownMenuItem(value: 'super_admin', child: Text('Super Admin')),
                      ],
                      onChanged: (v) => setS(() {
                        role = v ?? 'employee';
                        if (role != 'employee') {
                          isSupervisor = false;
                        }
                      }),
                    ),
                  ),
                if (role == 'employee') ...[
                  DropdownButtonFormField<String>(
                    initialValue: kSubRoleOptions.any((o) => o['key'] == subRole) ? subRole : 'sales_executive',
                    decoration: const InputDecoration(labelText: 'Team Sub-Role *'),
                    items: kSubRoleOptions
                        .map((o) => DropdownMenuItem(value: o['key'], child: Text(o['label']!)))
                        .toList(),
                    onChanged: (v) => setS(() {
                      subRole = v ?? 'sales_executive';
                      if (!_kSupervisorEligibleSubRoles.contains(subRole)) {
                        isSupervisor = false;
                      }
                    }),
                  ),
                  if (subRole == 'manager') ...[
                    const SizedBox(height: 8),
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEF3C7),
                        border: Border.all(color: const Color(0xFFF59E0B)),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: const Row(
                        children: [
                          Icon(Icons.supervisor_account, size: 18, color: Color(0xFF92400E)),
                          SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Acts as Supervisor for the Installers team',
                              style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w600,
                                color: Color(0xFF92400E),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                  const SizedBox(height: 8),
                  if (!isEdit)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: TextField(controller: codeCtrl, decoration: const InputDecoration(labelText: 'Employee Code (optional)')),
                    ),
                  TextField(
                    controller: pincodesCtrl,
                    decoration: const InputDecoration(labelText: 'Assigned Pincodes (comma-separated, e.g. 201301, 110001)'),
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: maxVisitsCtrl,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'Max Daily Visits'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextField(
                          controller: pinCtrl,
                          maxLength: 4,
                          keyboardType: TextInputType.number,
                          decoration: InputDecoration(
                            labelText: isEdit ? 'New 4-Digit PIN' : '4-Digit PIN (opt)',
                            counterText: '',
                          ),
                        ),
                      ),
                    ],
                  ),
                  if (isEdit && existing['has_pin'] == true)
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('Remove / Delete existing 4-digit PIN', style: TextStyle(fontSize: 13)),
                      value: clearPin,
                      onChanged: (v) => setS(() => clearPin = v ?? false),
                    ),
                  const SizedBox(height: 8),
                  TextField(controller: designationCtrl, decoration: const InputDecoration(labelText: 'Designation (optional)')),
                  const SizedBox(height: 8),
                ],
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: lang == 'hi' ? 'hi' : 'en',
                        decoration: const InputDecoration(labelText: 'Language'),
                        items: const [
                          DropdownMenuItem(value: 'en', child: Text('English')),
                          DropdownMenuItem(value: 'hi', child: Text('Hindi')),
                        ],
                        onChanged: (v) => setS(() => lang = v ?? 'en'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: SwitchListTile(
                        contentPadding: EdgeInsets.zero,
                        title: const Text('Active', style: TextStyle(fontSize: 13)),
                        value: isActive,
                        onChanged: (v) => setS(() => isActive = v),
                      ),
                    ),
                  ],
                ),
                if (role == 'employee' && _kSupervisorEligibleSubRoles.contains(subRole)) ...[
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Is Department Supervisor', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600)),
                    subtitle: const Text(
                      'Sees all unassigned & team projects in their department stage and can assign/reassign members.',
                      style: TextStyle(fontSize: 11),
                    ),
                    value: isSupervisor,
                    onChanged: (v) => setS(() => isSupervisor = v),
                  ),
                ],
                const SizedBox(height: 12),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: saving
                        ? null
                        : () async {
                            final name = nameCtrl.text.trim();
                            final phone = phoneCtrl.text.trim();
                            if (name.isEmpty || phone.isEmpty) {
                              showAdminSnack(ctx, 'Name and Phone are required.', isError: true);
                              return;
                            }
                            final pinText = pinCtrl.text.trim();
                            if (pinText.isNotEmpty && !RegExp(r'^[0-9]{4}$').hasMatch(pinText)) {
                              showAdminSnack(ctx, 'PIN must be exactly 4 digits.', isError: true);
                              return;
                            }
                            setS(() => saving = true);
                            try {
                              final pincodes = pincodesCtrl.text
                                  .split(',')
                                  .map((e) => e.trim())
                                  .where((e) => e.isNotEmpty)
                                  .toList();
                              final payload = <String, dynamic>{
                                'name': name,
                                'phone': phone,
                                'email': emailCtrl.text.trim().isEmpty ? null : emailCtrl.text.trim(),
                                'role': role,
                                if (role == 'employee') 'sub_role': subRole,
                                if (role == 'employee')
                                  'is_supervisor': _kSupervisorEligibleSubRoles.contains(subRole) ? isSupervisor : false,
                                if (role == 'employee') 'assigned_pincodes': pincodes,
                                if (role == 'employee') 'max_daily_visits': int.tryParse(maxVisitsCtrl.text.trim()) ?? 5,
                                if (role == 'employee' && designationCtrl.text.trim().isNotEmpty)
                                  'designation': designationCtrl.text.trim(),
                                if (!isEdit && codeCtrl.text.trim().isNotEmpty) 'employee_code': codeCtrl.text.trim(),
                                'preferred_language': lang,
                                'is_active': isActive,
                                if (passwordCtrl.text.trim().isNotEmpty) 'password': passwordCtrl.text.trim(),
                                if (pinText.isNotEmpty) 'pin_code': pinText,
                                if (isEdit && clearPin) 'clear_pin': true,
                              };
                              if (isEdit) {
                                await _api.put('/admin/employees/${existing['id']}', data: payload);
                              } else {
                                await _api.post('/admin/employees', data: payload);
                              }
                              if (ctx.mounted) Navigator.pop(ctx);
                              if (mounted) showAdminSnack(context, isEdit ? 'Employee updated.' : 'Employee created.');
                              _load();
                            } catch (e) {
                              setS(() => saving = false);
                              if (ctx.mounted) showAdminSnack(ctx, ApiClient.extractErrorMessage(e), isError: true);
                            }
                          },
                    icon: const Icon(Icons.save),
                    label: Text(saving ? 'Saving...' : (isEdit ? 'Save Changes' : 'Create Employee')),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _deleteEmployee(Map<String, dynamic> emp) async {
    final confirmed = await confirmAdminAction(
      context,
      title: 'Delete Employee Account',
      message: 'Deactivate and remove ${emp['name']} (${emp['custom_id'] ?? ''})? They will no longer be able to log in.',
      confirmLabel: 'Delete',
      destructive: true,
    );
    if (!confirmed) return;
    try {
      await _api.delete('/admin/employees/${emp['id']}');
      if (mounted) showAdminSnack(context, 'Employee deactivated and removed.');
      _load();
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    }
  }

  Future<void> _quickManagePin(Map<String, dynamic> emp) async {
    final pinCtrl = TextEditingController();
    final hasPin = emp['has_pin'] == true;

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('4-Digit PIN • ${emp['name']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              hasPin ? 'PIN is currently configured.' : 'No PIN set yet.',
              style: TextStyle(fontSize: 12, color: Colors.grey[700]),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: pinCtrl,
              maxLength: 4,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'New 4-Digit PIN'),
            ),
          ],
        ),
        actions: [
          if (hasPin)
            TextButton(
              onPressed: () async {
                Navigator.pop(ctx);
                try {
                  await _api.put('/admin/employees/${emp['id']}', data: {'clear_pin': true});
                  if (mounted) showAdminSnack(context, '4-digit PIN deleted.');
                  _load();
                } catch (e) {
                  if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
                }
              },
              child: const Text('Delete PIN', style: TextStyle(color: Colors.red)),
            ),
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              final pin = pinCtrl.text.trim();
              if (!RegExp(r'^[0-9]{4}$').hasMatch(pin)) {
                showAdminSnack(ctx, 'Enter a valid 4-digit numeric PIN.', isError: true);
                return;
              }
              Navigator.pop(ctx);
              try {
                await _api.put('/admin/employees/${emp['id']}', data: {'pin_code': pin});
                if (mounted) showAdminSnack(context, '4-digit PIN updated.');
                _load();
              } catch (e) {
                if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
              }
            },
            child: const Text('Save PIN'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final currentUserId = context.watch<AuthProvider>().user?['id'];
    final isSuperAdmin = context.watch<AuthProvider>().effectiveRole == 'super_admin';

    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openEmployeeForm(),
        icon: const Icon(Icons.person_add_alt_1),
        label: const Text('Add Employee'),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 6),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _searchCtrl,
                    decoration: InputDecoration(
                      hintText: 'Search name, phone, ID, email...',
                      prefixIcon: const Icon(Icons.search, size: 20),
                      suffixIcon: _searchCtrl.text.isNotEmpty
                          ? IconButton(
                              icon: const Icon(Icons.clear, size: 18),
                              onPressed: () {
                                _searchCtrl.clear();
                                _load();
                              },
                            )
                          : null,
                    ),
                    onSubmitted: (_) => _load(),
                  ),
                ),
                const SizedBox(width: 8),
                IconButton.filled(
                  onPressed: _load,
                  icon: const Icon(Icons.search),
                ),
              ],
            ),
          ),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            child: Row(
              children: [
                _filterChip('All Teams', '', _subRoleFilter, (v) {
                  setState(() => _subRoleFilter = v);
                  _load();
                }),
                ...kSubRoleOptions.map((o) => _filterChip(o['label']!, o['key']!, _subRoleFilter, (v) {
                      setState(() => _subRoleFilter = v);
                      _load();
                    })),
                const SizedBox(width: 6),
                _filterChip('Active Only', 'true', _activeFilter, (v) {
                  setState(() => _activeFilter = _activeFilter == 'true' ? '' : 'true');
                  _load();
                }),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : RefreshIndicator(
                    onRefresh: _load,
                    child: _employees.isEmpty
                        ? ListView(children: const [AdminEmptyState(icon: Icons.badge_outlined, message: 'No employees match the current filters.')])
                        : ListView.builder(
                            padding: const EdgeInsets.fromLTRB(12, 6, 12, 84),
                            itemCount: _employees.length + 1,
                            itemBuilder: (_, i) {
                              if (i >= _employees.length) {
                                return AdminPaginationFooter(
                                  currentPage: _page,
                                  lastPage: _lastPage,
                                  total: _total,
                                  loadingMore: _loadingMore,
                                  onLoadMore: _loadMore,
                                );
                              }
                              final emp = Map<String, dynamic>.from(_employees[i] as Map);
                              final profile = (emp['employee_profile'] as Map?) ?? const {};
                              final roleStr = (emp['sub_role'] ?? emp['role'] ?? '').toString();
                              final pincodes = List<dynamic>.from(emp['assigned_pincodes'] ?? profile['assigned_pincodes'] ?? const []);
                              final isActive = emp['is_active'] != false;
                              final isSupervisor = emp['is_supervisor'] == true;
                              final hasPin = emp['has_pin'] == true;
                              final isSelf = emp['id'] == currentUserId;
                              final targetIsAdmin = emp['role'] == 'admin' || emp['role'] == 'super_admin';
                              final canMutate = isSuperAdmin || !targetIsAdmin;

                              return Card(
                                margin: const EdgeInsets.only(bottom: 10),
                                child: Padding(
                                  padding: const EdgeInsets.all(14),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Expanded(
                                            child: Text(
                                              '${profile['employee_code'] ?? emp['custom_id'] ?? ''} • ${emp['name']}',
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                            ),
                                          ),
                                          AdminStatusBadge.stage(roleStr),
                                        ],
                                      ),
                                      const SizedBox(height: 6),
                                      Text(
                                        'Phone: ${emp['phone'] ?? '-'}${emp['email'] != null ? ' • ${emp['email']}' : ''}',
                                        style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                      ),
                                      const SizedBox(height: 6),
                                      Wrap(
                                        spacing: 6,
                                        runSpacing: 6,
                                        children: [
                                          AdminStatusBadge(
                                            label: isActive ? 'Active' : 'Inactive',
                                            backgroundColor: isActive ? const Color(0xFFD1FAE5) : const Color(0xFFFEE2E2),
                                            textColor: isActive ? const Color(0xFF065F46) : const Color(0xFF991B1B),
                                          ),
                                          if (isSupervisor && _kSupervisorEligibleSubRoles.contains(emp['sub_role']?.toString()))
                                            const AdminStatusBadge(
                                              label: 'Department Supervisor',
                                              backgroundColor: Color(0xFFFEF3C7),
                                              textColor: Color(0xFF92400E),
                                            ),
                                          if (emp['sub_role']?.toString() == 'manager')
                                            const AdminStatusBadge(
                                              label: 'Installers Supervisor',
                                              backgroundColor: Color(0xFFDBEAFE),
                                              textColor: Color(0xFF1E40AF),
                                            ),
                                          AdminStatusBadge(
                                            label: hasPin ? '4-Digit PIN Set' : 'No PIN',
                                            backgroundColor: hasPin ? const Color(0xFFDBEAFE) : const Color(0xFFF1F5F9),
                                            textColor: hasPin ? const Color(0xFF1E40AF) : const Color(0xFF475569),
                                          ),
                                          AdminStatusBadge(
                                            label: 'Visits Assigned: ${emp['total_visits_assigned'] ?? 0} (Today ${emp['today_visits_assigned'] ?? 0}/${emp['max_daily_visits'] ?? 5})',
                                            backgroundColor: const Color(0xFFFEF3C7),
                                            textColor: const Color(0xFF92400E),
                                          ),
                                        ],
                                      ),
                                      if (pincodes.isNotEmpty) ...[
                                        const SizedBox(height: 6),
                                        Text(
                                          'Pincodes: ${pincodes.join(', ')}',
                                          style: const TextStyle(fontSize: 12, fontFamily: 'monospace'),
                                        ),
                                      ],
                                      if (canMutate) ...[
                                        const SizedBox(height: 10),
                                        Wrap(
                                          spacing: 8,
                                          runSpacing: 8,
                                          children: [
                                            OutlinedButton.icon(
                                              onPressed: () => _openEmployeeForm(existing: emp),
                                              icon: const Icon(Icons.edit, size: 15),
                                              label: const Text('Edit / Pincodes'),
                                            ),
                                            OutlinedButton.icon(
                                              onPressed: () => _quickManagePin(emp),
                                              icon: const Icon(Icons.pin, size: 15),
                                              label: Text(hasPin ? 'Manage PIN' : 'Set PIN'),
                                            ),
                                            if (!isSelf)
                                              TextButton.icon(
                                                onPressed: () => _deleteEmployee(emp),
                                                icon: const Icon(Icons.delete_outline, size: 16, color: Colors.red),
                                                label: const Text('Delete', style: TextStyle(color: Colors.red)),
                                              ),
                                          ],
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              );
                            },
                          ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _filterChip(String label, String val, String current, ValueChanged<String> onTap) {
    final selected = current == val;
    return Padding(
      padding: const EdgeInsets.only(right: 6),
      child: ChoiceChip(
        label: Text(label, style: const TextStyle(fontSize: 12)),
        selected: selected,
        onSelected: (_) => onTap(val),
      ),
    );
  }
}
