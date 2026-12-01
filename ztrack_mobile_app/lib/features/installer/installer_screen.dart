import 'dart:io';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:provider/provider.dart';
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
                  final lead = p['lead'] as Map<String, dynamic>?;
                  final progress = (p['proof_progress_percent'] ?? 0) as int;
                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: ListTile(
                      leading: CircleAvatar(
                        backgroundColor: const Color(0xFF0F172A),
                        foregroundColor: const Color(0xFFFCD34D),
                        child: Text('$progress%', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                      ),
                      title: Text('${p['project_code']} • ${lead?['consumer_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text('${lead?['capacity_kw'] ?? '-'} kW | PIN ${lead?['pincode'] ?? '-'} | ${p['current_stage']}'),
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

  Map<String, dynamic>? _project;
  List<dynamic> _proofChecklist = [];
  List<dynamic> _serials = [];
  List<dynamic> _inventorySkus = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadWorkOrder();
  }

  Future<void> _loadWorkOrder() async {
    setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects/${widget.projectId}');
      setState(() {
        _project = Map<String, dynamic>.from(res.data['project']);
        _proofChecklist = List<dynamic>.from(res.data['proof_checklist'] ?? []);
        _serials = List<dynamic>.from(_project?['equipment_serials'] ?? []);
        _inventorySkus = List<dynamic>.from(res.data['available_inventory_skus'] ?? []);
      });
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _logEquipmentSerial() async {
    if (_inventorySkus.isEmpty) return;

    int selectedSkuId = _inventorySkus.first['id'] as int;
    String equipmentType = 'solar_panel';
    final serialCtrl = TextEditingController();
    final qtyCtrl = TextEditingController(text: '1');

    final scanned = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (_) => const _BarcodeScannerView(title: 'Equipment Serial')),
    );
    if (scanned == null || scanned.trim().isEmpty || !mounted) return;
    serialCtrl.text = scanned.trim();

    final proceed = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Log Equipment Serial & Stock'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                initialValue: selectedSkuId,
                items: _inventorySkus
                    .map((s) => DropdownMenuItem<int>(
                          value: s['id'] as int,
                          child: Text('${s['sku']} (Stock: ${s['available_quantity']})'),
                        ))
                    .toList(),
                onChanged: (v) => setS(() => selectedSkuId = v!),
              ),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                initialValue: equipmentType,
                items: const [
                  DropdownMenuItem(value: 'solar_panel', child: Text('Solar Panel')),
                  DropdownMenuItem(value: 'solar_inverter', child: Text('Solar Inverter')),
                  DropdownMenuItem(value: 'data_logger', child: Text('Data Logger')),
                  DropdownMenuItem(value: 'acdb_box', child: Text('ACDB Box')),
                  DropdownMenuItem(value: 'dcdb_box', child: Text('DCDB Box')),
                ],
                onChanged: (v) => setS(() => equipmentType = v!),
              ),
              const SizedBox(height: 8),
              TextField(controller: serialCtrl, decoration: const InputDecoration(labelText: 'Serial Number')),
              const SizedBox(height: 8),
              TextField(controller: qtyCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Quantity Used')),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Take Photo & Save')),
          ],
        ),
      ),
    );

    if (proceed != true) return;
    final photo = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
    if (photo == null) return;

    final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high));
    await _api.postMultipart(
      '/installer/projects/${widget.projectId}/equipment-serials',
      fields: {
        'inventory_item_id': selectedSkuId.toString(),
        'equipment_type': equipmentType,
        'serial_number': serialCtrl.text.trim(),
        'quantity_used': qtyCtrl.text.trim(),
        'latitude': pos.latitude.toString(),
        'longitude': pos.longitude.toString(),
      },
      files: {'equipment_photo': File(photo.path)},
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Equipment serial logged & warehouse stock deducted!')));
      _loadWorkOrder();
    }
  }

  Future<void> _uploadProof(Map<String, dynamic> proofItem) async {
    final photo = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
    if (photo == null) return;

    LocationPermission perm = await Geolocator.checkPermission();
    if (perm == LocationPermission.denied) perm = await Geolocator.requestPermission();
    final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high));

    final res = await _api.postMultipart(
      '/installer/projects/${widget.projectId}/proofs/${proofItem['proof_code']}',
      fields: {
        'latitude': pos.latitude.toString(),
        'longitude': pos.longitude.toString(),
      },
      files: {'photo': File(photo.path)},
    );

    if (mounted) {
      final advanced = res.data['auto_advanced_to_documentation'] == true;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(advanced
            ? 'All 21 proofs complete — forwarded to Documentators!'
            : 'Proof ${proofItem['proof_code']} uploaded with GPS bar!'),
      ));
      _loadWorkOrder();
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);
    final isHi = s.isHindi;

    return Scaffold(
      appBar: AppBar(
        title: Text('${_project?['project_code'] ?? ''} • ${s.workOrderTitle}'),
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
                Card(
                  color: Colors.amber[50],
                  child: ListTile(
                    leading: const Icon(Icons.qr_code_scanner, color: Color(0xFF0F172A), size: 30),
                    title: const Text('Equipment Serials & Warehouse Sync', style: TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text('Logged Serials: ${_serials.length}'),
                    trailing: ElevatedButton.icon(
                      onPressed: _logEquipmentSerial,
                      icon: const Icon(Icons.add, size: 16),
                      label: Text(s.scanBarcode),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Text(s.stagesTitle, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 8),
                ..._proofChecklist.map((raw) {
                  final st = raw as Map<String, dynamic>;
                  final done = st['uploaded'] == true;
                  return Card(
                    child: ListTile(
                      leading: Icon(done ? Icons.check_circle : Icons.add_a_photo, color: done ? Colors.green : Colors.blue, size: 28),
                      title: Text(isHi ? (st['label_hi'] ?? st['label_en']).toString() : st['label_en'].toString(),
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                      subtitle: Text(done ? 'GPS + Timestamp Verified' : s.captureGeoPhoto),
                      trailing: ElevatedButton(
                        onPressed: () => _uploadProof(st),
                        child: Text(done ? 'Update' : s.captureGeoPhoto),
                      ),
                    ),
                  );
                }),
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
