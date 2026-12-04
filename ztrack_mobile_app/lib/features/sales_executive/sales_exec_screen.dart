import 'dart:convert';
import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:signature/signature.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/network/api_client.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';
import '../../core/utils/gps_prefetcher.dart';
import '../../core/utils/image_compressor.dart';
import '../../core/widgets/form_edit_dialogs.dart';
import '../../core/widgets/lazy_r2_image.dart';
import '../../core/widgets/supervisor_assign_control.dart';
import '../../core/widgets/ztrack_scaffold.dart';

class SalesExecScreen extends StatefulWidget {
  final int initialTabIndex;
  final Future<Map<String, dynamic>> Function()? fetchOverride;
  final Future<Map<String, dynamic>> Function(
    int leadId,
    String callbackDate,
    String reason,
    String remarks,
  )? postponeOverride;
  final Future<Map<String, dynamic>> Function(
    int leadId,
    Map<String, dynamic> payload,
  )? quoteSubmitOverride;

  const SalesExecScreen({
    super.key,
    this.initialTabIndex = 0,
    this.fetchOverride,
    this.postponeOverride,
    this.quoteSubmitOverride,
  });

  @override
  State<SalesExecScreen> createState() => _SalesExecScreenState();
}

class _SalesExecScreenState extends State<SalesExecScreen> with SingleTickerProviderStateMixin {
  final _api = ApiClient.instance;
  final _picker = ImagePicker();
  final _gps = GpsPrefetcher();
  late final TabController _tabController;
  List<dynamic> _groupedVisits = [];
  List<dynamic> _followUpLeads = [];
  final Set<int> _uploadingSelfieLeadIds = <int>{};
  int _assignedCount = 0;
  int _assignedPage = 1;
  int _assignedLastPage = 1;
  int _followUpPage = 1;
  int _followUpLastPage = 1;
  bool _loadingMoreAssigned = false;
  bool _loadingMoreFollowUp = false;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(
      length: 2,
      vsync: this,
      initialIndex: widget.initialTabIndex.clamp(0, 1),
    );
    _gps.prefetch();
    _fetchVisits();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  void _showMsg(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _openExternalUrl(String? rawUrl) async {
    final resolved = ApiClient.resolveMediaUrl(rawUrl);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  int _computeGroupedCount(List<dynamic> groups) {
    int total = 0;
    for (final g in groups) {
      if (g is Map) {
        total += (g['visits'] as List?)?.length ?? 0;
      }
    }
    return total;
  }

  Future<void> _fetchVisits({bool showLoader = true}) async {
    if (showLoader && mounted) setState(() => _loading = true);
    try {
      if (widget.fetchOverride != null) {
        final data = await widget.fetchOverride!();
        if (!mounted) return;
        final grouped = List<dynamic>.from(data['grouped_by_pincode'] ?? []);
        setState(() {
          _groupedVisits = grouped;
          _followUpLeads = List<dynamic>.from(data['follow_up'] ?? []);
          _assignedCount = _computeGroupedCount(grouped);
        });
        return;
      }

      final results = await Future.wait([
        _api.get('/executive/visits', query: {'tab': 'assigned', 'per_page': 25, 'page': 1}),
        _api.get('/executive/visits', query: {'tab': 'follow_up', 'per_page': 25, 'page': 1}),
      ]);
      final assignedData = _api.unwrapData(results[0]);
      final followUpData = _api.unwrapData(results[1]);
      final grouped = List<dynamic>.from(assignedData['grouped_by_pincode'] ?? []);
      final assignedPag = assignedData['pagination'] as Map?;
      final followPag = followUpData['pagination'] as Map?;
      if (!mounted) return;
      setState(() {
        _groupedVisits = grouped;
        _followUpLeads = List<dynamic>.from(followUpData['visits'] ?? []);
        _assignedCount = (assignedData['total_visits'] as int?) ?? _computeGroupedCount(grouped);
        _assignedPage = (assignedPag?['current_page'] as num?)?.toInt() ?? 1;
        _assignedLastPage = (assignedPag?['last_page'] as num?)?.toInt() ?? 1;
        _followUpPage = (followPag?['current_page'] as num?)?.toInt() ?? 1;
        _followUpLastPage = (followPag?['last_page'] as num?)?.toInt() ?? 1;
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMoreAssigned() async {
    if (_loadingMoreAssigned || _assignedPage >= _assignedLastPage || widget.fetchOverride != null) return;
    setState(() => _loadingMoreAssigned = true);
    try {
      final nextPage = _assignedPage + 1;
      final res = await _api.get('/executive/visits', query: {'tab': 'assigned', 'per_page': 25, 'page': nextPage});
      final data = _api.unwrapData(res);
      final incoming = List<dynamic>.from(data['grouped_by_pincode'] ?? []);
      final pag = data['pagination'] as Map?;
      if (!mounted) return;
      setState(() {
        final merged = _groupedVisits.map((g) => Map<String, dynamic>.from(g as Map)).toList();
        for (final rawGroup in incoming) {
          final group = Map<String, dynamic>.from(rawGroup as Map);
          final pin = group['pincode']?.toString();
          final existingIdx = merged.indexWhere((m) => m['pincode']?.toString() == pin);
          if (existingIdx >= 0) {
            final existingVisits = List<dynamic>.from(merged[existingIdx]['visits'] ?? []);
            final existingIds = existingVisits.map((v) => v['id']).toSet();
            for (final v in (group['visits'] as List? ?? [])) {
              if (!existingIds.contains(v['id'])) {
                existingVisits.add(v);
              }
            }
            merged[existingIdx]['visits'] = existingVisits;
            merged[existingIdx]['count'] = existingVisits.length;
          } else {
            merged.add(group);
          }
        }
        _groupedVisits = merged;
        _assignedPage = (pag?['current_page'] as num?)?.toInt() ?? nextPage;
        _assignedLastPage = (pag?['last_page'] as num?)?.toInt() ?? _assignedLastPage;
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loadingMoreAssigned = false);
    }
  }

  Future<void> _loadMoreFollowUps() async {
    if (_loadingMoreFollowUp || _followUpPage >= _followUpLastPage || widget.fetchOverride != null) return;
    setState(() => _loadingMoreFollowUp = true);
    try {
      final nextPage = _followUpPage + 1;
      final res = await _api.get('/executive/visits', query: {'tab': 'follow_up', 'per_page': 25, 'page': nextPage});
      final data = _api.unwrapData(res);
      final incoming = List<dynamic>.from(data['visits'] ?? []);
      final pag = data['pagination'] as Map?;
      if (!mounted) return;
      setState(() {
        final existingIds = _followUpLeads.map((x) => x['id']).toSet();
        for (final item in incoming) {
          if (!existingIds.contains(item['id'])) {
            _followUpLeads.add(item);
          }
        }
        _followUpPage = (pag?['current_page'] as num?)?.toInt() ?? nextPage;
        _followUpLastPage = (pag?['last_page'] as num?)?.toInt() ?? _followUpLastPage;
      });
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted) setState(() => _loadingMoreFollowUp = false);
    }
  }

  Future<void> _openRawExternalUrl(String? rawUrl) async {
    final normalized = ApiClient.resolveExternalUrl(rawUrl);
    if (normalized == null) return;
    final uri = Uri.tryParse(normalized);
    if (uri != null) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  Future<void> _uploadSiteSelfie(Map<String, dynamic> lead) async {
    final leadId = (lead['id'] as num).toInt();
    if (_uploadingSelfieLeadIds.contains(leadId)) return;

    final picked = await _picker.pickImage(
      source: ImageSource.camera,
      imageQuality: 85,
      preferredCameraDevice: CameraDevice.front,
    );
    if (picked == null || !mounted) return;
    final captureTime = DateTime.now();

    setState(() => _uploadingSelfieLeadIds.add(leadId));
    try {
      final prep = await Future.wait<dynamic>([
        ImageCompressor.compressForUpload(
          File(picked.path),
          maxWidth: 1280,
          maxHeight: 1280,
          quality: 75,
        ),
        _gps.acquireFast(),
      ]);
      final compressedSelfie = prep[0] as File;
      final pos = prep[1] as Position;

      final res = await _api.postMultipart(
        '/executive/visits/$leadId/validate-selfie',
        fields: {
          'latitude': pos.latitude.toString(),
          'longitude': pos.longitude.toString(),
          'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
          'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
        },
        files: {'selfie': compressedSelfie},
      );
      if (res.statusCode != 200 && res.statusCode != 201) {
        throw Exception('Unable to upload selfie. Please try again.');
      }
      final data = _api.unwrapData(res);
      if (mounted) {
        setState(() {
          _uploadingSelfieLeadIds.remove(leadId);
          lead['has_valid_site_selfie'] = true;
          if (data['executive_selfie_r2_url'] != null) {
            lead['executive_selfie_r2_url'] = data['executive_selfie_r2_url'];
          }
          if (data['location_map_url'] != null) {
            lead['location_map_url'] = data['location_map_url'];
            lead['executive_selfie_map_url'] = data['location_map_url'];
          }
        });
      }

      _showMsg('GPS site selfie uploaded to R2!');
      _fetchVisits(showLoader: false);
    } catch (e) {
      _showMsg(ApiClient.extractErrorMessage(e));
    } finally {
      if (mounted && _uploadingSelfieLeadIds.contains(leadId)) {
        setState(() => _uploadingSelfieLeadIds.remove(leadId));
      }
    }
  }

  Future<void> _onSiteQuote(Map<String, dynamic> lead) async {
    await showOnSiteQuoteDialog(
      context,
      lead: lead,
      quoteSubmitOverride: widget.quoteSubmitOverride,
      onQuoteGenerated: (data) {
        if (mounted && data['quotation'] is Map) {
          setState(() {
            final q = Map<String, dynamic>.from(data['quotation'] as Map);
            q['download_url'] ??= data['download_url'];
            q['whatsapp_share_url'] ??= data['whatsapp_share_url'];
            final existing = List<dynamic>.from(lead['quotations'] ?? const []);
            existing.insert(0, q);
            lead['quotations'] = existing;
          });
        }
        if (widget.fetchOverride == null) {
          _fetchVisits(showLoader: false);
        }
      },
    );
  }

  Future<void> _postponeFollowUp(Map<String, dynamic> lead) async {
    final remarksCtrl = TextEditingController();
    String reason = 'need_time';
    String callbackDate = DateTime.now().add(const Duration(days: 2)).toIso8601String().substring(0, 10);

    await showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Postpone to Tele-Sales Follow-Up'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              InkWell(
                onTap: () async {
                  final picked = await showDatePicker(
                    context: ctx,
                    initialDate: DateTime.tryParse(callbackDate) ?? DateTime.now().add(const Duration(days: 2)),
                    firstDate: DateTime.now(),
                    lastDate: DateTime.now().add(const Duration(days: 365)),
                  );
                  if (picked != null) {
                    setS(() => callbackDate = picked.toIso8601String().substring(0, 10));
                  }
                },
                child: InputDecorator(
                  decoration: const InputDecoration(
                    labelText: 'Callback Date',
                    suffixIcon: Icon(Icons.calendar_today, size: 18),
                  ),
                  child: Text(callbackDate),
                ),
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<String>(
                initialValue: reason,
                items: const [
                  DropdownMenuItem(value: 'need_time', child: Text('Need Time')),
                  DropdownMenuItem(value: 'price_concern', child: Text('Price Concern')),
                  DropdownMenuItem(value: 'not_reachable', child: Text('Not Reachable')),
                  DropdownMenuItem(value: 'site_issue', child: Text('Site Issue')),
                  DropdownMenuItem(value: 'other', child: Text('Other')),
                ],
                onChanged: (v) => setS(() => reason = v!),
                decoration: const InputDecoration(labelText: 'Reason'),
              ),
              const SizedBox(height: 10),
              TextField(controller: remarksCtrl, maxLines: 3, decoration: const InputDecoration(labelText: 'Remarks')),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                Navigator.pop(ctx);
                final remarks = remarksCtrl.text.trim().isEmpty ? 'Follow up requested' : remarksCtrl.text.trim();
                try {
                  Map<String, dynamic> data;
                  if (widget.postponeOverride != null) {
                    data = await widget.postponeOverride!(
                      lead['id'] as int,
                      callbackDate,
                      reason,
                      remarks,
                    );
                  } else {
                    final res = await _api.post('/executive/visits/${lead['id']}/follow-up', data: {
                      'callback_date': callbackDate,
                      'reason': reason,
                      'remarks': remarks,
                    });
                    data = _api.unwrapData(res);
                  }

                  final updatedLead = data['lead'] is Map
                      ? Map<String, dynamic>.from(data['lead'] as Map)
                      : {
                          ...lead,
                          'current_stage': 'follow_up',
                          'next_follow_up_at': '$callbackDate 10:00:00',
                          'follow_up_remarks': remarks,
                        };

                  if (!mounted) return;
                  setState(() {
                    final nextGroups = <dynamic>[];
                    for (final rawGroup in _groupedVisits) {
                      final group = Map<String, dynamic>.from(rawGroup as Map);
                      final visits = List<dynamic>.from(group['visits'] ?? [])
                        ..removeWhere((x) => x['id'] == lead['id']);
                      if (visits.isNotEmpty) {
                        group['visits'] = visits;
                        group['count'] = visits.length;
                        nextGroups.add(group);
                      }
                    }
                    _groupedVisits = nextGroups;
                    _assignedCount = _computeGroupedCount(nextGroups);
                    _followUpLeads.removeWhere((x) => x['id'] == lead['id']);
                    _followUpLeads.insert(0, updatedLead);
                  });

                  _showMsg('Lead reverted to Tele-Sales & moved to Follow-Ups');
                  if (widget.fetchOverride == null) {
                    _fetchVisits(showLoader: false);
                  }
                } catch (e) {
                  _showMsg(ApiClient.extractErrorMessage(e));
                }
              },
              child: const Text('Confirm Follow-Up'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openSubmitAssessment(Map<String, dynamic> lead) async {
    await AppRoutes.pushNamed<void>(
      context,
      AppRoutes.executiveVisitDetail,
      arguments: ExecutiveVisitDetailArgs(
        lead: lead,
        quoteSubmitOverride: widget.quoteSubmitOverride,
      ),
      fallbackBuilder: (_) => ExecutiveVisitDetailScreen(
        lead: lead,
        quoteSubmitOverride: widget.quoteSubmitOverride,
      ),
    );
    if (widget.fetchOverride == null) {
      _fetchVisits();
    }
  }

  Widget _buildAssignedVisitsTab() {
    final canViewLocationLink = context.watch<AuthProvider>().canViewConsumerLocationLink;
    if (_groupedVisits.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetchVisits,
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 40),
            Center(child: Text('No pending assigned site visits.', style: TextStyle(color: Colors.grey[600]))),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _fetchVisits,
      child: ListView.builder(
        padding: const EdgeInsets.all(14),
        itemCount: _groupedVisits.length + (_assignedPage < _assignedLastPage ? 1 : 0),
        itemBuilder: (_, idx) {
          if (idx >= _groupedVisits.length) {
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Center(
                child: OutlinedButton(
                  onPressed: _loadingMoreAssigned ? null : _loadMoreAssigned,
                  child: Text(_loadingMoreAssigned ? 'Loading...' : 'Load More Visits'),
                ),
              ),
            );
          }
          final group = _groupedVisits[idx] as Map<String, dynamic>;
          final visits = List<dynamic>.from(group['visits'] ?? []);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 8),
                child: Chip(
                  backgroundColor: const Color(0xFF0F172A),
                  label: Text('PIN ${group['pincode']} (${group['count']})', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
                ),
              ),
              ...visits.map((raw) {
                final v = raw as Map<String, dynamic>;
                final leadId = (v['id'] as num).toInt();
                final hasSelfie = v['has_valid_site_selfie'] == true;
                final uploadingSelfie = _uploadingSelfieLeadIds.contains(leadId);
                final selfieUrl = v['executive_selfie_r2_url']?.toString();
                final selfieMapUrl = (v['location_map_url'] ??
                        v['executive_selfie_map_url'] ??
                        v['latest_site_visit']?['location_map_url'])
                    ?.toString();
                final hasAssessment = v['has_site_assessment'] == true;
                final hasAgreement = v['has_vendor_agreement'] == true;
                final quotes = List<dynamic>.from(v['quotations'] ?? []);
                final consumerLocLink = v['whatsapp_location_link']?.toString();
                final isSupervisor = context.read<AuthProvider>().isSupervisor;
                final assignedExecName = v['sales_executive']?['name']?.toString();
                final visitDateRaw = v['scheduled_visit_date']?.toString();
                final visitDateShort = (visitDateRaw != null && visitDateRaw.length >= 10)
                    ? visitDateRaw.substring(0, 10)
                    : '';
                return Card(
                  margin: const EdgeInsets.only(bottom: 12),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(child: Text('${v['reference_no']} • ${v['consumer_name']}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15))),
                            Icon(hasSelfie ? Icons.verified : Icons.camera_front, color: hasSelfie ? Colors.green : Colors.orange),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text('${v['capacity_kw']} kW (${v['payment_mode']}) • ${v['address']}', style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                        if (isSupervisor || assignedExecName == null)
                          Padding(
                            padding: const EdgeInsets.only(top: 6),
                            child: Chip(
                              visualDensity: VisualDensity.compact,
                              materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                              backgroundColor: assignedExecName != null ? Colors.green[50] : Colors.amber[50],
                              label: Text(
                                assignedExecName != null
                                    ? 'Exec: $assignedExecName${visitDateShort.isNotEmpty ? ' ($visitDateShort)' : ''}'
                                    : 'Pending Assignment',
                                style: TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.bold,
                                  color: assignedExecName != null ? Colors.green[900] : Colors.amber[900],
                                ),
                              ),
                            ),
                          ),
                        if (canViewLocationLink && consumerLocLink != null && consumerLocLink.trim().isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: 6),
                            child: InkWell(
                              onTap: () => _openRawExternalUrl(consumerLocLink),
                              child: const Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(Icons.location_on, size: 14, color: Colors.blue),
                                  SizedBox(width: 4),
                                  Text(
                                    'Open Location Link',
                                    style: TextStyle(fontSize: 12, color: Colors.blue, fontWeight: FontWeight.w600, decoration: TextDecoration.underline),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        const SizedBox(height: 6),
                        Wrap(
                          spacing: 6,
                          runSpacing: 4,
                          children: [
                            Chip(
                              backgroundColor: hasAssessment ? Colors.green[50] : Colors.amber[50],
                              label: Text(
                                hasAssessment ? 'Step 1: Assessment Done' : 'Step 1: Assessment Pending',
                                style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold),
                              ),
                            ),
                            Chip(
                              backgroundColor: hasAgreement ? Colors.green[50] : (hasAssessment ? Colors.blue[50] : Colors.grey[200]),
                              label: Text(
                                hasAgreement ? 'Step 2: Agreement Done' : (hasAssessment ? 'Step 2: Agreement Unlocked' : 'Step 2: Locked'),
                                style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        Container(
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: const Color(0xFFF8FAFC),
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: const Color(0xFFE2E8F0)),
                          ),
                          child: Row(
                            children: [
                              if (uploadingSelfie)
                                const SizedBox(
                                  width: 44,
                                  height: 44,
                                  child: Center(child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))),
                                )
                              else if (selfieUrl != null)
                                LazyR2Image(
                                  url: selfieUrl,
                                  width: 44,
                                  height: 44,
                                  onTap: () => _openExternalUrl(selfieUrl),
                                )
                              else
                                const Icon(Icons.camera_front, size: 28, color: Colors.orange),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    const Text('1. GPS Site Visit Selfie', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                                    Text(
                                      uploadingSelfie ? 'Uploading...' : (hasSelfie ? 'Selfie Uploaded' : 'Mandatory on-site selfie'),
                                      style: TextStyle(fontSize: 11, color: hasSelfie ? Colors.green[800] : Colors.grey[700]),
                                    ),
                                    if (canViewLocationLink && !uploadingSelfie && selfieMapUrl != null && selfieMapUrl.isNotEmpty)
                                      InkWell(
                                        onTap: () => _openRawExternalUrl(selfieMapUrl),
                                        child: const Text(
                                          'Open Location Link',
                                          style: TextStyle(fontSize: 11, color: Colors.blue, fontWeight: FontWeight.w600, decoration: TextDecoration.underline),
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                              ElevatedButton.icon(
                                onPressed: uploadingSelfie ? null : () => _uploadSiteSelfie(v),
                                icon: Icon(hasSelfie ? Icons.refresh : Icons.camera_alt, size: 16),
                                label: Text(hasSelfie ? 'Retake' : 'Capture'),
                              ),
                            ],
                          ),
                        ),
                        if (quotes.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: 6),
                            child: Wrap(
                              spacing: 6,
                              children: [
                                ...quotes.map((q) => ActionChip(
                                      avatar: const Icon(Icons.picture_as_pdf, size: 14),
                                      label: Text('${q['quote_number']}', style: const TextStyle(fontSize: 11)),
                                      onPressed: () => _openExternalUrl(q['pdf_r2_url']?.toString()),
                                    )),
                              ],
                            ),
                          ),
                        const SizedBox(height: 10),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            ElevatedButton.icon(
                              onPressed: () => _onSiteQuote(v),
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFFF59E0B),
                                foregroundColor: const Color(0xFF0F172A),
                              ),
                              icon: const Icon(Icons.request_quote, size: 16),
                              label: const Text('Generate Quote'),
                            ),
                            TextButton.icon(
                              onPressed: () => _postponeFollowUp(v),
                              icon: const Icon(Icons.undo, size: 16, color: Colors.red),
                              label: const Text('Follow-Up', style: TextStyle(color: Colors.red)),
                            ),
                            ElevatedButton.icon(
                              style: ElevatedButton.styleFrom(
                                backgroundColor: hasAgreement ? const Color(0xFF1E293B) : (hasAssessment ? Colors.blue[700] : Colors.green[700]),
                                foregroundColor: Colors.white,
                              ),
                              onPressed: () => _openSubmitAssessment(v),
                              icon: const Icon(Icons.fact_check, size: 16),
                              label: Text(hasAgreement ? 'Completed' : (hasAssessment ? 'Step 2: Agreement' : '3. Site Assessment')),
                            ),
                            if (isSupervisor)
                              OutlinedButton.icon(
                                onPressed: () async {
                                  final ok = await showSupervisorAssignMemberSheet(
                                    context,
                                    recordId: v['id'] as int,
                                    recordLabel: v['reference_no']?.toString() ?? 'Visit',
                                    isLead: true,
                                    currentAssigneeId: (v['sales_executive_id'] as num?)?.toInt(),
                                    showVisitDate: true,
                                    initialVisitDate: v['scheduled_visit_date']?.toString(),
                                  );
                                  if (ok && mounted) _fetchVisits(showLoader: false);
                                },
                                icon: const Icon(Icons.supervisor_account, size: 16),
                                label: Text(v['sales_executive_id'] == null ? 'Assign Exec' : 'Reassign Exec'),
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                );
              }),
            ],
          );
        },
      ),
    );
  }

  Widget _buildFollowUpsHistoryTab() {
    if (_followUpLeads.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetchVisits,
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 40),
            Center(child: Text('No follow-up prospects in your history.', style: TextStyle(color: Colors.grey[600]))),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _fetchVisits,
      child: ListView.builder(
        padding: const EdgeInsets.all(14),
        itemCount: _followUpLeads.length + (_followUpPage < _followUpLastPage ? 1 : 0),
        itemBuilder: (_, idx) {
          if (idx >= _followUpLeads.length) {
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Center(
                child: OutlinedButton(
                  onPressed: _loadingMoreFollowUp ? null : _loadMoreFollowUps,
                  child: Text(_loadingMoreFollowUp ? 'Loading...' : 'Load More Follow-Ups'),
                ),
              ),
            );
          }
          final f = _followUpLeads[idx] as Map<String, dynamic>;
          final rawNext = f['next_follow_up_at']?.toString() ?? '';
          final callbackDate = rawNext.length >= 10 ? rawNext.substring(0, 10) : rawNext;
          final reason = f['latest_follow_up']?['reason']?.toString();
          final remarks = (f['follow_up_remarks'] ?? f['latest_follow_up']?['remarks'])?.toString();

          return Card(
            margin: const EdgeInsets.only(bottom: 12),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Text(
                          '${f['reference_no']} • ${f['consumer_name']}',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                        ),
                      ),
                      Chip(
                        backgroundColor: Colors.blue[50],
                        label: Text(
                          (f['current_stage'] ?? 'follow_up').toString(),
                          style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Colors.blue[900]),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${f['phone'] ?? '-'} | PIN ${f['pincode'] ?? '-'} | ${f['capacity_kw'] ?? '-'} kW',
                    style: TextStyle(fontSize: 12, color: Colors.grey[700]),
                  ),
                  if (callbackDate.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        'Callback: $callbackDate${reason != null ? ' • Reason: $reason' : ''}',
                        style: TextStyle(fontSize: 12, color: Colors.amber[900], fontWeight: FontWeight.w600),
                      ),
                    ),
                  if (remarks != null && remarks.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(remarks, style: TextStyle(fontSize: 12, color: Colors.grey[700])),
                    ),
                  const SizedBox(height: 8),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                    decoration: BoxDecoration(
                      color: Colors.blue[50],
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: Colors.blue[200]!),
                    ),
                    child: Text(
                      'Reverted to Tele-Sales (Follow-Up)',
                      style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Colors.blue[900]),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings(context.watch<AuthProvider>().language);

    return ZtrackScaffold(
      title: s.salesExecTitle,
      body: Column(
        children: [
          TabBar(
            controller: _tabController,
            tabs: [
              Tab(text: 'Assigned ($_assignedCount)'),
              Tab(text: 'Follow-Ups (${_followUpLeads.length})'),
            ],
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : TabBarView(
                    controller: _tabController,
                    children: [
                      _buildAssignedVisitsTab(),
                      _buildFollowUpsHistoryTab(),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

Future<void> showOnSiteQuoteDialog(
  BuildContext context, {
  required Map<String, dynamic> lead,
  Future<Map<String, dynamic>> Function(int leadId, Map<String, dynamic> payload)? quoteSubmitOverride,
  ValueChanged<Map<String, dynamic>>? onQuoteGenerated,
}) async {
  final parsedCap = double.tryParse((lead['capacity_kw'] ?? '').toString()) ?? 3.0;
  final initialCap = parsedCap >= 0.5 ? parsedCap : 3.0;
  final initialWp = int.tryParse((lead['panel_capacity_wp'] ?? '').toString()) ?? 550;
  final initialModules = ((initialCap * 1000) / (initialWp > 0 ? initialWp : 550)).ceil().clamp(1, 10000);
  final capLabel = initialCap == initialCap.roundToDouble() ? initialCap.toInt().toString() : initialCap.toString();

  final capCtrl = TextEditingController(text: capLabel);
  final wpCtrl = TextEditingController(text: initialWp.toString());
  final modulesCtrl = TextEditingController(text: initialModules.toString());
  final invCapCtrl = TextEditingController(text: '$capLabel kW');
  final rateCtrl = TextEditingController(text: '54000');
  final instChargeCtrl = TextEditingController(text: '0');
  final otherChargeCtrl = TextEditingController(text: '0');
  final leadState = (lead['state'] ?? '').toString().trim().toLowerCase();
  String selectedState = const {'up', 'u.p.', 'uttar pradesh'}.contains(leadState) ? 'UP' : 'Delhi';
  String centralSubsidy = 'Yes';
  String stateSubsidy = 'Yes';
  String tataKit = 'No';

  bool submitting = false;
  String? errorMsg;
  Map<String, dynamic>? quoteResult;

  void syncModuleAndInverterDefaults() {
    final c = double.tryParse(capCtrl.text.trim()) ?? 0;
    final w = int.tryParse(wpCtrl.text.trim()) ?? 550;
    if (c > 0 && w > 0) {
      modulesCtrl.text = ((c * 1000) / w).ceil().clamp(1, 10000).toString();
      final cText = c == c.roundToDouble() ? c.toInt().toString() : c.toString();
      invCapCtrl.text = '$cText kW';
    }
  }

  Future<void> launchExternal(String? rawUrl, {bool isMedia = true}) async {
    final target = isMedia ? ApiClient.resolveMediaUrl(rawUrl) : ApiClient.resolveExternalUrl(rawUrl);
    if (target == null || target.isEmpty) return;
    final uri = Uri.tryParse(target);
    if (uri != null) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  await showDialog(
    context: context,
    barrierDismissible: true,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setS) {
        final result = quoteResult;
        final pdfLink = (result?['download_url'] ?? result?['pdf_r2_url'])?.toString();
        final waLink = result?['whatsapp_share_url']?.toString();
        final quoteId = (result?['quotation_id'] as num?)?.toInt() ?? (result?['quotation']?['id'] as num?)?.toInt();

        return AlertDialog(
          title: Text(result != null
              ? 'Quote ${result['quote_number'] ?? ''} Ready'
              : 'Generate Quote — ${lead['consumer_name'] ?? ''}'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (errorMsg != null && errorMsg!.isNotEmpty)
                  Container(
                    width: double.infinity,
                    margin: const EdgeInsets.only(bottom: 10),
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color: Colors.red[50],
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: Colors.red[200]!),
                    ),
                    child: Text(errorMsg!, style: TextStyle(color: Colors.red[800], fontSize: 12)),
                  ),
                if (result != null) ...[
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: Colors.green[50],
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: Colors.green[300]!),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Quotation ${result['quote_number'] ?? ''} saved & PDF generated!',
                          style: TextStyle(fontWeight: FontWeight.bold, color: Colors.green[900], fontSize: 13),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          'Net Payable: Rs. ${result['calculations']?['net_payable'] ?? result['quotation']?['net_payable'] ?? '-'}',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                        ),
                        Text(
                          'Modules: ${result['calculations']?['no_of_modules'] ?? '-'} • Inverter: ${result['calculations']?['inverter_capacity'] ?? '-'}',
                          style: TextStyle(fontSize: 12, color: Colors.grey[800]),
                        ),
                      ],
                    ),
                  ),
                ] else ...[
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: capCtrl,
                          enabled: !submitting,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'Capacity (kW)'),
                          onChanged: (_) => syncModuleAndInverterDefaults(),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextField(
                          controller: wpCtrl,
                          enabled: !submitting,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'Panel (Wp)'),
                          onChanged: (_) => syncModuleAndInverterDefaults(),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: modulesCtrl,
                          enabled: !submitting,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'No. of Modules'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextField(
                          controller: invCapCtrl,
                          enabled: !submitting,
                          decoration: const InputDecoration(labelText: 'Inverter Capacity'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  TextField(
                    controller: rateCtrl,
                    enabled: !submitting,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: const InputDecoration(labelText: 'Rate per kW (INR) *'),
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: centralSubsidy,
                          decoration: const InputDecoration(labelText: 'Central Subsidy'),
                          items: const [
                            DropdownMenuItem(value: 'Yes', child: Text('Yes')),
                            DropdownMenuItem(value: 'No', child: Text('No')),
                          ],
                          onChanged: submitting ? null : (v) => setS(() => centralSubsidy = v ?? 'Yes'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: stateSubsidy,
                          decoration: const InputDecoration(labelText: 'State Subsidy'),
                          items: const [
                            DropdownMenuItem(value: 'Yes', child: Text('Yes')),
                            DropdownMenuItem(value: 'No', child: Text('No')),
                          ],
                          onChanged: submitting ? null : (v) => setS(() => stateSubsidy = v ?? 'Yes'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  DropdownButtonFormField<String>(
                    initialValue: selectedState,
                    decoration: const InputDecoration(labelText: 'State (Subsidy Scheme)'),
                    items: const [
                      DropdownMenuItem(value: 'Delhi', child: Text('Delhi (Rs. 1,56,000)')),
                      DropdownMenuItem(value: 'UP', child: Text('Uttar Pradesh (Rs. 1,08,000)')),
                    ],
                    onChanged: submitting ? null : (v) => setS(() => selectedState = v ?? 'Delhi'),
                  ),
                  const SizedBox(height: 8),
                  DropdownButtonFormField<String>(
                    initialValue: tataKit,
                    decoration: const InputDecoration(labelText: 'Tata Kit'),
                    items: const [
                      DropdownMenuItem(value: 'No', child: Text('No')),
                      DropdownMenuItem(value: 'Yes', child: Text('Yes')),
                    ],
                    onChanged: submitting ? null : (v) => setS(() => tataKit = v ?? 'No'),
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: instChargeCtrl,
                          enabled: !submitting,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'Install Charge'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextField(
                          controller: otherChargeCtrl,
                          enabled: !submitting,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'Other Charge'),
                        ),
                      ),
                    ],
                  ),
                ],
              ],
            ),
          ),
          actions: result != null
              ? [
                  TextButton(
                    onPressed: () => Navigator.pop(ctx),
                    child: const Text('Done'),
                  ),
                  if (pdfLink != null && pdfLink.isNotEmpty)
                    ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFFF59E0B),
                        foregroundColor: const Color(0xFF0F172A),
                      ),
                      onPressed: () => launchExternal(pdfLink, isMedia: true),
                      icon: const Icon(Icons.picture_as_pdf, size: 16),
                      label: const Text('Download PDF'),
                    ),
                  if (waLink != null && waLink.isNotEmpty)
                    ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: Colors.green[700],
                        foregroundColor: Colors.white,
                      ),
                      onPressed: () async {
                        if (quoteId != null && quoteSubmitOverride == null) {
                          try {
                            await ApiClient.instance.post('/quotations/$quoteId/share-whatsapp', data: const {});
                          } catch (_) {}
                        }
                        await launchExternal(waLink, isMedia: false);
                      },
                      icon: const Icon(Icons.share, size: 16),
                      label: const Text('Share on WhatsApp'),
                    ),
                ]
              : [
                  TextButton(
                    onPressed: submitting ? null : () => Navigator.pop(ctx),
                    child: const Text('Cancel'),
                  ),
                  ElevatedButton.icon(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFFF59E0B),
                      foregroundColor: const Color(0xFF0F172A),
                    ),
                    onPressed: submitting
                        ? null
                        : () async {
                            final cap = double.tryParse(capCtrl.text.trim()) ?? initialCap;
                            final wp = int.tryParse(wpCtrl.text.trim()) ?? initialWp;
                            final modules = int.tryParse(modulesCtrl.text.trim()) ??
                                ((cap * 1000) / (wp > 0 ? wp : 550)).ceil().clamp(1, 10000);
                            final invCap = invCapCtrl.text.trim().isNotEmpty ? invCapCtrl.text.trim() : '$cap kW';
                            final rate = double.tryParse(rateCtrl.text.trim()) ?? 54000;
                            final instCharge = double.tryParse(instChargeCtrl.text.trim()) ?? 0;
                            final otherCharge = double.tryParse(otherChargeCtrl.text.trim()) ?? 0;

                            final payload = <String, dynamic>{
                              'capacity': cap,
                              'panel_capacity_wp': wp,
                              'no_of_modules': modules,
                              'inverter_capacity': invCap,
                              'rate': rate,
                              'state': selectedState,
                              'installation_charge': instCharge,
                              'other_charge': otherCharge,
                              'statesubsidy': stateSubsidy,
                              'centralsubsidy': centralSubsidy,
                              'tataKit': tataKit,
                            };

                            setS(() {
                              submitting = true;
                              errorMsg = null;
                            });
                            try {
                              final leadId = (lead['id'] as num).toInt();
                              final Map<String, dynamic> data;
                              if (quoteSubmitOverride != null) {
                                data = await quoteSubmitOverride(leadId, payload);
                              } else {
                                final res = await ApiClient.instance.post(
                                  '/executive/visits/$leadId/quotation',
                                  data: payload,
                                );
                                data = ApiClient.instance.unwrapData(res);
                              }
                              if (!ctx.mounted) return;
                              setS(() {
                                submitting = false;
                                quoteResult = data;
                              });
                              onQuoteGenerated?.call(data);
                            } catch (e) {
                              if (!ctx.mounted) return;
                              setS(() {
                                submitting = false;
                                errorMsg = ApiClient.extractErrorMessage(e);
                              });
                            }
                          },
                    icon: submitting
                        ? const SizedBox(
                            width: 14,
                            height: 14,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Icon(Icons.request_quote, size: 16),
                    label: Text(submitting ? 'Generating...' : 'Generate Quote'),
                  ),
                ],
        );
      },
    ),
  );
}

class ExecutiveVisitDetailScreen extends StatefulWidget {
  final Map<String, dynamic> lead;
  final Future<Map<String, dynamic>> Function(int leadId, Map<String, dynamic> payload)? quoteSubmitOverride;
  final bool skipInitialFetch;

  const ExecutiveVisitDetailScreen({
    super.key,
    required this.lead,
    this.quoteSubmitOverride,
    this.skipInitialFetch = false,
  });

  @override
  State<ExecutiveVisitDetailScreen> createState() => _ExecutiveVisitDetailScreenState();
}

class _ExecutiveVisitDetailScreenState extends State<ExecutiveVisitDetailScreen> {
  final _picker = ImagePicker();
  final _gps = GpsPrefetcher();
  final _sigController = SignatureController(penStrokeWidth: 3, penColor: Colors.black);

  late final TextEditingController _nameCtrl;
  late final TextEditingController _phoneCtrl;
  late final TextEditingController _caNumberCtrl;
  late final TextEditingController _addrCtrl;
  late final TextEditingController _stateCtrl;
  late final TextEditingController _locCtrl;
  late final TextEditingController _floorsCtrl;
  late final TextEditingController _capCtrl;
  late final TextEditingController _modulesCtrl;
  late final TextEditingController _wpCtrl;
  late final TextEditingController _invCapCtrl;
  late final TextEditingController _invMakeCtrl;
  late final TextEditingController _modMakeCtrl;
  late final TextEditingController _rccThickCtrl;
  late final TextEditingController _acLenCtrl;
  late final TextEditingController _dcLenCtrl;
  late final TextEditingController _conduitCtrl;
  late final TextEditingController _earthLenCtrl;
  late final TextEditingController _laLenCtrl;
  late final TextEditingController _battDgCtrl;
  late final TextEditingController _shedTiltCtrl;
  late final TextEditingController _shedStructCtrl;
  late final TextEditingController _shedDirCtrl;
  late final TextEditingController _structRccCtrl;
  late final TextEditingController _overhangCtrl;
  late final TextEditingController _structHeightCtrl;
  late final TextEditingController _consultantCtrl;
  late final TextEditingController _coordCtrl;
  late final TextEditingController _remarksCtrl;

  String _roofType = 'rcc_flat';
  String _connType = 'residential';

  static String _normalizeConnType(dynamic raw) {
    final v = (raw ?? 'residential').toString().trim().toLowerCase();
    if (v == 'commercial') return 'commercial';
    if (v == 'rwa_society' || v == 'rwa') return 'rwa_society';
    return 'residential';
  }
  bool _loadingState = true;
  bool _submitting = false;
  bool _hasSiteAssessment = false;
  bool _hasVendorAgreement = false;
  String? _assessmentPdfUrl;
  String? _agreementPdfUrl;
  String? _createdProjectCode;
  String? _whatsappLocationLink;
  int? _projectId;
  int? _salesExecutiveId;
  String? _salesExecName;
  String? _scheduledVisitDate;
  Map<String, dynamic> _siteAssessment = {};
  Map<String, dynamic> _editPerms = {};
  List<dynamic> _visitQuotations = [];

  final Map<String, File> _step1Files = {};
  final Map<String, File> _step2Files = {};
  final Set<String> _uploadingKeys = <String>{};
  final Map<String, String> _uploadedUrls = <String, String>{};
  final Map<String, String> _uploadedMapUrls = <String, String>{};
  List<dynamic> _dynamicDefs = [];
  final Map<String, TextEditingController> _dynamicCtrls = {};

  @override
  void initState() {
    super.initState();
    _gps.prefetch();
    final l = widget.lead;
    _whatsappLocationLink = l['whatsapp_location_link']?.toString();
    _salesExecutiveId = (l['sales_executive_id'] as num?)?.toInt();
    _salesExecName = l['sales_executive']?['name']?.toString();
    _scheduledVisitDate = l['scheduled_visit_date']?.toString();
    _hasSiteAssessment = l['has_site_assessment'] == true;
    _hasVendorAgreement = l['has_vendor_agreement'] == true;
    _nameCtrl = TextEditingController(text: (l['consumer_name'] ?? '').toString());
    _phoneCtrl = TextEditingController(text: (l['phone'] ?? '').toString());
    _caNumberCtrl = TextEditingController(text: (l['ca_number'] ?? l['site_assessment']?['ca_number'] ?? '').toString());
    _addrCtrl = TextEditingController(text: (l['address'] ?? '').toString());
    _stateCtrl = TextEditingController(text: (l['state'] ?? 'Delhi').toString());
    _locCtrl = TextEditingController(text: (l['address'] ?? '').toString());
    _floorsCtrl = TextEditingController(text: '1');
    _capCtrl = TextEditingController(text: (l['capacity_kw'] ?? '3').toString());
    _modulesCtrl = TextEditingController(text: '6');
    _wpCtrl = TextEditingController(text: (l['panel_capacity_wp'] ?? '550').toString());
    _invCapCtrl = TextEditingController(text: '${l['capacity_kw'] ?? 3} kW');
    _invMakeCtrl = TextEditingController(text: 'Sungrow');
    _modMakeCtrl = TextEditingController(text: 'Tata Power Solar');
    _rccThickCtrl = TextEditingController();
    _acLenCtrl = TextEditingController();
    _dcLenCtrl = TextEditingController();
    _conduitCtrl = TextEditingController();
    _earthLenCtrl = TextEditingController();
    _laLenCtrl = TextEditingController();
    _battDgCtrl = TextEditingController();
    _shedTiltCtrl = TextEditingController();
    _shedStructCtrl = TextEditingController();
    _shedDirCtrl = TextEditingController();
    _structRccCtrl = TextEditingController();
    _overhangCtrl = TextEditingController();
    _structHeightCtrl = TextEditingController();
    _consultantCtrl = TextEditingController();
    _coordCtrl = TextEditingController();
    _remarksCtrl = TextEditingController();
    _connType = _normalizeConnType(l['connection_type']);
    _visitQuotations = List<dynamic>.from(l['quotations'] ?? const []);
    if (widget.skipInitialFetch) {
      _loadingState = false;
    } else {
      _hydrateFromBackend();
    }
  }

  Future<void> _hydrateFromBackend() async {
    setState(() => _loadingState = true);
    try {
      final results = await Future.wait([
        ApiClient.instance.get('/executive/visits/${widget.lead['id']}'),
        ApiClient.instance.get('/form-definitions', query: {'form_name': 'site_assessment_form'}),
      ]);

      final visitData = ApiClient.instance.unwrapData(results[0]);
      final visit = Map<String, dynamic>.from(visitData['visit'] ?? {});
      final defsData = ApiClient.instance.unwrapData(results[1]);
      final defs = List<dynamic>.from(defsData['form_definitions'] ?? []);

      final sa = visit['site_assessment'] as Map<String, dynamic>?;
      final kyc = visit['kyc_documents'] as Map<String, dynamic>?;
      final proj = visit['project'] as Map<String, dynamic>?;

      if (!mounted) return;
      setState(() {
        final remoteLocLink = visit['whatsapp_location_link']?.toString();
        if (visit.containsKey('whatsapp_location_link')) {
          _whatsappLocationLink = remoteLocLink;
        }
        _hasSiteAssessment = visitData['has_site_assessment'] == true || visit['has_site_assessment'] == true;
        _hasVendorAgreement = visitData['has_vendor_agreement'] == true || visit['has_vendor_agreement'] == true;
        _assessmentPdfUrl = sa?['assessment_pdf_r2_url']?.toString();
        _agreementPdfUrl = kyc?['vendor_customer_agreement_pdf_r2_url']?.toString();
        _createdProjectCode = proj?['project_code']?.toString();
        _editPerms = visitData['edit_permissions'] is Map
            ? Map<String, dynamic>.from(visitData['edit_permissions'] as Map)
            : <String, dynamic>{};
        _projectId = (proj?['id'] as num?)?.toInt() ?? (_editPerms['project_id'] as num?)?.toInt();
        _salesExecutiveId = (visit['sales_executive_id'] as num?)?.toInt();
        _salesExecName = visit['sales_executive']?['name']?.toString();
        _scheduledVisitDate = visit['scheduled_visit_date']?.toString();
        _siteAssessment = sa != null ? Map<String, dynamic>.from(sa) : <String, dynamic>{};
        _visitQuotations = List<dynamic>.from(visit['quotations'] ?? const []);
        _connType = _normalizeConnType(sa?['onsite_consumer_json']?['site_connection_type'] ?? visit['connection_type'] ?? _connType);
        if (sa != null) {
          _roofType = (sa['roof_type'] ?? _roofType).toString();
          _capCtrl.text = (sa['project_capacity'] ?? _capCtrl.text).toString();
          final remoteCa = (sa['ca_number'] ?? visit['ca_number'])?.toString();
          if (remoteCa != null && remoteCa.isNotEmpty) {
            _caNumberCtrl.text = remoteCa;
          }
          final signUrl = sa['dev_done_by_sign_url']?.toString();
          if (signUrl != null && signUrl.isNotEmpty) {
            _uploadedUrls['dev_done_by_sign'] = signUrl;
            final signMapUrl = sa['location_map_url']?.toString();
            if (signMapUrl != null && signMapUrl.isNotEmpty) {
              _uploadedMapUrls['dev_done_by_sign'] = signMapUrl;
            }
          }
        }
        if (kyc != null) {
          const kycCols = <String, String>{
            'aadhaar_front': 'aadhaar_front_r2_url',
            'aadhaar_back': 'aadhaar_back_r2_url',
            'pan_front': 'pan_front_r2_url',
            'cancelled_cheque_image': 'cancelled_cheque_image_r2_url',
            'electricity_bill_pdf': 'electricity_bill_pdf_r2_url',
            'vendor_customer_agreement_pdf': 'vendor_customer_agreement_pdf_r2_url',
            'installation_site_image': 'installation_site_image_r2_url',
            'consumer_signature_image': 'consumer_signature_image_r2_url',
          };
          final fallbackMap = kyc['location_map_url']?.toString();
          final locJson = kyc['artifact_locations_json'];
          final artifactLocations = locJson is Map ? Map<String, dynamic>.from(locJson) : <String, dynamic>{};
          kycCols.forEach((field, col) {
            final u = kyc[col]?.toString();
            if (u != null && u.isNotEmpty) {
              _uploadedUrls[field] = u;
              final perFieldMap = (artifactLocations[field] is Map)
                  ? (artifactLocations[field] as Map)['location_map_url']?.toString()
                  : null;
              final resolvedMap = (perFieldMap != null && perFieldMap.isNotEmpty) ? perFieldMap : fallbackMap;
              if (resolvedMap != null && resolvedMap.isNotEmpty) {
                _uploadedMapUrls[field] = resolvedMap;
              }
            }
          });
        }
        _dynamicDefs = defs;
        for (final d in defs) {
          final k = d['field_key'].toString();
          _dynamicCtrls.putIfAbsent(k, () => TextEditingController());
        }
      });
    } catch (_) {
    } finally {
      if (mounted) setState(() => _loadingState = false);
    }
  }

  Future<void> _captureAndUploadArtifact(
    Map<String, File> localTargetMap,
    String key, {
    bool allowPdf = false,
  }) async {
    if (_uploadingKeys.contains(key)) return;

    File? pickedFile;
    if (allowPdf) {
      final res = await FilePicker.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png'],
      );
      if (res.isEmpty || res.first.path == null) return;
      pickedFile = File(res.first.path!);
    } else {
      final x = await _picker.pickImage(source: ImageSource.camera, imageQuality: 85);
      if (x == null) return;
      pickedFile = File(x.path);
    }
    final captureTime = DateTime.now();

    if (!mounted) return;
    setState(() => _uploadingKeys.add(key));
    try {
      final isPdf = pickedFile.path.toLowerCase().endsWith('.pdf');
      final prep = await Future.wait<dynamic>([
        isPdf
            ? Future.value(pickedFile)
            : ImageCompressor.compressForUpload(
                pickedFile,
                maxWidth: 1280,
                maxHeight: 1280,
                quality: 75,
              ),
        _gps.acquireFast(),
      ]);
      final readyFile = prep[0] as File;
      final pos = prep[1] as Position;

      final res = await ApiClient.instance.postMultipart(
        '/executive/visits/${widget.lead['id']}/upload-artifact',
        fields: {
          'field': key,
          'latitude': pos.latitude.toString(),
          'longitude': pos.longitude.toString(),
          'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
          'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
        },
        files: {'file': readyFile},
      );
      if (res.statusCode != 200 && res.statusCode != 201) {
        throw Exception('Unable to upload file. Please try again.');
      }
      final data = ApiClient.instance.unwrapData(res);
      if (!mounted) return;
      setState(() {
        _uploadingKeys.remove(key);
        localTargetMap[key] = readyFile;
        if (data['url'] != null) {
          _uploadedUrls[key] = data['url'].toString();
        }
        if (data['location_map_url'] != null) {
          _uploadedMapUrls[key] = data['location_map_url'].toString();
        }
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('$key uploaded with GPS Map Camera overlay!')),
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiClient.extractErrorMessage(e))));
      }
    } finally {
      if (mounted && _uploadingKeys.contains(key)) {
        setState(() => _uploadingKeys.remove(key));
      }
    }
  }

  Future<void> _openGenerateQuote() async {
    await showOnSiteQuoteDialog(
      context,
      lead: widget.lead,
      quoteSubmitOverride: widget.quoteSubmitOverride,
      onQuoteGenerated: (data) {
        if (mounted && data['quotation'] is Map) {
          setState(() {
            final q = Map<String, dynamic>.from(data['quotation'] as Map);
            q['download_url'] ??= data['download_url'];
            q['whatsapp_share_url'] ??= data['whatsapp_share_url'];
            _visitQuotations = [q, ..._visitQuotations];
          });
        }
        if (!widget.skipInitialFetch) {
          _hydrateFromBackend();
        }
      },
    );
  }

  Future<void> _openUrl(String? raw) async {
    final resolved = ApiClient.resolveMediaUrl(raw);
    if (resolved == null) return;
    await launchUrl(Uri.parse(resolved), mode: LaunchMode.externalApplication);
  }

  Future<void> _openRawMapUrl(String? raw) async {
    final resolved = ApiClient.resolveExternalUrl(raw);
    if (resolved == null) return;
    final uri = Uri.tryParse(resolved);
    if (uri != null) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  Future<void> _submitStep1Assessment() async {
    setState(() => _submitting = true);
    try {
      final pos = await _gps.acquireFast();

      final customFields = <String, dynamic>{};
      for (final entry in _dynamicCtrls.entries) {
        final val = entry.value.text.trim();
        if (val.isNotEmpty) customFields[entry.key] = val;
      }

      final captureTime = DateTime.now();
      final fields = <String, dynamic>{
        'date_of_dev_done': DateTime.now().toIso8601String().substring(0, 10),
        'site_consumer_name': _nameCtrl.text.trim(),
        'site_phone': _phoneCtrl.text.trim(),
        'site_address': _addrCtrl.text.trim(),
        'site_connection_type': _connType,
        'client_name': _nameCtrl.text.trim(),
        'ca_number': _caNumberCtrl.text.trim(),
        'state_name': _stateCtrl.text.trim(),
        'location': _locCtrl.text.trim(),
        'no_of_floors': _floorsCtrl.text.trim(),
        'project_capacity': _capCtrl.text.trim(),
        'no_of_modules': _modulesCtrl.text.trim(),
        'module_wp': _wpCtrl.text.trim(),
        'inverter_capacity': _invCapCtrl.text.trim(),
        'inverter_make': _invMakeCtrl.text.trim(),
        'module_make': _modMakeCtrl.text.trim(),
        'roof_type': _roofType,
        'rcc_slab_thickness': _rccThickCtrl.text.trim(),
        'ac_cable_length': _acLenCtrl.text.trim(),
        'dc_cable_length': _dcLenCtrl.text.trim(),
        'conduit_length': _conduitCtrl.text.trim(),
        'earthing_cable_length': _earthLenCtrl.text.trim(),
        'la_cable_length': _laLenCtrl.text.trim(),
        'existing_battery_dg': _battDgCtrl.text.trim(),
        'metallic_shed_tilt': _shedTiltCtrl.text.trim(),
        'shed_structure_type': _shedStructCtrl.text.trim(),
        'shed_tilt_direction': _shedDirCtrl.text.trim(),
        'structure_type_rcc': _structRccCtrl.text.trim(),
        'overhang_possibility': _overhangCtrl.text.trim(),
        'structure_height': _structHeightCtrl.text.trim(),
        'solar_consultant': _consultantCtrl.text.trim(),
        'project_coordinator': _coordCtrl.text.trim(),
        'remark_details': _remarksCtrl.text.trim(),
        'latitude': pos.latitude.toString(),
        'longitude': pos.longitude.toString(),
        'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
        'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
        if (_uploadedUrls['dev_done_by_sign'] != null) 'dev_done_by_sign_url': _uploadedUrls['dev_done_by_sign'],
        if (_uploadedMapUrls['dev_done_by_sign'] != null) 'location_map_url': _uploadedMapUrls['dev_done_by_sign'],
        if (customFields.isNotEmpty) 'custom_fields_json': jsonEncode(customFields),
      };
      fields.removeWhere((_, v) => v is String && v.isEmpty);

      final filesForStep1 = _uploadedUrls.containsKey('dev_done_by_sign') ? const <String, File>{} : _step1Files;
      final res = await ApiClient.instance.postMultipart(
        '/executive/visits/${widget.lead['id']}/submit-assessment',
        fields: fields,
        files: filesForStep1,
      );
      final data = ApiClient.instance.unwrapData(res);

      if (!mounted) return;
      if (data['site_assessment_submitted'] == true || data['has_site_assessment'] == true) {
        setState(() {
          _hasSiteAssessment = true;
          _assessmentPdfUrl = data['assessment_pdf_r2_url']?.toString();
        });
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Step 1 Completed! Vendor-Customer Agreement & KYC Upload is now unlocked.')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiClient.extractErrorMessage(e))));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Future<void> _submitStep2Agreement() async {
    const requiredKeys = [
      'aadhaar_front',
      'aadhaar_back',
      'pan_front',
      'cancelled_cheque_image',
      'electricity_bill_pdf',
      'vendor_customer_agreement_pdf',
      'installation_site_image',
    ];
    for (final k in requiredKeys) {
      if (!_uploadedUrls.containsKey(k) && !_step2Files.containsKey(k)) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Please capture/select $k first')));
        return;
      }
    }
    if (_sigController.isEmpty &&
        !_step2Files.containsKey('consumer_signature_image') &&
        !_uploadedUrls.containsKey('consumer_signature_image')) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Consumer signature is mandatory')));
      return;
    }

    setState(() => _submitting = true);
    try {
      final filesToUpload = <String, File>{};
      _step2Files.forEach((k, f) {
        if (!_uploadedUrls.containsKey(k)) {
          filesToUpload[k] = f;
        }
      });
      if (!filesToUpload.containsKey('consumer_signature_image') &&
          !_uploadedUrls.containsKey('consumer_signature_image')) {
        final sigBytes = await _sigController.toPngBytes();
        if (sigBytes != null) {
          final tempDir = await getTemporaryDirectory();
          final sigFile = File('${tempDir.path}/consumer_sig_${widget.lead['id']}.png');
          await sigFile.writeAsBytes(sigBytes);
          filesToUpload['consumer_signature_image'] = sigFile;
        }
      }

      final pos = await _gps.acquireFast();
      final captureTime = DateTime.now();

      final res = await ApiClient.instance.postMultipart(
        '/executive/visits/${widget.lead['id']}/submit-agreement',
        fields: {
          'latitude': pos.latitude.toString(),
          'longitude': pos.longitude.toString(),
          'captured_at': GpsPrefetcher.formatIsoWithOffset(captureTime),
          'captured_at_formatted': GpsPrefetcher.formatDeviceTimestamp(captureTime),
          'site_consumer_name': _nameCtrl.text.trim(),
          'site_phone': _phoneCtrl.text.trim(),
          'site_address': _addrCtrl.text.trim(),
          'site_connection_type': _connType,
        },
        files: filesToUpload,
      );
      final data = ApiClient.instance.unwrapData(res);

      if (mounted) {
        setState(() {
          _hasVendorAgreement = true;
          _createdProjectCode = data['project']?['project_code']?.toString();
        });
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Project ${_createdProjectCode ?? ''} submitted for Manager review!')),
        );
        Navigator.pop(context);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiClient.extractErrorMessage(e))));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final canViewLocationLink = context.watch<AuthProvider>().canViewConsumerLocationLink;
    final consumerLocLink = _whatsappLocationLink?.trim();
    final step2DocItems = <Map<String, dynamic>>[
      {'key': 'vendor_customer_agreement_pdf', 'label': 'Vendor-Customer Agreement (PDF/Img) *', 'pdf': true},
      {'key': 'electricity_bill_pdf', 'label': 'Electricity Bill (PDF/Img) *', 'pdf': true},
      {'key': 'aadhaar_front', 'label': 'Aadhaar Front Image *', 'pdf': false},
      {'key': 'aadhaar_back', 'label': 'Aadhaar Back Image *', 'pdf': false},
      {'key': 'pan_front', 'label': 'PAN Front Image *', 'pdf': false},
      {'key': 'cancelled_cheque_image', 'label': 'Cancelled Cheque Image *', 'pdf': false},
      {'key': 'installation_site_image', 'label': 'Installation Site Image *', 'pdf': false},
    ];

    return Scaffold(
      appBar: AppBar(
        title: Text('Visit Gate (${widget.lead['reference_no']})'),
        actions: [
          TextButton.icon(
            onPressed: _openGenerateQuote,
            icon: const Icon(Icons.request_quote, color: Color(0xFFFCD34D), size: 18),
            label: const Text(
              'Generate Quote',
              style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12),
            ),
          ),
        ],
      ),
      body: _loadingState
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (canViewLocationLink && consumerLocLink != null && consumerLocLink.isNotEmpty) ...[
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton.icon(
                      onPressed: () => _openRawMapUrl(consumerLocLink),
                      icon: const Icon(Icons.location_on, size: 16, color: Colors.blue),
                      label: const Text(
                        'Open Location Link',
                        style: TextStyle(color: Colors.blue, fontWeight: FontWeight.w600, decoration: TextDecoration.underline),
                      ),
                    ),
                  ),
                  const SizedBox(height: 6),
                ],
                if (context.watch<AuthProvider>().isSupervisor) ...[
                  Card(
                    color: Colors.amber[50],
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Supervisor Visit Assignment',
                            style: TextStyle(fontWeight: FontWeight.bold, color: Colors.amber[900]),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            _salesExecName != null
                                ? 'Assigned: $_salesExecName${(_scheduledVisitDate != null && _scheduledVisitDate!.length >= 10) ? ' (${_scheduledVisitDate!.substring(0, 10)})' : ''}'
                                : 'Pending Assignment (Supervisor Queue)',
                            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 8),
                          SizedBox(
                            width: double.infinity,
                            child: OutlinedButton.icon(
                              onPressed: () async {
                                final ok = await showSupervisorAssignMemberSheet(
                                  context,
                                  recordId: (widget.lead['id'] as num).toInt(),
                                  recordLabel: widget.lead['reference_no']?.toString() ?? 'Visit',
                                  isLead: true,
                                  currentAssigneeId: _salesExecutiveId,
                                  showVisitDate: true,
                                  initialVisitDate: _scheduledVisitDate,
                                );
                                if (ok && mounted) {
                                  await _hydrateFromBackend();
                                }
                              },
                              icon: const Icon(Icons.supervisor_account, size: 16),
                              label: Text(_salesExecutiveId == null ? 'Assign Exec & Visit Date' : 'Reassign Exec & Visit Date'),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 8),
                ],
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFFF59E0B),
                      foregroundColor: const Color(0xFF0F172A),
                    ),
                    onPressed: _openGenerateQuote,
                    icon: const Icon(Icons.request_quote, size: 18),
                    label: const Text('Generate Quote (Ztrack PDF)', style: TextStyle(fontWeight: FontWeight.bold)),
                  ),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: _hasSiteAssessment ? Colors.green[50] : Colors.amber[50],
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: _hasSiteAssessment ? Colors.green : Colors.amber),
                        ),
                        child: Text(
                          _hasSiteAssessment ? 'Step 1: Completed' : 'Step 1: Site Assessment',
                          textAlign: TextAlign.center,
                          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: _hasVendorAgreement
                              ? Colors.green[50]
                              : (_hasSiteAssessment ? Colors.blue[50] : Colors.grey[200]),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(
                            color: _hasVendorAgreement
                                ? Colors.green
                                : (_hasSiteAssessment ? Colors.blue : Colors.grey),
                          ),
                        ),
                        child: Text(
                          _hasVendorAgreement
                              ? 'Step 2: Completed'
                              : (_hasSiteAssessment ? 'Step 2: Unlocked' : 'Step 2: Locked'),
                          textAlign: TextAlign.center,
                          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),

                if (!_hasSiteAssessment) ...[
                  const Text('Step 1: Consumer On-Site Verification', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                  const SizedBox(height: 8),
                  TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'On-Site Consumer Name')),
                  const SizedBox(height: 8),
                  TextField(controller: _phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'On-Site Phone')),
                  const SizedBox(height: 8),
                  TextField(controller: _addrCtrl, decoration: const InputDecoration(labelText: 'On-Site Address')),
                  const SizedBox(height: 8),
                  DropdownButtonFormField<String>(
                    initialValue: _connType,
                    items: const [
                      DropdownMenuItem(value: 'residential', child: Text('Residential')),
                      DropdownMenuItem(value: 'commercial', child: Text('Commercial')),
                      DropdownMenuItem(value: 'rwa_society', child: Text('RWA/Society')),
                    ],
                    onChanged: (v) => setState(() => _connType = v!),
                    decoration: const InputDecoration(labelText: 'On-Site Connection Type'),
                  ),
                  const SizedBox(height: 16),
                  const Text('Ztrack Site Assessment Form Fields', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                  const SizedBox(height: 8),
                  TextField(
                    controller: _caNumberCtrl,
                    decoration: const InputDecoration(
                      labelText: 'CA Number (Consumer Account No.)',
                      hintText: 'e.g., UP1234567890',
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextField(controller: _stateCtrl, decoration: const InputDecoration(labelText: 'State Name')),
                  const SizedBox(height: 8),
                  TextField(controller: _locCtrl, decoration: const InputDecoration(labelText: 'Site Location')),
                  const SizedBox(height: 8),
                  Row(children: [
                    Expanded(child: TextField(controller: _floorsCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Floors'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: _capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Capacity (kW)'))),
                  ]),
                  const SizedBox(height: 8),
                  Row(children: [
                    Expanded(child: TextField(controller: _modulesCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'No. of Modules'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: _wpCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Module Wp'))),
                  ]),
                  const SizedBox(height: 8),
                  Row(children: [
                    Expanded(child: TextField(controller: _modMakeCtrl, decoration: const InputDecoration(labelText: 'Module Make'))),
                    const SizedBox(width: 8),
                    Expanded(child: TextField(controller: _invCapCtrl, decoration: const InputDecoration(labelText: 'Inverter Capacity'))),
                  ]),
                  const SizedBox(height: 8),
                  TextField(controller: _invMakeCtrl, decoration: const InputDecoration(labelText: 'Inverter Make')),
                  const SizedBox(height: 8),
                  DropdownButtonFormField<String>(
                    initialValue: _roofType,
                    items: const [
                      DropdownMenuItem(value: 'rcc_flat', child: Text('RCC Flat')),
                      DropdownMenuItem(value: 'tin_shed', child: Text('Tin Shed')),
                      DropdownMenuItem(value: 'elevated_structure', child: Text('Elevated Structure')),
                    ],
                    onChanged: (v) => setState(() => _roofType = v!),
                    decoration: const InputDecoration(labelText: 'Roof Type *'),
                  ),
                  const SizedBox(height: 8),
                  ExpansionTile(
                    title: const Text('Cabling, Structure & Sign-Off Details (Optional)', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                    children: [
                      const SizedBox(height: 6),
                      TextField(controller: _rccThickCtrl, decoration: const InputDecoration(labelText: 'RCC Slab Thickness')),
                      const SizedBox(height: 6),
                      TextField(controller: _acLenCtrl, decoration: const InputDecoration(labelText: 'AC Cable Length')),
                      const SizedBox(height: 6),
                      TextField(controller: _dcLenCtrl, decoration: const InputDecoration(labelText: 'DC Cable Length')),
                      const SizedBox(height: 6),
                      TextField(controller: _conduitCtrl, decoration: const InputDecoration(labelText: 'Conduit Length')),
                      const SizedBox(height: 6),
                      TextField(controller: _earthLenCtrl, decoration: const InputDecoration(labelText: 'Earthing Cable Length')),
                      const SizedBox(height: 6),
                      TextField(controller: _laLenCtrl, decoration: const InputDecoration(labelText: 'LA Cable Length')),
                      const SizedBox(height: 6),
                      TextField(controller: _battDgCtrl, decoration: const InputDecoration(labelText: 'Existing Battery / DG')),
                      const SizedBox(height: 6),
                      TextField(controller: _shedTiltCtrl, decoration: const InputDecoration(labelText: 'Metallic Shed Tilt')),
                      const SizedBox(height: 6),
                      TextField(controller: _shedStructCtrl, decoration: const InputDecoration(labelText: 'Shed Structure Type')),
                      const SizedBox(height: 6),
                      TextField(controller: _shedDirCtrl, decoration: const InputDecoration(labelText: 'Shed Tilt Direction')),
                      const SizedBox(height: 6),
                      TextField(controller: _structRccCtrl, decoration: const InputDecoration(labelText: 'Structure Type (RCC)')),
                      const SizedBox(height: 6),
                      TextField(controller: _overhangCtrl, decoration: const InputDecoration(labelText: 'Overhang Possibility')),
                      const SizedBox(height: 6),
                      TextField(controller: _structHeightCtrl, decoration: const InputDecoration(labelText: 'Structure Height')),
                      const SizedBox(height: 6),
                      TextField(controller: _consultantCtrl, decoration: const InputDecoration(labelText: 'Solar Consultant')),
                      const SizedBox(height: 6),
                      TextField(controller: _coordCtrl, decoration: const InputDecoration(labelText: 'Project Coordinator')),
                      const SizedBox(height: 6),
                      TextField(controller: _remarksCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Remark Details')),
                    ],
                  ),
                  if (_dynamicDefs.isNotEmpty) ...[
                    const SizedBox(height: 12),
                    const Text('Dynamic Assessment Fields', style: TextStyle(fontWeight: FontWeight.bold)),
                    const SizedBox(height: 6),
                    ..._dynamicDefs.map((def) {
                      final k = def['field_key'].toString();
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 8),
                        child: TextField(
                          controller: _dynamicCtrls[k],
                          decoration: InputDecoration(
                            labelText: '${def['field_label']}${def['is_required'] == true ? ' *' : ''}',
                          ),
                        ),
                      );
                    }),
                  ],
                  const SizedBox(height: 10),
                  _buildArtifactCard(
                    key: 'dev_done_by_sign',
                    label: 'Dev Done By Sign (Optional)',
                    localMap: _step1Files,
                    allowPdf: false,
                  ),
                  const SizedBox(height: 16),
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: Colors.grey[100],
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: Colors.grey[300]!),
                    ),
                    child: const Row(
                      children: [
                        Icon(Icons.lock, size: 18, color: Colors.black54),
                        SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            'Step 2 (Vendor-Customer Agreement & KYC Upload) unlocks only after submitting Step 1.',
                            style: TextStyle(fontSize: 12, color: Colors.black87),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    height: 50,
                    child: ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(backgroundColor: Colors.green[700], foregroundColor: Colors.white),
                      onPressed: _submitting ? null : _submitStep1Assessment,
                      icon: const Icon(Icons.check),
                      label: Text(_submitting ? 'Saving Step 1...' : 'Submit Site Assessment (Step 1)'),
                    ),
                  ),
                ] else ...[
                  Card(
                    color: Colors.green[50],
                    child: ListTile(
                      leading: const Icon(Icons.check_circle, color: Colors.green),
                      title: const Text('Step 1: Site Assessment — Completed', style: TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text(
                        '${_caNumberCtrl.text.trim().isNotEmpty ? 'CA: ${_caNumberCtrl.text.trim()} | ' : ''}Roof: $_roofType | Capacity: ${_capCtrl.text} kW',
                      ),
                      trailing: _assessmentPdfUrl != null
                          ? TextButton(onPressed: () => _openUrl(_assessmentPdfUrl), child: const Text('PDF'))
                          : null,
                    ),
                  ),
                  if (_editPerms['site_assessment'] == true &&
                      (_siteAssessment['id'] ?? _editPerms['site_assessment_form_id']) != null) ...[
                    const SizedBox(height: 6),
                    Align(
                      alignment: Alignment.centerRight,
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final formId = ((_siteAssessment['id'] ?? _editPerms['site_assessment_form_id']) as num).toInt();
                          final res = await showEditFormSheet(
                            context,
                            title: 'Edit Site Assessment Form',
                            fields: siteAssessmentEditFields(_siteAssessment, lead: widget.lead),
                            onSubmit: (vals) => FormEditApi.updateSiteAssessment(formId, vals),
                          );
                          if (res != null) {
                            await _hydrateFromBackend();
                          }
                        },
                        icon: const Icon(Icons.edit_outlined, size: 16),
                        label: const Text('Edit Site Assessment'),
                      ),
                    ),
                  ],
                  const SizedBox(height: 14),
                  if (!_hasVendorAgreement) ...[
                    const Text(
                      'Step 2: Vendor-Customer Agreement Form & KYC Upload',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                    ),
                    const SizedBox(height: 8),
                    ...step2DocItems.map((e) {
                      final key = e['key'] as String;
                      final allowPdf = e['pdf'] as bool;
                      return _buildArtifactCard(
                        key: key,
                        label: e['label'] as String,
                        localMap: _step2Files,
                        allowPdf: allowPdf,
                      );
                    }),
                    const SizedBox(height: 14),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text('Consumer Digital Signature *', style: TextStyle(fontWeight: FontWeight.bold)),
                        TextButton(onPressed: _sigController.clear, child: const Text('Clear')),
                      ],
                    ),
                    Container(
                      height: 140,
                      decoration: BoxDecoration(border: Border.all(color: Colors.grey), borderRadius: BorderRadius.circular(12)),
                      child: Signature(controller: _sigController, backgroundColor: Colors.white),
                    ),
                    const SizedBox(height: 16),
                    SizedBox(
                      height: 50,
                      child: ElevatedButton.icon(
                        style: ElevatedButton.styleFrom(backgroundColor: Colors.blue[700], foregroundColor: Colors.white),
                        onPressed: _submitting ? null : _submitStep2Agreement,
                        icon: const Icon(Icons.rocket_launch),
                        label: Text(_submitting ? 'Uploading Agreement...' : 'Submit & Forward to Manager'),
                      ),
                    ),
                  ] else ...[
                    Card(
                      color: Colors.green[50],
                      child: ListTile(
                        leading: const Icon(Icons.verified, color: Colors.green),
                        title: const Text('Step 2: Vendor-Customer Agreement — Completed', style: TextStyle(fontWeight: FontWeight.bold)),
                        subtitle: Text('Project ${_createdProjectCode ?? ''} submitted for Manager review'),
                        trailing: _agreementPdfUrl != null
                            ? TextButton(onPressed: () => _openUrl(_agreementPdfUrl), child: const Text('Agreement'))
                            : null,
                      ),
                    ),
                    if (_uploadedUrls.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: step2DocItems.where((e) => _uploadedUrls.containsKey(e['key'])).map((e) {
                          final k = e['key'] as String;
                          final url = _uploadedUrls[k]!;
                          final mapUrl = _uploadedMapUrls[k];
                          final isPdf = url.toLowerCase().endsWith('.pdf');
                          return Card(
                            child: Padding(
                              padding: const EdgeInsets.all(8),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  if (!isPdf)
                                    LazyR2Image(url: url, width: 40, height: 40, onTap: () => _openUrl(url))
                                  else
                                    const Icon(Icons.picture_as_pdf, color: Colors.red),
                                  const SizedBox(width: 8),
                                  Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text((e['label'] as String).replaceAll(' *', ''), style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
                                      if (canViewLocationLink && mapUrl != null && mapUrl.isNotEmpty)
                                        InkWell(
                                          onTap: () => _openRawMapUrl(mapUrl),
                                          child: const Text(
                                            'Open Location Link',
                                            style: TextStyle(fontSize: 10, color: Colors.blue, decoration: TextDecoration.underline),
                                          ),
                                        ),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                          );
                        }).toList(),
                      ),
                    ],
                    if (_projectId != null && parsePermissionStringList(_editPerms['kyc_slots']).isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Align(
                        alignment: Alignment.centerRight,
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final ok = await showReplaceDocumentsSheet(
                              context,
                              projectId: _projectId!,
                              allowedSlots: parsePermissionStringList(_editPerms['kyc_slots']),
                            );
                            if (ok) {
                              await _hydrateFromBackend();
                            }
                          },
                          icon: const Icon(Icons.upload_file, size: 16),
                          label: const Text('Replace KYC / Agreement Files'),
                        ),
                      ),
                    ],
                  ],
                ],
                if (_visitQuotations.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  const Text('Saved Quotations', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                  const SizedBox(height: 6),
                  ..._visitQuotations.map((raw) {
                    final q = Map<String, dynamic>.from(raw as Map);
                    final qId = (q['id'] as num?)?.toInt();
                    final editable = qId != null && parsePermissionIntList(_editPerms['quotation_ids']).contains(qId);
                    final pdfUrl = (q['download_url'] ?? q['pdf_r2_url'])?.toString();
                    final waUrl = q['whatsapp_share_url']?.toString();
                    return Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: Padding(
                        padding: const EdgeInsets.all(10),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Expanded(
                                  child: Text(
                                    '${q['quote_number'] ?? ''} • Rs. ${q['net_payable'] ?? '-'}',
                                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                                  ),
                                ),
                                if (editable)
                                  IconButton(
                                    icon: const Icon(Icons.edit_outlined, size: 18),
                                    tooltip: 'Edit Quotation',
                                    onPressed: () async {
                                      final res = await showEditFormSheet(
                                        context,
                                        title: 'Edit Quotation (${q['quote_number'] ?? ''})',
                                        fields: quotationEditFields(q),
                                        onSubmit: (vals) => FormEditApi.updateQuotation(qId, vals),
                                      );
                                      if (res != null) {
                                        await _hydrateFromBackend();
                                      }
                                    },
                                  ),
                              ],
                            ),
                            const SizedBox(height: 6),
                            Wrap(
                              spacing: 8,
                              runSpacing: 6,
                              children: [
                                if (pdfUrl != null && pdfUrl.isNotEmpty)
                                  ElevatedButton.icon(
                                    style: ElevatedButton.styleFrom(
                                      backgroundColor: const Color(0xFFF59E0B),
                                      foregroundColor: const Color(0xFF0F172A),
                                    ),
                                    onPressed: () => _openUrl(pdfUrl),
                                    icon: const Icon(Icons.picture_as_pdf, size: 15),
                                    label: const Text('Download PDF', style: TextStyle(fontSize: 12)),
                                  ),
                                if (waUrl != null && waUrl.isNotEmpty)
                                  ElevatedButton.icon(
                                    style: ElevatedButton.styleFrom(
                                      backgroundColor: Colors.green[700],
                                      foregroundColor: Colors.white,
                                    ),
                                    onPressed: () async {
                                      if (qId != null) {
                                        try {
                                          await ApiClient.instance.post('/quotations/$qId/share-whatsapp', data: const {});
                                        } catch (_) {}
                                      }
                                      await _openRawMapUrl(waUrl);
                                    },
                                    icon: const Icon(Icons.share, size: 15),
                                    label: const Text('Share on WhatsApp', style: TextStyle(fontSize: 12)),
                                  ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    );
                  }),
                ],
              ],
            ),
    );
  }

  Widget _buildArtifactCard({
    required String key,
    required String label,
    required Map<String, File> localMap,
    required bool allowPdf,
  }) {
    final canViewLocationLink = context.watch<AuthProvider>().canViewConsumerLocationLink;
    final uploading = _uploadingKeys.contains(key);
    final uploadedUrl = _uploadedUrls[key];
    final mapUrl = _uploadedMapUrls[key];
    final hasFile = uploadedUrl != null || localMap.containsKey(key);
    final isPdf = uploadedUrl != null && uploadedUrl.toLowerCase().endsWith('.pdf');
    final btnLabel = allowPdf
        ? (hasFile ? 'Replace' : 'Pick PDF/Img')
        : (hasFile ? 'Retake' : 'Capture');

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.all(10),
        child: Row(
          children: [
            if (uploading)
              const SizedBox(
                width: 44,
                height: 44,
                child: Center(child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))),
              )
            else if (uploadedUrl != null && !isPdf)
              LazyR2Image(
                url: uploadedUrl,
                width: 44,
                height: 44,
                onTap: () => _openUrl(uploadedUrl),
              )
            else
              Icon(
                hasFile ? Icons.check_circle : (allowPdf ? Icons.upload_file : Icons.add_a_photo),
                color: hasFile ? Colors.green : Colors.orange,
                size: 28,
              ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                  const SizedBox(height: 2),
                  Wrap(
                    spacing: 8,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        uploading ? 'Uploading...' : (hasFile ? 'Uploaded' : 'Pending'),
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.bold,
                          color: uploading ? Colors.blue : (hasFile ? Colors.green[800] : Colors.amber[900]),
                        ),
                      ),
                      if (canViewLocationLink && !uploading && mapUrl != null && mapUrl.isNotEmpty)
                        InkWell(
                          onTap: () => _openRawMapUrl(mapUrl),
                          child: const Text(
                            'Open Location Link',
                            style: TextStyle(fontSize: 11, color: Colors.blue, fontWeight: FontWeight.w600, decoration: TextDecoration.underline),
                          ),
                        ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            ElevatedButton(
              onPressed: uploading ? null : () => _captureAndUploadArtifact(localMap, key, allowPdf: allowPdf),
              child: Text(btnLabel),
            ),
          ],
        ),
      ),
    );
  }
}
