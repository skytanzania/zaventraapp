import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/google_auth.dart';
import '../core/models.dart';
import 'theme.dart';
import 'widgets.dart';

/// "Continue with Google". Hidden until GOOGLE_WEB_CLIENT_ID is set on the server.
class GoogleSignInButton extends StatefulWidget {
  /// Called after a successful sign-in.
  final VoidCallback? onDone;
  const GoogleSignInButton({super.key, this.onDone});

  @override
  State<GoogleSignInButton> createState() => _GoogleSignInButtonState();
}

class _GoogleSignInButtonState extends State<GoogleSignInButton> {
  bool _busy = false;

  Future<void> _go() async {
    final s = context.read<AppState>();
    final cid = asStr(s.config['google_client_id']);
    if (cid == null) return;
    setState(() => _busy = true);
    try {
      final idToken = await GoogleAuth.idToken(cid);
      if (idToken == null || !mounted) return;
      final r = await s.loginWithGoogle({'id_token': idToken});
      if (!mounted) return;
      if (asBool(r['needs_profile'])) {
        final done = await push<bool>(context, GoogleProfileScreen(idToken: idToken, name: asStr(r['name']) ?? '', email: asStr(r['email']) ?? ''));
        if (done == true) widget.onDone?.call();
      } else {
        showSnack(context, 'Welcome back, ${s.myName}!');
        widget.onDone?.call();
      }
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } catch (_) {
      if (mounted) showSnack(context, 'Google sign-in failed. Please try again.', error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    if (asStr(s.config['google_client_id']) == null) return const SizedBox.shrink();
    return SizedBox(
      width: double.infinity,
      height: 52,
      child: OutlinedButton(
        onPressed: _busy ? null : _go,
        style: OutlinedButton.styleFrom(backgroundColor: ZColors.card),
        child: _busy
            ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4))
            : Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                Container(
                  width: 24,
                  height: 24,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: Colors.white, shape: BoxShape.circle, border: Border.all(color: const Color(0xFFDADCE0))),
                  child: const Text('G', style: TextStyle(color: Color(0xFF4285F4), fontWeight: FontWeight.w900, fontSize: 15)),
                ),
                const SizedBox(width: 12),
                Text('Continue with Google', style: TextStyle(color: ZColors.ink, fontWeight: FontWeight.w700, fontSize: 15)),
              ]),
      ),
    );
  }
}

/// New Google members: the few details every ZAVENTRA profile needs.
class GoogleProfileScreen extends StatefulWidget {
  final String idToken;
  final String name;
  final String email;
  const GoogleProfileScreen({super.key, required this.idToken, required this.name, required this.email});

  @override
  State<GoogleProfileScreen> createState() => _GoogleProfileScreenState();
}

class _GoogleProfileScreenState extends State<GoogleProfileScreen> {
  late final TextEditingController _name = TextEditingController(text: widget.name);
  String? _gender;
  String? _lookingFor;
  DateTime? _dob;
  String? _country;
  bool _agree = false;
  bool _busy = false;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  Future<void> _pickDob() async {
    final now = DateTime.now();
    final d = await showDatePicker(
      context: context,
      initialDate: _dob ?? DateTime(now.year - 25, now.month, now.day),
      firstDate: DateTime(now.year - 100),
      lastDate: DateTime(now.year - 18, now.month, now.day),
      helpText: 'Your birthday',
    );
    if (d != null) setState(() => _dob = d);
  }

  Future<void> _submit() async {
    if (_name.text.trim().length < 2) {
      showSnack(context, 'Please enter your first name.', error: true);
      return;
    }
    if (_gender == null || _lookingFor == null) {
      showSnack(context, 'Choose who you are and who you want to meet.', error: true);
      return;
    }
    if (_dob == null) {
      showSnack(context, 'Add your birthday — you must be 18 or older.', error: true);
      return;
    }
    if (_country == null) {
      showSnack(context, 'Select your country.', error: true);
      return;
    }
    if (!_agree) {
      showSnack(context, 'Please confirm you are 18+ and accept the Terms.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await context.read<AppState>().loginWithGoogle({
        'id_token': widget.idToken,
        'name': _name.text.trim(),
        'gender': _gender,
        'looking_for': _lookingFor,
        'dob': DateFormat('yyyy-MM-dd').format(_dob!),
        'country': _country,
        'agree': true,
      });
      if (!mounted) return;
      showSnack(context, 'Welcome to ZAVENTRA, ${_name.text.trim()}! 💗');
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _chips(Map<String, String> opts, String? value, ValueChanged<String> onPick) => Wrap(
        spacing: 8,
        runSpacing: 8,
        children: opts.entries.map((e) => ChoiceChip(label: Text(e.value), selected: value == e.key, onSelected: (_) => setState(() => onPick(e.key)))).toList(),
      );

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final label = TextStyle(fontWeight: FontWeight.w700, color: ZColors.muted);
    return Scaffold(
      appBar: AppBar(title: const Text('Finish your profile')),
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(22, 6, 22, 28), children: [
          Text('Almost there!', style: TextStyle(fontSize: 26, fontWeight: FontWeight.w800, color: ZColors.ink)),
          const SizedBox(height: 4),
          Text('Signed in with Google as ${widget.email}', style: TextStyle(color: ZColors.muted)),
          const SizedBox(height: 22),
          TextField(controller: _name, textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'First name', prefixIcon: Icon(Icons.person_outline))),
          const SizedBox(height: 20),
          Text('I am', style: label),
          const SizedBox(height: 8),
          _chips(s.assocOption('gender'), _gender, (v) => _gender = v),
          const SizedBox(height: 18),
          Text('I want to meet', style: label),
          const SizedBox(height: 8),
          _chips(s.assocOption('looking_for'), _lookingFor, (v) => _lookingFor = v),
          const SizedBox(height: 18),
          Material(
            color: ZColors.card,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: ZColors.line)),
            child: Column(children: [
              ListTile(
                leading: const Icon(Icons.cake_outlined),
                title: Text(_dob == null ? 'Birthday' : DateFormat('d MMMM y').format(_dob!), style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: const Text('You must be 18 or older'),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: _pickDob,
              ),
              Divider(height: 1, color: ZColors.line),
              ListTile(
                leading: const Icon(Icons.public_rounded),
                title: Text(_country ?? 'Country', style: const TextStyle(fontWeight: FontWeight.w600)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () async {
                  final c = await pickFromList(context, 'Country', s.countries, current: _country);
                  if (c != null && c.isNotEmpty) setState(() => _country = c);
                },
              ),
            ]),
          ),
          const SizedBox(height: 12),
          CheckboxListTile(
            value: _agree,
            onChanged: (v) => setState(() => _agree = v ?? false),
            controlAffinity: ListTileControlAffinity.leading,
            contentPadding: EdgeInsets.zero,
            title: const Text('I am 18 or older and I accept the Terms of Service and Privacy Policy.'),
          ),
          const SizedBox(height: 14),
          GradientButton(label: 'Create my account', icon: Icons.favorite_rounded, loading: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}
