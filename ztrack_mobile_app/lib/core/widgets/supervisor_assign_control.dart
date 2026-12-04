import 'package:flutter/material.dart';
import '../network/api_client.dart';

/// Modal bottom sheet allowing a Department Supervisor (or Admin) to inspect
/// live team member active workloads and assign/reassign a project or lead.
Future<bool> showSupervisorAssignMemberSheet(
  BuildContext context, {
  required int recordId,
  required String recordLabel,
  bool isLead = false,
  String? subRole,
  int? currentAssigneeId,
  bool showVisitDate = false,
  String? initialVisitDate,
  Future<List<dynamic>> Function()? fetchMembersOverride,
  Future<void> Function(int memberId, String? remarks)? assignOverride,
  Future<void> Function(int memberId, String? remarks, String? visitDate)? assignWithDateOverride,
}) async {
  final result = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    builder: (ctx) => _SupervisorAssignSheet(
      recordId: recordId,
      recordLabel: recordLabel,
      isLead: isLead,
      subRole: subRole,
      currentAssigneeId: currentAssigneeId,
      showVisitDate: showVisitDate,
      initialVisitDate: initialVisitDate,
      fetchMembersOverride: fetchMembersOverride,
      assignOverride: assignOverride,
      assignWithDateOverride: assignWithDateOverride,
    ),
  );
  return result == true;
}

class _SupervisorAssignSheet extends StatefulWidget {
  final int recordId;
  final String recordLabel;
  final bool isLead;
  final String? subRole;
  final int? currentAssigneeId;
  final bool showVisitDate;
  final String? initialVisitDate;
  final Future<List<dynamic>> Function()? fetchMembersOverride;
  final Future<void> Function(int memberId, String? remarks)? assignOverride;
  final Future<void> Function(int memberId, String? remarks, String? visitDate)? assignWithDateOverride;

  const _SupervisorAssignSheet({
    required this.recordId,
    required this.recordLabel,
    required this.isLead,
    this.subRole,
    this.currentAssigneeId,
    this.showVisitDate = false,
    this.initialVisitDate,
    this.fetchMembersOverride,
    this.assignOverride,
    this.assignWithDateOverride,
  });

  @override
  State<_SupervisorAssignSheet> createState() => _SupervisorAssignSheetState();
}

class _SupervisorAssignSheetState extends State<_SupervisorAssignSheet> {
  final _api = ApiClient.instance;
  final _remarksCtrl = TextEditingController();
  bool _loading = true;
  bool _submitting = false;
  String? _error;
  List<Map<String, dynamic>> _members = [];
  int? _selectedMemberId;
  late String _visitDate;

  @override
  void initState() {
    super.initState();
    _selectedMemberId = widget.currentAssigneeId;
    final rawDate = widget.initialVisitDate?.trim() ?? '';
    _visitDate = rawDate.length >= 10
        ? rawDate.substring(0, 10)
        : DateTime.now().toIso8601String().substring(0, 10);
    _loadMembers();
  }

  Future<void> _pickVisitDate() async {
    final parsed = DateTime.tryParse(_visitDate) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: parsed,
      firstDate: DateTime(2025),
      lastDate: DateTime(2030),
    );
    if (picked != null && mounted) {
      setState(() => _visitDate = picked.toIso8601String().substring(0, 10));
    }
  }

  @override
  void dispose() {
    _remarksCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadMembers() async {
    try {
      final List<dynamic> raw;
      if (widget.fetchMembersOverride != null) {
        raw = await widget.fetchMembersOverride!();
      } else {
        final res = await _api.get(
          '/supervisor/members',
          query: widget.subRole != null ? {'sub_role': widget.subRole} : null,
        );
        final data = _api.unwrapData(res);
        raw = List<dynamic>.from(data['members'] ?? []);
      }
      if (!mounted) return;
      setState(() {
        _members = raw.map((e) => Map<String, dynamic>.from(e as Map)).toList();
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = ApiClient.extractErrorMessage(e);
        _loading = false;
      });
    }
  }

  Future<void> _confirmAssign() async {
    if (_submitting || _selectedMemberId == null) return;
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      final remarks = _remarksCtrl.text.trim();
      if (widget.assignWithDateOverride != null) {
        await widget.assignWithDateOverride!(
          _selectedMemberId!,
          remarks,
          widget.showVisitDate ? _visitDate : null,
        );
      } else if (widget.assignOverride != null) {
        await widget.assignOverride!(_selectedMemberId!, remarks);
      } else {
        final endpoint = widget.isLead
            ? '/supervisor/leads/${widget.recordId}/assign-member'
            : '/supervisor/projects/${widget.recordId}/assign-member';
        await _api.post(endpoint, data: {
          'member_id': _selectedMemberId,
          if (widget.subRole != null) 'sub_role': widget.subRole,
          if (widget.showVisitDate) 'scheduled_visit_date': _visitDate,
          if (remarks.isNotEmpty) 'remarks': remarks,
        });
      }
      if (!mounted) return;
      FocusManager.instance.primaryFocus?.unfocus();
      Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _error = ApiClient.extractErrorMessage(e);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        left: 16,
        right: 16,
        top: 16,
        bottom: MediaQuery.of(context).viewInsets.bottom + 16,
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                const Icon(Icons.supervisor_account, color: Color(0xFF0F172A)),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Assign / Reassign Member • ${widget.recordLabel}',
                    style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () {
                    FocusManager.instance.primaryFocus?.unfocus();
                    Navigator.pop(context, false);
                  },
                ),
              ],
            ),
            const SizedBox(height: 8),
            if (_loading)
              const Padding(
                padding: EdgeInsets.all(24),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null)
              Padding(
                padding: const EdgeInsets.all(12),
                child: Text(_error!, style: const TextStyle(color: Colors.red)),
              )
            else if (_members.isEmpty)
              const Padding(
                padding: EdgeInsets.all(12),
                child: Text('No active department team members found.'),
              )
            else ...[
              for (final m in _members) ...[
                Builder(builder: (context) {
                  final mId = (m['id'] as num).toInt();
                  final isSelected = _selectedMemberId == mId;
                  final activeCount = m['active_projects_count'] ?? m['active_visits_count'] ?? 0;
                  final countLabel = widget.isLead && widget.showVisitDate ? 'Active Visits' : 'Active Projects';
                  return ListTile(
                    dense: true,
                    onTap: _submitting ? null : () => setState(() => _selectedMemberId = mId),
                    leading: Icon(
                      isSelected ? Icons.radio_button_checked : Icons.radio_button_off,
                      color: isSelected ? const Color(0xFF0F172A) : Colors.grey,
                    ),
                    title: Text(
                      '${m['name'] ?? ''}${m['is_supervisor'] == true ? ' (Supervisor)' : ''}',
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5),
                    ),
                    subtitle: Text(
                      '${m['custom_id'] ?? ''} • $countLabel: $activeCount',
                      style: const TextStyle(fontSize: 11.5),
                    ),
                    trailing: Chip(
                      visualDensity: VisualDensity.compact,
                      label: Text(
                        '$activeCount active',
                        style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                      ),
                    ),
                  );
                }),
              ],
              if (widget.showVisitDate) ...[
                const SizedBox(height: 8),
                InkWell(
                  onTap: _submitting ? null : _pickVisitDate,
                  borderRadius: BorderRadius.circular(8),
                  child: InputDecorator(
                    decoration: const InputDecoration(
                      labelText: 'Scheduled Visit Date',
                      border: OutlineInputBorder(),
                      isDense: true,
                      suffixIcon: Icon(Icons.calendar_today, size: 18),
                    ),
                    child: Text(_visitDate),
                  ),
                ),
              ],
              const SizedBox(height: 8),
              TextField(
                controller: _remarksCtrl,
                decoration: const InputDecoration(
                  labelText: 'Assignment Remarks (optional)',
                  isDense: true,
                ),
              ),
              const SizedBox(height: 14),
              ElevatedButton.icon(
                onPressed: (_submitting || _selectedMemberId == null) ? null : _confirmAssign,
                icon: const Icon(Icons.check_circle_outline, size: 18),
                label: Text(_submitting ? 'Assigning...' : 'Confirm Assignment'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
