import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:record/record.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/state/auth_provider.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class InstallerScreen extends StatefulWidget {
  const InstallerScreen({super.key});

  @override
  State<InstallerScreen> createState() => _InstallerScreenState();
}

class _InstallerScreenState extends State<InstallerScreen> {
  final _api = ApiClient.instance;
  List<dynamic> _projects = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadProjects();
  }

  Future<void> _loadProjects() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects');
      setState(() => _projects = List<dynamic>.from(res.data['projects']['data'] ?? []));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);

    return ZtrackScaffold(
      title: s.myInstallations,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _loadProjects,
              child: ListView.builder(
                padding: const EdgeInsets.all(14),
                itemCount: _projects.length,
                itemBuilder: (_, i) {
                  final p = _projects[i] as Map<String, dynamic>;
                  final progress = (p['progress'] ?? 0) as int;
                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: ListTile(
                      leading: CircleAvatar(
                        backgroundColor: const Color(0xFF0F172A),
                        foregroundColor: const Color(0xFFFCD34D),
                        child: Text('$progress%', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                      ),
                      title: Text('${p['custom_id']} • ${p['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text('${p['capacity_kw']} kW | PIN ${p['pincode']} | ${p['status']}'),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () async {
                        await Navigator.push(
                          context,
                          MaterialPageRoute(builder: (_) => _InstallerWorkOrderPage(projectId: p['id'] as int)),
                        );
                        _loadProjects();
                      },
                    ),
                  );
                },
              ),
            ),
    );
  }
}

class _InstallerWorkOrderPage extends StatefulWidget {
  final int projectId;
  const _InstallerWorkOrderPage({required this.projectId});

  @override
  State<_InstallerWorkOrderPage> createState() => _InstallerWorkOrderPageState();
}

class _InstallerWorkOrderPageState extends State<_InstallerWorkOrderPage> {
  final _api = ApiClient.instance;
  final _picker = ImagePicker();
  final _recorder = AudioRecorder();

  Map<String, dynamic>? _project;
  List<dynamic> _barcodeItems = [];
  List<dynamic> _supplyItems = [];
  List<dynamic> _stages = [];
  bool _allBarcodesScanned = false;
  bool _canCaptureCheque = false;
  bool _loading = true;

  bool _isRecording = false;
  int _recordSeconds = 0;
  Timer? _recordTimer;

  @override
  void initState() {
    super.initState();
    _loadWorkOrder();
  }

  @override
  void dispose() {
    _recordTimer?.cancel();
    _recorder.dispose();
    super.dispose();
  }

  Future<void> _loadWorkOrder() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects/${widget.projectId}/work-order');
      setState(() {
        _project = Map<String, dynamic>.from(res.data['project']);
        _barcodeItems = List<dynamic>.from(res.data['barcode_items'] ?? []);
        _supplyItems = List<dynamic>.from(res.data['supply_items'] ?? []);
        _stages = List<dynamic>.from(res.data['stages'] ?? []);
        _allBarcodesScanned = res.data['all_barcodes_scanned'] == true;
        _canCaptureCheque = res.data['can_capture_security_cheque'] == true;
      });
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _scanBarcode(Map<String, dynamic> item) async {
    String? scanned = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (_) => _BarcodeScannerView(title: item['item_name'].toString())),
    );
    if (scanned == null || scanned.trim().isEmpty) return;

    try {
      await _api.post('/installer/projects/${widget.projectId}/scan-barcode', data: {
        'item_number': item['item_number'],
        'barcode_serial': scanned.trim(),
      });
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Scanned ${scanned.trim()}')));
        _loadWorkOrder();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(backgroundColor: Colors.red, content: Text('Barcode error: $e')));
      }
    }
  }

  Future<void> _toggleSupplyItem(Map<String, dynamic> item, bool val) async {
    await _api.post('/installer/projects/${widget.projectId}/supply-checklist', data: {
      'items': [
        {'item_number': item['item_number'], 'is_verified': val}
      ],
    });
    _loadWorkOrder();
  }

  Future<void> _uploadStagePhoto(Map<String, dynamic> stage) async {
    final photo = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
    if (photo == null) return;

    LocationPermission perm = await Geolocator.checkPermission();
    if (perm == LocationPermission.denied) perm = await Geolocator.requestPermission();
    final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high));

    await _api.postMultipart(
      '/installer/projects/${widget.projectId}/stages/${stage['stage_key']}/photo',
      fields: {
        'latitude': pos.latitude.toString(),
        'longitude': pos.longitude.toString(),
        'mark_completed': '1',
      },
      files: {'photo': File(photo.path)},
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Stage ${stage['name']} geo-photo uploaded!')));
      _loadWorkOrder();
    }
  }

  Future<void> _toggleVoiceNote() async {
    if (_isRecording) {
      _recordTimer?.cancel();
      final path = await _recorder.stop();
      setState(() => _isRecording = false);
      if (path != null) {
        await _api.postMultipart(
          '/installer/projects/${widget.projectId}/voice-note',
          fields: {'duration_seconds': _recordSeconds.clamp(1, 10).toString()},
          files: {'voice_note': File(path)},
        );
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Voice note uploaded!')));
        }
      }
      return;
    }

    if (!await _recorder.hasPermission()) return;
    final dir = await getTemporaryDirectory();
    final outPath = '${dir.path}/ztrack_note_${DateTime.now().millisecondsSinceEpoch}.m4a';
    await _recorder.start(const RecordConfig(), path: outPath);

    setState(() {
      _isRecording = true;
      _recordSeconds = 0;
    });

    _recordTimer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) return;
      setState(() => _recordSeconds++);
      if (_recordSeconds >= 10) {
        _toggleVoiceNote();
      }
    });
  }

  Future<void> _captureSecurityCheque() async {
    final chequeCtrl = TextEditingController();
    final bankCtrl = TextEditingController();

    final proceed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Security Cheque Details'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: chequeCtrl, decoration: const InputDecoration(labelText: 'Cheque Number *')),
            const SizedBox(height: 10),
            TextField(controller: bankCtrl, decoration: const InputDecoration(labelText: 'Bank Name')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Capture Photo')),
        ],
      ),
    );

    if (proceed != true || chequeCtrl.text.trim().isEmpty) return;

    final photo = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
    if (photo == null) return;

    final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.medium));
    await _api.postMultipart(
      '/installer/projects/${widget.projectId}/security-cheque',
      fields: {
        'cheque_number': chequeCtrl.text.trim(),
        'bank_name': bankCtrl.text.trim(),
        'latitude': pos.latitude.toString(),
        'longitude': pos.longitude.toString(),
      },
      files: {'photo': File(photo.path)},
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Security cheque saved & transferred to Documentators!')));
      Navigator.pop(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);
    final isHi = s.isHindi;

    return Scaffold(
      appBar: AppBar(
        title: Text('${_project?['custom_id'] ?? ''} • ${s.workOrderTitle}'),
        actions: [
          TextButton.icon(
            onPressed: () => auth.toggleLanguage(),
            icon: const Icon(Icons.translate, color: Color(0xFFFCD34D)),
            label: Text(s.languageToggle, style: const TextStyle(color: Colors.white)),
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(14),
              children: [
                // 1. Pre-dispatch 4 Barcode Scans
                Text(s.mandatoryBarcodes, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 8),
                ..._barcodeItems.map((raw) {
                  final item = raw as Map<String, dynamic>;
                  final ok = item['is_verified'] == true;
                  return Card(
                    child: ListTile(
                      leading: Icon(ok ? Icons.qr_code_2 : Icons.qr_code_scanner, color: ok ? Colors.green : Colors.amber[800], size: 30),
                      title: Text(isHi ? (item['item_name_hi'] ?? item['item_name']).toString() : item['item_name'].toString(),
                          style: const TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text(ok ? '${s.barcodeVerified}: ${item['barcode_serial']}' : s.scanBarcode),
                      trailing: ElevatedButton.icon(
                        onPressed: () => _scanBarcode(item),
                        icon: const Icon(Icons.camera, size: 16),
                        label: Text(ok ? 'Re-scan' : s.scanBarcode),
                      ),
                    ),
                  );
                }),

                const SizedBox(height: 16),
                // 2. 6-Stage Geo-Tagged Photos
                Text(s.stagesTitle, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 8),
                ..._stages.map((raw) {
                  final st = raw as Map<String, dynamic>;
                  final done = st['is_completed'] == true;
                  final locked = st['stage_key'] != 'before_site' && !_allBarcodesScanned;
                  return Card(
                    child: ListTile(
                      leading: Icon(done ? Icons.check_circle : Icons.add_a_photo, color: done ? Colors.green : (locked ? Colors.grey : Colors.blue), size: 28),
                      title: Text(isHi ? (st['name_hi'] ?? st['name']).toString() : st['name'].toString(),
                          style: const TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text(locked ? 'Scan 4 barcodes first' : (done ? 'GPS Verified' : s.captureGeoPhoto)),
                      trailing: ElevatedButton(
                        onPressed: locked ? null : () => _uploadStagePhoto(st),
                        child: Text(done ? 'Update' : s.captureGeoPhoto),
                      ),
                    ),
                  );
                }),

                const SizedBox(height: 16),
                // 3. 16 Supply Verification Items
                ExpansionTile(
                  title: Text(s.supplyChecklist, style: const TextStyle(fontWeight: FontWeight.bold)),
                  leading: const Icon(Icons.checklist),
                  children: _supplyItems.map((raw) {
                    final item = raw as Map<String, dynamic>;
                    final ok = item['is_verified'] == true;
                    return CheckboxListTile(
                      value: ok,
                      title: Text(isHi ? (item['item_name_hi'] ?? item['item_name']).toString() : item['item_name'].toString(), style: const TextStyle(fontSize: 13)),
                      onChanged: (v) => _toggleSupplyItem(item, v ?? false),
                    );
                  }).toList(),
                ),

                const SizedBox(height: 12),
                // 4. 10-Second Voice Note
                Card(
                  color: Colors.amber[50],
                  child: ListTile(
                    leading: Icon(_isRecording ? Icons.graphic_eq : Icons.mic, color: _isRecording ? Colors.red : Colors.amber[900], size: 32),
                    title: Text(s.voiceNoteTitle, style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(_isRecording ? 'Recording: $_recordSeconds / 10s' : 'Tap to record site instruction/feedback'),
                    trailing: ElevatedButton(
                      style: ElevatedButton.styleFrom(backgroundColor: _isRecording ? Colors.red : const Color(0xFF0F172A), foregroundColor: Colors.white),
                      onPressed: _toggleVoiceNote,
                      child: Text(_isRecording ? s.stopRecording : s.startRecording),
                    ),
                  ),
                ),

                const SizedBox(height: 16),
                // 5. Final Security Cheque Gate
                Card(
                  color: _canCaptureCheque ? Colors.green[50] : Colors.grey[200],
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Icon(_canCaptureCheque ? Icons.lock_open : Icons.lock, color: _canCaptureCheque ? Colors.green[800] : Colors.grey[700]),
                            const SizedBox(width: 8),
                            Text(s.securityChequeTitle, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                          ],
                        ),
                        const SizedBox(height: 8),
                        if (!_canCaptureCheque) Text(s.securityChequeLocked, style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                        const SizedBox(height: 10),
                        SizedBox(
                          width: double.infinity,
                          child: ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                            onPressed: _canCaptureCheque ? _captureSecurityCheque : null,
                            icon: const Icon(Icons.document_scanner),
                            label: Text(s.captureCheque),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
    );
  }
}

class _BarcodeScannerView extends StatefulWidget {
  final String title;
  const _BarcodeScannerView({required this.title});

  @override
  State<_BarcodeScannerView> createState() => _BarcodeScannerViewState();
}

class _BarcodeScannerViewState extends State<_BarcodeScannerView> {
  final _manualCtrl = TextEditingController();
  bool _handled = false;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('Scan ${widget.title}')),
      body: Column(
        children: [
          Expanded(
            flex: 3,
            child: MobileScanner(
              onDetect: (capture) {
                if (_handled) return;
                final code = capture.barcodes.firstOrNull?.rawValue;
                if (code != null && code.isNotEmpty) {
                  _handled = true;
                  Navigator.pop(context, code);
                }
              },
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _manualCtrl,
                    decoration: const InputDecoration(labelText: 'Or Enter Serial Manually'),
                  ),
                ),
                const SizedBox(width: 10),
                ElevatedButton(
                  onPressed: () => Navigator.pop(context, _manualCtrl.text),
                  child: const Text('Submit'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
