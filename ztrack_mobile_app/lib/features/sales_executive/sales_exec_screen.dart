import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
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

  Future<void> _fetchVisits() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/sales-executive/visits');
      setState(() => _groupedVisits = List<dynamic>.from(res.data['grouped_by_pincode'] ?? []));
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

    final pos = await _getCurrentGps();
    await _api.postMultipart(
      '/sales-executive/leads/${lead['id']}/site-selfie',
      fields: {'latitude': pos.latitude.toString(), 'longitude': pos.longitude.toString()},
      files: {'selfie': File(picked.path)},
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Mandatory GPS site selfie uploaded!')));
      _fetchVisits();
    }
  }

  Future<void> _onSiteQuote(Map<String, dynamic> lead) async {
    final rateCtrl = TextEditingController(text: '54000');
    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('On-Site Live Quote — ${lead['consumer_name']}'),
        content: TextField(controller: rateCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Rate per kW (INR)')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              final res = await _api.post('/sales-executive/leads/${lead['id']}/quotation', data: {
                'rate': double.tryParse(rateCtrl.text) ?? 54000,
              });
              final wa = res.data['whatsapp_share_url']?.toString();
              if (wa != null) {
                await launchUrl(Uri.parse(wa), mode: LaunchMode.externalApplication);
              }
              _fetchVisits();
            },
            child: const Text('Generate & Share WhatsApp'),
          ),
        ],
      ),
    );
  }

  Future<void> _revertToTeleSales(Map<String, dynamic> lead) async {
    final remarksCtrl = TextEditingController();
    String reason = 'need_time';
    final callbackDate = DateTime.now().add(const Duration(days: 2)).toIso8601String().substring(0, 10);

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Revert to Tele-Sales'),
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
                await _api.post('/sales-executive/leads/${lead['id']}/revert', data: {
                  'callback_date': callbackDate,
                  'reason': reason,
                  'remarks': remarksCtrl.text.isEmpty ? 'Follow up requested' : remarksCtrl.text,
                });
                _fetchVisits();
              },
              child: const Text('Confirm Revert'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openProceedToInstallation(Map<String, dynamic> lead) async {
    await Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => _ProceedInstallationPage(lead: lead)),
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
                                    Text('${v['custom_id']} • ${v['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                                    Icon(hasSelfie ? Icons.verified : Icons.camera_front, color: hasSelfie ? Colors.green : Colors.orange),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Text('${v['capacity_kw']} kW (${v['payment_mode']}) • ${v['consumer_address']}', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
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
                                      onPressed: () => _revertToTeleSales(v),
                                      icon: const Icon(Icons.undo, size: 16, color: Colors.red),
                                      label: const Text('Revert', style: TextStyle(color: Colors.red)),
                                    ),
                                    ElevatedButton.icon(
                                      style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                                      onPressed: () => _openProceedToInstallation(v),
                                      icon: const Icon(Icons.fact_check, size: 16),
                                      label: const Text('3. KYC & Proceed'),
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

class _ProceedInstallationPage extends StatefulWidget {
  final Map<String, dynamic> lead;
  const _ProceedInstallationPage({required this.lead});

  @override
  State<_ProceedInstallationPage> createState() => _ProceedInstallationPageState();
}

class _ProceedInstallationPageState extends State<_ProceedInstallationPage> {
  final _picker = ImagePicker();
  final _sigController = SignatureController(penStrokeWidth: 3, penColor: Colors.black);
  final _discomCtrl = TextEditingController(text: 'PVVNL');
  final _roofAreaCtrl = TextEditingController(text: '500');
  late final TextEditingController _loadCtrl;
  String _roofType = 'rcc_flat';
  String _meterPhase = 'single_phase';
  bool _submitting = false;

  final Map<String, File> _files = {};

  @override
  void initState() {
    super.initState();
    _loadCtrl = TextEditingController(text: widget.lead['capacity_kw'].toString());
  }

  Future<void> _pick(String key) async {
    final x = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
    if (x != null) setState(() => _files[key] = File(x.path));
  }

  Future<void> _submit() async {
    const requiredKeys = [
      'electricity_bill',
      'cancelled_cheque_1',
      'cancelled_cheque_2',
      'aadhaar_card',
      'pan_card',
      'building_photo',
      'roof_photo',
    ];
    for (final k in requiredKeys) {
      if (!_files.containsKey(k)) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Please capture $k first')));
        return;
      }
    }
    if (_sigController.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Consumer signature is mandatory')));
      return;
    }

    setState(() => _submitting = true);
    try {
      final sigBytes = await _sigController.toPngBytes();
      final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.medium));

      await ApiClient.instance.postMultipart(
        '/sales-executive/leads/${widget.lead['id']}/proceed-to-installation',
        fields: {
          'discom_name': _discomCtrl.text,
          'roof_type': _roofType,
          'roof_area_sqft': _roofAreaCtrl.text,
          'sanctioned_load_kw': _loadCtrl.text,
          'meter_phase': _meterPhase,
          'latitude': pos.latitude.toString(),
          'longitude': pos.longitude.toString(),
          'consumer_signature_base64': base64Encode(sigBytes!),
        },
        files: _files,
      );

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Project pushed to Installers!')));
        Navigator.pop(context);
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = {
      'electricity_bill': 'Electricity Bill',
      'aadhaar_card': 'Aadhaar Card',
      'pan_card': 'PAN Card',
      'cancelled_cheque_1': 'Cancelled Cheque #1',
      'cancelled_cheque_2': 'Cancelled Cheque #2',
      'building_photo': 'Building Photo',
      'roof_photo': 'Roof Photo',
    };

    return Scaffold(
      appBar: AppBar(title: Text('KYC & Site Form (${widget.lead['custom_id']})')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          ...items.entries.map((e) => Card(
                child: ListTile(
                  leading: Icon(_files.containsKey(e.key) ? Icons.check_circle : Icons.upload_file,
                      color: _files.containsKey(e.key) ? Colors.green : Colors.orange),
                  title: Text(e.value),
                  trailing: ElevatedButton(onPressed: () => _pick(e.key), child: const Text('Capture')),
                ),
              )),
          const SizedBox(height: 12),
          TextField(controller: _discomCtrl, decoration: const InputDecoration(labelText: 'DISCOM Name')),
          const SizedBox(height: 10),
          TextField(controller: _roofAreaCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Roof Area (sqft)')),
          const SizedBox(height: 10),
          TextField(controller: _loadCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Sanctioned Load (kW)')),
          const SizedBox(height: 10),
          DropdownButtonFormField<String>(
            initialValue: _roofType,
            items: const [
              DropdownMenuItem(value: 'rcc_flat', child: Text('RCC Flat')),
              DropdownMenuItem(value: 'tin_shed', child: Text('Tin Shed')),
              DropdownMenuItem(value: 'elevated_structure', child: Text('Elevated Structure')),
            ],
            onChanged: (v) => setState(() => _roofType = v!),
            decoration: const InputDecoration(labelText: 'Roof Type'),
          ),
          const SizedBox(height: 10),
          DropdownButtonFormField<String>(
            initialValue: _meterPhase,
            items: const [
              DropdownMenuItem(value: 'single_phase', child: Text('Single Phase')),
              DropdownMenuItem(value: 'three_phase', child: Text('Three Phase')),
            ],
            onChanged: (v) => setState(() => _meterPhase = v!),
            decoration: const InputDecoration(labelText: 'Meter Phase'),
          ),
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
              label: Text(_submitting ? 'Uploading...' : 'Submit & Push to Installers'),
            ),
          ),
        ],
      ),
    );
  }
}
