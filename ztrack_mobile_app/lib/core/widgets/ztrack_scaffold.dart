import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../l10n/app_strings.dart';
import '../state/auth_provider.dart';

class ZtrackScaffold extends StatelessWidget {
  final String title;
  final Widget body;
  final Widget? floatingActionButton;
  final List<Widget>? extraActions;

  const ZtrackScaffold({
    super.key,
    required this.title,
    required this.body,
    this.floatingActionButton,
    this.extraActions,
  });

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final strings = AppStrings(auth.language);

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
            if (auth.user != null)
              Text(
                '${auth.user!['name']} (${auth.effectiveRole.replaceAll('_', ' ').toUpperCase()})',
                style: const TextStyle(fontSize: 11, color: Color(0xFFFCD34D)),
              ),
          ],
        ),
        actions: [
          if (extraActions != null) ...extraActions!,
          TextButton.icon(
            onPressed: () => auth.toggleLanguage(),
            icon: const Icon(Icons.translate, color: Color(0xFFFCD34D), size: 18),
            label: Text(
              strings.languageToggle,
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12),
            ),
          ),
          IconButton(
            tooltip: strings.logout,
            icon: const Icon(Icons.logout_rounded),
            onPressed: () => auth.logout(),
          ),
        ],
      ),
      body: body,
      floatingActionButton: floatingActionButton,
    );
  }
}
