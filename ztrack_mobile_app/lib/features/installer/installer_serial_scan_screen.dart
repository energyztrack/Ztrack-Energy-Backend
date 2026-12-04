import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import 'installer_barcode_screen.dart';

class _SerialOptionMeta {
  final String key;
  final String label;
  final String hint;
  final IconData icon;

  const _SerialOptionMeta({
    required this.key,
    required this.label,
    required this.hint,
    required this.icon,
  });
}

const List<_SerialOptionMeta> _kSerialOptions = [
  _SerialOptionMeta(
    key: 'solar_panel',
    label: 'Solar Panel',
    hint: 'Scan or enter each individual Solar Panel serial number one by one.',
    icon: Icons.solar_power_outlined,
  ),
  _SerialOptionMeta(
    key: 'solar_inverter',
    label: 'Solar Inverter',
    hint: 'Scan or enter the Solar Inverter serial number installed on site.',
    icon: Icons.electrical_services_outlined,
  ),
  _SerialOptionMeta(
    key: 'data_logger',
    label: 'Data Logger',
    hint: 'Scan or enter the Data Logger serial number installed on site.',
    icon: Icons.router_outlined,
  ),
];

class InstallerSerialScanScreen extends StatefulWidget {
  final int projectId;
  final String? projectCode;
  final int? initialSolarPanelQtyTaken;
  final int? initialPanelCapacityWp;
  final List<Map<String, dynamic>>? initialExistingSerials;
  final Future<String?> Function(String title)? scanBarcodeOverride;
  final Future<Map<String, dynamic>> Function(Map<String, dynamic> payload)? submitSerialOverride;
  final bool skipInitialFetch;

  const InstallerSerialScanScreen({
    super.key,
    required this.projectId,
    this.projectCode,
    this.initialSolarPanelQtyTaken,
    this.initialPanelCapacityWp,
    this.initialExistingSerials,
    this.scanBarcodeOverride,
    this.submitSerialOverride,
    this.skipInitialFetch = false,
  });

  @override
  State<InstallerSerialScanScreen> createState() => _InstallerSerialScanScreenState();
}

class _InstallerSerialScanScreenState extends State<InstallerSerialScanScreen> {
  static const Set<String> _serializedTypes = {'solar_panel', 'solar_inverter', 'data_logger'};

  final _api = ApiClient.instance;
  final _serialCtrl = TextEditingController();
  final _wpCtrl = TextEditingController();

  String _selectedType = 'solar_panel';
  String? _projectCode;
  int _solarPanelQtyTaken = 0;
  int _solarInverterQtyTaken = 0;
  int _dataLoggerQtyTaken = 0;
  List<Map<String, dynamic>> _savedSerials = [];
  bool _loading = true;
  bool _submitting = false;
  String? _errorMsg;

  @override
  void initState() {
    super.initState();
    _projectCode = widget.projectCode;
    _solarPanelQtyTaken = widget.initialSolarPanelQtyTaken ?? 0;
    if (widget.initialPanelCapacityWp != null && widget.initialPanelCapacityWp! > 0) {
      _wpCtrl.text = widget.initialPanelCapacityWp.toString();
    }
    _savedSerials = (widget.initialExistingSerials ?? [])
        .map((e) => Map<String, dynamic>.from(e))
        .where((s) => _serializedTypes.contains(s['equipment_type']?.toString()))
        .toList();

    if (widget.skipInitialFetch) {
      _loading = false;
    } else {
      _loadProjectSerials();
    }
  }

  @override
  void dispose() {
    _serialCtrl.dispose();
    _wpCtrl.dispose();
    super.dispose();
  }

  List<Map<String, dynamic>> _serialsFor(String type) {
    return _savedSerials.where((s) => s['equipment_type']?.toString() == type).toList();
  }

  _SerialOptionMeta get _activeMeta =>
      _kSerialOptions.firstWhere((o) => o.key == _selectedType, orElse: () => _kSerialOptions.first);

  Future<void> _loadProjectSerials({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects/${widget.projectId}');
      final data = _api.unwrapData(res);
      final project = data['project'] is Map ? Map<String, dynamic>.from(data['project'] as Map) : null;
      final lead = project?['lead'] is Map ? Map<String, dynamic>.from(project!['lead'] as Map) : null;
      final defaultWp = (lead?['panel_capacity_wp'] as num?)?.toInt();

      if (!mounted) return;
      setState(() {
        _projectCode ??= project?['project_code']?.toString();
        _solarPanelQtyTaken = (data['solar_panel_quantity_taken'] as num?)?.toInt() ?? 0;
        _solarInverterQtyTaken = (data['solar_inverter_quantity_taken'] as num?)?.toInt() ?? 0;
        _dataLoggerQtyTaken = (data['data_logger_quantity_taken'] as num?)?.toInt() ?? 0;
        if (_wpCtrl.text.trim().isEmpty && defaultWp != null && defaultWp > 0) {
          _wpCtrl.text = defaultWp.toString();
        }
        _savedSerials = List<dynamic>.from(project?['equipment_serials'] ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .where((s) => _serializedTypes.contains(s['equipment_type']?.toString()))
            .toList();
      });
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e, bilingual: true)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openCameraScanner() async {
    final String? scanned;
    if (widget.scanBarcodeOverride != null) {
      scanned = await widget.scanBarcodeOverride!(_activeMeta.label);
    } else {
      scanned = await AppRoutes.pushNamed<String>(
        context,
        AppRoutes.barcodeScanner,
        arguments: _activeMeta.label,
        fallbackBuilder: (_) => BarcodeScannerView(title: _activeMeta.label),
      );
    }

    if (scanned != null && scanned.trim().isNotEmpty && mounted) {
      setState(() {
        _serialCtrl.text = scanned!.trim().toUpperCase();
        _errorMsg = null;
      });
    }
  }

  Future<void> _saveSerial() async {
    if (_submitting) return;
    final serial = _serialCtrl.text.trim().toUpperCase();
    if (serial.isEmpty) {
      setState(() => _errorMsg = 'Scan a barcode or enter the ${_activeMeta.label} serial number.');
      return;
    }

    final duplicateLocal = _savedSerials.any(
      (s) => (s['serial_number'] ?? '').toString().trim().toUpperCase() == serial,
    );
    if (duplicateLocal) {
      setState(() => _errorMsg = "Serial number '$serial' is already saved on this project.");
      return;
    }

    final wpText = _wpCtrl.text.trim();
    final int? wp = _selectedType == 'solar_panel' && wpText.isNotEmpty ? int.tryParse(wpText) : null;
    if (_selectedType == 'solar_panel' && wpText.isNotEmpty && (wp == null || wp <= 0)) {
      setState(() => _errorMsg = 'Panel Capacity (Wp) must be a positive number.');
      return;
    }

    final payload = <String, dynamic>{
      'equipment_type': _selectedType,
      'serial_number': serial,
      if (wp != null) 'panel_capacity_wp': wp,
    };

    setState(() {
      _submitting = true;
      _errorMsg = null;
    });

    try {
      final Map<String, dynamic> resData;
      if (widget.submitSerialOverride != null) {
        resData = await widget.submitSerialOverride!(payload);
      } else {
        final res = await _api.post(
          '/installer/projects/${widget.projectId}/serials',
          data: payload,
        );
        resData = _api.unwrapData(res);
      }

      if (!mounted) return;
      final updatedList = resData['equipment_serials'];
      final createdSingle = resData['equipment_serial'];

      setState(() {
        if (updatedList is List) {
          _savedSerials = updatedList
              .map((e) => Map<String, dynamic>.from(e as Map))
              .where((s) => _serializedTypes.contains(s['equipment_type']?.toString()))
              .toList();
        } else if (createdSingle is Map) {
          _savedSerials.insert(0, Map<String, dynamic>.from(createdSingle));
        } else {
          _savedSerials.insert(0, {
            ...payload,
            'quantity_used': 1,
          });
        }
        _serialCtrl.clear();
      });

      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text('${_activeMeta.label} serial "$serial" saved!'),
            backgroundColor: const Color(0xFF059669),
          ),
        );
    } catch (e) {
      if (mounted) {
        final msg = ApiClient.extractErrorMessage(e, bilingual: true);
        setState(() => _errorMsg = msg);
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(msg), backgroundColor: Colors.red[700]));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  String _countLabelFor(String type) {
    final count = _serialsFor(type).length;
    if (type == 'solar_panel' && _solarPanelQtyTaken > 0) {
      return '$count / $_solarPanelQtyTaken';
    }
    if (type == 'solar_inverter' && _solarInverterQtyTaken > 0) {
      return '$count / $_solarInverterQtyTaken';
    }
    if (type == 'data_logger' && _dataLoggerQtyTaken > 0) {
      return '$count / $_dataLoggerQtyTaken';
    }
    return '$count';
  }

  @override
  Widget build(BuildContext context) {
    final titleCode = (_projectCode != null && _projectCode!.isNotEmpty) ? '$_projectCode • ' : '';
    final activeList = _serialsFor(_selectedType);
    final panelCount = _serialsFor('solar_panel').length;
    final inverterCount = _serialsFor('solar_inverter').length;
    final loggerCount = _serialsFor('data_logger').length;

    return Scaffold(
      appBar: AppBar(
        title: Text('${titleCode}Scan Serial No.'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(14),
              children: [
                const Text(
                  'Select Equipment Type (Choose 1 of 3)',
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5, color: Color(0xFF0F172A)),
                ),
                const SizedBox(height: 8),
                Row(
                  children: _kSerialOptions.map((opt) {
                    final selected = _selectedType == opt.key;
                    return Expanded(
                      child: Padding(
                        padding: EdgeInsets.only(right: opt.key == 'data_logger' ? 0 : 8),
                        child: InkWell(
                          key: ValueKey('serial_option_${opt.key}'),
                          borderRadius: BorderRadius.circular(12),
                          onTap: _submitting
                              ? null
                              : () {
                                  setState(() {
                                    _selectedType = opt.key;
                                    _errorMsg = null;
                                  });
                                },
                          child: AnimatedContainer(
                            duration: const Duration(milliseconds: 160),
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 10),
                            decoration: BoxDecoration(
                              color: selected ? const Color(0xFF0F172A) : Colors.white,
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(
                                color: selected ? const Color(0xFFF59E0B) : const Color(0xFFCBD5E1),
                                width: selected ? 2 : 1,
                              ),
                            ),
                            child: Column(
                              children: [
                                Icon(
                                  opt.icon,
                                  size: 20,
                                  color: selected ? const Color(0xFFFCD34D) : const Color(0xFF334155),
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  opt.label,
                                  textAlign: TextAlign.center,
                                  maxLines: 2,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontSize: 11.5,
                                    fontWeight: FontWeight.bold,
                                    color: selected ? Colors.white : const Color(0xFF0F172A),
                                  ),
                                ),
                                const SizedBox(height: 4),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                  decoration: BoxDecoration(
                                    color: selected ? const Color(0xFFF59E0B) : const Color(0xFFF1F5F9),
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: Text(
                                    _countLabelFor(opt.key),
                                    style: TextStyle(
                                      fontSize: 10.5,
                                      fontWeight: FontWeight.bold,
                                      color: selected ? const Color(0xFF0F172A) : const Color(0xFF334155),
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    );
                  }).toList(),
                ),
                const SizedBox(height: 14),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            Icon(_activeMeta.icon, color: const Color(0xFF0F172A)),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                _activeMeta.label,
                                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: const Color(0xFFDCFCE7),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Text(
                                '${_countLabelFor(_selectedType)} Saved',
                                style: const TextStyle(
                                  fontSize: 11.5,
                                  fontWeight: FontWeight.bold,
                                  color: Color(0xFF166534),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 6),
                        Text(
                          _activeMeta.hint,
                          style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                        ),
                        const SizedBox(height: 12),
                        SizedBox(
                          height: 44,
                          child: OutlinedButton.icon(
                            key: const ValueKey('serial_scan_barcode_btn'),
                            onPressed: _submitting ? null : _openCameraScanner,
                            style: OutlinedButton.styleFrom(
                              foregroundColor: const Color(0xFF92400E),
                              side: const BorderSide(color: Color(0xFFF59E0B), width: 1.4),
                              backgroundColor: const Color(0xFFFFFBEB),
                            ),
                            icon: const Icon(Icons.qr_code_scanner),
                            label: Text('Scan Barcode (${_activeMeta.label})'),
                          ),
                        ),
                        const SizedBox(height: 10),
                        TextField(
                          key: const ValueKey('serial_number_input'),
                          controller: _serialCtrl,
                          enabled: !_submitting,
                          textCapitalization: TextCapitalization.characters,
                          onChanged: (_) => setState(() => _errorMsg = null),
                          decoration: InputDecoration(
                            labelText: '${_activeMeta.label} Serial No. (or enter manually) *',
                            hintText: 'Scan barcode or type serial if sticker is scratched',
                            suffixIcon: _serialCtrl.text.isNotEmpty
                                ? IconButton(
                                    icon: const Icon(Icons.clear, size: 18),
                                    onPressed: _submitting
                                        ? null
                                        : () => setState(() {
                                              _serialCtrl.clear();
                                              _errorMsg = null;
                                            }),
                                  )
                                : null,
                          ),
                        ),
                        if (_selectedType == 'solar_panel') ...[
                          const SizedBox(height: 10),
                          TextField(
                            key: const ValueKey('panel_capacity_wp_input'),
                            controller: _wpCtrl,
                            enabled: !_submitting,
                            keyboardType: TextInputType.number,
                            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                            decoration: const InputDecoration(
                              labelText: 'Panel Capacity (Wp)',
                              hintText: 'e.g., 550',
                              suffixText: 'Wp',
                            ),
                          ),
                        ],
                        if (_errorMsg != null) ...[
                          const SizedBox(height: 10),
                          Container(
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(
                              color: Colors.red[50],
                              borderRadius: BorderRadius.circular(8),
                              border: Border.all(color: Colors.red.shade300),
                            ),
                            child: Text(
                              _errorMsg!,
                              style: TextStyle(color: Colors.red[800], fontSize: 12.5, fontWeight: FontWeight.w600),
                            ),
                          ),
                        ],
                        const SizedBox(height: 12),
                        SizedBox(
                          height: 46,
                          child: ElevatedButton.icon(
                            key: const ValueKey('serial_save_btn'),
                            onPressed: _submitting ? null : _saveSerial,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF059669),
                              foregroundColor: Colors.white,
                            ),
                            icon: _submitting
                                ? const SizedBox(
                                    width: 18,
                                    height: 18,
                                    child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                  )
                                : const Icon(Icons.save_outlined),
                            label: Text(
                              _submitting
                                  ? 'Saving Serial...'
                                  : (_selectedType == 'solar_panel' ? 'Save & Add Panel Serial' : 'Save ${_activeMeta.label} Serial'),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                Text(
                  'Saved ${_activeMeta.label} Serials (${activeList.length})',
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14.5),
                ),
                const SizedBox(height: 6),
                if (activeList.isEmpty)
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Text(
                        'No ${_activeMeta.label} serials scanned yet.',
                        style: TextStyle(color: Colors.grey[600], fontSize: 12.5),
                      ),
                    ),
                  )
                else
                  ...List.generate(activeList.length, (idx) {
                    final s = activeList[idx];
                    final wp = s['panel_capacity_wp'];
                    final make = s['make_and_type']?.toString() ?? '';
                    return Card(
                      margin: const EdgeInsets.only(bottom: 6),
                      child: ListTile(
                        dense: true,
                        leading: CircleAvatar(
                          radius: 14,
                          backgroundColor: const Color(0xFFDCFCE7),
                          foregroundColor: const Color(0xFF166534),
                          child: Text('${idx + 1}', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                        ),
                        title: Text(
                          '${s['serial_number'] ?? ''}',
                          style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.bold, fontSize: 13),
                        ),
                        subtitle: (wp != null || make.isNotEmpty)
                            ? Text(
                                [
                                  if (wp != null) '$wp Wp',
                                  if (make.isNotEmpty) make,
                                ].join(' • '),
                                style: const TextStyle(fontSize: 11.5),
                              )
                            : null,
                        trailing: const Icon(Icons.verified, color: Color(0xFF059669), size: 18),
                      ),
                    );
                  }),
                const SizedBox(height: 12),
                Card(
                  color: const Color(0xFFF8FAFC),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Text(
                      'All Project Serials: Solar Panels ($panelCount) • Solar Inverter ($inverterCount) • Data Logger ($loggerCount)',
                      textAlign: TextAlign.center,
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF334155)),
                    ),
                  ),
                ),
              ],
            ),
    );
  }
}
