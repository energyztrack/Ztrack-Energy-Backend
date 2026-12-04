import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import '../network/api_client.dart';
import '../utils/gps_prefetcher.dart';

enum EditFieldType { text, number, multiline, dropdown, date }

class EditDropdownOption {
  final String value;
  final String label;

  const EditDropdownOption(this.value, this.label);
}

class EditFieldSpec {
  final String key;
  final String label;
  final EditFieldType type;
  final List<EditDropdownOption> options;
  final dynamic initial;

  const EditFieldSpec({
    required this.key,
    required this.label,
    this.type = EditFieldType.text,
    this.options = const [],
    this.initial,
  });
}

List<String> parsePermissionStringList(dynamic raw) {
  if (raw is List) {
    return raw.map((e) => e.toString()).where((s) => s.isNotEmpty).toList();
  }
  return const [];
}

List<int> parsePermissionIntList(dynamic raw) {
  if (raw is List) {
    return raw.map((e) => (e is num) ? e.toInt() : int.tryParse(e.toString())).whereType<int>().toList();
  }
  return const [];
}

/// API endpoint wrappers for unified saved-form editing across all roles and Admin/Super Admin.
class FormEditApi {
  static final _api = ApiClient.instance;

  static Future<Map<String, dynamic>> updateLead(int leadId, Map<String, dynamic> values) async {
    final res = await _api.put('/leads/$leadId', data: values);
    return _api.unwrapData(res);
  }

  static Future<Map<String, dynamic>> updateQuotation(int quotationId, Map<String, dynamic> values) async {
    final res = await _api.put('/quotations/$quotationId', data: values);
    return _api.unwrapData(res);
  }

  static Future<Map<String, dynamic>> updateSiteAssessment(int assessmentId, Map<String, dynamic> values) async {
    final res = await _api.put('/site-assessments/$assessmentId', data: values);
    return _api.unwrapData(res);
  }

  static Future<Map<String, dynamic>> updateEquipmentSerial(
    int projectId,
    int serialId,
    Map<String, dynamic> values,
  ) async {
    final res = await _api.put('/projects/$projectId/equipment-serials/$serialId', data: values);
    return _api.unwrapData(res);
  }

  static Future<Map<String, dynamic>> deleteEquipmentSerial(int projectId, int serialId) async {
    final res = await _api.delete('/projects/$projectId/equipment-serials/$serialId');
    return _api.unwrapData(res);
  }

  static Future<Map<String, dynamic>> updateSubsidyDetails(int projectId, Map<String, dynamic> values) async {
    final res = await _api.put('/projects/$projectId/subsidy-details', data: values);
    return _api.unwrapData(res);
  }
}

List<EditFieldSpec> leadEditFields(Map<String, dynamic> lead) {
  return [
    EditFieldSpec(key: 'consumer_name', label: 'Consumer Name', initial: lead['consumer_name']),
    EditFieldSpec(key: 'phone', label: 'Phone', type: EditFieldType.text, initial: lead['phone']),
    EditFieldSpec(key: 'ca_number', label: 'CA Number (Consumer Account No.)', initial: lead['ca_number']),
    EditFieldSpec(key: 'address', label: 'Address', type: EditFieldType.multiline, initial: lead['address']),
    EditFieldSpec(key: 'pincode', label: 'Pincode', type: EditFieldType.text, initial: lead['pincode']),
    EditFieldSpec(key: 'whatsapp_location_link', label: 'WhatsApp Location Link', initial: lead['whatsapp_location_link']),
    EditFieldSpec(key: 'capacity_kw', label: 'Capacity (kW)', type: EditFieldType.number, initial: lead['capacity_kw']),
    EditFieldSpec(key: 'panel_capacity_wp', label: 'Panel Capacity (Wp)', type: EditFieldType.number, initial: lead['panel_capacity_wp']),
    EditFieldSpec(
      key: 'connection_type',
      label: 'Connection Type',
      type: EditFieldType.dropdown,
      initial: lead['connection_type'] ?? 'residential',
      options: const [
        EditDropdownOption('residential', 'Residential'),
        EditDropdownOption('commercial', 'Commercial'),
        EditDropdownOption('rwa_society', 'RWA/Society'),
      ],
    ),
    EditFieldSpec(key: 'follow_up_remarks', label: 'Follow-Up Remarks', type: EditFieldType.multiline, initial: lead['follow_up_remarks']),
    EditFieldSpec(key: 'remark', label: 'Website Remark', type: EditFieldType.multiline, initial: lead['remark']),
    EditFieldSpec(key: 'next_follow_up_at', label: 'Next Follow-Up Date (YYYY-MM-DD)', type: EditFieldType.date, initial: lead['next_follow_up_at']),
  ];
}

List<EditFieldSpec> quotationEditFields(Map<String, dynamic> q) {
  final calc = q['calculations_json'] is Map ? Map<String, dynamic>.from(q['calculations_json'] as Map) : const <String, dynamic>{};
  final stateSub = calc['statesubsidy']?.toString() ?? (((num.tryParse(q['state_subsidy_est']?.toString() ?? '0') ?? 0) > 0) ? 'Yes' : 'No');
  final centralSub = calc['centralsubsidy']?.toString() ?? (((num.tryParse(q['central_subsidy_est']?.toString() ?? '0') ?? 0) > 0) ? 'Yes' : 'No');
  final tataKit = calc['tataKit']?.toString() ?? calc['tata_kit_selected']?.toString() ?? 'No';

  return [
    EditFieldSpec(key: 'capacity', label: 'Capacity (kW)', type: EditFieldType.number, initial: q['capacity'] ?? q['capacity_kw']),
    EditFieldSpec(key: 'panel_capacity_wp', label: 'Panel Wp', type: EditFieldType.number, initial: q['panel_capacity_wp'] ?? 550),
    EditFieldSpec(key: 'no_of_modules', label: 'No. of Modules', type: EditFieldType.number, initial: q['no_of_modules']),
    EditFieldSpec(key: 'inverter_capacity', label: 'Inverter Capacity', initial: q['inverter_capacity']),
    EditFieldSpec(key: 'rate', label: 'Rate (Rs./kW)', type: EditFieldType.number, initial: q['rate']),
    EditFieldSpec(key: 'installation_charge', label: 'Installation Charge (Rs.)', type: EditFieldType.number, initial: calc['installation_charge'] ?? 0),
    EditFieldSpec(key: 'other_charge', label: 'Other Charge (Rs.)', type: EditFieldType.number, initial: calc['other_charge'] ?? 0),
    EditFieldSpec(key: 'state', label: 'State', initial: q['state'] ?? 'Delhi'),
    EditFieldSpec(
      key: 'statesubsidy',
      label: 'State Subsidy',
      type: EditFieldType.dropdown,
      initial: stateSub,
      options: const [EditDropdownOption('Yes', 'Yes'), EditDropdownOption('No', 'No')],
    ),
    EditFieldSpec(
      key: 'centralsubsidy',
      label: 'Central Subsidy',
      type: EditFieldType.dropdown,
      initial: centralSub,
      options: const [EditDropdownOption('Yes', 'Yes'), EditDropdownOption('No', 'No')],
    ),
    EditFieldSpec(
      key: 'tataKit',
      label: 'Tata Kit',
      type: EditFieldType.dropdown,
      initial: tataKit,
      options: const [EditDropdownOption('No', 'No'), EditDropdownOption('Yes', 'Yes')],
    ),
  ];
}

List<EditFieldSpec> siteAssessmentEditFields(Map<String, dynamic> form, {Map<String, dynamic>? lead}) {
  final onsite = form['onsite_consumer_json'] is Map
      ? Map<String, dynamic>.from(form['onsite_consumer_json'] as Map)
      : const <String, dynamic>{};

  return [
    EditFieldSpec(key: 'site_consumer_name', label: 'Verified Consumer Name', initial: onsite['site_consumer_name'] ?? lead?['consumer_name']),
    EditFieldSpec(key: 'site_phone', label: 'Verified Phone', initial: onsite['site_phone'] ?? lead?['phone']),
    EditFieldSpec(key: 'site_address', label: 'Verified Address', type: EditFieldType.multiline, initial: onsite['site_address'] ?? lead?['address']),
    EditFieldSpec(
      key: 'site_connection_type',
      label: 'Verified Connection Type',
      type: EditFieldType.dropdown,
      initial: onsite['site_connection_type'] ?? lead?['connection_type'] ?? 'residential',
      options: const [
        EditDropdownOption('residential', 'Residential'),
        EditDropdownOption('commercial', 'Commercial'),
        EditDropdownOption('rwa_society', 'RWA/Society'),
      ],
    ),
    EditFieldSpec(key: 'date_of_dev_done', label: 'Date of Dev Done (YYYY-MM-DD)', type: EditFieldType.date, initial: form['date_of_dev_done']),
    EditFieldSpec(key: 'client_name', label: 'Client Name', initial: form['client_name']),
    EditFieldSpec(key: 'ca_number', label: 'CA Number (Consumer Account No.)', initial: form['ca_number'] ?? lead?['ca_number']),
    EditFieldSpec(key: 'state_name', label: 'State Name', initial: form['state_name']),
    EditFieldSpec(key: 'location', label: 'Site Location', initial: form['location']),
    EditFieldSpec(key: 'roof_type', label: 'Roof Type', initial: form['roof_type']),
    EditFieldSpec(key: 'no_of_floors', label: 'Floors', type: EditFieldType.number, initial: form['no_of_floors']),
    EditFieldSpec(key: 'project_capacity', label: 'Project Capacity (kW)', type: EditFieldType.number, initial: form['project_capacity']),
    EditFieldSpec(key: 'no_of_modules', label: 'No. of Modules', type: EditFieldType.number, initial: form['no_of_modules']),
    EditFieldSpec(key: 'module_wp', label: 'Module Wp', type: EditFieldType.number, initial: form['module_wp']),
    EditFieldSpec(key: 'module_make', label: 'Module Make', initial: form['module_make']),
    EditFieldSpec(key: 'inverter_capacity', label: 'Inverter Capacity', initial: form['inverter_capacity']),
    EditFieldSpec(key: 'inverter_make', label: 'Inverter Make', initial: form['inverter_make']),
    EditFieldSpec(key: 'rcc_slab_thickness', label: 'RCC Slab Thickness', initial: form['rcc_slab_thickness']),
    EditFieldSpec(key: 'ac_cable_length', label: 'AC Cable Length', initial: form['ac_cable_length']),
    EditFieldSpec(key: 'dc_cable_length', label: 'DC Cable Length', initial: form['dc_cable_length']),
    EditFieldSpec(key: 'conduit_length', label: 'Conduit Length', initial: form['conduit_length']),
    EditFieldSpec(key: 'earthing_cable_length', label: 'Earthing Cable Length', initial: form['earthing_cable_length']),
    EditFieldSpec(key: 'la_cable_length', label: 'LA Cable Length', initial: form['la_cable_length']),
    EditFieldSpec(key: 'existing_battery_dg', label: 'Existing Battery / DG', initial: form['existing_battery_dg']),
    EditFieldSpec(key: 'metallic_shed_tilt', label: 'Metallic Shed Tilt', initial: form['metallic_shed_tilt']),
    EditFieldSpec(key: 'shed_structure_type', label: 'Shed Structure Type', initial: form['shed_structure_type']),
    EditFieldSpec(key: 'shed_tilt_direction', label: 'Shed Tilt Direction', initial: form['shed_tilt_direction']),
    EditFieldSpec(key: 'structure_type_rcc', label: 'Structure Type (RCC)', initial: form['structure_type_rcc']),
    EditFieldSpec(key: 'overhang_possibility', label: 'Overhang Possibility', initial: form['overhang_possibility']),
    EditFieldSpec(key: 'structure_height', label: 'Structure Height', initial: form['structure_height']),
    EditFieldSpec(key: 'solar_consultant', label: 'Solar Consultant', initial: form['solar_consultant']),
    EditFieldSpec(key: 'project_coordinator', label: 'Project Coordinator', initial: form['project_coordinator']),
    EditFieldSpec(key: 'remark_details', label: 'Remark Details', type: EditFieldType.multiline, initial: form['remark_details']),
  ];
}

List<EditFieldSpec> subsidyEditFields(Map<String, dynamic> sub, {List<String>? allowedFields}) {
  const statusOptions = [
    EditDropdownOption('not_processed', 'Not Processed'),
    EditDropdownOption('pending', 'Pending'),
    EditDropdownOption('in_progress', 'In Progress'),
    EditDropdownOption('disbursed', 'Subsidy Disbursed'),
    EditDropdownOption('subsidy_reimbursed', 'Subsidy Reimbursed'),
    EditDropdownOption('received', 'Received'),
  ];

  String normStatus(dynamic raw) {
    final s = raw?.toString() ?? 'not_processed';
    return s == 'subsidy_disbursed' ? 'disbursed' : (s.isEmpty ? 'not_processed' : s);
  }

  final all = <EditFieldSpec>[
    EditFieldSpec(key: 'central_app_no', label: 'Central Application No.', initial: sub['central_app_no']),
    EditFieldSpec(key: 'central_subsidy_status', label: 'Central Status', type: EditFieldType.dropdown, options: statusOptions, initial: normStatus(sub['central_subsidy_status'])),
    EditFieldSpec(key: 'central_portal_stage', label: 'Central Portal Stage', initial: sub['central_portal_stage']),
    EditFieldSpec(key: 'central_expected_amount', label: 'Central Expected Amount (Rs.)', type: EditFieldType.number, initial: sub['central_expected_amount']),
    EditFieldSpec(key: 'central_disbursed_amount', label: 'Central Disbursed Amount (Rs.)', type: EditFieldType.number, initial: sub['central_disbursed_amount']),
    EditFieldSpec(key: 'central_received_amount', label: 'Central Received Amount (Rs.)', type: EditFieldType.number, initial: sub['central_received_amount']),
    EditFieldSpec(key: 'state_app_no', label: 'State Application No.', initial: sub['state_app_no']),
    EditFieldSpec(key: 'state_subsidy_status', label: 'State Status', type: EditFieldType.dropdown, options: statusOptions, initial: normStatus(sub['state_subsidy_status'])),
    EditFieldSpec(key: 'state_portal_stage', label: 'State Portal Stage', initial: sub['state_portal_stage']),
    EditFieldSpec(key: 'state_expected_amount', label: 'State Expected Amount (Rs.)', type: EditFieldType.number, initial: sub['state_expected_amount']),
    EditFieldSpec(key: 'state_disbursed_amount', label: 'State Disbursed Amount (Rs.)', type: EditFieldType.number, initial: sub['state_disbursed_amount']),
    EditFieldSpec(key: 'state_received_amount', label: 'State Received Amount (Rs.)', type: EditFieldType.number, initial: sub['state_received_amount']),
    EditFieldSpec(key: 'collection_remarks', label: 'Collection Remarks', type: EditFieldType.multiline, initial: sub['collection_remarks']),
  ];

  if (allowedFields == null || allowedFields.isEmpty) {
    return all;
  }
  final allowedSet = allowedFields.toSet();
  return all.where((f) => allowedSet.contains(f.key)).toList();
}

List<EditFieldSpec> serialEditFields(Map<String, dynamic> serial) {
  return [
    EditFieldSpec(key: 'serial_number', label: 'Serial Number', initial: serial['serial_number']),
    EditFieldSpec(key: 'quantity_used', label: 'Quantity Used', type: EditFieldType.number, initial: serial['quantity_used'] ?? 1),
    EditFieldSpec(key: 'make_and_type', label: 'Make & Type', initial: serial['make_and_type']),
  ];
}

Future<Map<String, dynamic>?> showEditFormSheet(
  BuildContext context, {
  required String title,
  required List<EditFieldSpec> fields,
  required Future<Map<String, dynamic>> Function(Map<String, dynamic> values) onSubmit,
}) {
  return Navigator.of(context).push<Map<String, dynamic>>(
    MaterialPageRoute(
      fullscreenDialog: true,
      builder: (_) => _EditFormDialogPage(
        title: title,
        fields: fields,
        onSubmit: onSubmit,
      ),
    ),
  );
}

class _EditFormDialogPage extends StatefulWidget {
  final String title;
  final List<EditFieldSpec> fields;
  final Future<Map<String, dynamic>> Function(Map<String, dynamic> values) onSubmit;

  const _EditFormDialogPage({
    required this.title,
    required this.fields,
    required this.onSubmit,
  });

  @override
  State<_EditFormDialogPage> createState() => _EditFormDialogPageState();
}

class _EditFormDialogPageState extends State<_EditFormDialogPage> {
  final Map<String, TextEditingController> _controllers = {};
  final Map<String, String> _dropdownValues = {};
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    for (final f in widget.fields) {
      if (f.type == EditFieldType.dropdown) {
        final raw = f.initial?.toString() ?? '';
        final valid = f.options.any((o) => o.value == raw);
        _dropdownValues[f.key] = valid
            ? raw
            : (f.options.isNotEmpty ? f.options.first.value : '');
      } else {
        var initialText = f.initial?.toString() ?? '';
        if (f.type == EditFieldType.date && initialText.length >= 10) {
          initialText = initialText.substring(0, 10);
        }
        _controllers[f.key] = TextEditingController(text: initialText);
      }
    }
  }

  @override
  void dispose() {
    for (final c in _controllers.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (_saving) return;
    setState(() => _saving = true);
    try {
      final values = <String, dynamic>{};
      for (final f in widget.fields) {
        if (f.type == EditFieldType.dropdown) {
          values[f.key] = _dropdownValues[f.key];
        } else {
          final text = _controllers[f.key]?.text.trim() ?? '';
          if (f.type == EditFieldType.number) {
            values[f.key] = text.isEmpty ? null : num.tryParse(text);
          } else {
            values[f.key] = text.isEmpty ? null : text;
          }
        }
      }
      final result = await widget.onSubmit(values);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Changes saved'), backgroundColor: Colors.green),
      );
      Navigator.of(context).pop(result);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red),
      );
      setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title),
        leading: IconButton(
          icon: const Icon(Icons.close),
          onPressed: _saving ? null : () => Navigator.of(context).pop(),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          for (final f in widget.fields) ...[
            if (f.type == EditFieldType.dropdown)
              DropdownButtonFormField<String>(
                initialValue: _dropdownValues[f.key],
                decoration: InputDecoration(labelText: f.label),
                items: f.options
                    .map((opt) => DropdownMenuItem(value: opt.value, child: Text(opt.label)))
                    .toList(),
                onChanged: _saving
                    ? null
                    : (val) {
                        if (val != null) setState(() => _dropdownValues[f.key] = val);
                      },
              )
            else
              TextField(
                controller: _controllers[f.key],
                enabled: !_saving,
                maxLines: f.type == EditFieldType.multiline ? 3 : 1,
                keyboardType: f.type == EditFieldType.number
                    ? const TextInputType.numberWithOptions(decimal: true)
                    : TextInputType.text,
                decoration: InputDecoration(labelText: f.label),
              ),
            const SizedBox(height: 12),
          ],
          const SizedBox(height: 8),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: _saving ? null : () => Navigator.of(context).pop(),
                  child: const Text('Cancel'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: ElevatedButton.icon(
                  onPressed: _saving ? null : _save,
                  icon: _saving
                      ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Icon(Icons.save),
                  label: Text(_saving ? 'Saving...' : 'Save Changes'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

Future<bool> showReplaceDocumentsSheet(
  BuildContext context, {
  required int projectId,
  required List<String> allowedSlots,
}) async {
  final saved = await Navigator.of(context).push<bool>(
    MaterialPageRoute(
      fullscreenDialog: true,
      builder: (_) => _ReplaceDocumentsSheet(
        projectId: projectId,
        allowedSlots: allowedSlots,
      ),
    ),
  );
  return saved == true;
}

class _SlotMeta {
  final String label;
  final bool isImageOnly;
  final bool isPdfOnly;

  const _SlotMeta(this.label, {this.isImageOnly = false, this.isPdfOnly = false});
}

const Map<String, _SlotMeta> _kDocSlotCatalog = {
  'aadhaar_front': _SlotMeta('Aadhaar Front', isImageOnly: true),
  'aadhaar_back': _SlotMeta('Aadhaar Back', isImageOnly: true),
  'pan_front': _SlotMeta('PAN Front', isImageOnly: true),
  'cancelled_cheque_image': _SlotMeta('Cancelled Cheque', isImageOnly: true),
  'installation_site_image': _SlotMeta('Installation Site Image', isImageOnly: true),
  'consumer_signature_image': _SlotMeta('Consumer Signature Image', isImageOnly: true),
  'electricity_bill_pdf': _SlotMeta('Electricity Bill (PDF / Image)'),
  'vendor_customer_agreement_pdf': _SlotMeta('Vendor-Customer Agreement (PDF / Image)'),
  'documentator_compiled_pdf': _SlotMeta('Compiled Compliance PDF', isPdfOnly: true),
  'notary_document_pdf': _SlotMeta('Notary Document (PDF / Image)'),
};

class _ReplaceDocumentsSheet extends StatefulWidget {
  final int projectId;
  final List<String> allowedSlots;

  const _ReplaceDocumentsSheet({
    required this.projectId,
    required this.allowedSlots,
  });

  @override
  State<_ReplaceDocumentsSheet> createState() => _ReplaceDocumentsSheetState();
}

class _ReplaceDocumentsSheetState extends State<_ReplaceDocumentsSheet> {
  final Map<String, File> _files = {};
  final _remarksCtrl = TextEditingController();
  final _picker = ImagePicker();
  DateTime? _captureTime;
  bool _uploading = false;

  @override
  void dispose() {
    _remarksCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickSlot(String slot, _SlotMeta meta) async {
    if (meta.isPdfOnly) {
      final res = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf']);
      if (res.isNotEmpty && res.first.path != null && mounted) {
        setState(() => _files[slot] = File(res.first.path!));
      }
      return;
    }

    if (meta.isImageOnly) {
      final source = await showModalBottomSheet<ImageSource>(
        context: context,
        builder: (ctx) => SafeArea(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              ListTile(
                leading: const Icon(Icons.camera_alt),
                title: const Text('Capture with Camera'),
                onTap: () => Navigator.pop(ctx, ImageSource.camera),
              ),
              ListTile(
                leading: const Icon(Icons.photo_library),
                title: const Text('Choose from Gallery'),
                onTap: () => Navigator.pop(ctx, ImageSource.gallery),
              ),
            ],
          ),
        ),
      );
      if (source == null) return;
      final x = await _picker.pickImage(source: source, imageQuality: 85);
      if (x != null && mounted) {
        final now = DateTime.now();
        setState(() {
          _captureTime = now;
          _files[slot] = File(x.path);
        });
      }
      return;
    }

    final res = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png'],
    );
    if (res.isNotEmpty && res.first.path != null && mounted) {
      final now = DateTime.now();
      setState(() {
        _captureTime = now;
        _files[slot] = File(res.first.path!);
      });
    }
  }

  Future<void> _upload() async {
    if (_files.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Select at least one document to replace.')),
      );
      return;
    }
    setState(() => _uploading = true);
    try {
      final captureTime = _captureTime ?? DateTime.now();
      final fields = <String, dynamic>{
        'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
        'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
      };
      try {
        final pos = await GpsPrefetcher().acquireFast();
        fields['latitude'] = pos.latitude;
        fields['longitude'] = pos.longitude;
      } catch (_) {}

      final remarks = _remarksCtrl.text.trim();
      if (remarks.isNotEmpty) {
        fields['remarks'] = remarks;
      }

      await ApiClient.instance.postMultipart(
        '/projects/${widget.projectId}/documents/update',
        fields: fields,
        files: _files,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Documents updated successfully'), backgroundColor: Colors.green),
      );
      Navigator.of(context).pop(true);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red),
      );
      setState(() => _uploading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final slots = widget.allowedSlots.where(_kDocSlotCatalog.containsKey).toList();
    return Scaffold(
      appBar: AppBar(title: const Text('Replace Documents')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          for (final slot in slots) ...[
            Builder(builder: (_) {
              final meta = _kDocSlotCatalog[slot]!;
              final picked = _files[slot];
              return Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: ListTile(
                  leading: Icon(
                    picked != null ? Icons.check_circle : Icons.upload_file,
                    color: picked != null ? Colors.green : Colors.indigo,
                  ),
                  title: Text(meta.label, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                  subtitle: Text(
                    picked != null ? picked.uri.pathSegments.last : 'Tap to choose replacement',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 12),
                  ),
                  trailing: OutlinedButton(
                    onPressed: _uploading ? null : () => _pickSlot(slot, meta),
                    child: Text(picked != null ? 'Change' : 'Select'),
                  ),
                ),
              );
            }),
          ],
          const SizedBox(height: 8),
          TextField(
            controller: _remarksCtrl,
            enabled: !_uploading,
            decoration: const InputDecoration(labelText: 'Replacement Remarks (Optional)'),
          ),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: _uploading ? null : () => Navigator.of(context).pop(false),
                  child: const Text('Cancel'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: ElevatedButton.icon(
                  onPressed: _uploading ? null : _upload,
                  icon: _uploading
                      ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Icon(Icons.cloud_upload),
                  label: Text(_uploading ? 'Uploading...' : 'Save Changes'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
