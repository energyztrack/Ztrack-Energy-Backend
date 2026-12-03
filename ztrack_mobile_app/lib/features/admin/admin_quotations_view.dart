import 'package:flutter/material.dart';
import '../../core/network/api_client.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import 'admin_models.dart';

class AdminQuotationsView extends StatefulWidget {
  const AdminQuotationsView({super.key});

  @override
  State<AdminQuotationsView> createState() => _AdminQuotationsViewState();
}

class _AdminQuotationsViewState extends State<AdminQuotationsView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();

  List<dynamic> _quotations = [];
  String _stageFilter = '';
  int _page = 1;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = true;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Map<String, dynamic> _buildQuery(int page) {
    final q = <String, dynamic>{'per_page': 25, 'page': page};
    if (_stageFilter.isNotEmpty) q['generated_stage'] = _stageFilter;
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    return q;
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/admin/quotations', query: _buildQuery(1));
      final data = _api.unwrapData(res);
      final pag = data['quotations'] as Map?;
      if (!mounted) return;
      setState(() {
        _quotations = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag?['total'] as num?)?.toInt() ?? _quotations.length;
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
      final res = await _api.get('/admin/quotations', query: _buildQuery(next));
      final data = _api.unwrapData(res);
      final pag = data['quotations'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _quotations.map((q) => q['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _quotations.add(item);
        }
        _page = (pag?['current_page'] as num?)?.toInt() ?? next;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? _lastPage;
      });
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _downloadOrOpenPdf(Map<String, dynamic> quote) async {
    try {
      final res = await _api.get('/quotations/${quote['id']}');
      final data = _api.unwrapData(res);
      final target = (data['download_url'] ?? data['pdf_r2_url'] ?? quote['pdf_r2_url'])?.toString();
      if (!mounted) return;
      await openAdminMediaUrl(context, target);
    } catch (_) {
      if (mounted) {
        await openAdminMediaUrl(context, quote['pdf_r2_url']?.toString());
      }
    }
  }

  Future<void> _shareViaWhatsapp(Map<String, dynamic> quote) async {
    try {
      final res = await _api.post('/quotations/${quote['id']}/share-whatsapp');
      final data = _api.unwrapData(res);
      final waUrl = data['whatsapp_share_url']?.toString();
      if (mounted) {
        setState(() => quote['shared_via_whatsapp'] = true);
        if (waUrl != null && waUrl.isNotEmpty) {
          await openAdminExternalUrl(context, waUrl);
        } else {
          showAdminSnack(context, 'WhatsApp link not available.', isError: true);
        }
      }
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    }
  }

  Future<void> _deleteQuotation(Map<String, dynamic> quote) async {
    final ok = await confirmAdminAction(
      context,
      title: 'Delete Quotation',
      message: 'Delete quotation ${quote['quote_number']}? This also removes its PDF from storage.',
      confirmLabel: 'Delete',
      destructive: true,
    );
    if (!ok) return;
    try {
      await _api.delete('/admin/quotations/${quote['id']}');
      if (mounted) {
        setState(() => _quotations.removeWhere((q) => q['id'] == quote['id']));
        showAdminSnack(context, 'Quotation deleted.');
      }
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    }
  }

  void _inspectQuotation(Map<String, dynamic> q) {
    final lead = (q['lead'] as Map?) ?? const {};
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('${q['quote_number']} Breakdown'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Consumer: ${lead['consumer_name'] ?? '-'} (${lead['phone'] ?? '-'})'),
            Text('Stage: ${formatHumanLabel(q['generated_stage']?.toString())}'),
            Text('System: ${q['system_type'] ?? '-'} • ${q['quote_for'] ?? '-'} • ${q['state'] ?? '-'}'),
            Text('Capacity: ${q['capacity_kw']} kW (${q['no_of_modules'] ?? '-'} x ${q['panel_capacity_wp'] ?? '-'} Wp)'),
            Text('Inverter: ${q['inverter_capacity'] ?? '-'}'),
            const Divider(),
            Text('Base Amount: Rs. ${q['base_amount'] ?? '-'}'),
            Text('GST: Rs. ${q['gst_amount'] ?? '-'}'),
            Text('Central Subsidy Est: Rs. ${q['central_subsidy_est'] ?? 0}'),
            Text('State Subsidy Est: Rs. ${q['state_subsidy_est'] ?? 0}'),
            const SizedBox(height: 4),
            Text('Net Payable: Rs. ${q['net_payable'] ?? '-'}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Close')),
          ElevatedButton.icon(
            onPressed: () {
              Navigator.pop(ctx);
              _downloadOrOpenPdf(q);
            },
            icon: const Icon(Icons.picture_as_pdf, size: 16),
            label: const Text('Open PDF'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _searchCtrl,
                  decoration: const InputDecoration(
                    hintText: 'Search quote no, consumer, phone...',
                    prefixIcon: Icon(Icons.search, size: 20),
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: _load, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
          child: Row(
            children: [
              for (final opt in const [('', 'All Quotations'), ('tele_sales', 'Tele-Sales Quotes'), ('on_site_executive', 'On-Site Executive Quotes')])
                Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: ChoiceChip(
                    label: Text(opt.$2, style: const TextStyle(fontSize: 12)),
                    selected: _stageFilter == opt.$1,
                    onSelected: (_) {
                      setState(() => _stageFilter = opt.$1);
                      _load();
                    },
                  ),
                ),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _quotations.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.request_quote_outlined, message: 'No quotations found.')])
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _quotations.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _quotations.length) {
                              return AdminPaginationFooter(
                                currentPage: _page,
                                lastPage: _lastPage,
                                total: _total,
                                loadingMore: _loadingMore,
                                onLoadMore: _loadMore,
                              );
                            }
                            final q = Map<String, dynamic>.from(_quotations[i] as Map);
                            final lead = (q['lead'] as Map?) ?? const {};
                            final createdBy = (q['created_by'] as Map?) ?? const {};
                            final isShared = q['shared_via_whatsapp'] == true;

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
                                            '${q['quote_number']} • ${lead['consumer_name'] ?? '-'}',
                                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                          ),
                                        ),
                                        AdminStatusBadge(
                                          label: q['generated_stage'] == 'on_site_executive' ? 'On-Site Exec' : 'Tele-Sales',
                                          backgroundColor: const Color(0xFFFEF3C7),
                                          textColor: const Color(0xFF92400E),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Phone: ${lead['phone'] ?? '-'} • ${q['capacity_kw']} kW (${q['system_type'] ?? '-'}) • Net: Rs. ${q['net_payable'] ?? '-'}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[800], fontWeight: FontWeight.w600),
                                    ),
                                    Text(
                                      'By: ${createdBy['name'] ?? '-'} • ${formatDateShort(q['created_at'])}${isShared ? ' • Shared on WhatsApp' : ''}',
                                      style: TextStyle(fontSize: 11, color: Colors.grey[600]),
                                    ),
                                    const SizedBox(height: 10),
                                    Wrap(
                                      spacing: 8,
                                      runSpacing: 6,
                                      children: [
                                        ElevatedButton.icon(
                                          onPressed: () => _downloadOrOpenPdf(q),
                                          icon: const Icon(Icons.download, size: 15),
                                          label: const Text('View / Download PDF'),
                                        ),
                                        OutlinedButton.icon(
                                          onPressed: () => _shareViaWhatsapp(q),
                                          icon: const Icon(Icons.share, size: 15),
                                          label: const Text('Share WhatsApp'),
                                        ),
                                        OutlinedButton.icon(
                                          onPressed: () => _inspectQuotation(q),
                                          icon: const Icon(Icons.info_outline, size: 15),
                                          label: const Text('Breakdown'),
                                        ),
                                        OutlinedButton.icon(
                                          onPressed: () async {
                                            final qId = (q['id'] as num?)?.toInt();
                                            if (qId == null) return;
                                            final res = await showEditFormSheet(
                                              context,
                                              title: 'Edit Quotation (${q['quote_number'] ?? ''})',
                                              fields: quotationEditFields(q),
                                              onSubmit: (vals) => FormEditApi.updateQuotation(qId, vals),
                                            );
                                            if (res != null) {
                                              _load();
                                            }
                                          },
                                          icon: const Icon(Icons.edit_outlined, size: 15),
                                          label: const Text('Edit Details'),
                                        ),
                                        TextButton.icon(
                                          onPressed: () => _deleteQuotation(q),
                                          icon: const Icon(Icons.delete_outline, size: 16, color: Colors.red),
                                          label: const Text('Delete', style: TextStyle(color: Colors.red)),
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
}
