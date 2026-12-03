import 'package:flutter/material.dart';
import '../../core/network/api_client.dart';
import '../../core/widgets/lazy_r2_image.dart';
import 'admin_models.dart';

class AdminKycVaultView extends StatefulWidget {
  const AdminKycVaultView({super.key});

  @override
  State<AdminKycVaultView> createState() => _AdminKycVaultViewState();
}

class _AdminKycVaultViewState extends State<AdminKycVaultView> {
  final _api = ApiClient.instance;
  final _searchCtrl = TextEditingController();

  List<dynamic> _docs = [];
  String _statusFilter = '';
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
    if (_statusFilter.isNotEmpty) q['verification_status'] = _statusFilter;
    if (_searchCtrl.text.trim().isNotEmpty) q['search'] = _searchCtrl.text.trim();
    return q;
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    try {
      final res = await _api.get('/admin/kyc-vault', query: _buildQuery(1));
      final data = _api.unwrapData(res);
      final pag = data['kyc_documents'] as Map?;
      if (!mounted) return;
      setState(() {
        _docs = List<dynamic>.from(pag?['data'] ?? const []);
        _page = (pag?['current_page'] as num?)?.toInt() ?? 1;
        _lastPage = (pag?['last_page'] as num?)?.toInt() ?? 1;
        _total = (pag?['total'] as num?)?.toInt() ?? _docs.length;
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
      final res = await _api.get('/admin/kyc-vault', query: _buildQuery(next));
      final data = _api.unwrapData(res);
      final pag = data['kyc_documents'] as Map?;
      final incoming = List<dynamic>.from(pag?['data'] ?? const []);
      if (!mounted) return;
      setState(() {
        final ids = _docs.map((d) => d['id']).toSet();
        for (final item in incoming) {
          if (!ids.contains(item['id'])) _docs.add(item);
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

  Future<void> _verifyDoc(Map<String, dynamic> doc, String status) async {
    String? reason;
    if (status == 'rejected') {
      final reasonCtrl = TextEditingController();
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Reject KYC Document'),
          content: TextField(
            controller: reasonCtrl,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'Rejection Reason'),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            ElevatedButton(
              style: ElevatedButton.styleFrom(backgroundColor: Colors.red[700], foregroundColor: Colors.white),
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Reject'),
            ),
          ],
        ),
      );
      if (ok != true) return;
      reason = reasonCtrl.text.trim();
    }

    try {
      await _api.put('/admin/kyc-vault/${doc['id']}/verify', data: {
        'verification_status': status,
        if (reason != null && reason.isNotEmpty) 'rejection_reason': reason,
      });
      if (mounted) showAdminSnack(context, 'KYC marked $status.');
      _load();
    } catch (e) {
      if (mounted) showAdminSnack(context, ApiClient.extractErrorMessage(e), isError: true);
    }
  }

  List<_KycDocEntry> _collectDocEntries(Map<String, dynamic> doc) {
    final project = (doc['project'] as Map?) ?? const {};
    final lead = (doc['lead'] as Map?) ?? const {};
    final artifactLocs = (doc['artifact_locations_json'] as Map?) ?? const {};
    final fallbackMap = doc['location_map_url']?.toString();

    String? mapFor(String key) =>
        (artifactLocs[key] is Map ? artifactLocs[key]['location_map_url']?.toString() : null) ?? fallbackMap;

    final assessmentUrl = (project['site_assessment_form']?['assessment_pdf_r2_url'] ??
            lead['site_assessment_form']?['assessment_pdf_r2_url'])
        ?.toString();
    final discrepancies = List<dynamic>.from(
      project['discrepancies'] ?? lead['discrepancies'] ?? const [],
    );

    final entries = <_KycDocEntry>[
      _KycDocEntry('Aadhaar Front', doc['aadhaar_front_r2_url']?.toString(), isPdf: false, mapUrl: mapFor('aadhaar_front')),
      _KycDocEntry('Aadhaar Back', doc['aadhaar_back_r2_url']?.toString(), isPdf: false, mapUrl: mapFor('aadhaar_back')),
      _KycDocEntry('PAN Front', doc['pan_front_r2_url']?.toString(), isPdf: false, mapUrl: mapFor('pan_front')),
      _KycDocEntry('Cancelled Cheque', doc['cancelled_cheque_image_r2_url']?.toString(), isPdf: false, mapUrl: mapFor('cancelled_cheque_image')),
      _KycDocEntry('Consumer Signature', doc['consumer_signature_image_r2_url']?.toString(), isPdf: false, mapUrl: mapFor('consumer_signature_image')),
      _KycDocEntry('Installation Site', doc['installation_site_image_r2_url']?.toString(), isPdf: false, mapUrl: mapFor('installation_site_image')),
      _KycDocEntry('Electricity Bill PDF', doc['electricity_bill_pdf_r2_url']?.toString(), isPdf: true),
      _KycDocEntry('Site Assessment PDF', assessmentUrl, isPdf: true),
      for (int i = 0; i < discrepancies.length; i++)
        _KycDocEntry(
          discrepancies.length > 1 ? 'Discrepancy PDF ${i + 1}' : 'Mismatch Discrepancy PDF',
          (discrepancies[i] as Map)['discrepancy_pdf_r2_url']?.toString(),
          isPdf: true,
        ),
      _KycDocEntry('Vendor-Customer Agreement PDF', doc['vendor_customer_agreement_pdf_r2_url']?.toString(), isPdf: true),
      _KycDocEntry('Documentator Compiled PDF', doc['documentator_compiled_pdf_r2_url']?.toString(), isPdf: true),
      _KycDocEntry('Notary Document PDF', doc['notary_document_pdf_r2_url']?.toString(), isPdf: true),
    ];

    return entries.where((e) => e.url != null && e.url!.trim().isNotEmpty).toList();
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
                    hintText: 'Search project code, consumer, phone...',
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
              for (final opt in const [('', 'All'), ('pending', 'Pending'), ('verified', 'Verified'), ('rejected', 'Rejected')])
                Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: ChoiceChip(
                    label: Text(opt.$2, style: const TextStyle(fontSize: 12)),
                    selected: _statusFilter == opt.$1,
                    onSelected: (_) {
                      setState(() => _statusFilter = opt.$1);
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
                  child: _docs.isEmpty
                      ? ListView(children: const [AdminEmptyState(icon: Icons.folder_off_outlined, message: 'No KYC records found.')])
                      : ListView.builder(
                          padding: const EdgeInsets.all(12),
                          itemCount: _docs.length + 1,
                          itemBuilder: (_, i) {
                            if (i >= _docs.length) {
                              return AdminPaginationFooter(
                                currentPage: _page,
                                lastPage: _lastPage,
                                total: _total,
                                loadingMore: _loadingMore,
                                onLoadMore: _loadMore,
                              );
                            }
                            final doc = Map<String, dynamic>.from(_docs[i] as Map);
                            final project = (doc['project'] as Map?) ?? const {};
                            final lead = (doc['lead'] as Map?) ?? const {};
                            final status = (doc['verification_status'] ?? 'pending').toString();
                            final entries = _collectDocEntries(doc);
                            final imageEntries = entries.where((e) => !e.isPdf).toList();
                            final pdfEntries = entries.where((e) => e.isPdf).toList();

                            return Card(
                              margin: const EdgeInsets.only(bottom: 12),
                              child: Padding(
                                padding: const EdgeInsets.all(14),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            '${project['project_code'] ?? lead['reference_no'] ?? '-'} • ${lead['consumer_name'] ?? '-'}',
                                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                          ),
                                        ),
                                        AdminStatusBadge.stage(status),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Phone: ${lead['phone'] ?? '-'} • PIN ${lead['pincode'] ?? '-'} • Uploaded by: ${doc['uploaded_by']?['name'] ?? '-'}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                                    ),
                                    if (doc['rejection_reason'] != null && doc['rejection_reason'].toString().isNotEmpty)
                                      Padding(
                                        padding: const EdgeInsets.only(top: 4),
                                        child: Text(
                                          'Rejection Reason: ${doc['rejection_reason']}',
                                          style: const TextStyle(fontSize: 12, color: Colors.red, fontWeight: FontWeight.w600),
                                        ),
                                      ),
                                    if (imageEntries.isNotEmpty) ...[
                                      const SizedBox(height: 10),
                                      SizedBox(
                                        height: 92,
                                        child: ListView.separated(
                                          scrollDirection: Axis.horizontal,
                                          itemCount: imageEntries.length,
                                          separatorBuilder: (_, __) => const SizedBox(width: 8),
                                          itemBuilder: (_, idx) {
                                            final img = imageEntries[idx];
                                            return InkWell(
                                              onTap: () => showAdminImagePreview(context, img.label, img.url, mapUrl: img.mapUrl),
                                              child: SizedBox(
                                                width: 78,
                                                child: Column(
                                                  children: [
                                                    LazyR2Image(url: img.url, width: 76, height: 64),
                                                    const SizedBox(height: 4),
                                                    Text(img.label, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w600), maxLines: 1, overflow: TextOverflow.ellipsis),
                                                  ],
                                                ),
                                              ),
                                            );
                                          },
                                        ),
                                      ),
                                    ],
                                    if (pdfEntries.isNotEmpty) ...[
                                      const SizedBox(height: 8),
                                      Wrap(
                                        spacing: 6,
                                        runSpacing: 6,
                                        children: pdfEntries.map((pdf) {
                                          return ActionChip(
                                            avatar: const Icon(Icons.picture_as_pdf, size: 15, color: Colors.redAccent),
                                            label: Text(pdf.label, style: const TextStyle(fontSize: 11)),
                                            onPressed: () => openAdminMediaUrl(context, pdf.url),
                                          );
                                        }).toList(),
                                      ),
                                    ],
                                    const SizedBox(height: 10),
                                    Wrap(
                                      spacing: 8,
                                      runSpacing: 6,
                                      children: [
                                        ElevatedButton.icon(
                                          style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF065F46), foregroundColor: Colors.white),
                                          onPressed: () => _verifyDoc(doc, 'verified'),
                                          icon: const Icon(Icons.verified, size: 16),
                                          label: const Text('Verify KYC'),
                                        ),
                                        OutlinedButton.icon(
                                          style: OutlinedButton.styleFrom(foregroundColor: Colors.red[700]),
                                          onPressed: () => _verifyDoc(doc, 'rejected'),
                                          icon: const Icon(Icons.cancel_outlined, size: 16),
                                          label: const Text('Reject'),
                                        ),
                                        if (doc['location_map_url'] != null && doc['location_map_url'].toString().isNotEmpty)
                                          TextButton.icon(
                                            onPressed: () => openAdminExternalUrl(context, doc['location_map_url']?.toString()),
                                            icon: const Icon(Icons.location_on_outlined, size: 16),
                                            label: const Text('Location'),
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

class _KycDocEntry {
  final String label;
  final String? url;
  final bool isPdf;
  final String? mapUrl;

  const _KycDocEntry(this.label, this.url, {required this.isPdf, this.mapUrl});
}
