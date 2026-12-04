import 'package:flutter/material.dart';
import '../../core/network/api_client.dart';
import '../../core/widgets/lazy_r2_image.dart';
import 'admin_models.dart';

class AdminInventoryView extends StatefulWidget {
  const AdminInventoryView({super.key});

  @override
  State<AdminInventoryView> createState() => _AdminInventoryViewState();
}

class _AdminInventoryViewState extends State<AdminInventoryView> with SingleTickerProviderStateMixin {
  final _api = ApiClient.instance;
  late final TabController _tabs;
  final _invSearchCtrl = TextEditingController();
  final _serialSearchCtrl = TextEditingController();
  final _txSearchCtrl = TextEditingController();

  // Stock & SKUs
  List<dynamic> _inventory = [];
  List<dynamic> _lowStockAlerts = [];
  bool _lowStockOnly = false;
  String _categoryFilter = '';
  int _invPage = 1;
  int _invLastPage = 1;
  int _invTotal = 0;
  bool _invLoading = true;
  bool _invLoadingMore = false;

  // Equipment Serials
  List<dynamic> _serials = [];
  String _equipTypeFilter = '';
  int _serPage = 1;
  int _serLastPage = 1;
  int _serTotal = 0;
  bool _serLoading = true;
  bool _serLoadingMore = false;

  // Transactions
  List<dynamic> _transactions = [];
  String _txTypeFilter = '';
  int _txPage = 1;
  int _txLastPage = 1;
  int _txTotal = 0;
  bool _txLoading = true;
  bool _txLoadingMore = false;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: 3, vsync: this);
    _loadInventory();
    _loadSerials();
    _loadTransactions();
  }

  @override
  void dispose() {
    _tabs.dispose();
    _invSearchCtrl.dispose();
    _serialSearchCtrl.dispose();
    _txSearchCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadInventory() async {
    if (mounted) setState(() => _invLoading = true);
    try {
      final q = <String, dynamic>{'per_page': 25, 'page': 1};
      if (_categoryFilter.isNotEmpty) q['category'] = _categoryFilter;
      if (_lowStockOnly) q['low_stock_only'] = 1;
      if (_invSearchCtrl.text.trim().isNotEmpty) q['search'] = _invSearchCtrl.text.trim();

      final res = await _api.get('/admin/inventory', query: q);
      final data = _api.unwrapData(res);
      final pag = data['inventory'] as Map?;
      if (!mounted) return;
      setState(() {
        _lowStockAlerts = List<dynamic>.from(data['low_stock_alerts'] ?? const []);
        _inventory = List<dynamic>.from(pag?['data'] ?? const []);
        _invPage = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _invLastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _invTotal = (pag?['total'] as num?)?.toInt() ?? _inventory.length;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _invLoading = false);
    }
  }

  Future<void> _loadMoreInventory() async {
    if (_invLoadingMore || _invPage >= _invLastPage) return;
    setState(() => _invLoadingMore = true);
    try {
      final next = _invPage + 1;
      final q = <String, dynamic>{'per_page': 25, 'page': next};
      if (_categoryFilter.isNotEmpty) q['category'] = _categoryFilter;
      if (_lowStockOnly) q['low_stock_only'] = 1;
      if (_invSearchCtrl.text.trim().isNotEmpty) q['search'] = _invSearchCtrl.text.trim();

      final res = await _api.get('/admin/inventory', query: q);
      final data = _api.unwrapData(res);
      final pag = data['inventory'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _inventory.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _inventory.add(item);
        }
        _invPage = (pag?['current_page'] as num?)?.toInt() ?? next;
        _invLastPage = (pag?['last_page'] as num?)?.toInt() ?? _invLastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _invLoadingMore = false);
    }
  }

  Future<void> _loadSerials() async {
    if (mounted) setState(() => _serLoading = true);
    try {
      final q = <String, dynamic>{'per_page': 25, 'page': 1};
      if (_equipTypeFilter.isNotEmpty) q['equipment_type'] = _equipTypeFilter;
      if (_serialSearchCtrl.text.trim().isNotEmpty) q['search'] = _serialSearchCtrl.text.trim();

      final res = await _api.get('/admin/equipment-serials', query: q);
      final data = _api.unwrapData(res);
      final pag = data['equipment_serials'] as Map?;
      if (!mounted) return;
      setState(() {
        _serials = List<dynamic>.from(pag?['data'] ?? const []);
        _serPage = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _serLastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _serTotal = (pag?['total'] as num?)?.toInt() ?? _serials.length;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _serLoading = false);
    }
  }

  Future<void> _loadMoreSerials() async {
    if (_serLoadingMore || _serPage >= _serLastPage) return;
    setState(() => _serLoadingMore = true);
    try {
      final next = _serPage + 1;
      final q = <String, dynamic>{'per_page': 25, 'page': next};
      if (_equipTypeFilter.isNotEmpty) q['equipment_type'] = _equipTypeFilter;
      if (_serialSearchCtrl.text.trim().isNotEmpty) q['search'] = _serialSearchCtrl.text.trim();

      final res = await _api.get('/admin/equipment-serials', query: q);
      final data = _api.unwrapData(res);
      final pag = data['equipment_serials'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _serials.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _serials.add(item);
        }
        _serPage = (pag?['current_page'] as num?)?.toInt() ?? next;
        _serLastPage = (pag?['last_page'] as num?)?.toInt() ?? _serLastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _serLoadingMore = false);
    }
  }

  Future<void> _loadTransactions() async {
    if (mounted) setState(() => _txLoading = true);
    try {
      final q = <String, dynamic>{'per_page': 25, 'page': 1};
      if (_txTypeFilter.isNotEmpty) q['transaction_type'] = _txTypeFilter;
      if (_txSearchCtrl.text.trim().isNotEmpty) q['search'] = _txSearchCtrl.text.trim();

      final res = await _api.get('/admin/inventory/transactions', query: q);
      final data = _api.unwrapData(res);
      final pag = data['transactions'] as Map?;
      if (!mounted) return;
      setState(() {
        _transactions = List<dynamic>.from(pag?['data'] ?? const []);
        _txPage = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _txLastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _txTotal = (pag?['total'] as num?)?.toInt() ?? _transactions.length;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _txLoading = false);
    }
  }

  Future<void> _loadMoreTransactions() async {
    if (_txLoadingMore || _txPage >= _txLastPage) return;
    setState(() => _txLoadingMore = true);
    try {
      final next = _txPage + 1;
      final q = <String, dynamic>{'per_page': 25, 'page': next};
      if (_txTypeFilter.isNotEmpty) q['transaction_type'] = _txTypeFilter;
      if (_txSearchCtrl.text.trim().isNotEmpty) q['search'] = _txSearchCtrl.text.trim();

      final res = await _api.get('/admin/inventory/transactions', query: q);
      final data = _api.unwrapData(res);
      final pag = data['transactions'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _transactions.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _transactions.add(item);
        }
        _txPage = (pag?['current_page'] as num?)?.toInt() ?? next;
        _txLastPage = (pag?['last_page'] as num?)?.toInt() ?? _txLastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _txLoadingMore = false);
    }
  }

  Future<void> _openSkuForm({Map<String, dynamic>? existing}) async {
    final isEdit = existing != null;
    final skuCtrl = TextEditingController(text: existing?['sku']?.toString() ?? '');
    final nameCtrl = TextEditingController(text: existing?['item_name']?.toString() ?? '');
    final wpCtrl = TextEditingController(text: existing?['panel_capacity_wp']?.toString() ?? '');
    final makeCtrl = TextEditingController(text: existing?['make_model']?.toString() ?? '');
    final unitCtrl = TextEditingController(text: existing?['unit']?.toString() ?? 'nos');
    final qtyCtrl = TextEditingController(text: (existing?['available_quantity'] ?? 20).toString());
    final threshCtrl = TextEditingController(text: (existing?['low_stock_threshold'] ?? 10).toString());
    final remarksCtrl = TextEditingController();

    String category = existing?['category']?.toString() ?? 'solar_panel';
    if (!kInventoryCategories.any((c) => c['key'] == category)) {
      category = 'solar_panel';
    }
    bool saving = false;

    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => Padding(
          padding: EdgeInsets.only(left: 16, right: 16, top: 16, bottom: MediaQuery.of(ctx).viewInsets.bottom + 16),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(isEdit ? 'Edit SKU • ${existing['sku']}' : 'Add New Inventory SKU', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                    IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(ctx)),
                  ],
                ),
                const SizedBox(height: 10),
                if (!isEdit)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: TextField(controller: skuCtrl, textCapitalization: TextCapitalization.characters, decoration: const InputDecoration(labelText: 'SKU Code *')),
                  ),
                TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Item Name *')),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: category,
                  decoration: const InputDecoration(labelText: 'Category *'),
                  items: kInventoryCategories.map((c) => DropdownMenuItem(value: c['key'], child: Text(c['label']!))).toList(),
                  onChanged: (v) => setS(() => category = v ?? 'solar_panel'),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Panel Wp (opt)'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: unitCtrl, decoration: const InputDecoration(labelText: 'Unit (nos/mtr)'))),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: makeCtrl, decoration: const InputDecoration(labelText: 'Make / Model (opt)')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: TextField(controller: qtyCtrl, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: isEdit ? 'Available Qty' : 'Initial Qty'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: threshCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Low Stock Threshold'))),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: remarksCtrl, decoration: InputDecoration(labelText: isEdit ? 'Adjustment Remarks (opt)' : 'Supplier Invoice No (opt)')),
                const SizedBox(height: 14),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: saving
                        ? null
                        : () async {
                            if ((!isEdit && skuCtrl.text.trim().isEmpty) || nameCtrl.text.trim().isEmpty) {
                              showAdminSnack(ctx, 'SKU and Item Name are required.', isError: true);
                              return;
                            }
                            setS(() => saving = true);
                            try {
                              final payload = <String, dynamic>{
                                if (!isEdit) 'sku': skuCtrl.text.trim().toUpperCase(),
                                'item_name': nameCtrl.text.trim(),
                                'category': category,
                                'panel_capacity_wp': int.tryParse(wpCtrl.text.trim()),
                                'make_model': makeCtrl.text.trim().isEmpty ? null : makeCtrl.text.trim(),
                                'unit': unitCtrl.text.trim().isEmpty ? 'nos' : unitCtrl.text.trim(),
                                'available_quantity': int.tryParse(qtyCtrl.text.trim()) ?? 0,
                                'low_stock_threshold': int.tryParse(threshCtrl.text.trim()) ?? 10,
                                if (isEdit && remarksCtrl.text.trim().isNotEmpty) 'remarks': remarksCtrl.text.trim(),
                                if (!isEdit && remarksCtrl.text.trim().isNotEmpty) 'supplier_invoice_no': remarksCtrl.text.trim(),
                              };
                              if (isEdit) {
                                await _api.put('/admin/inventory/${existing['id']}', data: payload);
                              } else {
                                await _api.post('/admin/inventory', data: payload);
                              }
                              if (ctx.mounted) Navigator.pop(ctx);
                              if (mounted) showAdminSnack(context, isEdit ? 'Inventory item updated.' : 'Inventory SKU added.');
                              _loadInventory();
                              _loadTransactions();
                            } catch (e) {
                              setS(() => saving = false);
                              if (ctx.mounted) showAdminSnack(ctx, ApiClient.extractErrorMessage(e), isError: true);
                            }
                          },
                    icon: const Icon(Icons.save),
                    label: Text(saving ? 'Saving...' : (isEdit ? 'Save SKU' : 'Create SKU')),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openResupplyDialog(Map<String, dynamic> item) async {
    final qtyCtrl = TextEditingController(text: '20');
    final invCtrl = TextEditingController();
    final remCtrl = TextEditingController();

    await showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Resupply ${item['sku']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('${item['item_name']} (Current: ${item['available_quantity']} ${item['unit'] ?? 'nos'})', style: const TextStyle(fontSize: 12)),
            const SizedBox(height: 10),
            TextField(controller: qtyCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Resupply Quantity *')),
            const SizedBox(height: 8),
            TextField(controller: invCtrl, decoration: const InputDecoration(labelText: 'Supplier Invoice No')),
            const SizedBox(height: 8),
            TextField(controller: remCtrl, decoration: const InputDecoration(labelText: 'Batch Remarks')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              final qty = int.tryParse(qtyCtrl.text.trim()) ?? 0;
              if (qty <= 0) {
                showAdminSnack(ctx, 'Quantity must be at least 1.', isError: true);
                return;
              }
              Navigator.pop(ctx);
              try {
                await _api.post('/admin/inventory/${item['id']}/resupply', data: {
                  'resupply_quantity': qty,
                  'supplier_invoice_no': invCtrl.text.trim().isEmpty ? null : invCtrl.text.trim(),
                  'remarks': remCtrl.text.trim().isEmpty ? null : remCtrl.text.trim(),
                });
                if (mounted) showAdminSnack(context, 'Resupplied $qty units to ${item['sku']}.');
                _loadInventory();
                _loadTransactions();
              } catch (e) {
                if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
              }
            },
            child: const Text('Confirm Resupply'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openSkuForm(),
        icon: const Icon(Icons.add_box_outlined),
        label: const Text('Add SKU'),
      ),
      body: Column(
        children: [
          TabBar(
            controller: _tabs,
            tabs: const [
              Tab(text: 'Stock & SKUs'),
              Tab(text: 'Equipment Serials'),
              Tab(text: 'Transactions'),
            ],
          ),
          Expanded(
            child: TabBarView(
              controller: _tabs,
              children: [
                _buildStockTab(),
                _buildSerialsTab(),
                _buildTransactionsTab(),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStockTab() {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _invSearchCtrl,
                  decoration: const InputDecoration(hintText: 'Search SKU, item name, make...', prefixIcon: Icon(Icons.search, size: 20)),
                  onSubmitted: (_) => _loadInventory(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _loadInventory, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
          child: Row(
            children: [
              FilterChip(
                label: const Text('Low Stock Only', style: TextStyle(fontSize: 12)),
                selected: _lowStockOnly,
                onSelected: (v) {
                  setState(() => _lowStockOnly = v);
                  _loadInventory();
                },
              ),
              const SizedBox(width: 8),
              ChoiceChip(
                label: const Text('All Categories', style: TextStyle(fontSize: 12)),
                selected: _categoryFilter.isEmpty,
                onSelected: (_) {
                  setState(() => _categoryFilter = '');
                  _loadInventory();
                },
              ),
              ...kInventoryCategories.take(6).map((c) => Padding(
                    padding: const EdgeInsets.only(left: 6),
                    child: ChoiceChip(
                      label: Text(c['label']!, style: const TextStyle(fontSize: 12)),
                      selected: _categoryFilter == c['key'],
                      onSelected: (_) {
                        setState(() => _categoryFilter = c['key']!);
                        _loadInventory();
                      },
                    ),
                  )),
            ],
          ),
        ),
        if (_lowStockAlerts.isNotEmpty)
          Container(
            width: double.infinity,
            margin: const EdgeInsets.fromLTRB(12, 4, 12, 4),
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: const Color(0xFFFEF2F2),
              border: Border.all(color: const Color(0xFFFECACA)),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text(
              'Low Stock Alerts: ${_lowStockAlerts.map((e) => '${e['sku']} (${e['available_quantity']} left)').join(' • ')}',
              style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B), fontWeight: FontWeight.w600),
            ),
          ),
        Expanded(
          child: _invLoading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _loadInventory,
                  child: _inventory.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.inventory_2_outlined, message: 'No inventory SKUs found.')])
                      : ListView.builder(
                          padding: const EdgeInsets.fromLTRB(12, 4, 12, 84),
                          itemCount: _inventory.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _inventory.length) {
                              return AdminPaginationFooter(
                                currentPage: _invPage,
                                lastPage: _invLastPage,
                                total: _invTotal,
                                loadingMore: _invLoadingMore,
                                onLoadMore: _loadMoreInventory,
                              );
                            }
                            final item = Map<String, dynamic>.from(_inventory[i] as Map);
                            final isLow = item['is_low_stock'] == true;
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
                                            '${item['sku']} • ${item['item_name']}',
                                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                          ),
                                        ),
                                        AdminStatusBadge(
                                          label: '${item['available_quantity']} ${item['unit'] ?? 'nos'}',
                                          backgroundColor: isLow ? const Color(0xFFFEE2E2) : const Color(0xFFD1FAE5),
                                          textColor: isLow ? const Color(0xFF991B1B) : const Color(0xFF065F46),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Category: ${formatHumanLabel(item['category']?.toString())} • Threshold: ${item['low_stock_threshold']}${item['panel_capacity_wp'] != null ? ' • ${item['panel_capacity_wp']} Wp' : ''}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                    ),
                                    const SizedBox(height: 10),
                                    Row(
                                      children: [
                                        ElevatedButton.icon(
                                          onPressed: () => _openResupplyDialog(item),
                                          icon: const Icon(Icons.add_shopping_cart, size: 16),
                                          label: const Text('Log Resupply'),
                                        ),
                                        const SizedBox(width: 8),
                                        OutlinedButton.icon(
                                          onPressed: () => _openSkuForm(existing: item),
                                          icon: const Icon(Icons.edit, size: 16),
                                          label: const Text('Edit SKU'),
                                        ),
                                      ],
                                    ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                ),
        ),
      ],
    );
  }

  Widget _buildSerialsTab() {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _serialSearchCtrl,
                  decoration: const InputDecoration(
                    hintText: 'Search serial no, project code, consumer, SKU...',
                    prefixIcon: Icon(Icons.qr_code_scanner, size: 20),
                  ),
                  onSubmitted: (_) => _loadSerials(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _loadSerials, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
          child: Row(
            children: [
              ChoiceChip(
                label: const Text('All Types', style: TextStyle(fontSize: 12)),
                selected: _equipTypeFilter.isEmpty,
                onSelected: (_) {
                  setState(() => _equipTypeFilter = '');
                  _loadSerials();
                },
              ),
              ...['solar_panel', 'solar_inverter', 'data_logger', 'acdb_box', 'dcdb_box'].map(
                (t) => Padding(
                  padding: const EdgeInsets.only(left: 6),
                  child: ChoiceChip(
                    label: Text(formatHumanLabel(t), style: const TextStyle(fontSize: 12)),
                    selected: _equipTypeFilter == t,
                    onSelected: (_) {
                      setState(() => _equipTypeFilter = t);
                      _loadSerials();
                    },
                  ),
                ),
              ),
            ],
          ),
        ),
        Expanded(
          child: _serLoading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _loadSerials,
                  child: _serials.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.qr_code_2, message: 'No scanned equipment serials found.')])
                      : ListView.builder(
                          padding: const EdgeInsets.fromLTRB(12, 6, 12, 84),
                          itemCount: _serials.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _serials.length) {
                              return AdminPaginationFooter(
                                currentPage: _serPage,
                                lastPage: _serLastPage,
                                total: _serTotal,
                                loadingMore: _serLoadingMore,
                                onLoadMore: _loadMoreSerials,
                              );
                            }
                            final sr = Map<String, dynamic>.from(_serials[i] as Map);
                            final proj = sr['project'] as Map?;
                            final lead = proj?['lead'] as Map?;
                            final inv = sr['inventory_item'] as Map?;
                            final photoUrl = sr['equipment_photo_r2_url']?.toString();
                            final mapUrl = sr['location_map_url']?.toString();

                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: ListTile(
                                contentPadding: const EdgeInsets.all(12),
                                leading: LazyR2Image(
                                  url: photoUrl,
                                  width: 58,
                                  height: 58,
                                  onTap: photoUrl == null
                                      ? null
                                      : () => showAdminImagePreview(
                                            context,
                                            'Serial ${sr['serial_number']}',
                                            photoUrl,
                                            mapUrl: mapUrl,
                                            subtitle: '${proj?['project_code'] ?? ''} • ${lead?['consumer_name'] ?? ''}',
                                          ),
                                ),
                                title: Text(
                                  '${sr['serial_number'] ?? '-'}',
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontFamily: 'monospace'),
                                ),
                                subtitle: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text('${formatHumanLabel(sr['equipment_type']?.toString())} • Qty ${sr['quantity_used'] ?? 1} • SKU ${inv?['sku'] ?? '-'}', style: const TextStyle(fontSize: 12)),
                                    Text('Project: ${proj?['project_code'] ?? '-'} (${lead?['consumer_name'] ?? '-'})', style: const TextStyle(fontSize: 12)),
                                    Text('Scanned: ${formatDateShort(sr['scanned_at'])} by ${sr['installer']?['name'] ?? '-'}', style: TextStyle(fontSize: 11, color: Colors.grey[600])),
                                  ],
                                ),
                                trailing: mapUrl != null && mapUrl.isNotEmpty
                                    ? IconButton(
                                        icon: const Icon(Icons.location_on_outlined, color: Colors.blue),
                                        onPressed: () => openAdminExternalUrl(context, mapUrl),
                                      )
                                    : null,
                              ),
                            );
                          },
                        ),
                ),
        ),
      ],
    );
  }

  Widget _buildTransactionsTab() {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _txSearchCtrl,
                  decoration: const InputDecoration(
                    hintText: 'Search SKU, invoice, project, remarks...',
                    prefixIcon: Icon(Icons.search, size: 20),
                  ),
                  onSubmitted: (_) => _loadTransactions(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _loadTransactions, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
          child: Row(
            children: [
              ChoiceChip(
                label: const Text('All Types', style: TextStyle(fontSize: 12)),
                selected: _txTypeFilter.isEmpty,
                onSelected: (_) {
                  setState(() => _txTypeFilter = '');
                  _loadTransactions();
                },
              ),
              for (final t in ['resupply_in', 'manager_material_issue', 'manager_material_return', 'installer_out', 'admin_adjustment'])
                Padding(
                  padding: const EdgeInsets.only(left: 6),
                  child: ChoiceChip(
                    label: Text(formatHumanLabel(t), style: const TextStyle(fontSize: 12)),
                    selected: _txTypeFilter == t,
                    onSelected: (_) {
                      setState(() => _txTypeFilter = t);
                      _loadTransactions();
                    },
                  ),
                ),
            ],
          ),
        ),
        Expanded(
          child: _txLoading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _loadTransactions,
                  child: _transactions.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.receipt_long_outlined, message: 'No inventory transactions found.')])
                      : ListView.builder(
                          padding: const EdgeInsets.fromLTRB(12, 6, 12, 84),
                          itemCount: _transactions.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _transactions.length) {
                              return AdminPaginationFooter(
                                currentPage: _txPage,
                                lastPage: _txLastPage,
                                total: _txTotal,
                                loadingMore: _txLoadingMore,
                                onLoadMore: _loadMoreTransactions,
                              );
                            }
                            final tx = Map<String, dynamic>.from(_transactions[i] as Map);
                            final change = (tx['quantity_change'] as num?)?.toInt() ?? 0;
                            final positive = change >= 0;
                            return Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                title: Text(
                                  '${tx['inventory_item']?['sku'] ?? '-'} • ${tx['inventory_item']?['item_name'] ?? ''}',
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                                ),
                                subtitle: Text(
                                  '${formatHumanLabel(tx['transaction_type']?.toString())} • Bal: ${tx['balance_after'] ?? '-'}\n${tx['project']?['project_code'] ?? tx['supplier_invoice_no'] ?? '-'} • ${tx['remarks'] ?? ''}',
                                  style: const TextStyle(fontSize: 12),
                                ),
                                trailing: AdminStatusBadge(
                                  label: '${positive ? '+' : ''}$change',
                                  backgroundColor: positive ? const Color(0xFFD1FAE5) : const Color(0xFFFEF3C7),
                                  textColor: positive ? const Color(0xFF065F46) : const Color(0xFF92400E),
                                ),
                              ),
                            );
                          },
                        ),
                ),
        ),
      ],
    );
  }
}
