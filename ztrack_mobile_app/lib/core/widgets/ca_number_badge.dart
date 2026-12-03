import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Displays a copyable CA Number (Consumer Account Number) badge when available.
class CaNumberBadge extends StatelessWidget {
  final String? caNumber;
  final void Function(String message)? onCopied;

  const CaNumberBadge({
    super.key,
    required this.caNumber,
    this.onCopied,
  });

  @override
  Widget build(BuildContext context) {
    final trimmed = caNumber?.trim() ?? '';
    if (trimmed.isEmpty) return const SizedBox.shrink();

    return InkWell(
      onTap: () {
        Clipboard.setData(ClipboardData(text: trimmed));
        final msg = 'CA Number copied: $trimmed';
        if (onCopied != null) {
          onCopied!(msg);
        } else {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
        }
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
        decoration: BoxDecoration(
          color: const Color(0xFFFEF3C7),
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: const Color(0xFFF59E0B)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              'CA Number: $trimmed',
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.bold,
                color: Color(0xFF78350F),
              ),
            ),
            const SizedBox(width: 6),
            const Icon(Icons.copy, size: 14, color: Color(0xFF78350F)),
          ],
        ),
      ),
    );
  }
}
