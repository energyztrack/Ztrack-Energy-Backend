import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../l10n/app_strings.dart';
import '../routing/app_routes.dart';
import '../state/auth_provider.dart';

class ZtrackScaffold extends StatefulWidget {
  final String title;
  final Widget body;
  final Widget? floatingActionButton;
  final List<Widget>? extraActions;
  final Widget? drawer;
  final bool Function()? onRootBack;

  const ZtrackScaffold({
    super.key,
    required this.title,
    required this.body,
    this.floatingActionButton,
    this.extraActions,
    this.drawer,
    this.onRootBack,
  });

  @override
  State<ZtrackScaffold> createState() => _ZtrackScaffoldState();
}

class _ZtrackScaffoldState extends State<ZtrackScaffold> {
  final GlobalKey<ScaffoldState> _scaffoldKey = GlobalKey<ScaffoldState>();
  bool _backExitPending = false;
  Timer? _backExitTimer;

  @override
  void dispose() {
    _backExitTimer?.cancel();
    super.dispose();
  }

  void _handleBack(bool didPop) {
    if (didPop) return;
    if (_scaffoldKey.currentState?.isDrawerOpen ?? false) {
      _scaffoldKey.currentState!.closeDrawer();
      return;
    }
    final navigator = Navigator.of(context);
    if (navigator.canPop()) {
      navigator.pop();
      return;
    }
    if (widget.onRootBack?.call() == true) {
      return;
    }
    if (!_backExitPending) {
      _backExitPending = true;
      _backExitTimer?.cancel();
      _backExitTimer = Timer(const Duration(seconds: 2), () {
        _backExitPending = false;
      });
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text('Press back again to exit / बाहर निकलने के लिए फिर से बैक दबाएं'),
            duration: Duration(seconds: 2),
          ),
        );
      return;
    }
    _backExitTimer?.cancel();
    SystemNavigator.pop();
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final strings = AppStrings(auth.language);

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) => _handleBack(didPop),
      child: Scaffold(
        key: _scaffoldKey,
        drawer: widget.drawer,
        appBar: AppBar(
          titleSpacing: widget.drawer != null ? 0 : 12,
          title: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(2),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: Image.asset(
                    'assets/branding/ztrack_logo.png',
                    width: 36,
                    height: 36,
                    fit: BoxFit.contain,
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      widget.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                    ),
                    if (auth.user != null)
                      Text(
                        '${auth.user!['name']} (${auth.effectiveRole.replaceAll('_', ' ').toUpperCase()})',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 11, color: Color(0xFFFCD34D)),
                      ),
                  ],
                ),
              ),
            ],
          ),
          actions: [
            if (widget.extraActions != null) ...widget.extraActions!,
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
              onPressed: auth.loggingOut
                  ? null
                  : () async {
                      await auth.logout();
                      if (!context.mounted) return;
                      AppRoutes.resetToLogin(context);
                    },
            ),
          ],
        ),
        body: widget.body,
        floatingActionButton: widget.floatingActionButton,
      ),
    );
  }
}
