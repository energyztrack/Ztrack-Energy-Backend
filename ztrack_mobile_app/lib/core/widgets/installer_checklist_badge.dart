import 'package:flutter/material.dart';

class InstallerChecklistSignoffBadge extends StatelessWidget {
  final Map<String, dynamic>? checklist;
  final bool compact;

  const InstallerChecklistSignoffBadge({
    super.key,
    required this.checklist,
    this.compact = false,
  });

  @override
  Widget build(BuildContext context) {
    if (checklist == null || checklist!['verified'] != true) {
      return const SizedBox.shrink();
    }

    final checkedCount = (checklist!['checked_count'] as num?)?.toInt() ?? 13;
    final totalCount = (checklist!['total_count'] as num?)?.toInt() ?? 13;
    final verifierName = checklist!['verified_by_name']?.toString().trim();
    final rawAt = checklist!['verified_at']?.toString().trim() ?? '';
    final dateShort = rawAt.length >= 16 ? rawAt.substring(0, 16).replaceAll('T', ' ') : rawAt;
    final items = List<dynamic>.from(checklist!['items'] ?? const []);

    if (compact) {
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        decoration: BoxDecoration(
          color: const Color(0xFFD1FAE5),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: const Color(0xFF059669)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.verified_user, size: 13, color: Color(0xFF065F46)),
            const SizedBox(width: 4),
            Text(
              '$checkedCount/$totalCount QA Signed Off',
              style: const TextStyle(
                fontSize: 10.5,
                fontWeight: FontWeight.bold,
                color: Color(0xFF065F46),
              ),
            ),
          ],
        ),
      );
    }

    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: items.isEmpty ? null : () => _showChecklistModal(context, items, verifierName, dateShort),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          color: const Color(0xFFECFDF5),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: const Color(0xFF10B981)),
        ),
        child: Row(
          children: [
            const Icon(Icons.verified_user, color: Color(0xFF059669), size: 22),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '$checkedCount/$totalCount Final QA Checklist Verified',
                    style: const TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFF065F46),
                    ),
                  ),
                  if ((verifierName != null && verifierName.isNotEmpty) || dateShort.isNotEmpty)
                    Text(
                      [
                        if (verifierName != null && verifierName.isNotEmpty) 'By $verifierName',
                        if (dateShort.isNotEmpty) dateShort,
                      ].join(' • '),
                      style: const TextStyle(fontSize: 11, color: Color(0xFF047857)),
                    ),
                ],
              ),
            ),
            if (items.isNotEmpty)
              const Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'View 13',
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFF047857),
                    ),
                  ),
                  SizedBox(width: 2),
                  Icon(Icons.chevron_right, size: 16, color: Color(0xFF047857)),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _showChecklistModal(
    BuildContext context,
    List<dynamic> items,
    String? verifierName,
    String dateShort,
  ) async {
    await showDialog<void>(
      context: context,
      builder: (ctx) => Dialog(
        insetPadding: const EdgeInsets.all(14),
        clipBehavior: Clip.antiAlias,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxHeight: 560, maxWidth: 460),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              AppBar(
                title: const Text('13-Point Installer QA Sign-Off', style: TextStyle(fontSize: 15)),
                automaticallyImplyLeading: false,
                actions: [
                  IconButton(
                    icon: const Icon(Icons.close),
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              if ((verifierName != null && verifierName.isNotEmpty) || dateShort.isNotEmpty)
                Container(
                  width: double.infinity,
                  color: const Color(0xFFECFDF5),
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  child: Text(
                    [
                      if (verifierName != null && verifierName.isNotEmpty) 'Verified by: $verifierName',
                      if (dateShort.isNotEmpty) 'At: $dateShort',
                    ].join(' • '),
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFF065F46),
                    ),
                  ),
                ),
              Flexible(
                child: ListView.separated(
                  shrinkWrap: true,
                  padding: const EdgeInsets.all(10),
                  itemCount: items.length,
                  separatorBuilder: (_, __) => const Divider(height: 1),
                  itemBuilder: (_, idx) {
                    final row = items[idx] is Map ? Map<String, dynamic>.from(items[idx] as Map) : <String, dynamic>{};
                    final numIndex = (row['index'] as num?)?.toInt() ?? (idx + 1);
                    final en = row['en']?.toString() ?? 'Item $numIndex';
                    final hi = row['hi']?.toString() ?? '';
                    return ListTile(
                      dense: true,
                      leading: const Icon(Icons.check_box, color: Color(0xFF059669), size: 20),
                      title: Text('$numIndex. $en', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                      subtitle: hi.isNotEmpty ? Text(hi, style: const TextStyle(fontSize: 11)) : null,
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
