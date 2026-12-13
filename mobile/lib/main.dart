import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

final routerProvider = Provider<GoRouter>((ref) => GoRouter(
  initialLocation: '/splash',
  routes: [
    GoRoute(path: '/splash', builder: (_, __) => const _Landing(title: 'EDUCORE', action: '/login')),
    GoRoute(path: '/login', builder: (_, __) => const _Landing(title: 'Secure sign in', action: '/workspace-selection')),
    GoRoute(path: '/workspace-selection', builder: (_, __) => const _Landing(title: 'Choose workspace', action: '/student/home')),
    GoRoute(path: '/student/home', builder: (_, __) => const _Landing(title: 'Student portal', action: '/sync-status')),
    GoRoute(path: '/sync-status', builder: (_, __) => const _Landing(title: 'Synchronization', action: '/student/home')),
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

class _Landing extends StatelessWidget {
  final String title; final String action;
  const _Landing({required this.title, required this.action});
  @override
  Widget build(BuildContext context) => Scaffold(body: SafeArea(child: Center(child: Padding(padding: const EdgeInsets.all(24), child: Column(mainAxisSize: MainAxisSize.min, children: [
    const Icon(Icons.school_outlined, size: 64), const SizedBox(height: 20), Text(title, style: Theme.of(context).textTheme.headlineSmall), const SizedBox(height: 12),
    Text('Authorized data comes from the EDUCORE API.', textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodyMedium), const SizedBox(height: 24),
    FilledButton(onPressed: () => context.go(action), child: const Text('Continue')),
  ]))));
}
