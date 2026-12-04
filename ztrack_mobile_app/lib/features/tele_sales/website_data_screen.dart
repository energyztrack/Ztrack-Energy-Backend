import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/network/api_client.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class WebsiteDataScreen extends StatelessWidget {
  final Future<Map<String, dynamic>> Function(Map<String, dynamic> query)? fetchOverride;
  final Future<Map<String, dynamic>> Function(int leadId)? claimOverride;

  const WebsiteDataScreen({
    super.key,
    this.fetchOverride,
    this.claimOverride,
  });

  @override
  Widget build(BuildContext context) {
    return ZtrackScaffold(
      title: 'Data from Website',
      body: WebsiteDataBody(
        fetchOverride: fetchOverride,
        claimOverride: claimOverride,
        onClaimed: (_) {},
      ),
    );
  }
}

class WebsiteDataBody extends StatefulWidget {
  final Future<Map<String, dynamic>> Function(Map<String, dynamic> query)? fetchOverride;
  final Future<Map<String, dynamic>> Function(int leadId)? claimOverride;
  final ValueChanged<Map<String, dynamic>>? onClaimed;
  final VoidCallback? onOpenMyLeads;

  const WebsiteDataBody({
    super.key,
    this.fetchOverride,
    this.claimOverride,
    this.onClaimed,
    this.onOpenMyLeads,
  });

  @override
  State<WebsiteDataBody> createState() => _WebsiteDataBodyState();
}

class _WebsiteDataBodyState extends State<WebsiteDataBody> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();
  final _pincodeCtrl = TextEditingController();

  List<dynamic> _leads = [];
  Map<String, dynamic> _counts = const {'total': 0, 'unclaimed': 0, 'occupied': 0, 'my_claimed': 0};
  String _occupancy = 'all';
  int _page = 1;
  int _lastPage = 1;
  bool _loading = true;
  bool _loadingMore = false;
  int? _claimingLeadId;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    _pincodeCtrl.dispose();
    super.dispose();
  }

  void _showSnack(String msg, {bool isError = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(msg),
          backgroundColor: isError ? Colors.red[700] : Colors.green[700],
        ),
      );
  }

  Map<String, dynamic> _buildQuery(int page) {
    final q = <String, dynamic>{'per_page': 25, 'page': page};
    if (_occupancy != 'all') q['occupancy'] = _occupancy;
    if (_pincodeCtrl.text.trim().isNotEmpty) q['pincode'] = _pincodeCtrl.text.trim();
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    return q;
  }

  Future<void> _load({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      final query = _buildQuery(1);
      final Map<String, dynamic> data;
      if (widget.fetchOverride != null) {
        data = await widget.fetchOverride!(query);
      } else {
        final res = await _api.get('/telesales/website-data', query: query);
        data = _api.unwrapData(res);
      }

      final pag = data['leads'] is Map ? Map<String, dynamic>.from(data['leads'] as Map) : const <String, dynamic>{};
      if (!mounted) return;
      setState(() {
        _counts = Map<String, dynamic>.from(data['counts'] ?? const {'total': 0, 'unclaimed': 0, 'occupied': 0, 'my_claimed': 0});
        _leads = List<dynamic>.from(pag['data'] ?? const []);
        _page = (pag['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag['last_page'] as num?)?.toInt() ?? 1;
      });
    } catch (e) {
      _showSnack(ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage) return;
    setState(() => _loadingMore = true);
    try {
      final next = _page + 1;
      final query = _buildQuery(next);
      final Map<String, dynamic> data;
      if (widget.fetchOverride != null) {
        data = await widget.fetchOverride!(query);
      } else {
        final res = await _api.get('/telesales/website-data', query: query);
        data = _api.unwrapData(res);
      }
      final pag = data['leads'] is Map ? Map<String, dynamic>.from(data['leads'] as Map) : const <String, dynamic>{};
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
      _showSnack(ApiClient.extractErrorMessage(e), isError: true);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _claimLead(Map<String, dynamic> lead) async {
    final leadId = (lead['id'] as num?)?.toInt();
    if (leadId == null || _claimingLeadId == leadId) return;

    setState(() => _claimingLeadId = leadId);
    try {
      final Map<String, dynamic> data;
      if (widget.claimOverride != null) {
        data = await widget.claimOverride!(leadId);
      } else {
        final res = await _api.post('/telesales/website-data/$leadId/claim');
        data = _api.unwrapData(res);
      }

      final claimed = data['lead'] is Map
          ? Map<String, dynamic>.from(data['lead'] as Map)
          : <String, dynamic>{
              ...lead,
              'is_occupied': true,
              'occupancy_status': 'occupied',
              'is_claimed_by_me': true,
            };

      if (!mounted) return;
      setState(() {
        if (_occupancy == 'unclaimed') {
          _leads.removeWhere((item) => item['id'] == leadId);
        } else {
          _leads = _leads.map((item) {
            if (item is Map && item['id'] == leadId) {
              return {...item, ...claimed};
            }
            return item;
          }).toList();
        }
        final unclaimed = (_counts['unclaimed'] as num?)?.toInt() ?? 0;
        final occupied = (_counts['occupied'] as num?)?.toInt() ?? 0;
        final myClaimed = (_counts['my_claimed'] as num?)?.toInt() ?? 0;
        _counts = {
          ..._counts,
          'unclaimed': unclaimed > 0 ? unclaimed - 1 : 0,
          'occupied': occupied + 1,
          'my_claimed': myClaimed + 1,
        };
      });

      widget.onClaimed?.call(claimed);
      _showSnack('Lead claimed and moved to Current / My Leads!');
      if (widget.fetchOverride == null && widget.claimOverride == null) {
        _load(showLoader: false);
      }
    } catch (e) {
      _showSnack(ApiClient.extractErrorMessage(e), isError: true);
      if (widget.fetchOverride == null && widget.claimOverride == null) {
        _load(showLoader: false);
      }
    } finally {
      if (mounted) setState(() => _claimingLeadId = null);
    }
  }

  Future<void> _dialPhone(String phone) async {
    final cleaned = phone.trim();
    if (cleaned.isEmpty) return;
    final uri = Uri(scheme: 'tel', path: cleaned);
    await launchUrl(uri);
  }

  String _formatSubmittedDate(dynamic raw) {
    if (raw == null) return '-';
    final s = raw.toString().replaceFirst('T', ' ').trim();
    return s.length >= 16 ? s.substring(0, 16) : s;
  }

  @override
  Widget build(BuildContext context) {
    final filters = [
      ('all', 'All (${_counts['total'] ?? 0})'),
      ('unclaimed', 'Unclaimed (${_counts['unclaimed'] ?? 0})'),
      ('occupied', 'Occupied (${_counts['occupied'] ?? 0})'),
      ('mine', 'Mine (${_counts['my_claimed'] ?? 0})'),
    ];

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
          child: Row(
            children: [
              Expanded(
                flex: 3,
                child: TextField(
                  controller: _searchCtrl,
                  decoration: const InputDecoration(
                    hintText: 'Search name, phone, remark...',
                    prefixIcon: Icon(Icons.search, size: 19),
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                flex: 2,
                child: TextField(
                  controller: _pincodeCtrl,
                  keyboardType: TextInputType.number,
                  maxLength: 6,
                  decoration: const InputDecoration(
                    hintText: 'Pincode',
                    counterText: '',
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 6),
              IconButton.filled(onPressed: _load, icon: const Icon(Icons.search)),
            ],
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
          child: Row(
            children: [
              ...filters.map((f) {
                return Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: ChoiceChip(
                    label: Text(f.$2, style: const TextStyle(fontSize: 12)),
                    selected: _occupancy == f.$1,
                    onSelected: (_) {
                      setState(() => _occupancy = f.$1);
                      _load();
                    },
                  ),
                );
              }),
              if (widget.onOpenMyLeads != null)
                ActionChip(
                  avatar: const Icon(Icons.headset_mic, size: 15),
                  label: const Text('My Leads', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  onPressed: widget.onOpenMyLeads,
                ),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: () => _load(),
                  child: _leads.isEmpty
                      ? ListView(
                          padding: const EdgeInsets.all(24),
                          children: [
                            const SizedBox(height: 40),
                            Center(
                              child: Text(
                                'No website inquiries in this view.',
                                style: TextStyle(color: Colors.grey[600]),
                              ),
                            ),
                          ],
                        )
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _leads.length + (_page < _lastPage ? 1 : 0),
                          itemBuilder: (_, i) {
                            if (i >= _leads.length) {
                              return Padding(
                                padding: const EdgeInsets.symmetric(vertical: 12),
                                child: Center(
                                  child: OutlinedButton(
                                    onPressed: _loadingMore ? null : _loadMore,
                                    child: Text(_loadingMore ? 'Loading...' : 'Load More Website Leads'),
                                  ),
                                ),
                              );
                            }

                            final l = Map<String, dynamic>.from(_leads[i] as Map);
                            final isOccupied = l['is_occupied'] == true || l['tele_sales_id'] != null;
                            final isClaimedByMe = l['is_claimed_by_me'] == true;
                            final occupantName = (l['occupied_by_name'] ?? l['tele_sales']?['name'] ?? '').toString().trim();
                            final isPost = l['payment_mode'] == 'post_connection';
                            final remark = (l['remark'] ?? '').toString().trim();
                            final isClaiming = _claimingLeadId == l['id'];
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
                                        Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                                          decoration: BoxDecoration(
                                            color: isPost ? Colors.green[50] : Colors.amber[50],
                                            borderRadius: BorderRadius.circular(14),
                                          ),
                                          child: Text(
                                            '${l['capacity_kw']} kW • ${isPost ? 'Post-Conn' : 'Pre-Pay'}',
                                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                                          ),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 6),
                                    Text(
                                      'Phone: ${l['phone'] ?? '-'}  |  PIN: ${l['pincode'] ?? '-'}  |  Submitted: ${_formatSubmittedDate(l['submitted_at'] ?? l['created_at'])}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                    ),
                                    const SizedBox(height: 3),
                                    Text(
                                      'Address: ${l['address'] ?? '-'}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[800]),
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
                                    const SizedBox(height: 10),
                                    Wrap(
                                      spacing: 8,
                                      runSpacing: 8,
                                      crossAxisAlignment: WrapCrossAlignment.center,
                                      children: [
                                        Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                                          decoration: BoxDecoration(
                                            color: !isOccupied
                                                ? const Color(0xFFD1FAE5)
                                                : (isClaimedByMe ? const Color(0xFFE0E7FF) : const Color(0xFFFEF3C7)),
                                            borderRadius: BorderRadius.circular(20),
                                          ),
                                          child: Text(
                                            !isOccupied
                                                ? 'Available'
                                                : 'Occupied by: ${occupantName.isEmpty ? 'Employee' : occupantName}',
                                            style: TextStyle(
                                              fontSize: 11,
                                              fontWeight: FontWeight.bold,
                                              color: !isOccupied
                                                  ? const Color(0xFF065F46)
                                                  : (isClaimedByMe ? const Color(0xFF3730A3) : const Color(0xFF92400E)),
                                            ),
                                          ),
                                        ),
                                        if ((l['phone'] ?? '').toString().isNotEmpty)
                                          OutlinedButton.icon(
                                            onPressed: () => _dialPhone(l['phone'].toString()),
                                            icon: const Icon(Icons.call, size: 15),
                                            label: const Text('Call'),
                                          ),
                                        if (!isOccupied)
                                          ElevatedButton.icon(
                                            onPressed: isClaiming ? null : () => _claimLead(l),
                                            style: ElevatedButton.styleFrom(
                                              backgroundColor: const Color(0xFFF59E0B),
                                              foregroundColor: const Color(0xFF0F172A),
                                            ),
                                            icon: isClaiming
                                                ? const SizedBox(
                                                    width: 14,
                                                    height: 14,
                                                    child: CircularProgressIndicator(strokeWidth: 2),
                                                  )
                                                : const Icon(Icons.lock_open_rounded, size: 16),
                                            label: Text(isClaiming ? 'Claiming...' : 'Select / Claim Lead'),
                                          )
                                        else
                                          ElevatedButton.icon(
                                            onPressed: null,
                                            icon: const Icon(Icons.lock_rounded, size: 16),
                                            label: Text(isClaimedByMe ? 'Claimed by You' : 'Occupied'),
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
