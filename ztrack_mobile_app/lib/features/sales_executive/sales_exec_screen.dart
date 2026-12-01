import 'dart:convert';
import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:signature/signature.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class SalesExecScreen extends StatefulWidget {
  const SalesExecScreen({super.key});

  @override
  State<SalesExecScreen> createState() => _SalesExecScreenState();
}

class _SalesExecScreenState extends State<SalesExecScreen> {
  final _api = ApiClient.instance;
  final _picker = ImagePicker();
  List<dynamic> _groupedVisits = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _fetchVisits();
  }

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _openExternalUrl(String? rawUrl) async {
    final resolved = ApiClient.resolveMediaUrl(rawUrl);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  Future<void> _fetchVisits() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/executive/visits');
      final data = _api.unwrapData(res);
      setState(() => _groupedVisits = List<dynamic>.from(data['grouped_by_pincode'] ?? []));
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<Position> _getCurrentGps() async {
    LocationPermission perm = await Geolocator.checkPermission();
    if (perm == LocationPermission.denied) {
      perm = await Geolocator.requestPermission();
    }
    return Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high));
  }

  Future<void> _uploadSiteSelfie(Map<String, dynamic> lead) async {
    final picked = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85, preferredCameraDevice: CameraDevice.front);
    if (picked == null) return;

    try {
      final pos = await _getCurrentGps();
      await _api.postMultipart(
        '/executive/visits/${lead['id']}/validate-selfie',
        fields: {'latitude': pos.latitude.toString(), 'longitude': pos.longitude.toString()},
        files: {'selfie': File(picked.path)},
      );

      _showMsg('Mandatory GPS site selfie uploaded to R2!');
      _fetchVisits();
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    }
  }

  Future<void> _onSiteQuote(Map<String, dynamic> lead) async {
    final rateCtrl = TextEditingController(text: '54000');
    final capCtrl = TextEditingController(text: (lead['capacity_kw'] ?? 3).toString());
    final wpCtrl = TextEditingController(text: (lead['panel_capacity_wp'] ?? 550).toString());

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('On-Site Live Quote — ${lead['consumer_name']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW)')),
            const SizedBox(height: 8),
            TextField(controller: wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Panel Capacity (Wp)')),
            const SizedBox(height: 8),
            TextField(controller: rateCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Rate per kW (INR)')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              try {
                final res = await _api.post('/executive/visits/${lead['id']}/quotation', data: {
                  'capacity': double.tryParse(capCtrl.text) ?? lead['capacity_kw'],
                  'panel_capacity_wp': int.tryParse(wpCtrl.text) ?? 550,
                  'rate': double.tryParse(rateCtrl.text) ?? 54000,
                });
                final data = _api.unwrapData(res);
                final pdfUrl = ApiClient.resolveMediaUrl(data['pdf_r2_url']?.toString());
                final wa = data['whatsapp_share_url']?.toString();
                if (mounted) {
                  showDialog(
                    context: context,
                    builder: (dCtx) => AlertDialog(
                      title: Text('On-Site Quote ${data['quote_number'] ?? ''} Ready'),
                      content: Text('Net Payable: Rs. ${data['calculations']?['net_payable'] ?? '-'}'),
                      actions: [
                        if (pdfUrl != null)
                          TextButton.icon(
                            onPressed: () => _openExternalUrl(pdfUrl),
                            icon: const Icon(Icons.picture_as_pdf),
                            label: const Text('Open R2 PDF'),
                          ),
                        if (wa != null)
                          ElevatedButton.icon(
                            onPressed: () => _openExternalUrl(wa),
                            icon: const Icon(Icons.share),
                            label: const Text('WhatsApp'),
                          ),
                      ],
                    ),
                  );
                }
                _fetchVisits();
              } catch (e) {
                _showMsg(ApiClient.extractErrorMessage(e));
              }
            },
            child: const Text('Generate PDF'),
          ),
        ],
      ),
    );
  }

  Future<void> _postponeFollowUp(Map<String, dynamic> lead) async {
    final remarksCtrl = TextEditingController();
    String reason = 'need_time';
    final callbackDate = DateTime.now().add(const Duration(days: 2)).toIso8601String().substring(0, 10);

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Postpone to Tele-Sales Follow-Up'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: reason,
                items: const [
                  DropdownMenuItem(value: 'need_time', child: Text('Need Time')),
                  DropdownMenuItem(value: 'price_concern', child: Text('Price Concern')),
                  DropdownMenuItem(value: 'not_reachable', child: Text('Not Reachable')),
                  DropdownMenuItem(value: 'site_issue', child: Text('Site Issue')),
                ],
                onChanged: (v) => setS(() => reason = v!),
              ),
              const SizedBox(height: 10),
              TextField(controller: remarksCtrl, maxLines: 3, decoration: const InputDecoration(labelText: 'Remarks')),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                try {
                  await _api.post('/executive/visits/${lead['id']}/follow-up', data: {
                    'callback_date': callbackDate,
                    'reason': reason,
                    'remarks': remarksCtrl.text.isEmpty ? 'Follow up requested' : remarksCtrl.text,
                  });
                  _showMsg('Lead reverted to Tele-Sales');
                  _fetchVisits();
                } catch (e) {
                  _showMsg(ApiClient.extractErrorMessage(e));
                }
              },
              child: const Text('Confirm Follow-Up'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openSubmitAssessment(Map<String, dynamic> lead) async {
    await Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => _SubmitAssessmentPage(lead: lead)),
    );
    _fetchVisits();
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.salesExecTitle,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _fetchVisits,
              child: ListView.builder(
                padding: const EdgeInsets.all(14),
                itemCount: _groupedVisits.length,
                itemBuilder: (_, idx) {
                  final group = _groupedVisits[idx] as Map<String, dynamic>;
                  final visits = List<dynamic>.from(group['visits'] ?? []);
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 8),
                        child: Chip(
                          backgroundColor: const Color(0xFF0F172A),
                          label: Text('PIN ${group['pincode']} (${group['count']})', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
                        ),
                      ),
                      ...visits.map((raw) {
                        final v = raw as Map<String, dynamic>;
                        final hasSelfie = v['has_valid_site_selfie'] == true;
                        final quotes = List<dynamic>.from(v['quotations'] ?? []);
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
                                    Expanded(child: Text('${v['reference_no']} • ${v['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15))),
                                    Icon(hasSelfie ? Icons.verified : Icons.camera_front, color: hasSelfie ? Colors.green : Colors.orange),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Text('${v['capacity_kw']} kW (${v['payment_mode']}) • ${v['address']}', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                                if (v['executive_selfie_r2_url'] != null || quotes.isNotEmpty)
                                  Padding(
                                    padding: const EdgeInsets.only(top: 6),
                                    child: Wrap(
                                      spacing: 6,
                                      children: [
                                        if (v['executive_selfie_r2_url'] != null)
                                          ActionChip(
                                            avatar: const Icon(Icons.photo, size: 14),
                                            label: const Text('Selfie R2', style: TextStyle(fontSize: 11)),
                                            onPressed: () => _openExternalUrl(v['executive_selfie_r2_url']?.toString()),
                                          ),
                                        ...quotes.map((q) => ActionChip(
                                              avatar: const Icon(Icons.picture_as_pdf, size: 14),
                                              label: Text('${q['quote_number']}', style: const TextStyle(fontSize: 11)),
                                              onPressed: () => _openExternalUrl(q['pdf_r2_url']?.toString()),
                                            )),
                                      ],
                                    ),
                                  ),
                                const SizedBox(height: 12),
                                Wrap(
                                  spacing: 8,
                                  runSpacing: 8,
                                  children: [
                                    OutlinedButton.icon(
                                      onPressed: () => _uploadSiteSelfie(v),
                                      icon: const Icon(Icons.camera_alt, size: 16),
                                      label: Text(hasSelfie ? 'Selfie OK' : '1. GPS Selfie'),
                                    ),
                                    OutlinedButton.icon(
                                      onPressed: () => _onSiteQuote(v),
                                      icon: const Icon(Icons.request_quote, size: 16),
                                      label: const Text('2. Live Quote'),
                                    ),
                                    TextButton.icon(
                                      onPressed: () => _postponeFollowUp(v),
                                      icon: const Icon(Icons.undo, size: 16, color: Colors.red),
                                      label: const Text('Follow-Up', style: TextStyle(color: Colors.red)),
                                    ),
                                    ElevatedButton.icon(
                                      style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                                      onPressed: () => _openSubmitAssessment(v),
                                      icon: const Icon(Icons.fact_check, size: 16),
                                      label: const Text('3. KYC & Assessment'),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                        );
                      }),
                    ],
                  );
                },
              ),
            ),
    );
  }
}

class _SubmitAssessmentPage extends StatefulWidget {
  final Map<String, dynamic> lead;
  const _SubmitAssessmentPage({required this.lead});

  @override
  State<_SubmitAssessmentPage> createState() => _SubmitAssessmentPageState();
}

class _SubmitAssessmentPageState extends State<_SubmitAssessmentPage> {
  final _picker = ImagePicker();
  final _sigController = SignatureController(penStrokeWidth: 3, penColor: Colors.black);

  late final TextEditingController _nameCtrl;
  late final TextEditingController _phoneCtrl;
  late final TextEditingController _addrCtrl;
  late final TextEditingController _stateCtrl;
  late final TextEditingController _locCtrl;
  late final TextEditingController _floorsCtrl;
  late final TextEditingController _capCtrl;
  late final TextEditingController _modulesCtrl;
  late final TextEditingController _wpCtrl;
  late final TextEditingController _invCapCtrl;
  late final TextEditingController _invMakeCtrl;
  late final TextEditingController _modMakeCtrl;
  late final TextEditingController _rccThickCtrl;
  late final TextEditingController _acLenCtrl;
  late final TextEditingController _dcLenCtrl;
  late final TextEditingController _conduitCtrl;
  late final TextEditingController _earthLenCtrl;
  late final TextEditingController _laLenCtrl;
  late final TextEditingController _battDgCtrl;
  late final TextEditingController _shedTiltCtrl;
  late final TextEditingController _shedStructCtrl;
  late final TextEditingController _shedDirCtrl;
  late final TextEditingController _structRccCtrl;
  late final TextEditingController _overhangCtrl;
  late final TextEditingController _structHeightCtrl;
  late final TextEditingController _consultantCtrl;
  late final TextEditingController _coordCtrl;
  late final TextEditingController _remarksCtrl;

  String _roofType = 'rcc_flat';
  String _connType = 'domestic';
  bool _submitting = false;

  final Map<String, File> _files = {};
  List<dynamic> _dynamicDefs = [];
  final Map<String, TextEditingController> _dynamicCtrls = {};

  @override
  void initState() {
    super.initState();
    final l = widget.lead;
    _nameCtrl = TextEditingController(text: (l['consumer_name'] ?? '').toString());
    _phoneCtrl = TextEditingController(text: (l['phone'] ?? '').toString());
    _addrCtrl = TextEditingController(text: (l['address'] ?? '').toString());
    _stateCtrl = TextEditingController(text: (l['state'] ?? 'UP').toString());
    _locCtrl = TextEditingController(text: (l['address'] ?? '').toString());
    _floorsCtrl = TextEditingController(text: '1');
    _capCtrl = TextEditingController(text: (l['capacity_kw'] ?? '3').toString());
    _modulesCtrl = TextEditingController(text: '6');
    _wpCtrl = TextEditingController(text: (l['panel_capacity_wp'] ?? '550').toString());
    _invCapCtrl = TextEditingController(text: '${l['capacity_kw'] ?? 3} kW');
    _invMakeCtrl = TextEditingController(text: 'Sungrow');
    _modMakeCtrl = TextEditingController(text: 'Tata Power Solar');
    _rccThickCtrl = TextEditingController();
    _acLenCtrl = TextEditingController();
    _dcLenCtrl = TextEditingController();
    _conduitCtrl = TextEditingController();
    _earthLenCtrl = TextEditingController();
    _laLenCtrl = TextEditingController();
    _battDgCtrl = TextEditingController();
    _shedTiltCtrl = TextEditingController();
    _shedStructCtrl = TextEditingController();
    _shedDirCtrl = TextEditingController();
    _structRccCtrl = TextEditingController();
    _overhangCtrl = TextEditingController();
    _structHeightCtrl = TextEditingController();
    _consultantCtrl = TextEditingController();
    _coordCtrl = TextEditingController();
    _remarksCtrl = TextEditingController();
    _connType = (l['connection_type'] ?? 'domestic').toString();
    _loadDynamicDefinitions();
  }

  Future<void> _loadDynamicDefinitions() async {
    try {
      final res = await ApiClient.instance.get('/form-definitions', query: {'form_name': 'site_assessment_form'});
      final data = ApiClient.instance.unwrapData(res);
      final defs = List<dynamic>.from(data['form_definitions'] ?? []);
      if (!mounted) return;
      setState(() {
        _dynamicDefs = defs;
        for (final d in defs) {
          final k = d['field_key'].toString();
          _dynamicCtrls.putIfAbsent(k, () => TextEditingController());
        }
      });
    } catch (_) {}
  }

  Future<void> _pick(String key, {bool allowPdf = false}) async {
    if (allowPdf) {
      final res = await FilePicker.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png'],
      );
      if (res.isNotEmpty && res.first.path != null) {
        setState(() => _files[key] = File(res.first.path!));
      }
      return;
    }

    final x = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
    if (x != null) setState(() => _files[key] = File(x.path));
  }

  Future<void> _submit() async {
    const requiredKeys = [
      'aadhaar_front',
      'aadhaar_back',
      'pan_front',
      'cancelled_cheque_image',
      'electricity_bill_pdf',
      'vendor_customer_agreement_pdf',
      'installation_site_image',
    ];
    for (final k in requiredKeys) {
      if (!_files.containsKey(k)) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Please capture/select $k first')));
        return;
      }
    }
    if (_sigController.isEmpty && !_files.containsKey('consumer_signature_image')) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Consumer signature is mandatory')));
      return;
    }

    setState(() => _submitting = true);
    try {
      final filesToUpload = Map<String, File>.from(_files);
      if (!filesToUpload.containsKey('consumer_signature_image')) {
        final sigBytes = await _sigController.toPngBytes();
        if (sigBytes != null) {
          final tempDir = await getTemporaryDirectory();
          final sigFile = File('${tempDir.path}/consumer_sig_${widget.lead['id']}.png');
          await sigFile.writeAsBytes(sigBytes);
          filesToUpload['consumer_signature_image'] = sigFile;
        }
      }

      final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.medium));

      final customFields = <String, dynamic>{};
      for (final entry in _dynamicCtrls.entries) {
        final val = entry.value.text.trim();
        if (val.isNotEmpty) customFields[entry.key] = val;
      }

      final fields = <String, dynamic>{
        'date_of_dev_done': DateTime.now().toIso8601String().substring(0, 10),
        'site_consumer_name': _nameCtrl.text.trim(),
        'site_phone': _phoneCtrl.text.trim(),
        'site_address': _addrCtrl.text.trim(),
        'site_connection_type': _connType,
        'client_name': _nameCtrl.text.trim(),
        'state_name': _stateCtrl.text.trim(),
        'location': _locCtrl.text.trim(),
        'no_of_floors': _floorsCtrl.text.trim(),
        'project_capacity': _capCtrl.text.trim(),
        'no_of_modules': _modulesCtrl.text.trim(),
        'module_wp': _wpCtrl.text.trim(),
        'inverter_capacity': _invCapCtrl.text.trim(),
        'inverter_make': _invMakeCtrl.text.trim(),
        'module_make': _modMakeCtrl.text.trim(),
        'roof_type': _roofType,
        'rcc_slab_thickness': _rccThickCtrl.text.trim(),
        'ac_cable_length': _acLenCtrl.text.trim(),
        'dc_cable_length': _dcLenCtrl.text.trim(),
        'conduit_length': _conduitCtrl.text.trim(),
        'earthing_cable_length': _earthLenCtrl.text.trim(),
        'la_cable_length': _laLenCtrl.text.trim(),
        'existing_battery_dg': _battDgCtrl.text.trim(),
        'metallic_shed_tilt': _shedTiltCtrl.text.trim(),
        'shed_structure_type': _shedStructCtrl.text.trim(),
        'shed_tilt_direction': _shedDirCtrl.text.trim(),
        'structure_type_rcc': _structRccCtrl.text.trim(),
        'overhang_possibility': _overhangCtrl.text.trim(),
        'structure_height': _structHeightCtrl.text.trim(),
        'solar_consultant': _consultantCtrl.text.trim(),
        'project_coordinator': _coordCtrl.text.trim(),
        'remark_details': _remarksCtrl.text.trim(),
        'latitude': pos.latitude.toString(),
        'longitude': pos.longitude.toString(),
        if (customFields.isNotEmpty) 'custom_fields_json': jsonEncode(customFields),
      };
      fields.removeWhere((_, v) => v is String && v.isEmpty);

      final res = await ApiClient.instance.postMultipart(
        '/executive/visits/${widget.lead['id']}/submit-assessment',
        fields: fields,
        files: filesToUpload,
      );
      final data = ApiClient.instance.unwrapData(res);

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Project ${data['project']?['project_code'] ?? ''} created and pushed to Installers!')),
        );
        Navigator.pop(context);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiClient.extractErrorMessage(e))));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final docItems = <Map<String, dynamic>>[
      {'key': 'aadhaar_front', 'label': 'Aadhaar Front Image *', 'pdf': false},
      {'key': 'aadhaar_back', 'label': 'Aadhaar Back Image *', 'pdf': false},
      {'key': 'pan_front', 'label': 'PAN Front Image *', 'pdf': false},
      {'key': 'cancelled_cheque_image', 'label': 'Cancelled Cheque Image *', 'pdf': false},
      {'key': 'electricity_bill_pdf', 'label': 'Electricity Bill (PDF/Img) *', 'pdf': true},
      {'key': 'vendor_customer_agreement_pdf', 'label': 'Vendor-Customer Agreement (PDF/Img) *', 'pdf': true},
      {'key': 'installation_site_image', 'label': 'Installation Site Image *', 'pdf': false},
      {'key': 'dev_done_by_sign', 'label': 'Dev Done By Sign (Optional)', 'pdf': false},
    ];

    return Scaffold(
      appBar: AppBar(title: Text('Assessment & KYC (${widget.lead['reference_no']})')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const Text('Consumer On-Site Verification', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'On-Site Consumer Name')),
          const SizedBox(height: 8),
          TextField(controller: _phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'On-Site Phone')),
          const SizedBox(height: 8),
          TextField(controller: _addrCtrl, decoration: const InputDecoration(labelText: 'On-Site Address')),
          const SizedBox(height: 8),
          DropdownButtonFormField<String>(
            initialValue: _connType,
            items: const [
              DropdownMenuItem(value: 'domestic', child: Text('Domestic')),
              DropdownMenuItem(value: 'commercial', child: Text('Commercial')),
              DropdownMenuItem(value: 'single_phase', child: Text('Single Phase')),
              DropdownMenuItem(value: 'three_phase', child: Text('Three Phase')),
            ],
            onChanged: (v) => setState(() => _connType = v!),
            decoration: const InputDecoration(labelText: 'On-Site Connection Type'),
          ),
          const SizedBox(height: 16),
          const Text('Ztrack Site Assessment Form Fields', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          TextField(controller: _stateCtrl, decoration: const InputDecoration(labelText: 'State Name')),
          const SizedBox(height: 8),
          TextField(controller: _locCtrl, decoration: const InputDecoration(labelText: 'Site Location')),
          const SizedBox(height: 8),
          Row(children: [
            Expanded(child: TextField(controller: _floorsCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Floors'))),
            const SizedBox(width: 8),
            Expanded(child: TextField(controller: _capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW)'))),
          ]),
          const SizedBox(height: 8),
          Row(children: [
            Expanded(child: TextField(controller: _modulesCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'No. of Modules'))),
            const SizedBox(width: 8),
            Expanded(child: TextField(controller: _wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Module Wp'))),
          ]),
          const SizedBox(height: 8),
          Row(children: [
            Expanded(child: TextField(controller: _modMakeCtrl, decoration: const InputDecoration(labelText: 'Module Make'))),
            const SizedBox(width: 8),
            Expanded(child: TextField(controller: _invCapCtrl, decoration: const InputDecoration(labelText: 'Inverter Capacity'))),
          ]),
          const SizedBox(height: 8),
          TextField(controller: _invMakeCtrl, decoration: const InputDecoration(labelText: 'Inverter Make')),
          const SizedBox(height: 8),
          DropdownButtonFormField<String>(
            initialValue: _roofType,
            items: const [
              DropdownMenuItem(value: 'rcc_flat', child: Text('RCC Flat')),
              DropdownMenuItem(value: 'tin_shed', child: Text('Tin Shed')),
              DropdownMenuItem(value: 'elevated_structure', child: Text('Elevated Structure')),
            ],
            onChanged: (v) => setState(() => _roofType = v!),
            decoration: const InputDecoration(labelText: 'Roof Type *'),
          ),
          const SizedBox(height: 8),
          ExpansionTile(
            title: const Text('Cabling, Structure & Sign-Off Details (Optional)', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
            children: [
              const SizedBox(height: 6),
              TextField(controller: _rccThickCtrl, decoration: const InputDecoration(labelText: 'RCC Slab Thickness')),
              const SizedBox(height: 6),
              TextField(controller: _acLenCtrl, decoration: const InputDecoration(labelText: 'AC Cable Length')),
              const SizedBox(height: 6),
              TextField(controller: _dcLenCtrl, decoration: const InputDecoration(labelText: 'DC Cable Length')),
              const SizedBox(height: 6),
              TextField(controller: _conduitCtrl, decoration: const InputDecoration(labelText: 'Conduit Length')),
              const SizedBox(height: 6),
              TextField(controller: _earthLenCtrl, decoration: const InputDecoration(labelText: 'Earthing Cable Length')),
              const SizedBox(height: 6),
              TextField(controller: _laLenCtrl, decoration: const InputDecoration(labelText: 'LA Cable Length')),
              const SizedBox(height: 6),
              TextField(controller: _battDgCtrl, decoration: const InputDecoration(labelText: 'Existing Battery / DG')),
              const SizedBox(height: 6),
              TextField(controller: _shedTiltCtrl, decoration: const InputDecoration(labelText: 'Metallic Shed Tilt')),
              const SizedBox(height: 6),
              TextField(controller: _shedStructCtrl, decoration: const InputDecoration(labelText: 'Shed Structure Type')),
              const SizedBox(height: 6),
              TextField(controller: _shedDirCtrl, decoration: const InputDecoration(labelText: 'Shed Tilt Direction')),
              const SizedBox(height: 6),
              TextField(controller: _structRccCtrl, decoration: const InputDecoration(labelText: 'Structure Type (RCC)')),
              const SizedBox(height: 6),
              TextField(controller: _overhangCtrl, decoration: const InputDecoration(labelText: 'Overhang Possibility')),
              const SizedBox(height: 6),
              TextField(controller: _structHeightCtrl, decoration: const InputDecoration(labelText: 'Structure Height')),
              const SizedBox(height: 6),
              TextField(controller: _consultantCtrl, decoration: const InputDecoration(labelText: 'Solar Consultant')),
              const SizedBox(height: 6),
              TextField(controller: _coordCtrl, decoration: const InputDecoration(labelText: 'Project Coordinator')),
              const SizedBox(height: 6),
              TextField(controller: _remarksCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Remark Details')),
            ],
          ),
          if (_dynamicDefs.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Text('Dynamic Assessment Fields', style: TextStyle(fontWeight: FontWeight.bold)),
            const SizedBox(height: 6),
            ..._dynamicDefs.map((def) {
              final k = def['field_key'].toString();
              return Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: TextField(
                  controller: _dynamicCtrls[k],
                  decoration: InputDecoration(
                    labelText: '${def['field_label']}${def['is_required'] == true ? ' *' : ''}',
                  ),
                ),
              );
            }),
          ],
          const SizedBox(height: 12),
          ...docItems.map((e) {
            final key = e['key'] as String;
            final allowPdf = e['pdf'] as bool;
            return Card(
              child: ListTile(
                leading: Icon(_files.containsKey(key) ? Icons.check_circle : Icons.upload_file,
                    color: _files.containsKey(key) ? Colors.green : Colors.orange),
                title: Text(e['label'] as String),
                trailing: ElevatedButton(
                  onPressed: () => _pick(key, allowPdf: allowPdf),
                  child: Text(allowPdf ? 'Pick PDF/Img' : 'Capture'),
                ),
              ),
            );
          }),
          const SizedBox(height: 14),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Consumer Digital Signature', style: TextStyle(fontWeight: FontWeight.bold)),
              TextButton(onPressed: _sigController.clear, child: const Text('Clear')),
            ],
          ),
          Container(
            height: 140,
            decoration: BoxDecoration(border: Border.all(color: Colors.grey), borderRadius: BorderRadius.circular(12)),
            child: Signature(controller: _sigController, backgroundColor: Colors.white),
          ),
          const SizedBox(height: 20),
          SizedBox(
            height: 50,
            child: ElevatedButton.icon(
              style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
              onPressed: _submitting ? null : _submit,
              icon: const Icon(Icons.rocket_launch),
              label: Text(_submitting ? 'Uploading to R2...' : 'Submit Assessment & Push to Installers'),
            ),
          ),
        ],
      ),
    );
  }
}
