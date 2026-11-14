import 'package:flutter/material.dart';

/// A text field with a server-side error shown underneath.
Widget field(
  TextEditingController controller,
  String label,
  String? serverError, {
  TextInputType? keyboard,
  bool obscure = false,
  String? hint,
  int maxLines = 1,
  String? Function(String?)? validator,
}) =>
    Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: TextFormField(
        controller: controller,
        keyboardType: keyboard,
        obscureText: obscure,
        maxLines: obscure ? 1 : maxLines,
        decoration: InputDecoration(labelText: label, hintText: hint, errorText: serverError, errorMaxLines: 3),
        validator: validator,
      ),
    );

String? Function(String?) requiredMin(int n) => (v) => v == null || v.trim().length < n ? 'Enter at least $n characters.' : null;

String? emailValidator(String? v) => v == null || !RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(v.trim()) ? 'Enter a valid email address.' : null;

final _phone = RegExp(r'^\+?[0-9 ()-]{9,16}$');
String? phoneValidator(String? v) => v == null || !_phone.hasMatch(v.trim()) ? 'Enter a valid phone number, e.g. 0772 123456.' : null;
String? optionalPhone(String? v) => v == null || v.trim().isEmpty ? null : phoneValidator(v);

String? passwordValidator(String? v) {
  if (v == null || v.length < 8) return 'At least 8 characters.';
  if (!RegExp(r'[A-Za-z]').hasMatch(v) || !RegExp(r'\d').hasMatch(v)) return 'Use at least one letter and one number.';
  return null;
}
