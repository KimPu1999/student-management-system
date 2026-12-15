import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

const apiBaseUrl = String.fromEnvironment('EDUCORE_API_URL', defaultValue: 'http://10.0.2.2:8000');

final apiProvider = Provider<Dio>((ref) => Dio(BaseOptions(baseUrl: apiBaseUrl, headers: {'Accept': 'application/json'})));
final storageProvider = Provider<FlutterSecureStorage>((ref) => const FlutterSecureStorage());
final sessionProvider = StateNotifierProvider<SessionController, MobileSession?>((ref) => SessionController(ref.read(apiProvider), ref.read(storageProvider)));

class Workspace {
  final String id; final String name; final List<String> roles; final bool platform;
  const Workspace({required this.id, required this.name, this.roles = const [], this.platform = false});
}

class MobileSession {
  final String token; final String name; final String email; final List<Workspace> workspaces; final String? workspaceId; final String? expiresAt;
  const MobileSession({required this.token, required this.name, required this.email, required this.workspaces, this.workspaceId, this.expiresAt});
  MobileSession copyWith({String? workspaceId}) => MobileSession(token: token, name: name, email: email, workspaces: workspaces, workspaceId: workspaceId ?? this.workspaceId, expiresAt: expiresAt);
}

class SessionController extends StateNotifier<MobileSession?> {
  final Dio dio; final FlutterSecureStorage storage;
  SessionController(this.dio, this.storage) : super(null) { unawaited(restore()); }

  Future<String?> login(String email, String password) async {
    final tokenResponse = await dio.post('/api/v1/auth/token', data: {'email': email, 'password': password, 'device_name': 'educore-mobile'});
    if (tokenResponse.statusCode == 202 && tokenResponse.data['code'] == 'MFA_REQUIRED') return tokenResponse.data['data']['challenge_id'] as String;
    final data = tokenResponse.data['data'] as Map<String, dynamic>;
    await _completeLogin(data['token'] as String, expiresAt: data['expires_at']?.toString());
    return null;
  }

  Future<void> verifyMfa(String challengeId, {String? code, String? recoveryCode}) async {
    final payload = <String, dynamic>{'challenge_id': challengeId};
    if (code != null && code.isNotEmpty) payload['code'] = code;
    if (recoveryCode != null && recoveryCode.isNotEmpty) payload['recovery_code'] = recoveryCode;
    final response = await dio.post('/api/v1/auth/mfa/verify', data: payload);
    final data = response.data['data'] as Map<String, dynamic>;
    await _completeLogin(data['token'] as String, expiresAt: data['expires_at']?.toString());
  }

  Future<void> restore() async {
    final token = await storage.read(key: 'access_token');
    if (token == null || token.isEmpty) return;
    final expiresAt = await storage.read(key: 'access_token_expires_at');
    final expiry = expiresAt == null ? null : DateTime.tryParse(expiresAt);
    if (expiry != null && expiry.isBefore(DateTime.now().toUtc())) {
      await _clearLocalSession();
      return;
    }
    try {
      await _completeLogin(token, expiresAt: expiresAt);
    } on DioException {
      await _clearLocalSession();
    }
  }

  Future<void> _completeLogin(String token, {String? expiresAt}) async {
    await storage.write(key: 'access_token', value: token);
    if (expiresAt != null && expiresAt.isNotEmpty) await storage.write(key: 'access_token_expires_at', value: expiresAt);
    try {
      final me = await dio.get('/api/v1/auth/me', options: Options(headers: {'Authorization': 'Bearer $token'}));
      final data = me.data['data'] as Map<String, dynamic>;
      final user = (data['user'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
      final memberships = (data['memberships'] as List<dynamic>? ?? []).map((raw) { final item = raw as Map<String, dynamic>; return Workspace(id: item['id'] as String, name: item['name'] as String, roles: (item['roles'] as List<dynamic>? ?? []).map((role) => role.toString()).toList()); }).toList();
      final isPlatformAdmin = data['is_platform_admin'] == true;
      final workspaces = <Workspace>[if (isPlatformAdmin) const Workspace(id: 'platform', name: 'Platform administration', roles: ['platform-super-admin'], platform: true), ...memberships];
      final selected = await storage.read(key: 'tenant_id');
      final selectedWorkspace = selected != null && workspaces.any((workspace) => workspace.id == selected) ? selected : null;
      if (selected != null && selectedWorkspace == null) await storage.delete(key: 'tenant_id');
      state = MobileSession(token: token, name: (user['name'] as String?) ?? 'EDUCORE user', email: (user['email'] as String?) ?? '', workspaces: workspaces, workspaceId: selectedWorkspace, expiresAt: expiresAt);
    } catch (error) {
      await _clearLocalSession();
      rethrow;
    }
  }

  Future<void> selectWorkspace(Workspace workspace) async { await storage.write(key: 'tenant_id', value: workspace.id); if (state != null) state = state!.copyWith(workspaceId: workspace.id); }
  Future<void> logout() async {
    final token = state?.token ?? await storage.read(key: 'access_token');
    if (token != null && token.isNotEmpty) {
      try { await dio.post('/api/v1/auth/logout', options: Options(headers: {'Authorization': 'Bearer $token'})); } on DioException { /* local purge still completes offline logout */ }
    }
    await _clearLocalSession();
  }

  Future<void> _clearLocalSession() async {
    await storage.delete(key: 'access_token');
    await storage.delete(key: 'access_token_expires_at');
    await storage.delete(key: 'tenant_id');
    state = null;
  }
}

final routerProvider = Provider<GoRouter>((ref) => GoRouter(
  initialLocation: '/login',
  routes: [
    GoRoute(path: '/login', builder: (_, __) => const LoginPage()),
    GoRoute(path: '/mfa', builder: (_, state) { final challengeId = state.extra?.toString() ?? ''; return challengeId.isEmpty ? const LoginPage() : MfaPage(challengeId: challengeId); }),
    GoRoute(path: '/workspace-selection', builder: (_, __) => const WorkspaceSelectionPage()),
    GoRoute(path: '/platform/home', builder: (_, __) => const PlatformHomePage()),
    GoRoute(path: '/student/home', builder: (_, __) => const StudentHomePage()),
    GoRoute(path: '/teacher/home', builder: (_, __) => const PortalHomePage(role: 'Teacher')),
    GoRoute(path: '/guardian/home', builder: (_, __) => const PortalHomePage(role: 'Guardian')),
    GoRoute(path: '/portal/resource/:resource', builder: (_, state) => PortalResourcePage(resource: state.pathParameters['resource'] ?? 'notifications', portalType: state.uri.queryParameters['portal_type'] ?? 'student')),
    GoRoute(path: '/profile', builder: (_, __) => const ProfilePage()),
    GoRoute(path: '/settings', builder: (_, __) => const SettingsPage()),
    GoRoute(path: '/sync-status', builder: (_, __) => const SyncStatusPage()),
  ],
));

void main() => runApp(const ProviderScope(child: EducoreApp()));

class EducoreApp extends ConsumerWidget {
  const EducoreApp({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) => MaterialApp.router(
    title: 'EDUCORE', debugShowCheckedModeBanner: false,
    theme: ThemeData(colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF4F46E5), brightness: Brightness.light), useMaterial3: true),
    darkTheme: ThemeData(colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF4F46E5), brightness: Brightness.dark), useMaterial3: true),
    routerConfig: ref.watch(routerProvider),
  );
}

class LoginPage extends ConsumerStatefulWidget {
  const LoginPage({super.key});
  @override ConsumerState<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends ConsumerState<LoginPage> {
  final formKey = GlobalKey<FormState>(); final email = TextEditingController(); final password = TextEditingController();
  bool busy = false; String? error;
  @override void dispose() { email.dispose(); password.dispose(); super.dispose(); }
  Future<void> submit() async {
    if (!formKey.currentState!.validate()) return;
    setState(() { busy = true; error = null; });
    try { final challenge = await ref.read(sessionProvider.notifier).login(email.text.trim(), password.text); if (mounted) context.go(challenge == null ? '/workspace-selection' : '/mfa', extra: challenge); }
    on DioException catch (exception) { setState(() => error = exception.response?.data?['message']?.toString() ?? 'Unable to connect to EDUCORE.'); }
    finally { if (mounted) setState(() => busy = false); }
  }
  @override
  Widget build(BuildContext context) => Scaffold(body: SafeArea(child: Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 430), child: Padding(padding: const EdgeInsets.all(24), child: Form(key: formKey, child: Column(mainAxisSize: MainAxisSize.min, children: [const Icon(Icons.school_outlined, size: 64), const SizedBox(height: 20), Text('EDUCORE', style: Theme.of(context).textTheme.headlineMedium), const SizedBox(height: 8), const Text('Secure sign in'), const SizedBox(height: 28), TextFormField(controller: email, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email address', border: OutlineInputBorder()), validator: (value) => value != null && value.contains('@') ? null : 'Enter a valid email address'), const SizedBox(height: 14), TextFormField(controller: password, obscureText: true, decoration: const InputDecoration(labelText: 'Password', border: OutlineInputBorder()), validator: (value) => value != null && value.length >= 8 ? null : 'Password must be at least 8 characters'), if (error != null) Padding(padding: const EdgeInsets.only(top: 14), child: Text(error!, style: TextStyle(color: Theme.of(context).colorScheme.error))), const SizedBox(height: 20), SizedBox(width: double.infinity, child: FilledButton(onPressed: busy ? null : submit, child: Text(busy ? 'Signing in…' : 'Sign in')))]))))));
}

class MfaPage extends ConsumerStatefulWidget {
  final String challengeId;
  const MfaPage({super.key, required this.challengeId});
  @override ConsumerState<MfaPage> createState() => _MfaPageState();
}

class _MfaPageState extends ConsumerState<MfaPage> {
  final code = TextEditingController(); final recoveryCode = TextEditingController(); bool busy = false; String? error;
  @override void dispose() { code.dispose(); recoveryCode.dispose(); super.dispose(); }
  Future<void> submit() async {
    final totp = code.text.trim(); final recovery = recoveryCode.text.trim();
    if (totp.length != 6 && recovery.isEmpty) { setState(() => error = 'Enter a six-digit authenticator code or a recovery code.'); return; }
    setState(() { busy = true; error = null; });
    try { await ref.read(sessionProvider.notifier).verifyMfa(widget.challengeId, code: totp.length == 6 ? totp : null, recoveryCode: recovery.isEmpty ? null : recovery); if (mounted) context.go('/workspace-selection'); }
    on DioException catch (exception) { setState(() => error = exception.response?.data?['message']?.toString() ?? 'MFA verification failed.'); }
    finally { if (mounted) setState(() => busy = false); }
  }
  @override Widget build(BuildContext context) => Scaffold(body: SafeArea(child: Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 430), child: Padding(padding: const EdgeInsets.all(24), child: Column(mainAxisSize: MainAxisSize.min, children: [const Icon(Icons.security, size: 64), const SizedBox(height: 20), Text('Verify sign in', style: Theme.of(context).textTheme.headlineMedium), const SizedBox(height: 8), const Text('Enter the code from your authenticator app or use a recovery code.'), const SizedBox(height: 24), TextField(controller: code, keyboardType: TextInputType.number, maxLength: 6, decoration: const InputDecoration(labelText: 'Authenticator code', border: OutlineInputBorder()), onSubmitted: (_) => submit()), const SizedBox(height: 8), TextField(controller: recoveryCode, decoration: const InputDecoration(labelText: 'Recovery code', border: OutlineInputBorder()), onSubmitted: (_) => submit()), if (error != null) Padding(padding: const EdgeInsets.only(top: 10), child: Text(error!, style: TextStyle(color: Theme.of(context).colorScheme.error))), const SizedBox(height: 16), SizedBox(width: double.infinity, child: FilledButton(onPressed: busy ? null : submit, child: Text(busy ? 'Verifying…' : 'Verify'))]))))));
}

class WorkspaceSelectionPage extends ConsumerWidget {
  const WorkspaceSelectionPage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) { final session = ref.watch(sessionProvider); final workspaces = session?.workspaces ?? []; const routes = {'student': '/student/home', 'teacher': '/teacher/home', 'guardian': '/guardian/home'}; const roleAliases = {'student': {'student', 'learner', 'student-portal'}, 'teacher': {'teacher', 'teacher-portal', 'staff', 'employee'}, 'guardian': {'guardian', 'parent', 'guardian-portal'}}; return Scaffold(appBar: AppBar(title: const Text('Choose workspace'), actions: [IconButton(onPressed: () async { await ref.read(sessionProvider.notifier).logout(); if (context.mounted) context.go('/login'); }, icon: const Icon(Icons.logout))]), body: workspaces.isEmpty ? const Center(child: Text('No authorized school workspace is available.')) : ListView(padding: const EdgeInsets.all(20), children: workspaces.map((workspace) { final assignedRoles = workspace.roles.map((role) => role.toLowerCase()).toSet(); final available = routes.keys.where((role) => assignedRoles.intersection(roleAliases[role]!).isNotEmpty).toList(); return Card(child: Column(children: [ListTile(title: Text(workspace.name), subtitle: Text(workspace.platform ? 'Platform administration' : workspace.roles.isEmpty ? 'No portal role is assigned' : workspace.roles.join(', '))), if (workspace.platform) ListTile(title: const Text('Open platform administration'), trailing: const Icon(Icons.chevron_right), onTap: () async { await ref.read(sessionProvider.notifier).selectWorkspace(workspace); if (context.mounted) context.go('/platform/home'); }), ...available.map((role) => ListTile(title: Text('Open ${role[0].toUpperCase()}${role.substring(1)} portal'), trailing: const Icon(Icons.chevron_right), onTap: () async { await ref.read(sessionProvider.notifier).selectWorkspace(workspace); if (context.mounted) context.go(routes[role]!); }))])); }).toList()); }
}

class PlatformHomePage extends ConsumerWidget {
  const PlatformHomePage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    if (session == null || session.workspaceId != 'platform') return const Scaffold(body: Center(child: Text('Choose platform administration first.')));
    final future = ref.read(apiProvider).get('/api/v1/platform/overview', options: Options(headers: {'Authorization': 'Bearer ${session.token}'}));
    return Scaffold(appBar: AppBar(title: const Text('Platform administration'), actions: [IconButton(onPressed: () async { await ref.read(sessionProvider.notifier).logout(); if (context.mounted) context.go('/login'); }, icon: const Icon(Icons.logout))]), body: FutureBuilder<Response<dynamic>>(future: future, builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
      if (snapshot.hasError) return Center(child: Text('Platform data is unavailable.', style: TextStyle(color: Theme.of(context).colorScheme.error)));
      final data = snapshot.data?.data?['data'] as Map<String, dynamic>? ?? {};
      final metrics = {'Schools': data['tenants'], 'Users': data['users'], 'Students': data['students'], 'Teachers': data['teachers'], 'Branches': data['branches']};
      return ListView(padding: const EdgeInsets.all(20), children: [Text('Welcome, ${session.name}', style: Theme.of(context).textTheme.headlineSmall), const SizedBox(height: 18), ...metrics.entries.map((entry) => Card(child: ListTile(title: Text(entry.key), trailing: Text('${entry.value ?? 0}')))), const SizedBox(height: 12), const Text('Create and manage school workspaces from the web administration console.')]);
    });
  }
}

class StudentHomePage extends StatelessWidget {
  const StudentHomePage({super.key});
  @override Widget build(BuildContext context) => const PortalHomePage(role: 'Student');
}

class PortalHomePage extends ConsumerWidget {
  final String role;
  const PortalHomePage({super.key, required this.role});

  Future<Response<dynamic>> portal(WidgetRef ref) {
    final session = ref.read(sessionProvider);
    return ref.read(apiProvider).get('/api/v1/portal/overview', queryParameters: {'portal_type': role.toLowerCase()}, options: Options(headers: {'Authorization': 'Bearer ${session?.token}', 'X-Tenant-Id': session?.workspaceId}));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final tenantId = session?.workspaceId;
    if (session == null || tenantId == null) return const Scaffold(body: Center(child: Text('Choose a school workspace first.')));
    return Scaffold(appBar: AppBar(title: Text('$role portal'), actions: [IconButton(onPressed: () => context.go('/profile'), icon: const Icon(Icons.account_circle_outlined)), IconButton(onPressed: () => context.go('/settings'), icon: const Icon(Icons.settings_outlined)), IconButton(onPressed: () => context.go('/sync-status'), icon: const Icon(Icons.sync))]), body: ListView(padding: const EdgeInsets.all(20), children: [Text('Welcome, ${session.name}', style: Theme.of(context).textTheme.headlineSmall), Text(session.email, style: Theme.of(context).textTheme.bodySmall), const SizedBox(height: 18), FutureBuilder<Response<dynamic>>(future: portal(ref), builder: (context, snapshot) { if (snapshot.connectionState == ConnectionState.waiting) return const LinearProgressIndicator(); if (snapshot.hasError) return Text('Portal data is unavailable for this workspace.', style: TextStyle(color: Theme.of(context).colorScheme.error)); final payload = snapshot.data?.data?['data'] as Map<String, dynamic>? ?? {}; final summary = payload['summary'] as Map<String, dynamic>? ?? {}; final links = payload['module_links'] as List<dynamic>? ?? []; return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [PortalSummaryCard(summary: summary), const SizedBox(height: 12), ...links.map((link) => PortalLinkCard(moduleKey: link.toString(), portalType: role.toLowerCase()))]); })]);
  }
}

class PortalLinkCard extends StatelessWidget {
  final String moduleKey; final String portalType;
  const PortalLinkCard({super.key, required this.moduleKey, required this.portalType});
  @override
  Widget build(BuildContext context) {
    final labels = <String, String>{'student-attendance': 'Student attendance', 'teacher-attendance': 'Staff attendance', 'timetable': 'Timetable', 'results': 'Examination results', 'courses': 'LMS courses', 'assignments': 'Assignments', 'outstanding-balances': 'Fees', 'notifications': 'Notifications'};
    final icons = <String, IconData>{'student-attendance': Icons.calendar_today, 'teacher-attendance': Icons.badge, 'timetable': Icons.schedule, 'results': Icons.assessment, 'courses': Icons.school, 'assignments': Icons.assignment, 'outstanding-balances': Icons.payments, 'notifications': Icons.notifications};
    return Card(child: ListTile(onTap: () => context.go('/portal/resource/$moduleKey?portal_type=$portalType'), leading: Icon(icons[moduleKey] ?? Icons.apps), title: Text(labels[moduleKey] ?? moduleKey), subtitle: const Text('Live authorized portal data'), trailing: const Icon(Icons.chevron_right)));
  }
}

class PortalSummaryCard extends StatelessWidget {
  final Map<String, dynamic> summary;
  const PortalSummaryCard({super.key, required this.summary});
  @override
  Widget build(BuildContext context) => Card(child: Padding(padding: const EdgeInsets.all(16), child: Wrap(spacing: 18, runSpacing: 12, children: [Text('Attendance ${summary['attendance']?['rate'] ?? '—'}%'), Text('Results ${summary['results'] ?? 0}'), Text('Courses ${summary['courses'] ?? 0}'), Text('Assignments ${summary['assignments'] ?? 0}'), Text('Fees ${summary['outstanding_balance'] ?? 0}')] )));
}

class PortalResourcePage extends ConsumerWidget {
  final String resource; final String portalType;
  const PortalResourcePage({super.key, required this.resource, required this.portalType});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    if (session == null || session.workspaceId == null) return const Scaffold(body: Center(child: Text('Choose a school workspace first.')));
    final future = ref.read(apiProvider).get('/api/v1/portal/resources/$resource', queryParameters: {'portal_type': portalType}, options: Options(headers: {'Authorization': 'Bearer ${session.token}', 'X-Tenant-Id': session.workspaceId}));
    return Scaffold(appBar: AppBar(title: Text(resource.replaceAll('-', ' '))), body: FutureBuilder<Response<dynamic>>(future: future, builder: (context, snapshot) { if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator()); if (snapshot.hasError) return Center(child: Text('Portal data is unavailable for this workspace.', style: TextStyle(color: Theme.of(context).colorScheme.error))); final records = snapshot.data?.data?['data']?['records'] as List<dynamic>? ?? []; if (records.isEmpty) return const Center(child: Text('No records are available yet.')); return ListView.builder(padding: const EdgeInsets.all(16), itemCount: records.length, itemBuilder: (_, index) { final record = records[index] as Map<String, dynamic>; return Card(child: ListTile(title: Text(record['title_en']?.toString() ?? record['invoice_number']?.toString() ?? record['status']?.toString() ?? resource), subtitle: Text(record.entries.map((entry) => '${entry.key}: ${entry.value}').join(' · '))); }); }));
  }
}

class ProfilePage extends ConsumerWidget {
  const ProfilePage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    if (session == null) return const Scaffold(body: Center(child: Text('Sign in to view your profile.')));
    final future = ref.read(apiProvider).get('/api/v1/auth/profile', options: Options(headers: {'Authorization': 'Bearer ${session.token}'}));
    return Scaffold(appBar: AppBar(title: const Text('Profile')), body: FutureBuilder<Response<dynamic>>(future: future, builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
      if (snapshot.hasError) return Center(child: Text('Profile data is unavailable.', style: TextStyle(color: Theme.of(context).colorScheme.error)));
      final user = snapshot.data?.data?['data']?['user'] as Map<String, dynamic>? ?? {};
      return ListView(padding: const EdgeInsets.all(20), children: [
        ListTile(leading: const Icon(Icons.person), title: Text(user['name']?.toString() ?? session.name), subtitle: Text(user['email']?.toString() ?? session.email)),
        ListTile(leading: const Icon(Icons.verified_user), title: const Text('Email verification'), subtitle: Text(user['email_verified_at'] == null ? 'Verification required' : 'Verified')),
        const Divider(),
        Text('Authorized workspaces', style: Theme.of(context).textTheme.titleMedium),
        ...session.workspaces.map((workspace) => ListTile(leading: const Icon(Icons.business), title: Text(workspace.name), subtitle: Text(workspace.roles.join(', ')))),
      ]);
    }));
  }
}

class SettingsPage extends ConsumerWidget {
  const SettingsPage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    return Scaffold(appBar: AppBar(title: const Text('Settings')), body: ListView(children: [
      const ListTile(leading: Icon(Icons.language), title: Text('Language'), subtitle: Text('English / Myanmar assets are bundled.')),
      const ListTile(leading: Icon(Icons.dark_mode), title: Text('Appearance'), subtitle: Text('Uses the system appearance setting.')),
      ListTile(leading: const Icon(Icons.security), title: const Text('Security'), subtitle: Text(session?.expiresAt == null ? 'Access token lifetime is managed by the API.' : 'Access token expires ${session!.expiresAt}')),
      ListTile(leading: const Icon(Icons.logout), title: const Text('Sign out'), onTap: () async { await ref.read(sessionProvider.notifier).logout(); if (context.mounted) context.go('/login'); }),
    ]));
  }
}

class SyncStatusPage extends ConsumerWidget {
  const SyncStatusPage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    if (session == null || session.workspaceId == null) return const Scaffold(body: Center(child: Text('Choose a school workspace first.')));
    final portalType = session.workspaces.where((workspace) => workspace.id == session.workspaceId).expand((workspace) => workspace.roles).map((role) => role.toLowerCase()).firstWhere((role) => ['student', 'learner', 'student-portal', 'teacher', 'teacher-portal', 'staff', 'employee', 'guardian', 'parent', 'guardian-portal'].contains(role), orElse: () => 'student');
    final normalizedType = {'learner': 'student', 'student-portal': 'student', 'teacher-portal': 'teacher', 'staff': 'teacher', 'employee': 'teacher', 'parent': 'guardian', 'guardian-portal': 'guardian'}[portalType] ?? portalType;
    final future = ref.read(apiProvider).get('/api/v1/portal/sync-status', queryParameters: {'portal_type': normalizedType}, options: Options(headers: {'Authorization': 'Bearer ${session.token}', 'X-Tenant-Id': session.workspaceId}));
    return Scaffold(appBar: AppBar(title: const Text('Synchronization')), body: FutureBuilder<Response<dynamic>>(future: future, builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
      if (snapshot.hasError) return Center(child: Text('Synchronization status is unavailable.', style: TextStyle(color: Theme.of(context).colorScheme.error)));
      final data = snapshot.data?.data?['data'] as Map<String, dynamic>? ?? {};
      final devices = data['offline_devices'] as List<dynamic>? ?? [];
      final events = data['sync_events'] as List<dynamic>? ?? [];
      return ListView(padding: const EdgeInsets.all(20), children: [ListTile(leading: const Icon(Icons.cloud_done), title: const Text('Server connection'), subtitle: Text('Last checked ${data['server_time'] ?? '—'}')), ListTile(leading: const Icon(Icons.devices), title: Text('${devices.length} offline device(s)'), subtitle: const Text('Devices authorized for offline learning')), ListTile(leading: const Icon(Icons.sync), title: Text('${events.length} recent sync event(s)'), subtitle: const Text('Events received by the EDUCORE API')), const Divider(), ...events.map((event) { final item = event as Map<String, dynamic>; return ListTile(title: Text(item['event_type']?.toString() ?? 'Sync event'), subtitle: Text('${item['status'] ?? 'unknown'} · ${item['received_at'] ?? ''}')); })]);
    });
  }
}
