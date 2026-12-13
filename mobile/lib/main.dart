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
  final String id; final String name;
  const Workspace({required this.id, required this.name});
}

class MobileSession {
  final String token; final String name; final List<Workspace> workspaces;
  const MobileSession({required this.token, required this.name, required this.workspaces});
}

class SessionController extends StateNotifier<MobileSession?> {
  final Dio dio; final FlutterSecureStorage storage;
  SessionController(this.dio, this.storage) : super(null);

  Future<void> login(String email, String password) async {
    final tokenResponse = await dio.post('/api/v1/auth/token', data: {'email': email, 'password': password, 'device_name': 'educore-mobile'});
    final token = tokenResponse.data['data']['token'] as String;
    await storage.write(key: 'access_token', value: token);
    final me = await dio.get('/api/v1/auth/me', options: Options(headers: {'Authorization': 'Bearer $token'}));
    final data = me.data['data'] as Map<String, dynamic>;
    final memberships = (data['memberships'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>().map((item) => Workspace(id: item['id'] as String, name: item['name'] as String)).toList();
    state = MobileSession(token: token, name: (data['user']['name'] as String?) ?? email, workspaces: memberships);
  }

  Future<void> logout() async { await storage.delete(key: 'access_token'); state = null; }
}

final routerProvider = Provider<GoRouter>((ref) => GoRouter(
  initialLocation: '/login',
  routes: [
    GoRoute(path: '/login', builder: (_, __) => const LoginPage()),
    GoRoute(path: '/workspace-selection', builder: (_, __) => const WorkspaceSelectionPage()),
    GoRoute(path: '/student/home', builder: (_, __) => const StudentHomePage()),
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
    try { await ref.read(sessionProvider.notifier).login(email.text.trim(), password.text); if (mounted) context.go('/workspace-selection'); }
    on DioException catch (exception) { setState(() => error = exception.response?.data?['message']?.toString() ?? 'Unable to connect to EDUCORE.'); }
    finally { if (mounted) setState(() => busy = false); }
  }
  @override
  Widget build(BuildContext context) => Scaffold(body: SafeArea(child: Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 430), child: Padding(padding: const EdgeInsets.all(24), child: Form(key: formKey, child: Column(mainAxisSize: MainAxisSize.min, children: [const Icon(Icons.school_outlined, size: 64), const SizedBox(height: 20), Text('EDUCORE', style: Theme.of(context).textTheme.headlineMedium), const SizedBox(height: 8), const Text('Secure sign in'), const SizedBox(height: 28), TextFormField(controller: email, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email address', border: OutlineInputBorder()), validator: (value) => value != null && value.contains('@') ? null : 'Enter a valid email address'), const SizedBox(height: 14), TextFormField(controller: password, obscureText: true, decoration: const InputDecoration(labelText: 'Password', border: OutlineInputBorder()), validator: (value) => value != null && value.length >= 8 ? null : 'Password must be at least 8 characters'), if (error != null) Padding(padding: const EdgeInsets.only(top: 14), child: Text(error!, style: TextStyle(color: Theme.of(context).colorScheme.error))), const SizedBox(height: 20), SizedBox(width: double.infinity, child: FilledButton(onPressed: busy ? null : submit, child: Text(busy ? 'Signing in…' : 'Sign in')))]))))));
}

class WorkspaceSelectionPage extends ConsumerWidget {
  const WorkspaceSelectionPage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) { final session = ref.watch(sessionProvider); final workspaces = session?.workspaces ?? []; return Scaffold(appBar: AppBar(title: const Text('Choose workspace'), actions: [IconButton(onPressed: () { ref.read(sessionProvider.notifier).logout(); context.go('/login'); }, icon: const Icon(Icons.logout))]), body: workspaces.isEmpty ? const Center(child: Text('No authorized school workspace is available.')) : ListView(padding: const EdgeInsets.all(20), children: workspaces.map((workspace) => Card(child: ListTile(title: Text(workspace.name), trailing: const Icon(Icons.chevron_right), onTap: () => context.go('/student/home')))).toList()); }
}

class StudentHomePage extends ConsumerWidget {
  const StudentHomePage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) { final session = ref.watch(sessionProvider); return Scaffold(appBar: AppBar(title: const Text('Student portal'), actions: [IconButton(onPressed: () => context.go('/sync-status'), icon: const Icon(Icons.sync))]), body: ListView(padding: const EdgeInsets.all(20), children: [Text('Welcome, ${session?.name ?? 'student'}', style: Theme.of(context).textTheme.headlineSmall), const SizedBox(height: 20), const Card(child: ListTile(leading: Icon(Icons.calendar_today), title: Text('Attendance'), subtitle: Text('Attendance data will appear here.'))), const Card(child: ListTile(leading: Icon(Icons.schedule), title: Text('Timetable'), subtitle: Text('Your timetable will appear here.'))), const Card(child: ListTile(leading: Icon(Icons.assessment), title: Text('Results'), subtitle: Text('Published academic results will appear here.')))]); }
}

class SyncStatusPage extends StatelessWidget {
  const SyncStatusPage({super.key});
  @override Widget build(BuildContext context) => Scaffold(appBar: AppBar(title: const Text('Synchronization')), body: const Center(child: Text('Secure synchronization is ready for the EDUCORE API.')));
}
