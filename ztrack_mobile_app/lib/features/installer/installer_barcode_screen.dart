import 'dart:math' as math;
import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import 'installer_inventory_screen.dart';

class BarcodeScannerView extends StatefulWidget {
  final String title;
  const BarcodeScannerView({super.key, required this.title});

  @override
  State<BarcodeScannerView> createState() => _BarcodeScannerViewState();
}

class _BarcodeScannerViewState extends State<BarcodeScannerView> {
  final _manualCtrl = TextEditingController();
  bool _handled = false;

  @override
  void dispose() {
    _manualCtrl.dispose();
    super.dispose();
  }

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

class _PanelSlotBinding {
  final int? inventoryItemId;
  final int? panelCapacityWp;
  final String? makeModel;
  final TextEditingController controller;

  _PanelSlotBinding({
    this.inventoryItemId,
    this.panelCapacityWp,
    this.makeModel,
  }) : controller = TextEditingController();

  void dispose() {
    controller.dispose();
  }
}

class InstallerBarcodeScreen extends StatefulWidget {
  final int projectId;
  final String? projectCode;
  final int? initialSolarPanelQtyTaken;
  final List<Map<String, dynamic>>? initialTakenItems;
  final List<Map<String, dynamic>>? initialInventorySkus;
  final List<Map<String, dynamic>>? initialExistingSerials;
  final Future<String?> Function(String title)? scanBarcodeOverride;
  final Future<Map<String, dynamic>> Function(List<Map<String, dynamic>> serials)? submitOverride;
  final bool skipInitialFetch;

  const InstallerBarcodeScreen({
    super.key,
    required this.projectId,
    this.projectCode,
    this.initialSolarPanelQtyTaken,
    this.initialTakenItems,
    this.initialInventorySkus,
    this.initialExistingSerials,
    this.scanBarcodeOverride,
    this.submitOverride,
    this.skipInitialFetch = false,
  });

  @override
  State<InstallerBarcodeScreen> createState() => _InstallerBarcodeScreenState();
}

class _InstallerBarcodeScreenState extends State<InstallerBarcodeScreen> {
  static const Set<String> _serializedTypes = {'solar_panel', 'solar_inverter', 'data_logger'};

  final _api = ApiClient.instance;
  final List<_PanelSlotBinding> _panelSlots = [];
  final List<TextEditingController> _inverterCtrls = [];
  final List<TextEditingController> _loggerCtrls = [];

  String? _projectCode;
  int _solarPanelQtyTaken = 0;
  int _solarInverterQtyTaken = 0;
  int _dataLoggerQtyTaken = 0;
  List<Map<String, dynamic>> _takenItems = [];
  List<Map<String, dynamic>> _skus = [];
  List<Map<String, dynamic>> _existingSerials = [];
  int? _selectedInverterSkuId;
  int? _selectedLoggerSkuId;
  bool _loading = true;
  bool _submitting = false;
  String? _errorMsg;

  @override
  void initState() {
    super.initState();
    _projectCode = widget.projectCode;
    _takenItems = (widget.initialTakenItems ?? []).map((e) => Map<String, dynamic>.from(e)).toList();
    _skus = (widget.initialInventorySkus ?? [])
        .map((e) => Map<String, dynamic>.from(e))
        .where((s) => _serializedTypes.contains(s['category']?.toString()))
        .toList();
    _existingSerials = (widget.initialExistingSerials ?? [])
        .map((e) => Map<String, dynamic>.from(e))
        .where((s) => _serializedTypes.contains(s['equipment_type']?.toString()))
        .toList();
    _solarPanelQtyTaken = widget.initialSolarPanelQtyTaken ?? _sumTakenCategory('solar_panel');
    _solarInverterQtyTaken = _sumTakenCategory('solar_inverter');
    _dataLoggerQtyTaken = _sumTakenCategory('data_logger');

    _rebuildSlots();

    if (widget.skipInitialFetch) {
      _loading = false;
    } else {
      _loadBarcodeData();
    }
  }

  @override
  void dispose() {
    _disposeControllers();
    super.dispose();
  }

  void _disposeControllers() {
    for (final s in _panelSlots) {
      s.dispose();
    }
    for (final c in _inverterCtrls) {
      c.dispose();
    }
    for (final c in _loggerCtrls) {
      c.dispose();
    }
    _panelSlots.clear();
    _inverterCtrls.clear();
    _loggerCtrls.clear();
  }

  int _sumTakenCategory(String category) {
    int sum = 0;
    for (final item in _takenItems) {
      if (item['category']?.toString() == category) {
        sum += (item['quantity_used'] as num?)?.toInt() ?? 0;
      }
    }
    return sum;
  }

  List<Map<String, dynamic>> _savedFor(String equipmentType) {
    return _existingSerials.where((s) => s['equipment_type']?.toString() == equipmentType).toList();
  }

  List<Map<String, dynamic>> _skusFor(String category) {
    return _skus.where((s) => s['category']?.toString() == category).toList();
  }

  Map<String, dynamic>? _findSkuById(int? id) {
    if (id == null) return null;
    for (final s in _skus) {
      if ((s['id'] as num?)?.toInt() == id) return s;
    }
    return null;
  }

  void _rebuildSlots() {
    _disposeControllers();

    final savedPanels = _savedFor('solar_panel');
    final panelAllocations = <Map<String, dynamic>>[];
    for (final item in _takenItems) {
      if (item['category']?.toString() == 'solar_panel') {
        final count = (item['quantity_used'] as num?)?.toInt() ?? 0;
        for (int i = 0; i < count; i++) {
          panelAllocations.add(item);
        }
      }
    }

    final remainingPanels = math.max(0, _solarPanelQtyTaken - savedPanels.length);
    final fallbackPanelSku = _skusFor('solar_panel').isNotEmpty ? _skusFor('solar_panel').first : null;
    for (int i = 0; i < remainingPanels; i++) {
      final allocIdx = savedPanels.length + i;
      final alloc = allocIdx < panelAllocations.length ? panelAllocations[allocIdx] : fallbackPanelSku;
      _panelSlots.add(
        _PanelSlotBinding(
          inventoryItemId: (alloc?['inventory_item_id'] as num?)?.toInt() ?? (alloc?['id'] as num?)?.toInt(),
          panelCapacityWp: (alloc?['panel_capacity_wp'] as num?)?.toInt(),
          makeModel: alloc?['make_model']?.toString(),
        ),
      );
    }

    final savedInverters = _savedFor('solar_inverter');
    final requiredInverters = math.max(1, _solarInverterQtyTaken);
    final remainingInverters = math.max(0, requiredInverters - savedInverters.length);
    for (int i = 0; i < remainingInverters; i++) {
      _inverterCtrls.add(TextEditingController());
    }
    _selectedInverterSkuId ??= _resolveDefaultSkuId('solar_inverter');

    final savedLoggers = _savedFor('data_logger');
    final requiredLoggers = math.max(1, _dataLoggerQtyTaken);
    final remainingLoggers = math.max(0, requiredLoggers - savedLoggers.length);
    for (int i = 0; i < remainingLoggers; i++) {
      _loggerCtrls.add(TextEditingController());
    }
    _selectedLoggerSkuId ??= _resolveDefaultSkuId('data_logger');
  }

  int? _resolveDefaultSkuId(String category) {
    for (final taken in _takenItems) {
      if (taken['category']?.toString() == category) {
        return (taken['inventory_item_id'] as num?)?.toInt();
      }
    }
    final matching = _skusFor(category);
    if (matching.isNotEmpty) {
      return (matching.first['id'] as num?)?.toInt();
    }
    return null;
  }

  Future<void> _loadBarcodeData({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects/${widget.projectId}');
      final data = _api.unwrapData(res);
      final project = data['project'] is Map ? Map<String, dynamic>.from(data['project'] as Map) : null;
      if (!mounted) return;
      setState(() {
        _projectCode ??= project?['project_code']?.toString();
        _takenItems = List<dynamic>.from(data['inventory_quantities_taken'] ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _skus = List<dynamic>.from(data['available_inventory_skus'] ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .where((s) => _serializedTypes.contains(s['category']?.toString()))
            .toList();
        _existingSerials = List<dynamic>.from(project?['equipment_serials'] ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .where((s) => _serializedTypes.contains(s['equipment_type']?.toString()))
            .toList();
        _solarPanelQtyTaken =
            (data['solar_panel_quantity_taken'] as num?)?.toInt() ?? _sumTakenCategory('solar_panel');
        _solarInverterQtyTaken =
            (data['solar_inverter_quantity_taken'] as num?)?.toInt() ?? _sumTakenCategory('solar_inverter');
        _dataLoggerQtyTaken =
            (data['data_logger_quantity_taken'] as num?)?.toInt() ?? _sumTakenCategory('data_logger');
        _selectedInverterSkuId = _resolveDefaultSkuId('solar_inverter');
        _selectedLoggerSkuId = _resolveDefaultSkuId('data_logger');
        _rebuildSlots();
      });
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiClient.extractErrorMessage(e)), backgroundColor: Colors.red[700]),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _scanInto(TextEditingController target, String scanTitle) async {
    final String? scanned;
    if (widget.scanBarcodeOverride != null) {
      scanned = await widget.scanBarcodeOverride!(scanTitle);
    } else {
      scanned = await AppRoutes.pushNamed<String>(
        context,
        AppRoutes.barcodeScanner,
        arguments: scanTitle,
        fallbackBuilder: (_) => BarcodeScannerView(title: scanTitle),
      );
    }
    if (scanned != null && scanned.trim().isNotEmpty && mounted) {
      setState(() {
        target.text = scanned!.trim().toUpperCase();
        _errorMsg = null;
      });
    }
  }

  Future<void> _openInventoryForm() async {
    await AppRoutes.pushNamed<void>(
      context,
      AppRoutes.installerInventory,
      arguments: InstallerProjectRouteArgs(
        projectId: widget.projectId,
        projectCode: _projectCode,
      ),
      fallbackBuilder: (_) => InstallerInventoryScreen(
        projectId: widget.projectId,
        projectCode: _projectCode,
      ),
    );
    if (!widget.skipInitialFetch && mounted) {
      await _loadBarcodeData(showLoader: false);
    }
  }

  Future<void> _submitSerials() async {
    if (_submitting) return;

    final savedPanels = _savedFor('solar_panel');
    final savedInverters = _savedFor('solar_inverter');
    final savedLoggers = _savedFor('data_logger');

    if (_solarPanelQtyTaken <= 0 && savedPanels.isEmpty) {
      setState(() {
        _errorMsg = 'Please enter Solar Panel quantity in "Inventory Quantities Taken" first.';
      });
      return;
    }

    final newPanelEntries = <Map<String, dynamic>>[];
    for (int i = 0; i < _panelSlots.length; i++) {
      final slot = _panelSlots[i];
      final val = slot.controller.text.trim().toUpperCase();
      if (val.isEmpty) {
        setState(() {
          _errorMsg =
              'Please scan or enter all $_solarPanelQtyTaken Solar Panel barcodes (missing Panel #${savedPanels.length + i + 1}).';
        });
        return;
      }
      newPanelEntries.add({
        'equipment_type': 'solar_panel',
        if (slot.inventoryItemId != null) 'inventory_item_id': slot.inventoryItemId,
        if (slot.panelCapacityWp != null) 'panel_capacity_wp': slot.panelCapacityWp,
        if (slot.makeModel != null && slot.makeModel!.isNotEmpty) 'make_and_type': slot.makeModel,
        'serial_number': val,
        'quantity_used': 1,
      });
    }

    final invSku = _findSkuById(_selectedInverterSkuId);
    final newInverterEntries = <Map<String, dynamic>>[];
    for (int i = 0; i < _inverterCtrls.length; i++) {
      final val = _inverterCtrls[i].text.trim().toUpperCase();
      if (val.isEmpty) {
        setState(() => _errorMsg = 'Solar Inverter serial number is required.');
        return;
      }
      newInverterEntries.add({
        'equipment_type': 'solar_inverter',
        if (_selectedInverterSkuId != null) 'inventory_item_id': _selectedInverterSkuId,
        if (invSku?['make_model'] != null) 'make_and_type': invSku!['make_model'],
        'serial_number': val,
        'quantity_used': 1,
      });
    }

    final logSku = _findSkuById(_selectedLoggerSkuId);
    final newLoggerEntries = <Map<String, dynamic>>[];
    for (int i = 0; i < _loggerCtrls.length; i++) {
      final val = _loggerCtrls[i].text.trim().toUpperCase();
      if (val.isEmpty) {
        setState(() => _errorMsg = 'Data Logger serial number is required.');
        return;
      }
      newLoggerEntries.add({
        'equipment_type': 'data_logger',
        if (_selectedLoggerSkuId != null) 'inventory_item_id': _selectedLoggerSkuId,
        if (logSku?['make_model'] != null) 'make_and_type': logSku!['make_model'],
        'serial_number': val,
        'quantity_used': 1,
      });
    }

    final allNew = [...newPanelEntries, ...newInverterEntries, ...newLoggerEntries];
    if (allNew.isEmpty &&
        savedPanels.length >= _solarPanelQtyTaken &&
        savedInverters.isNotEmpty &&
        savedLoggers.isNotEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('All required equipment barcodes are already saved.')),
      );
      return;
    }

    final seenSerials = <String>{
      for (final s in _existingSerials) (s['serial_number'] ?? '').toString().trim().toUpperCase(),
    };
    for (final entry in allNew) {
      final serial = entry['serial_number'].toString();
      if (!seenSerials.add(serial)) {
        setState(() => _errorMsg = "Duplicate serial number '$serial' detected. Each barcode must be unique.");
        return;
      }
    }

    setState(() {
      _submitting = true;
      _errorMsg = null;
    });

    try {
      if (widget.submitOverride != null) {
        await widget.submitOverride!(allNew);
      } else {
        await _api.post(
          '/installer/projects/${widget.projectId}/equipment-serials',
          data: {'serials': allNew},
        );
      }

      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text('${allNew.length} barcode serial(s) saved cleanly!'),
            backgroundColor: const Color(0xFF059669),
          ),
        );

      if (widget.skipInitialFetch) {
        setState(() {
          _existingSerials.addAll(allNew);
          _rebuildSlots();
        });
      } else {
        await _loadBarcodeData(showLoader: false);
      }
    } catch (e) {
      if (mounted) {
        final msg = ApiClient.extractErrorMessage(e);
        setState(() => _errorMsg = msg);
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(msg), backgroundColor: Colors.red[700]));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Widget _buildSavedTile(Map<String, dynamic> serial) {
    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: const Color(0xFFF0FDF4),
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: const Color(0xFF86EFAC)),
      ),
      child: Row(
        children: [
          const Icon(Icons.verified, color: Color(0xFF059669), size: 18),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              '${serial['serial_number'] ?? ''}',
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
            ),
          ),
          const Text(
            'Saved',
            style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Color(0xFF059669)),
          ),
        ],
      ),
    );
  }

  Widget _buildScanInputRow({
    required Key fieldKey,
    required Key scanButtonKey,
    required String label,
    required TextEditingController controller,
    required String scanTitle,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: TextField(
        key: fieldKey,
        controller: controller,
        enabled: !_submitting,
        textCapitalization: TextCapitalization.characters,
        onChanged: (_) => setState(() => _errorMsg = null),
        decoration: InputDecoration(
          labelText: label,
          hintText: 'Scan or enter serial number',
          suffixIcon: IconButton(
            key: scanButtonKey,
            tooltip: 'Scan Barcode',
            icon: const Icon(Icons.qr_code_scanner),
            onPressed: _submitting ? null : () => _scanInto(controller, scanTitle),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final titleCode = (_projectCode != null && _projectCode!.isNotEmpty) ? '$_projectCode • ' : '';

    final savedPanels = _savedFor('solar_panel');
    final filledNewPanels = _panelSlots.where((s) => s.controller.text.trim().isNotEmpty).length;
    final totalPanelsScanned = savedPanels.length + filledNewPanels;

    final savedInverters = _savedFor('solar_inverter');
    final requiredInverters = math.max(1, _solarInverterQtyTaken);
    final totalInvertersScanned =
        savedInverters.length + _inverterCtrls.where((c) => c.text.trim().isNotEmpty).length;

    final savedLoggers = _savedFor('data_logger');
    final requiredLoggers = math.max(1, _dataLoggerQtyTaken);
    final totalLoggersScanned =
        savedLoggers.length + _loggerCtrls.where((c) => c.text.trim().isNotEmpty).length;

    final inverterSkus = _skusFor('solar_inverter');
    final loggerSkus = _skusFor('data_logger');

    return Scaffold(
      appBar: AppBar(
        title: Text('${titleCode}Scan Barcodes (3 Items)'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(14),
              children: [
                // 1. SOLAR PANELS SECTION
                Card(
                  margin: const EdgeInsets.only(bottom: 12),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text(
                              '1. Solar Panels',
                              style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: (_solarPanelQtyTaken > 0 && totalPanelsScanned >= _solarPanelQtyTaken)
                                    ? const Color(0xFFDCFCE7)
                                    : const Color(0xFFFEF3C7),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Text(
                                '$totalPanelsScanned / $_solarPanelQtyTaken Panels Scanned',
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.bold,
                                  color: (_solarPanelQtyTaken > 0 && totalPanelsScanned >= _solarPanelQtyTaken)
                                      ? const Color(0xFF166534)
                                      : const Color(0xFF92400E),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        if (_solarPanelQtyTaken <= 0 && savedPanels.isEmpty) ...[
                          Container(
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(
                              color: Colors.amber[50],
                              borderRadius: BorderRadius.circular(8),
                              border: Border.all(color: Colors.amber.shade300),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                const Text(
                                  'No Solar Panels logged in "Inventory Quantities Taken" yet.',
                                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                                ),
                                const SizedBox(height: 8),
                                OutlinedButton.icon(
                                  onPressed: _openInventoryForm,
                                  icon: const Icon(Icons.inventory_2_outlined, size: 16),
                                  label: const Text('सामान की मात्रा / Inventory Quantities Taken'),
                                ),
                              ],
                            ),
                          ),
                        ] else ...[
                          ...savedPanels.map(_buildSavedTile),
                          ...List.generate(_panelSlots.length, (idx) {
                            final slotNo = savedPanels.length + idx + 1;
                            return _buildScanInputRow(
                              fieldKey: ValueKey('panel_serial_input_$idx'),
                              scanButtonKey: ValueKey('panel_scan_btn_$idx'),
                              label: 'Panel #$slotNo Serial *',
                              controller: _panelSlots[idx].controller,
                              scanTitle: 'Solar Panel #$slotNo',
                            );
                          }),
                        ],
                      ],
                    ),
                  ),
                ),

                // 2. SOLAR INVERTER SECTION
                Card(
                  margin: const EdgeInsets.only(bottom: 12),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text(
                              '2. Solar Inverter',
                              style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: totalInvertersScanned >= requiredInverters
                                    ? const Color(0xFFDCFCE7)
                                    : const Color(0xFFFEF3C7),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Text(
                                '$totalInvertersScanned / $requiredInverters Scanned',
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.bold,
                                  color: totalInvertersScanned >= requiredInverters
                                      ? const Color(0xFF166534)
                                      : const Color(0xFF92400E),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        ...savedInverters.map(_buildSavedTile),
                        if (_inverterCtrls.isNotEmpty && inverterSkus.isNotEmpty) ...[
                          DropdownButtonFormField<int>(
                            initialValue: _selectedInverterSkuId,
                            isExpanded: true,
                            decoration: const InputDecoration(labelText: 'Inverter Model'),
                            items: inverterSkus.map((s) {
                              final id = (s['id'] as num).toInt();
                              return DropdownMenuItem<int>(
                                value: id,
                                child: Text('${s['item_name'] ?? ''}', overflow: TextOverflow.ellipsis),
                              );
                            }).toList(),
                            onChanged: _submitting ? null : (v) => setState(() => _selectedInverterSkuId = v),
                          ),
                          const SizedBox(height: 8),
                        ],
                        ...List.generate(_inverterCtrls.length, (idx) {
                          final slotNo = savedInverters.length + idx + 1;
                          return _buildScanInputRow(
                            fieldKey: ValueKey('inverter_serial_input_$idx'),
                            scanButtonKey: ValueKey('inverter_scan_btn_$idx'),
                            label: _inverterCtrls.length > 1
                                ? 'Solar Inverter #$slotNo Serial *'
                                : 'Solar Inverter Serial * (1 required)',
                            controller: _inverterCtrls[idx],
                            scanTitle: 'Solar Inverter',
                          );
                        }),
                      ],
                    ),
                  ),
                ),

                // 3. DATA LOGGER SECTION
                Card(
                  margin: const EdgeInsets.only(bottom: 12),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text(
                              '3. Data Logger',
                              style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: totalLoggersScanned >= requiredLoggers
                                    ? const Color(0xFFDCFCE7)
                                    : const Color(0xFFFEF3C7),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Text(
                                '$totalLoggersScanned / $requiredLoggers Scanned',
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.bold,
                                  color: totalLoggersScanned >= requiredLoggers
                                      ? const Color(0xFF166534)
                                      : const Color(0xFF92400E),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        ...savedLoggers.map(_buildSavedTile),
                        if (_loggerCtrls.isNotEmpty && loggerSkus.isNotEmpty) ...[
                          DropdownButtonFormField<int>(
                            initialValue: _selectedLoggerSkuId,
                            isExpanded: true,
                            decoration: const InputDecoration(labelText: 'Data Logger Model'),
                            items: loggerSkus.map((s) {
                              final id = (s['id'] as num).toInt();
                              return DropdownMenuItem<int>(
                                value: id,
                                child: Text('${s['item_name'] ?? ''}', overflow: TextOverflow.ellipsis),
                              );
                            }).toList(),
                            onChanged: _submitting ? null : (v) => setState(() => _selectedLoggerSkuId = v),
                          ),
                          const SizedBox(height: 8),
                        ],
                        ...List.generate(_loggerCtrls.length, (idx) {
                          final slotNo = savedLoggers.length + idx + 1;
                          return _buildScanInputRow(
                            fieldKey: ValueKey('data_logger_serial_input_$idx'),
                            scanButtonKey: ValueKey('data_logger_scan_btn_$idx'),
                            label: _loggerCtrls.length > 1
                                ? 'Data Logger #$slotNo Serial *'
                                : 'Data Logger Serial * (1 required)',
                            controller: _loggerCtrls[idx],
                            scanTitle: 'Data Logger',
                          );
                        }),
                      ],
                    ),
                  ),
                ),

                if (_errorMsg != null) ...[
                  Container(
                    margin: const EdgeInsets.only(bottom: 10),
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

                SizedBox(
                  height: 48,
                  child: ElevatedButton.icon(
                    onPressed: _submitting ? null : _submitSerials,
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
                        : const Icon(Icons.qr_code_2),
                    label: Text(_submitting ? 'Submitting Serials...' : 'Submit Serials'),
                  ),
                ),
              ],
            ),
    );
  }
}
