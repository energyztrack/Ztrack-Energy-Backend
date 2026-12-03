import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import 'installer_serial_scan_screen.dart';

class _InventoryRowEntry {
  int? inventoryItemId;
  final TextEditingController qtyController;

  _InventoryRowEntry({String initialQty = ''})
      : qtyController = TextEditingController(text: initialQty);

  void dispose() {
    qtyController.dispose();
  }
}

class InstallerInventoryScreen extends StatefulWidget {
  final int projectId;
  final String? projectCode;
  final List<Map<String, dynamic>>? initialInventorySkus;
  final List<Map<String, dynamic>>? initialTakenItems;
  final Future<Map<String, dynamic>> Function(List<Map<String, dynamic>> items)? submitOverride;
  final bool skipInitialFetch;

  const InstallerInventoryScreen({
    super.key,
    required this.projectId,
    this.projectCode,
    this.initialInventorySkus,
    this.initialTakenItems,
    this.submitOverride,
    this.skipInitialFetch = false,
  });

  @override
  State<InstallerInventoryScreen> createState() => _InstallerInventoryScreenState();
}

class _InstallerInventoryScreenState extends State<InstallerInventoryScreen> {
  final _api = ApiClient.instance;
  final List<_InventoryRowEntry> _rows = <_InventoryRowEntry>[];

  List<Map<String, dynamic>> _skus = [];
  List<Map<String, dynamic>> _takenItems = [];
  String? _projectCode;
  bool _loading = true;
  bool _submitting = false;
  String? _errorMsg;

  @override
  void initState() {
    super.initState();
    _projectCode = widget.projectCode;
    _skus = (widget.initialInventorySkus ?? []).map((e) => Map<String, dynamic>.from(e)).toList();
    _takenItems = (widget.initialTakenItems ?? []).map((e) => Map<String, dynamic>.from(e)).toList();
    _rows.add(_InventoryRowEntry());

    if (widget.skipInitialFetch) {
      _loading = false;
    } else {
      _loadInventoryData();
    }
  }

  @override
  void dispose() {
    for (final row in _rows) {
      row.dispose();
    }
    super.dispose();
  }

  Future<void> _loadInventoryData({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/installer/projects/${widget.projectId}');
      final data = _api.unwrapData(res);
      final project = data['project'] is Map ? Map<String, dynamic>.from(data['project'] as Map) : null;
      if (!mounted) return;
      setState(() {
        _projectCode ??= project?['project_code']?.toString();
        _skus = List<dynamic>.from(data['available_inventory_skus'] ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _takenItems = List<dynamic>.from(data['inventory_quantities_taken'] ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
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

  String _unitOf(Map<String, dynamic> sku) {
    final raw = (sku['unit'] ?? '').toString().trim();
    return raw.isNotEmpty ? raw : 'nos';
  }

  String _stockSuffix(Map<String, dynamic> sku) {
    final unit = _unitOf(sku);
    if (unit == 'meters' || unit == 'meter' || unit == 'm') {
      return 'm';
    }
    if (unit == 'nos' || unit == 'units' || unit == 'unit') {
      return '';
    }
    return ' $unit';
  }

  Map<String, dynamic>? _findSku(int? id) {
    if (id == null) return null;
    for (final s in _skus) {
      if ((s['id'] as num?)?.toInt() == id) {
        return s;
      }
    }
    return null;
  }

  void _addRow() {
    setState(() {
      _rows.add(_InventoryRowEntry());
      _errorMsg = null;
    });
  }

  void _removeRow(int index) {
    if (index <= 0 || index >= _rows.length) return;
    setState(() {
      final removed = _rows.removeAt(index);
      removed.dispose();
      _errorMsg = null;
    });
  }

  int _cumulativeRequestedFor(int skuId) {
    int sum = 0;
    for (final row in _rows) {
      if (row.inventoryItemId == skuId) {
        final q = int.tryParse(row.qtyController.text.trim()) ?? 0;
        if (q > 0) sum += q;
      }
    }
    return sum;
  }

  Future<void> _submitBatch() async {
    if (_submitting) return;

    final payloadItems = <Map<String, dynamic>>[];
    final totalsById = <int, int>{};

    for (int i = 0; i < _rows.length; i++) {
      final row = _rows[i];
      final itemId = row.inventoryItemId;
      if (itemId == null) {
        setState(() => _errorMsg = 'Row ${i + 1}: Please select an equipment item.');
        return;
      }
      final qty = int.tryParse(row.qtyController.text.trim());
      if (qty == null || qty <= 0) {
        setState(() => _errorMsg = 'Row ${i + 1}: Quantity must be greater than 0.');
        return;
      }
      totalsById[itemId] = (totalsById[itemId] ?? 0) + qty;
      payloadItems.add({
        'inventory_item_id': itemId,
        'quantity_used': qty,
      });
    }

    for (final entry in totalsById.entries) {
      final sku = _findSku(entry.key);
      if (sku == null) continue;
      final avail = (sku['available_quantity'] as num?)?.toInt() ?? 0;
      if (entry.value > avail) {
        final unit = _unitOf(sku);
        setState(() {
          _errorMsg =
              'Insufficient stock for ${sku['item_name']}. Available: $avail $unit, Requested: ${entry.value} $unit.';
        });
        return;
      }
    }

    setState(() {
      _submitting = true;
      _errorMsg = null;
    });

    try {
      final Map<String, dynamic> resData;
      if (widget.submitOverride != null) {
        resData = await widget.submitOverride!(payloadItems);
      } else {
        final res = await _api.post(
          '/installer/projects/${widget.projectId}/inventory-quantities',
          data: {'items': payloadItems},
        );
        resData = _api.unwrapData(res);
      }

      if (!mounted) return;

      final nextSkus = resData['available_inventory_skus'];
      final nextTaken = resData['inventory_quantities_taken'];

      setState(() {
        if (nextSkus is List) {
          _skus = nextSkus.map((e) => Map<String, dynamic>.from(e as Map)).toList();
        }
        if (nextTaken is List) {
          _takenItems = nextTaken.map((e) => Map<String, dynamic>.from(e as Map)).toList();
        }
        for (final row in _rows) {
          row.dispose();
        }
        _rows
          ..clear()
          ..add(_InventoryRowEntry());
      });

      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text('Inventory quantities logged & warehouse stock updated!'),
            backgroundColor: Color(0xFF059669),
          ),
        );

      if (!widget.skipInitialFetch && nextTaken == null) {
        await _loadInventoryData(showLoader: false);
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

  @override
  Widget build(BuildContext context) {
    final titleCode = (_projectCode != null && _projectCode!.isNotEmpty) ? '$_projectCode • ' : '';

    return Scaffold(
      appBar: AppBar(
        title: Text('${titleCode}Inventory Quantities Taken'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(14),
              children: [
                Card(
                  color: const Color(0xFFEFF6FF),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                    side: const BorderSide(color: Color(0xFF93C5FD)),
                  ),
                  child: const Padding(
                    padding: EdgeInsets.all(12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'सामान की मात्रा / Inventory Quantities Taken',
                          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                        ),
                        SizedBox(height: 4),
                        Text(
                          'Add all warehouse equipment & quantities taken for this project in one batch. Stock is deducted atomically on submit.',
                          style: TextStyle(fontSize: 12, color: Color(0xFF334155)),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                ...List.generate(_rows.length, (index) {
                  final row = _rows[index];
                  final selectedSku = _findSku(row.inventoryItemId);
                  final availQty = (selectedSku?['available_quantity'] as num?)?.toInt() ?? 0;
                  final unit = selectedSku != null ? _unitOf(selectedSku) : '';
                  final cumQty = row.inventoryItemId != null ? _cumulativeRequestedFor(row.inventoryItemId!) : 0;
                  final overStock = selectedSku != null && cumQty > availQty;

                  return Card(
                    key: ValueKey('inventory_row_$index'),
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Text(
                                'Item ${index + 1}',
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                              ),
                              const Spacer(),
                              if (index > 0)
                                IconButton(
                                  key: ValueKey('remove_inventory_row_$index'),
                                  tooltip: 'Remove item',
                                  onPressed: _submitting ? null : () => _removeRow(index),
                                  icon: const Icon(Icons.remove_circle_outline, color: Colors.red),
                                  visualDensity: VisualDensity.compact,
                                ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          DropdownButtonFormField<int>(
                            key: ValueKey('inventory_dropdown_$index'),
                            initialValue: row.inventoryItemId,
                            isExpanded: true,
                            decoration: const InputDecoration(
                              labelText: 'Equipment *',
                              hintText: 'Select Equipment',
                            ),
                            items: _skus.map((sku) {
                              final id = (sku['id'] as num).toInt();
                              final stock = (sku['available_quantity'] as num?)?.toInt() ?? 0;
                              final name = (sku['item_name'] ?? '').toString();
                              final suffix = _stockSuffix(sku);
                              return DropdownMenuItem<int>(
                                value: id,
                                enabled: stock > 0,
                                child: Text(
                                  '$name (Avail: $stock$suffix)',
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(color: stock > 0 ? null : Colors.grey),
                                ),
                              );
                            }).toList(),
                            onChanged: _submitting
                                ? null
                                : (val) {
                                    setState(() {
                                      row.inventoryItemId = val;
                                      _errorMsg = null;
                                    });
                                  },
                          ),
                          const SizedBox(height: 10),
                          TextField(
                            key: ValueKey('inventory_qty_$index'),
                            controller: row.qtyController,
                            enabled: !_submitting,
                            keyboardType: TextInputType.number,
                            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                            onChanged: (_) => setState(() => _errorMsg = null),
                            decoration: InputDecoration(
                              labelText: 'Quantity Taken *',
                              hintText: 'Enter quantity (> 0)',
                              suffixText: unit.isNotEmpty ? unit : null,
                              helperText: selectedSku != null ? 'Live stock available: $availQty $unit' : null,
                              helperStyle: TextStyle(
                                color: overStock ? Colors.red[700] : Colors.green[800],
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                }),
                OutlinedButton.icon(
                  onPressed: _submitting ? null : _addRow,
                  icon: const Icon(Icons.add),
                  label: const Text('+ Add Item'),
                  style: OutlinedButton.styleFrom(
                    minimumSize: const Size(double.infinity, 44),
                  ),
                ),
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
                  height: 48,
                  child: ElevatedButton.icon(
                    onPressed: _submitting ? null : _submitBatch,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF0F172A),
                      foregroundColor: Colors.white,
                    ),
                    icon: _submitting
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : const Icon(Icons.check_circle_outline),
                    label: Text(_submitting ? 'Updating Inventory...' : 'Submit & Update Inventory'),
                  ),
                ),
                if (_takenItems.isNotEmpty) ...[
                  const SizedBox(height: 20),
                  const Text(
                    'Logged Inventory Quantities for This Project',
                    style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                  ),
                  const SizedBox(height: 8),
                  ..._takenItems.map((item) {
                    final qty = (item['quantity_used'] as num?)?.toInt() ?? 0;
                    final unit = (item['unit'] ?? 'nos').toString();
                    return Card(
                      margin: const EdgeInsets.only(bottom: 6),
                      child: ListTile(
                        dense: true,
                        leading: const Icon(Icons.inventory_2_outlined, color: Color(0xFF059669)),
                        title: Text(
                          '${item['item_name'] ?? ''}',
                          style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                        ),
                        subtitle: Text('SKU: ${item['sku'] ?? '-'} • Category: ${item['category'] ?? '-'}'),
                        trailing: Text(
                          '$qty $unit',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF0F172A)),
                        ),
                      ),
                    );
                  }),
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    onPressed: () {
                      AppRoutes.pushNamed<void>(
                        context,
                        AppRoutes.installerSerialScan,
                        arguments: InstallerProjectRouteArgs(
                          projectId: widget.projectId,
                          projectCode: _projectCode,
                        ),
                        fallbackBuilder: (_) => InstallerSerialScanScreen(
                          projectId: widget.projectId,
                          projectCode: _projectCode,
                        ),
                      );
                    },
                    icon: const Icon(Icons.qr_code_scanner),
                    label: const Text('सीरियल नंबर स्कैन / Scan Serial No.'),
                  ),
                ],
              ],
            ),
    );
  }
}
