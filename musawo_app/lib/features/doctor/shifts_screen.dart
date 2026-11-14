import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/widgets/common.dart';
import '../../models/availability.dart';

/// Weekly shifts. At a shift start the clinician becomes Available, at the end
/// Off duty, unless they changed their status themselves during the shift.
class ShiftsScreen extends ConsumerStatefulWidget {
  const ShiftsScreen({super.key});

  @override
  ConsumerState<ShiftsScreen> createState() => _ShiftsScreenState();
}

class _ShiftsScreenState extends ConsumerState<ShiftsScreen> {
  List<Shift>? _shifts;
  String? _error;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final s = await ref.read(apiProvider).shifts();
      if (mounted) setState(() => _shifts = s);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    try {
      final s = await ref.read(apiProvider).saveShifts(_shifts!);
      if (mounted) {
        setState(() => _shifts = s);
        showSnack(context, 'Shifts saved.');
      }
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.fields['shifts'] ?? e.message, error: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<String?> _pickTime(String current) async {
    final parts = current.split(':');
    final picked = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(hour: int.tryParse(parts.first) ?? 8, minute: parts.length > 1 ? int.tryParse(parts[1]) ?? 0 : 0),
      builder: (c, child) => MediaQuery(data: MediaQuery.of(c).copyWith(alwaysUse24HourFormat: true), child: child!),
    );
    return picked == null ? null : '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    final shifts = _shifts;
    return Scaffold(
      appBar: AppBar(title: const Text(S.shifts)),
      floatingActionButton: shifts == null
          ? null
          : FloatingActionButton.extended(
              onPressed: () => setState(() => _shifts = [...shifts, const Shift(weekday: 1, startsAt: '08:00', endsAt: '17:00')]),
              icon: const Icon(Icons.add),
              label: const Text(S.addShift),
            ),
      body: shifts == null
          ? (_error != null ? ErrorView(message: _error!, onRetry: _load) : const LoadingView())
          : ListView(padding: const EdgeInsets.fromLTRB(16, 16, 16, 96), children: [
              const Text('An end time earlier than the start time means an overnight shift.'),
              const SizedBox(height: 12),
              for (var i = 0; i < shifts.length; i++)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(8),
                    child: Row(children: [
                      Expanded(
                        flex: 3,
                        child: DropdownButton<int>(
                          isExpanded: true,
                          value: shifts[i].weekday,
                          items: [for (var d = 1; d <= 7; d++) DropdownMenuItem(value: d, child: Text(Shift.weekdays[d - 1]))],
                          onChanged: (v) => setState(() => shifts[i] = shifts[i].copyWith(weekday: v)),
                        ),
                      ),
                      TextButton(onPressed: () async {
                        final t = await _pickTime(shifts[i].startsAt);
                        if (t != null) setState(() => shifts[i] = shifts[i].copyWith(startsAt: t));
                      }, child: Text(shifts[i].startsAt)),
                      const Text('-'),
                      TextButton(onPressed: () async {
                        final t = await _pickTime(shifts[i].endsAt);
                        if (t != null) setState(() => shifts[i] = shifts[i].copyWith(endsAt: t));
                      }, child: Text(shifts[i].endsAt)),
                      Switch(value: shifts[i].isActive, onChanged: (v) => setState(() => shifts[i] = shifts[i].copyWith(isActive: v))),
                      IconButton(icon: const Icon(Icons.delete_outline), onPressed: () => setState(() => shifts.removeAt(i))),
                    ]),
                  ),
                ),
              const SizedBox(height: 12),
              FilledButton(onPressed: _saving ? null : _save, child: const Text(S.save)),
            ]),
    );
  }
}
