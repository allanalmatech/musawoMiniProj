import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../models/facility.dart';
import 'auth_controller.dart';
import 'form_helpers.dart';

final _signupOptionsProvider = FutureProvider.autoDispose<(List<FacilityOption>, List<ServiceItem>)>((ref) async {
  final api = ref.read(apiProvider);
  return (await api.approvedFacilities(), await api.services());
});

class RegisterDoctorScreen extends ConsumerStatefulWidget {
  const RegisterDoctorScreen({super.key});

  @override
  ConsumerState<RegisterDoctorScreen> createState() => _RegisterDoctorScreenState();
}

class _RegisterDoctorScreenState extends ConsumerState<RegisterDoctorScreen> {
  static const cadres = {'doctor': 'Doctor (UMDPC)', 'clinical_officer': 'Clinical officer (AHPC)', 'nurse': 'Nurse (UNMC)', 'midwife': 'Midwife (UNMC)'};
  final _form = GlobalKey<FormState>();
  final _c = {for (final k in ['full_name', 'email', 'phone', 'licence_number', 'password', 'password2']) k: TextEditingController()};
  int? _facilityId;
  int? _specialtyId;
  String _cadre = 'doctor';
  PlatformFile? _file;
  bool _busy = false;
  Map<String, String> _serverErrors = {};

  @override
  void dispose() {
    for (final c in _c.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _pickFile() async {
    final result = await FilePicker.platform.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png']);
    final file = result?.files.single;
    if (file == null) return;
    if (file.size > 5 * 1024 * 1024) {
      if (mounted) showSnack(context, 'The file is larger than 5 MB.', error: true);
      return;
    }
    setState(() => _file = file);
  }

  Future<void> _submit() async {
    setState(() => _serverErrors = {});
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      await ref.read(authControllerProvider.notifier).registerDoctor({
        'full_name': _c['full_name']!.text.trim(),
        'email': _c['email']!.text.trim(),
        'phone': _c['phone']!.text.trim(),
        'password': _c['password']!.text,
        'facility_id': _facilityId,
        'cadre': _cadre,
        'specialty_service_id': _specialtyId,
        'licence_number': _c['licence_number']!.text.trim(),
      }, filePath: _file?.path, fileName: _file?.name);
    } on ApiException catch (e) {
      setState(() => _serverErrors = e.fields);
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final options = ref.watch(_signupOptionsProvider);
    return Scaffold(
      appBar: AppBar(title: const Text(S.registerDoctor)),
      body: options.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(_signupOptionsProvider)),
        data: (o) {
          final (facilities, services) = o;
          _specialtyId ??= services.isNotEmpty ? services.first.id : null;
          return Form(
            key: _form,
            child: ListView(padding: const EdgeInsets.all(20), children: [
              const Text('Your facility verifies your practising licence before you receive emergency cases.'),
              const SizedBox(height: 16),
              field(_c['full_name']!, S.fullName, _serverErrors['full_name'], validator: requiredMin(3)),
              field(_c['email']!, S.email, _serverErrors['email'], keyboard: TextInputType.emailAddress, validator: emailValidator),
              field(_c['phone']!, S.phone, _serverErrors['phone'], keyboard: TextInputType.phone, validator: phoneValidator),
              Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: DropdownButtonFormField<int>(
                  value: _facilityId,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: S.facility, errorText: _serverErrors['facility_id']),
                  items: [for (final f in facilities) DropdownMenuItem(value: f.id, child: Text('${f.name} (${f.district})', overflow: TextOverflow.ellipsis))],
                  onChanged: (v) => setState(() => _facilityId = v),
                  validator: (v) => v == null ? 'Choose your facility.' : null,
                ),
              ),
              Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: DropdownButtonFormField<String>(
                  value: _cadre,
                  decoration: const InputDecoration(labelText: S.cadre),
                  items: [for (final e in cadres.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                  onChanged: (v) => setState(() => _cadre = v ?? 'doctor'),
                ),
              ),
              Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: DropdownButtonFormField<int>(
                  value: _specialtyId,
                  decoration: InputDecoration(labelText: S.specialty, errorText: _serverErrors['specialty_service_id']),
                  items: [for (final s in services) DropdownMenuItem(value: s.id, child: Text(s.name))],
                  onChanged: (v) => setState(() => _specialtyId = v),
                ),
              ),
              field(_c['licence_number']!, S.licenceNumber, _serverErrors['licence_number'], validator: requiredMin(3)),
              OutlinedButton.icon(
                onPressed: _pickFile,
                icon: const Icon(Icons.attach_file),
                label: Text(_file == null ? '${S.licenceDocument}: ${S.chooseFile}' : '${_file!.name} (${(_file!.size / 1024).round()} KB)', overflow: TextOverflow.ellipsis),
              ),
              if (_serverErrors['licence_document'] != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text(_serverErrors['licence_document']!, style: const TextStyle(color: Colors.red))),
              const SizedBox(height: 14),
              field(_c['password']!, S.password, _serverErrors['password'], obscure: true, validator: passwordValidator),
              field(_c['password2']!, S.repeatPassword, null, obscure: true, validator: (v) => v != _c['password']!.text ? 'The passwords do not match.' : null),
              FilledButton(onPressed: _busy ? null : _submit, child: Text(_busy ? S.loading : S.signUpAsClinician)),
              const SizedBox(height: 8),
              Text('Licensing council is chosen from your cadre: ${humanize(_cadre)}.', style: Theme.of(context).textTheme.bodySmall),
            ]),
          );
        },
      ),
    );
  }
}
