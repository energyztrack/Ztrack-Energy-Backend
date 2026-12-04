import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/network/api_client.dart';
import 'admin_models.dart';

class AdminWebsiteDataView extends StatefulWidget {
  final Future<Map<String, dynamic>> Function(Map<String, dynamic> query)? fetchOverride;
  final Future<void> Function(Map<String, dynamic> query, String format)? exportOverride;

  const AdminWebsiteDataView({
    super.key,
    this.fetchOverride,
    this.exportOverride,
  });

  @override
  State<AdminWebsiteDataView> createState() => _AdminWebsiteDataViewState();
}

class _AdminWebsiteDataViewState extends State<AdminWebsiteDataView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();
  final _pincodeCtrl = TextEditingController();
  final _fromCtrl = TextEditingController();
  final _toCtrl = TextEditingController();

  List<dynamic> _leads = [];
  List<dynamic> _agents = [];
  Map<String, dynamic> _counts = const {'total': 0, 'unclaimed': 0, 'occupied': 0, 'showing_total': 0};
  String _occupancy = 'all';
  String _selectedAgentId = '';
  String _dateFrom = '';
  String _dateTo = '';
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;
  bool _exporting = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    _pincodeCtrl.dispose();
    _fromCtrl.dispose();
    _toCtrl.dispose();
    super.dispose();
  }

  Map<String, dynamic> _buildFilterQuery() {
    final q = <String, dynamic>{};
    if (_occupancy != 'all') q['occupancy'] = _occupancy;
    if (_selectedAgentId.isNotEmpty) q['tele_sales_id'] = _selectedAgentId;
    if (_dateFrom.isNotEmpty) q['date_from'] = _dateFrom;
    if (_dateTo.isNotEmpty) q['date_to'] = _dateTo;
    if (_pincodeCtrl.text.trim().isNotEmpty) q['pincode'] = _pincodeCtrl.text.trim();
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    if (_fromCtrl.text.trim().isNotEmpty) q['from'] = _fromCtrl.text.trim();
    if (_toCtrl.text.trim().isNotEmpty) q['to'] = _toCtrl.text.trim();
    return q;
  }

  bool _validateRange() {
    final fromRaw = _fromCtrl.text.trim();
    final toRaw = _toCtrl.text.trim();
    if (fromRaw.isEmpty && toRaw.isEmpty) return true;
    final fromNum = fromRaw.isEmpty ? 1 : int.tryParse(fromRaw);
    final toNum = toRaw.isEmpty ? ((fromNum ?? 1) + 9) : int.tryParse(toRaw);
    if (fromNum == null || fromNum < 1 || toNum == null || toNum < fromNum) {
      showAdminSnack(context, 'Enter a valid serial range (From >= 1 and To >= From).', isError: true);
      return false;
    }
    return true;
  }

  Future<void> _load() async {
    if (!_validateRange()) return;
    if (mounted) setState(() => _loading = true);
    try {
      final query = <String, dynamic>{..._buildFilterQuery(), 'per_page': 25, 'page': 1};
      final Map<String, dynamic> data;
      if (widget.fetchOverride != null) {
        data = await widget.fetchOverride!(query);
      } else {
        final res = await _api.get('/admin/website-data', query: query);
        data = _api.unwrapData(res);
      }

      final pag = data['website_leads'] is Map
          ? Map<String, dynamic>.from(data['website_leads'] as Map)
          : const <String, dynamic>{};

      if (!mounted) return;
      setState(() {
        _counts = Map<String, dynamic>.from(data['counts'] ?? const {'total': 0, 'unclaimed': 0, 'occupied': 0, 'showing_total': 0});
        _agents = List<dynamic>.from(data['tele_sales_agents'] ?? const []);
        _leads = List<dynamic>.from(pag['data'] ?? const []);
        _page = (pag['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag['total'] as num?)?.toInt() ?? _leads.length;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage) return;
    setState(() => _loadingMore = true);
    try {
      final next = _page + 1;
      final query = <String, dynamic>{..._buildFilterQuery(), 'per_page': 25, 'page': next};
      final Map<String, dynamic> data;
      if (widget.fetchOverride != null) {
        data = await widget.fetchOverride!(query);
      } else {
        final res = await _api.get('/admin/website-data', query: query);
        data = _api.unwrapData(res);
      }
      final pag = data['website_leads'] is Map
          ? Map<String, dynamic>.from(data['website_leads'] as Map)
          : const <String, dynamic>{};
      final incoming = List<dynamic>.from(pag['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _leads.map((e) => e['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _leads.add(item);
        }
        _page = (pag['current_page'] as num?)?.toInt() ?? next;
        _lastPage = (pag['last_page'] as num?)?.toInt() ?? _lastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _pickDate({required bool isFrom}) async {
    final current = isFrom ? _dateFrom : _dateTo;
    final initial = DateTime.tryParse(current) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2024),
      lastDate: DateTime.now().add(const Duration(days: 30)),
    );
    if (picked == null) return;
    final formatted = picked.toIso8601String().substring(0, 10);
    setState(() {
      if (isFrom) {
        _dateFrom = formatted;
      } else {
        _dateTo = formatted;
      }
    });
    _load();
  }

  void _resetFilters() {
    _searchCtrl.clear();
    _pincodeCtrl.clear();
    _fromCtrl.clear();
    _toCtrl.clear();
    setState(() {
      _occupancy = 'all';
      _selectedAgentId = '';
      _dateFrom = '';
      _dateTo = '';
    });
    _load();
  }

  Future<void> _exportFile(String format) async {
    if (_exporting || !_validateRange()) return;
    setState(() => _exporting = true);
    try {
      final query = <String, dynamic>{..._buildFilterQuery(), 'format': format};
      if (widget.exportOverride != null) {
        await widget.exportOverride!(query, format);
        if (mounted) showAdminSnack(context, 'Website data export ($format) started.');
        return;
      }

      final urlRes = await _api.get('/admin/website-data/export-url', query: query);
      final urlData = _api.unwrapData(urlRes);
      final rawUrl = urlData['export_url']?.toString();
      final resolved = ApiClient.resolveMediaUrl(rawUrl);

      if (resolved != null && resolved.isNotEmpty) {
        final uri = Uri.tryParse(resolved);
        if (uri != null && await launchUrl(uri, mode: LaunchMode.externalApplication)) {
          if (mounted) showAdminSnack(context, 'Downloading ${format.toUpperCase()} export...');
          return;
        }
      }

      // Fallback: download via authenticated Dio bytes into app documents directory
      final token = await _api.getToken();
      final rootUrl = _api.baseUrl;
      final dio = Dio(BaseOptions(
        baseUrl: rootUrl,
        headers: {
          if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
          'Accept': '*/*',
        },
        responseType: ResponseType.bytes,
      ));
      final resp = await dio.get<List<int>>('/admin/website-data/export', queryParameters: query);
      final dir = await getApplicationDocumentsDirectory();
      final ext = format == 'csv' ? 'csv' : 'xlsx';
      final file = File('${dir.path}${Platform.pathSeparator}ztrack_website_data_${DateTime.now().millisecondsSinceEpoch}.$ext');
      await file.writeAsBytes(resp.data ?? const <int>[]);
      if (mounted) showAdminSnack(context, 'Saved export to ${file.path}');
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _exporting = false);
    }
  }

  String _formatDateTime(dynamic raw) {
    if (raw == null) return '-';
    final s = raw.toString().replaceFirst('T', ' ').trim();
    return s.length >= 16 ? s.substring(0, 16) : s;
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        // Top Export Bar + Summary
        Container(
          width: double.infinity,
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 8),
          color: Colors.white,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 8,
                runSpacing: 6,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  AdminStatusBadge(
                    label: 'Total: ${_counts['total'] ?? 0}',
                    backgroundColor: const Color(0xFFE2E8F0),
                    textColor: const Color(0xFF0F172A),
                  ),
                  AdminStatusBadge(
                    label: 'Unclaimed: ${_counts['unclaimed'] ?? 0}',
                    backgroundColor: const Color(0xFFD1FAE5),
                    textColor: const Color(0xFF065F46),
                  ),
                  AdminStatusBadge(
                    label: 'Occupied: ${_counts['occupied'] ?? 0}',
                    backgroundColor: const Color(0xFFFEF3C7),
                    textColor: const Color(0xFF92400E),
                  ),
                  AdminStatusBadge(
                    label: 'Showing: ${_counts['showing_total'] ?? _total}',
                    backgroundColor: const Color(0xFFE0E7FF),
                    textColor: const Color(0xFF3730A3),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: ElevatedButton.icon(
                      onPressed: _exporting ? null : () => _exportFile('xlsx'),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF059669),
                        foregroundColor: Colors.white,
                      ),
                      icon: _exporting
                          ? const SizedBox(
                              width: 15,
                              height: 15,
                              child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                            )
                          : const Icon(Icons.table_view_rounded, size: 17),
                      label: Text(_exporting ? 'Exporting...' : 'Download Excel (.xlsx)'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  OutlinedButton.icon(
                    onPressed: _exporting ? null : () => _exportFile('csv'),
                    icon: const Icon(Icons.download, size: 16),
                    label: const Text('CSV'),
                  ),
                ],
              ),
            ],
          ),
        ),

        // Filters & Row Range Panel
        ExpansionTile(
          initiallyExpanded: false,
          tilePadding: const EdgeInsets.symmetric(horizontal: 14),
          title: const Text(
            'Filters & Serial Range (1 to 10)',
            style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
          ),
          subtitle: Text(
            'Status: ${formatHumanLabel(_occupancy)}${_fromCtrl.text.trim().isNotEmpty || _toCtrl.text.trim().isNotEmpty ? ' • Rows ${_fromCtrl.text.trim().isEmpty ? '1' : _fromCtrl.text.trim()}–${_toCtrl.text.trim().isEmpty ? '...' : _toCtrl.text.trim()}' : ''}',
            style: TextStyle(fontSize: 11, color: Colors.grey[600]),
          ),
          childrenPadding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
          children: [
            Wrap(
              spacing: 6,
              children: [
                for (final opt in const [('all', 'All'), ('unclaimed', 'Unclaimed'), ('occupied', 'Occupied')])
                  ChoiceChip(
                    label: Text(opt.$2, style: const TextStyle(fontSize: 12)),
                    selected: _occupancy == opt.$1,
                    onSelected: (_) {
                      setState(() => _occupancy = opt.$1);
                      _load();
                    },
                  ),
              ],
            ),
            const SizedBox(height: 8),
            DropdownButtonFormField<String>(
              key: ValueKey('agent_${_agents.length}_$_selectedAgentId'),
              initialValue: _agents.any((a) => (a as Map)['id'].toString() == _selectedAgentId)
                  ? _selectedAgentId
                  : '',
              decoration: const InputDecoration(labelText: 'Tele-Sales Employee'),
              items: [
                const DropdownMenuItem(value: '', child: Text('All Tele-Sales Agents')),
                ..._agents.map((a) {
                  final am = a as Map;
                  return DropdownMenuItem(
                    value: am['id'].toString(),
                    child: Text('${am['name']} (${am['custom_id'] ?? ''})'),
                  );
                }),
              ],
              onChanged: (val) {
                setState(() => _selectedAgentId = val ?? '');
                _load();
              },
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _pickDate(isFrom: true),
                    icon: const Icon(Icons.calendar_today, size: 14),
                    label: Text(_dateFrom.isEmpty ? 'From Date' : _dateFrom, style: const TextStyle(fontSize: 12)),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _pickDate(isFrom: false),
                    icon: const Icon(Icons.calendar_today, size: 14),
                    label: Text(_dateTo.isEmpty ? 'To Date' : _dateTo, style: const TextStyle(fontSize: 12)),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  flex: 2,
                  child: TextField(
                    controller: _searchCtrl,
                    decoration: const InputDecoration(hintText: 'Search name, phone, remark...'),
                    onSubmitted: (_) => _load(),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: TextField(
                    controller: _pincodeCtrl,
                    keyboardType: TextInputType.number,
                    maxLength: 6,
                    decoration: const InputDecoration(hintText: 'Pincode', counterText: ''),
                    onSubmitted: (_) => _load(),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _fromCtrl,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(labelText: 'Row From #', hintText: '1'),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: TextField(
                    controller: _toCtrl,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(labelText: 'Row To #', hintText: '10'),
                  ),
                ),
                const SizedBox(width: 8),
                ActionChip(
                  label: const Text('1–10', style: TextStyle(fontWeight: FontWeight.bold)),
                  onPressed: () {
                    _fromCtrl.text = '1';
                    _toCtrl.text = '10';
                    _load();
                  },
                ),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: ElevatedButton(
                    onPressed: _load,
                    child: const Text('Apply Filters & Range'),
                  ),
                ),
                const SizedBox(width: 8),
                OutlinedButton(
                  onPressed: _resetFilters,
                  child: const Text('Reset'),
                ),
              ],
            ),
          ],
        ),

        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _leads.isEmpty
                      ? ListView(
                          children: const [
                            AdminEmptyState(
                              icon: Icons.web_asset_off_rounded,
                              message: 'No website form data matches these filters.',
                            ),
                          ],
                        )
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _leads.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _leads.length) {
                              return AdminPaginationFooter(
                                currentPage: _page,
                                lastPage: _lastPage,
                                total: _total,
                                loadingMore: _loadingMore,
                                onLoadMore: _loadMore,
                              );
                            }

                            final l = Map<String, dynamic>.from(_leads[i] as Map);
                            final occupant = (l['occupied_by_name'] ?? l['tele_sales']?['name'] ?? '').toString().trim();
                            final isOccupied = occupant.isNotEmpty || l['tele_sales_id'] != null;
                            final isPost = l['payment_mode'] == 'post_connection';
                            final remark = (l['remark'] ?? '').toString().trim();
                            final serialNo = l['serial_no'] ?? (i + 1);

                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: Padding(
                                padding: const EdgeInsets.all(14),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                          decoration: BoxDecoration(
                                            color: const Color(0xFF0F172A),
                                            borderRadius: BorderRadius.circular(8),
                                          ),
                                          child: Text(
                                            '#$serialNo',
                                            style: const TextStyle(color: Color(0xFFFCD34D), fontSize: 11, fontWeight: FontWeight.bold),
                                          ),
                                        ),
                                        const SizedBox(width: 8),
                                        Expanded(
                                          child: Text(
                                            '${l['reference_no'] ?? ''} • ${l['consumer_name'] ?? ''}',
                                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                          ),
                                        ),
                                        AdminStatusBadge.stage(l['current_stage']?.toString()),
                                      ],
                                    ),
                                    const SizedBox(height: 6),
                                    Text(
                                      'Phone: ${l['phone'] ?? '-'} • PIN ${l['pincode'] ?? '-'} • ${l['capacity_kw'] ?? '-'} kW (${isPost ? 'Post-Conn' : 'Pre-Pay'})',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                    ),
                                    const SizedBox(height: 2),
                                    Text(
                                      'Address: ${l['address'] ?? '-'}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[800]),
                                    ),
                                    Text(
                                      'Submitted: ${_formatDateTime(l['submitted_at'] ?? l['created_at'])}',
                                      style: TextStyle(fontSize: 11, color: Colors.grey[600]),
                                    ),
                                    if (remark.isNotEmpty) ...[
                                      const SizedBox(height: 6),
                                      Container(
                                        width: double.infinity,
                                        padding: const EdgeInsets.all(8),
                                        decoration: BoxDecoration(
                                          color: const Color(0xFFFFFBEB),
                                          borderRadius: BorderRadius.circular(10),
                                          border: Border.all(color: const Color(0xFFFDE68A)),
                                        ),
                                        child: Text(
                                          'Remark: $remark',
                                          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF92400E)),
                                        ),
                                      ),
                                    ],
                                    const SizedBox(height: 8),
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                                      decoration: BoxDecoration(
                                        color: isOccupied ? const Color(0xFFFEF3C7) : const Color(0xFFD1FAE5),
                                        borderRadius: BorderRadius.circular(20),
                                      ),
                                      child: Text(
                                        isOccupied
                                            ? 'Occupied / Called By: ${occupant.isEmpty ? 'Assigned' : occupant}'
                                            : 'Occupied / Called By: Unassigned',
                                        style: TextStyle(
                                          fontSize: 11,
                                          fontWeight: FontWeight.bold,
                                          color: isOccupied ? const Color(0xFF92400E) : const Color(0xFF065F46),
                                        ),
                                      ),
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
}
