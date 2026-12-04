import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/l10n/app_strings.dart';
import '../../core/routing/app_routes.dart';
import '../../core/state/auth_provider.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> with SingleTickerProviderStateMixin {
  late TabController _tabController;
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _pinCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
  }

  @override
  void dispose() {
    _tabController.dispose();
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _phoneCtrl.dispose();
    _pinCtrl.dispose();
    super.dispose();
  }

  Future<void> _performAuth(AuthProvider auth, Future<bool> Function() action) async {
    final ok = await action();
    if (ok && mounted) {
      AppRoutes.replaceWithRoleHome(context, auth.effectiveRole);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final s = AppStrings(auth.language);

    return Scaffold(
      backgroundColor: const Color(0xFF0F172A),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: Card(
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(10),
                          child: Image.asset(
                            'assets/branding/ztrack_logo.png',
                            width: 42,
                            height: 42,
                            fit: BoxFit.contain,
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                s.appTitle,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                              ),
                              Text(
                                s.loginTitle,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(fontSize: 12, color: Colors.grey[600]),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        ActionChip(
                          avatar: const Icon(Icons.translate, size: 16),
                          label: Text(s.languageToggle),
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                          materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                          onPressed: () => auth.toggleLanguage(),
                        ),
                      ],
                    ),
                    const SizedBox(height: 20),
                    TabBar(
                      controller: _tabController,
                      labelColor: const Color(0xFF0F172A),
                      indicatorColor: const Color(0xFFF59E0B),
                      tabs: [
                        Tab(icon: const Icon(Icons.email_outlined), text: s.emailLoginTab),
                        Tab(icon: const Icon(Icons.pin_outlined), text: s.pinLoginTab),
                      ],
                    ),
                    const SizedBox(height: 16),
                    if (auth.error != null)
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(10),
                        margin: const EdgeInsets.only(bottom: 12),
                        decoration: BoxDecoration(color: Colors.red[50], borderRadius: BorderRadius.circular(10)),
                        child: Text(auth.error!, style: TextStyle(color: Colors.red[800], fontSize: 12)),
                      ),
                    SizedBox(
                      height: 220,
                      child: TabBarView(
                        controller: _tabController,
                        children: [
                          Column(
                            children: [
                              TextField(
                                controller: _emailCtrl,
                                keyboardType: TextInputType.emailAddress,
                                decoration: const InputDecoration(
                                  labelText: 'Work Email',
                                  prefixIcon: Icon(Icons.alternate_email),
                                ),
                              ),
                              const SizedBox(height: 12),
                              TextField(
                                controller: _passwordCtrl,
                                obscureText: true,
                                decoration: const InputDecoration(
                                  labelText: 'Password',
                                  prefixIcon: Icon(Icons.lock_outline),
                                ),
                              ),
                              const Spacer(),
                              SizedBox(
                                width: double.infinity,
                                height: 48,
                                child: ElevatedButton.icon(
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: const Color(0xFF0F172A),
                                    foregroundColor: Colors.white,
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                  ),
                                  onPressed: auth.loading
                                      ? null
                                      : () => _performAuth(
                                            auth,
                                            () => auth.loginWithEmail(_emailCtrl.text, _passwordCtrl.text),
                                          ),
                                  icon: const Icon(Icons.login),
                                  label: Text(auth.loading ? '...' : s.signIn),
                                ),
                              ),
                            ],
                          ),
                          Column(
                            children: [
                              TextField(
                                controller: _phoneCtrl,
                                keyboardType: TextInputType.phone,
                                decoration: InputDecoration(
                                  labelText: s.phoneLabel,
                                  prefixIcon: const Icon(Icons.phone_android),
                                ),
                              ),
                              const SizedBox(height: 12),
                              TextField(
                                controller: _pinCtrl,
                                keyboardType: TextInputType.number,
                                maxLength: 4,
                                obscureText: true,
                                decoration: InputDecoration(
                                  labelText: s.pinLabel,
                                  prefixIcon: const Icon(Icons.dialpad),
                                  counterText: '',
                                ),
                              ),
                              const Spacer(),
                              SizedBox(
                                width: double.infinity,
                                height: 48,
                                child: ElevatedButton.icon(
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: const Color(0xFFF59E0B),
                                    foregroundColor: const Color(0xFF0F172A),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                  ),
                                  onPressed: auth.loading
                                      ? null
                                      : () => _performAuth(
                                            auth,
                                            () => auth.loginWithPin(_phoneCtrl.text, _pinCtrl.text),
                                          ),
                                  icon: const Icon(Icons.verified_user),
                                  label: Text(auth.loading ? '...' : s.signIn, style: const TextStyle(fontWeight: FontWeight.bold)),
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
