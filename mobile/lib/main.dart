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
  final String id; final String name; final List<String> roles;
  const Workspace({required this.id, required this.name, this.roles = const []});
}

class MobileSession {
  final String token; final String name; final String email; final List<Workspace> workspaces; final String? workspaceId;
  const MobileSession({required this.token, required this.name, required this.email, required this.workspaces, this.workspaceId});
  MobileSession copyWith({String? workspaceId}) => MobileSession(token: token, name: name, email: email, workspaces: workspaces, workspaceId: workspaceId ?? this.workspaceId);
}

class SessionController extends StateNotifier<MobileSession?> {
  final Dio dio; final FlutterSecureStorage storage;
  SessionController(this.dio, this.storage) : super(null);

  Future<String?> login(String email, String password) async {
    final tokenResponse = await dio.post('/api/v1/auth/token', data: {'email': email, 'password': password, 'device_name': 'educore-mobile'});
    if (tokenResponse.statusCode == 202 && tokenResponse.data['code'] == 'MFA_REQUIRED') return tokenResponse.data['data']['challenge_id'] as String;
    await _completeLogin(tokenResponse.data['data']['token'] as String);
    return null;
  }

  Future<void> verifyMfa(String challengeId, String code) async {
    final response = await dio.post('/api/v1/auth/mfa/verify', data: {'challenge_id': challengeId, 'code': code});
    await _completeLogin(response.data['data']['token'] as String);
  }

  Future<void> _completeLogin(String token) async {
    await storage.write(key: 'access_token', value: token);
    final me = await dio.get('/api/v1/auth/me', options: Options(headers: {'Authorization': 'Bearer $token'}));
    final data = me.data['data'] as Map<String, dynamic>;
    final memberships = (data['memberships'] as List<dynamic>? ?? []).map((raw) { final item = raw as Map<String, dynamic>; return Workspace(id: item['id'] as String, name: item['name'] as String, roles: (item['roles'] as List<dynamic>? ?? []).map((role) => role.toString()).toList()); }).toList();
    final selected = await storage.read(key: 'tenant_id');
    state = MobileSession(token: token, name: (data['user']['name'] as String?) ?? email, email: (data['user']['email'] as String?) ?? email, workspaces: memberships, workspaceId: selected);
  }

  Future<void> selectWorkspace(Workspace workspace) async { await storage.write(key: 'tenant_id', value: workspace.id); if (state != null) state = state!.copyWith(workspaceId: workspace.id); }
  Future<void> logout() async { await storage.delete(key: 'access_token'); await storage.delete(key: 'tenant_id'); state = null; }
}

final routerProvider = Provider<GoRouter>((ref) => GoRouter(
  initialLocation: '/login',
  routes: [
    GoRoute(path: '/login', builder: (_, __) => const LoginPage()),
    GoRoute(path: '/mfa', builder: (_, state) => MfaPage(challengeId: state.extra as String)),
    GoRoute(path: '/workspace-selection', builder: (_, __) => const WorkspaceSelectionPage()),
    GoRoute(path: '/student/home', builder: (_, __) => const StudentHomePage()),
    GoRoute(path: '/teacher/home', builder: (_, __) => const PortalHomePage(role: 'Teacher')),
    GoRoute(path: '/guardian/home', builder: (_, __) => const PortalHomePage(role: 'Guardian')),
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
  final code = TextEditingController(); bool busy = false; String? error;
  @override void dispose() { code.dispose(); super.dispose(); }
  Future<void> submit() async {
    if (code.text.trim().length != 6) { setState(() => error = 'Enter the six-digit authenticator code.'); return; }
    setState(() { busy = true; error = null; });
    try { await ref.read(sessionProvider.notifier).verifyMfa(widget.challengeId, code.text.trim()); if (mounted) context.go('/workspace-selection'); }
    on DioException catch (exception) { setState(() => error = exception.response?.data?['message']?.toString() ?? 'MFA verification failed.'); }
    finally { if (mounted) setState(() => busy = false); }
  }
  @override Widget build(BuildContext context) => Scaffold(body: SafeArea(child: Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 430), child: Padding(padding: const EdgeInsets.all(24), child: Column(mainAxisSize: MainAxisSize.min, children: [const Icon(Icons.security, size: 64), const SizedBox(height: 20), Text('Verify sign in', style: Theme.of(context).textTheme.headlineMedium), const SizedBox(height: 8), const Text('Enter the code from your authenticator app.'), const SizedBox(height: 24), TextField(controller: code, keyboardType: TextInputType.number, maxLength: 6, decoration: const InputDecoration(labelText: 'Authenticator code', border: OutlineInputBorder()), onSubmitted: (_) => submit()), if (error != null) Padding(padding: const EdgeInsets.only(top: 10), child: Text(error!, style: TextStyle(color: Theme.of(context).colorScheme.error))), const SizedBox(height: 16), SizedBox(width: double.infinity, child: FilledButton(onPressed: busy ? null : submit, child: Text(busy ? 'Verifying…' : 'Verify'))]))))));
}

class WorkspaceSelectionPage extends ConsumerWidget {
  const WorkspaceSelectionPage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) { final session = ref.watch(sessionProvider); final workspaces = session?.workspaces ?? []; const routes = {'student': '/student/home', 'teacher': '/teacher/home', 'guardian': '/guardian/home'}; return Scaffold(appBar: AppBar(title: const Text('Choose workspace'), actions: [IconButton(onPressed: () { ref.read(sessionProvider.notifier).logout(); context.go('/login'); }, icon: const Icon(Icons.logout))]), body: workspaces.isEmpty ? const Center(child: Text('No authorized school workspace is available.')) : ListView(padding: const EdgeInsets.all(20), children: workspaces.map((workspace) { final available = routes.keys.where((role) => workspace.roles.any((assigned) => assigned.contains(role))).toList(); if (available.isEmpty) available.add('student'); return Card(child: Column(children: [ListTile(title: Text(workspace.name), subtitle: Text(workspace.roles.isEmpty ? 'Authorized workspace' : workspace.roles.join(', '))), ...available.map((role) => ListTile(title: Text('Open ${role[0].toUpperCase()}${role.substring(1)} portal'), trailing: const Icon(Icons.chevron_right), onTap: () async { await ref.read(sessionProvider.notifier).selectWorkspace(workspace); if (context.mounted) context.go(routes[role]!); }))])); }).toList()); }
}

class StudentHomePage extends StatelessWidget {
  const StudentHomePage({super.key});
  @override Widget build(BuildContext context) => const PortalHomePage(role: 'Student');
}

class PortalHomePage extends ConsumerWidget {
  final String role;
  const PortalHomePage({super.key, required this.role});

  Future<Response<dynamic>> module(WidgetRef ref, String key) {
    final session = ref.read(sessionProvider);
    return ref.read(apiProvider).get('/api/v1/modules/$key', options: Options(headers: {'Authorization': 'Bearer ${session?.token}', 'X-Tenant-Id': session?.workspaceId}));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final tenantId = session?.workspaceId;
    if (session == null || tenantId == null) return const Scaffold(body: Center(child: Text('Choose a school workspace first.')));
    final cards = role == 'Student'
        ? const [('student-attendance', 'Attendance', Icons.calendar_today), ('timetable', 'Timetable', Icons.schedule), ('results', 'Examination results', Icons.assessment), ('courses', 'LMS courses', Icons.school), ('assignments', 'Assignments', Icons.assignment), ('outstanding-balances', 'Fees', Icons.payments), ('notifications', 'Notifications', Icons.notifications)]
        : role == 'Teacher'
            ? const [('student-attendance', 'Class attendance', Icons.fact_check), ('timetable', 'Timetable', Icons.schedule), ('assignments', 'Assignments', Icons.assignment), ('courses', 'Courses', Icons.school), ('notifications', 'Notifications', Icons.notifications)]
            : const [('student-attendance', 'Learner attendance', Icons.calendar_today), ('results', 'Results', Icons.assessment), ('outstanding-balances', 'Fees', Icons.payments), ('notifications', 'Notifications', Icons.notifications)];
    return Scaffold(appBar: AppBar(title: Text('$role portal'), actions: [IconButton(onPressed: () => context.go('/profile'), icon: const Icon(Icons.account_circle_outlined)), IconButton(onPressed: () => context.go('/settings'), icon: const Icon(Icons.settings_outlined)), IconButton(onPressed: () => context.go('/sync-status'), icon: const Icon(Icons.sync))]), body: ListView(padding: const EdgeInsets.all(20), children: [Text('Welcome, ${session.name}', style: Theme.of(context).textTheme.headlineSmall), Text(session.email, style: Theme.of(context).textTheme.bodySmall), const SizedBox(height: 18), ...cards.map((card) => LiveModuleCard(title: card.$2, icon: card.$3, future: module(ref, card.$1)))]);
  }
}

class LiveModuleCard extends StatelessWidget {
  final String title; final IconData icon; final Future<Response<dynamic>> future;
  const LiveModuleCard({super.key, required this.title, required this.icon, required this.future});
  @override
  Widget build(BuildContext context) => Card(child: FutureBuilder<Response<dynamic>>(future: future, builder: (context, snapshot) { if (snapshot.connectionState == ConnectionState.waiting) return ListTile(leading: Icon(icon), title: Text(title), subtitle: const LinearProgressIndicator()); if (snapshot.hasError) return ListTile(leading: Icon(icon), title: Text(title), subtitle: const Text('Unavailable for this workspace.')); final rows = snapshot.data?.data?['data']?['rows']?['data'] as List<dynamic>? ?? []; return ListTile(leading: Icon(icon), title: Text(title), subtitle: Text(rows.isEmpty ? 'No records yet.' : '${rows.length} live record${rows.length == 1 ? '' : 's'}'), trailing: const Icon(Icons.chevron_right)); }));
}

class ProfilePage extends ConsumerWidget {
  const ProfilePage({super.key});
  @override Widget build(BuildContext context, WidgetRef ref) { final session = ref.watch(sessionProvider); return Scaffold(appBar: AppBar(title: const Text('Profile')), body: ListView(padding: const EdgeInsets.all(20), children: [ListTile(leading: const Icon(Icons.person), title: Text(session?.name ?? 'User'), subtitle: Text(session?.email ?? '')), const Divider(), const ListTile(title: Text('Authorized workspaces'), subtitle: Text('Workspace membership is loaded from the Laravel API.'))]); }
}

class SettingsPage extends StatelessWidget {
  const SettingsPage({super.key});
  @override Widget build(BuildContext context) => Scaffold(appBar: AppBar(title: const Text('Settings')), body: ListView(children: const [ListTile(leading: Icon(Icons.language), title: Text('Language'), subtitle: Text('English / Myanmar assets are bundled.')), ListTile(leading: Icon(Icons.dark_mode), title: Text('Appearance'), subtitle: Text('Uses the system appearance setting.')), ListTile(leading: Icon(Icons.security), title: Text('Security'), subtitle: Text('Access tokens remain in secure storage.'))]));
}

class SyncStatusPage extends StatelessWidget {
  const SyncStatusPage({super.key});
  @override Widget build(BuildContext context) => Scaffold(appBar: AppBar(title: const Text('Synchronization')), body: const Center(child: Text('Secure synchronization is ready for the EDUCORE API.')));
}
