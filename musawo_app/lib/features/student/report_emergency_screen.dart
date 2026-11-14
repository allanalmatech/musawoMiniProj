import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/storage/cache.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/case_map.dart';
import '../../core/widgets/common.dart';
import '../../models/triage.dart';
import '../../services/connectivity_service.dart';
import '../../services/location_service.dart';
import '../auth/auth_controller.dart';
import 'offline_report.dart';

/// Triage configuration from the server, cached for offline use. Falls back to the cache.
final triageConfigProvider = FutureProvider<TriageConfig?>((ref) async {
  try {
    final config = await ref.read(apiProvider).triageConfig();
    await LocalCache.saveTriage(config);
    ref.invalidate(cachedTriageProvider);
    return config;
  } catch (_) {
    return LocalCache.loadTriage();
  }
});

/// Multi-step emergency report: category -> red-flag questions -> who / details -> location -> send.
class ReportEmergencyScreen extends ConsumerStatefulWidget {
  const ReportEmergencyScreen({super.key});

  @override
  ConsumerState<ReportEmergencyScreen> createState() => _ReportEmergencyScreenState();
}

class _ReportEmergencyScreenState extends ConsumerState<ReportEmergencyScreen> {
  int _step = 0;
  TriageCategory? _category;
  final Map<int, bool> _answers = {};
  String _patient = 'self';
  final _details = TextEditingController();
  LatLng? _location;
  double? _accuracy;
  String _locationSource = 'gps';
  LocationProblem _locationProblem = LocationProblem.none;
  bool _locating = false;
  bool _sending = false;
  String? _sendError;
  bool _offlineFailure = false;

  @override
  void initState() {
    super.initState();
    _locate(); // start GPS right away: it is usually ready when the student reaches the last step
  }

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _locate() async {
    setState(() => _locating = true);
    final r = await ref.read(locationServiceProvider).current();
    if (!mounted) return;
    setState(() {
      _locating = false;
      _locationProblem = r.problem;
      if (r.ok && _locationSource == 'gps') {
        _location = r.position;
        _accuracy = r.accuracyM;
      }
    });
    if (!r.ok && _location == null) {
      final cached = await LocalCache.lastLocation();
      if (mounted) setState(() => _location = cached != null ? LatLng(cached.$1, cached.$2) : LocationService.campus);
      _locationSource = 'manual';
    }
  }

  bool get _answersComplete => _category != null && _category!.questions.every((q) => _answers.containsKey(q.id));

  Future<void> _send(TriageConfig config) async {
    final online = ref.read(connectivityProvider).valueOrNull ?? true;
    if (!online) {
      setState(() => _offlineFailure = true);
      return;
    }
    setState(() {
      _sending = true;
      _sendError = null;
      _offlineFailure = false;
    });
    try {
      final created = await ref.read(apiProvider).createCase({
        'category_id': _category!.id,
        'answers': {for (final e in _answers.entries) '${e.key}': e.value},
        'patient_type': _patient,
        'description': _details.text.trim(),
        'lat': _location!.latitude,
        'lng': _location!.longitude,
        'location_source': _locationSource,
        if (_accuracy != null) 'location_accuracy_m': _accuracy!.round(),
      });
      if (mounted) context.pushReplacement('/student/case/${created.id}');
    } on ApiException catch (e) {
      setState(() {
        _sendError = e.message;
        _offlineFailure = e.isNetwork;
      });
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  String _smsBody() {
    final user = ref.read(authControllerProvider).user;
    return buildSmsReport(
      category: _category?.name ?? 'Not specified',
      lat: _location?.latitude,
      lng: _location?.longitude,
      patient: _patient == 'self' ? 'the sender' : 'someone else',
      name: user?.fullName,
      phone: user?.phone,
      details: _details.text.trim(),
    );
  }

  @override
  Widget build(BuildContext context) {
    final config = ref.watch(triageConfigProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Report emergency'), backgroundColor: AppTheme.emergency),
      body: Column(children: [
        const OfflineBanner(),
        Expanded(
          child: config.when(
            loading: () => const LoadingView(message: S.loading),
            error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(triageConfigProvider)),
            data: (c) => c == null || c.categories.isEmpty
                ? Padding(padding: const EdgeInsets.all(16), child: ListView(children: const [Text(S.noInternet, style: TextStyle(fontSize: 18)), SizedBox(height: 12), OfflineEmergencyCard()]))
                : _buildStep(context, c),
          ),
        ),
      ]),
    );
  }

  Widget _buildStep(BuildContext context, TriageConfig config) {
    final numbers = emergencyNumbersFrom(config);
    final steps = [_categoryStep, _questionsStep, _detailsStep, _locationStep];
    return Column(children: [
      LinearProgressIndicator(value: (_step + 1) / steps.length, minHeight: 6, color: AppTheme.emergency),
      Expanded(child: steps[_step](config)),
      SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (_offlineFailure) ...[
              Card(
                color: const Color(0xFFFFF1F2),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    const Text('${S.noInternet}. Send your report by SMS or call now.', style: TextStyle(fontWeight: FontWeight.bold, color: AppTheme.emergency)),
                    const SizedBox(height: 8),
                    FilledButton.icon(
                      key: const Key('send_sms_button'),
                      style: FilledButton.styleFrom(backgroundColor: AppTheme.emergency),
                      onPressed: () => sendSmsReport(context, config: config, body: _smsBody()),
                      icon: const Icon(Icons.sms),
                      label: const Text(S.sendBySms),
                    ),
                    for (final n in numbers) Padding(padding: const EdgeInsets.only(top: 8), child: CallButton(label: n.label, number: n.number)),
                  ]),
                ),
              ),
              const SizedBox(height: 8),
            ],
            if (_sendError != null && !_offlineFailure) Padding(padding: const EdgeInsets.only(bottom: 8), child: Text(_sendError!, style: const TextStyle(color: AppTheme.emergency))),
            Row(children: [
              if (_step > 0) Expanded(child: OutlinedButton(onPressed: _sending ? null : () => setState(() => _step--), child: const Text(S.back))),
              if (_step > 0) const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: _step < steps.length - 1
                    ? FilledButton(
                        key: const Key('next_button'),
                        onPressed: _canContinue ? () => setState(() => _step++) : null,
                        child: const Text(S.next),
                      )
                    : FilledButton.icon(
                        key: const Key('send_report_button'),
                        style: FilledButton.styleFrom(backgroundColor: AppTheme.emergency),
                        onPressed: _sending || _location == null ? null : () => _send(config),
                        icon: const Icon(Icons.send),
                        label: Text(_sending ? S.sending : S.sendReport),
                      ),
              ),
            ]),
          ]),
        ),
      ),
    ]);
  }

  bool get _canContinue {
    switch (_step) {
      case 0:
        return _category != null;
      case 1:
        return _answersComplete;
      default:
        return true;
    }
  }

  IconData _icon(String? name) {
    const icons = {
      'personal_injury': Icons.personal_injury,
      'air': Icons.air,
      'monitor_heart': Icons.monitor_heart,
      'airline_seat_flat': Icons.airline_seat_flat,
      'bloodtype': Icons.bloodtype,
      'bolt': Icons.bolt,
      'science': Icons.science,
      'sick': Icons.sick,
      'pregnant_woman': Icons.pregnant_woman,
      'psychology': Icons.psychology,
      'thermostat': Icons.thermostat,
    };
    return icons[name] ?? Icons.emergency;
  }

  Widget _categoryStep(TriageConfig config) => ListView(padding: const EdgeInsets.all(16), children: [
        Text(S.whatHappened, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
        const SizedBox(height: 12),
        for (final c in config.categories)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Card(
              color: _category?.id == c.id ? const Color(0xFFFEE2E2) : null,
              child: ListTile(
                key: Key('category_${c.key}'),
                leading: Icon(_icon(c.icon), color: AppTheme.emergency, size: 32),
                title: Text(c.name, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 17)),
                subtitle: c.description != null ? Text(c.description!) : null,
                trailing: _category?.id == c.id ? const Icon(Icons.check_circle, color: AppTheme.emergency) : null,
                onTap: () => setState(() {
                  if (_category?.id != c.id) _answers.clear();
                  _category = c;
                  _step = 1;
                }),
              ),
            ),
          ),
      ]);

  Widget _questionsStep(TriageConfig config) => ListView(padding: const EdgeInsets.all(16), children: [
        Text('${S.quickQuestions}: ${_category!.name}', style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
        const SizedBox(height: 4),
        const Text(S.answerAll),
        const SizedBox(height: 12),
        for (final q in _category!.questions)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text(q.text, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 10),
                  Row(children: [
                    Expanded(child: _answerButton(q, true)),
                    const SizedBox(width: 10),
                    Expanded(child: _answerButton(q, false)),
                  ]),
                ]),
              ),
            ),
          ),
      ]);

  Widget _answerButton(TriageQuestion q, bool value) {
    final selected = _answers[q.id] == value;
    final color = value ? AppTheme.emergency : AppTheme.teal;
    return OutlinedButton(
      key: Key('answer_${q.id}_${value ? 'yes' : 'no'}'),
      style: OutlinedButton.styleFrom(
        backgroundColor: selected ? color : null,
        foregroundColor: selected ? Colors.white : color,
        side: BorderSide(color: color, width: 2),
        minimumSize: const Size(64, 56),
      ),
      onPressed: () => setState(() => _answers[q.id] = value),
      child: Text(value ? S.yes : S.no, style: const TextStyle(fontSize: 18)),
    );
  }

  Widget _detailsStep(TriageConfig config) => ListView(padding: const EdgeInsets.all(16), children: [
        Text(S.whoIsPatient, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
        const SizedBox(height: 12),
        SegmentedButton<String>(
          segments: const [
            ButtonSegment(value: 'self', label: Text(S.me), icon: Icon(Icons.person)),
            ButtonSegment(value: 'other', label: Text(S.someoneElse), icon: Icon(Icons.people)),
          ],
          selected: {_patient},
          onSelectionChanged: (s) => setState(() => _patient = s.first),
        ),
        const SizedBox(height: 20),
        TextField(controller: _details, maxLines: 4, maxLength: 2000, decoration: const InputDecoration(labelText: S.describeOptional, alignLabelWithHint: true)),
      ]);

  Widget _locationStep(TriageConfig config) {
    final point = _location ?? LocationService.campus;
    String status;
    if (_locating) {
      status = S.locating;
    } else if (_locationSource == 'manual' || _locationProblem != LocationProblem.none) {
      status = _locationProblem == LocationProblem.none ? S.locationManual : '${S.locationDenied} ${S.locationManual}.';
    } else {
      status = 'GPS location found${_accuracy != null ? ' (±${_accuracy!.round()} m)' : ''}. ${S.locationManual} if it is wrong.';
    }
    return ListView(padding: const EdgeInsets.all(16), children: [
      Text(S.yourLocation, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
      const SizedBox(height: 4),
      Text(S.locationWhy, style: Theme.of(context).textTheme.bodySmall),
      const SizedBox(height: 8),
      Text(status),
      const SizedBox(height: 8),
      ClipRRect(
        borderRadius: BorderRadius.circular(14),
        child: SizedBox(
          height: 300,
          child: FlutterMap(
            options: MapOptions(
              initialCenter: point,
              initialZoom: 16,
              onTap: (_, p) => setState(() {
                _location = p;
                _locationSource = 'manual';
                _accuracy = null;
              }),
            ),
            children: [
              osmTiles(),
              MarkerLayer(markers: [Marker(point: point, width: 48, height: 48, child: const Icon(Icons.location_pin, color: AppTheme.emergency, size: 48))]),
            ],
          ),
        ),
      ),
      const SizedBox(height: 8),
      Wrap(spacing: 8, children: [
        OutlinedButton.icon(
          onPressed: () {
            _locationSource = 'gps';
            _locate();
          },
          icon: const Icon(Icons.my_location),
          label: const Text('Use GPS'),
        ),
        if (_locationProblem == LocationProblem.deniedForever) TextButton(onPressed: () => ref.read(locationServiceProvider).openSettings(), child: const Text('Open settings')),
        if (_locationProblem == LocationProblem.serviceOff) TextButton(onPressed: () => ref.read(locationServiceProvider).openLocationSettings(), child: const Text('Turn on location')),
      ]),
      const SizedBox(height: 12),
      Card(
        child: ListTile(
          leading: Icon(Icons.summarize, color: AppTheme.severityColor(null)),
          title: Text(_category?.name ?? ''),
          subtitle: Text('${_answers.values.where((v) => v).length} red flag(s) - patient: ${_patient == 'self' ? S.me : S.someoneElse}'),
        ),
      ),
    ]);
  }
}
