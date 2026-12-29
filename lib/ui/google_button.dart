import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/google_auth.dart';
import '../core/models.dart';
import 'theme.dart';
import 'widgets.dart';
import '../core/i18n.dart';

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
        showSnack(context, trf('Welcome back, {0}!', [s.myName]));
        widget.onDone?.call();
      }
    } on GoogleSetupException catch (e) {
      if (mounted) await _setupDialog(e);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } catch (_) {
      if (mounted) showSnack(context, tr('Google sign-in failed. Please try again.'), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Google is not set up for this copy of the app: say so clearly (never fail silently),
  /// with the fingerprint the ZAVENTRA team must register, which they can copy.
  Future<void> _setupDialog(GoogleSetupException e) {
    final a = e.app;
    final fromPlay = a['installer'] == 'com.android.vending';
    final tech = '${a.isEmpty ? 'Could not read the app certificate: ${GoogleAuth.lastError}\n' : ''}Package: ${a['package'] ?? '?'}\nSHA-1: ${a['sha1'] ?? '?'}\nSHA-256: ${a['sha256'] ?? '?'}\nInstalled from: ${fromPlay ? 'Google Play' : (a['installer'] ?? 'APK file')}\nGoogle said: ${e.code} ${e.details}'.trim();
    return showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        icon: const Icon(Icons.info_outline_rounded),
        title: Text(tr('Use email for now')),
        content: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(e.message),
            const SizedBox(height: 10),
            Theme(
              data: Theme.of(ctx).copyWith(dividerColor: Colors.transparent),
              child: ExpansionTile(
                tilePadding: EdgeInsets.zero,
                title: Text(tr('Technical details'), style: TextStyle(fontSize: 13, color: ZColors.muted, fontWeight: FontWeight.w700)),
                children: [
                  SelectableText(tech, style: TextStyle(fontSize: 12, color: ZColors.muted, fontFamily: 'monospace')),
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton.icon(
                      onPressed: () {
                        Clipboard.setData(ClipboardData(text: tech));
                        showSnack(ctx, tr('Copied'));
                      },
                      icon: const Icon(Icons.copy_rounded, size: 18),
                      label: Text(tr('Copy')),
                    ),
                  ),
                ],
              ),
            ),
          ]),
        ),
        actions: [TextButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('OK')))],
      ),
    );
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
                Text(tr('Continue with Google'), style: TextStyle(color: ZColors.ink, fontWeight: FontWeight.w700, fontSize: 15)),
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
      helpText: tr('Your birthday'),
    );
    if (d != null) setState(() => _dob = d);
  }

  Future<void> _submit() async {
    if (_name.text.trim().length < 2) {
      showSnack(context, tr('Please enter your first name.'), error: true);
      return;
    }
    if (_gender == null || _lookingFor == null) {
      showSnack(context, tr('Choose who you are and who you want to meet.'), error: true);
      return;
    }
    if (_dob == null) {
      showSnack(context, tr('Add your birthday — you must be 18 or older.'), error: true);
      return;
    }
    if (_country == null) {
      showSnack(context, tr('Select your country.'), error: true);
      return;
    }
    if (!_agree) {
      showSnack(context, tr('Please confirm you are 18+ and accept the Terms.'), error: true);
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
      showSnack(context, trf('Welcome to ZAVENTRA, {0}! 💗', [_name.text.trim()]));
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
      appBar: AppBar(title: Text(tr('Finish your profile'))),
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(22, 6, 22, 28), children: [
          Text(tr('Almost there!'), style: TextStyle(fontSize: 26, fontWeight: FontWeight.w800, color: ZColors.ink)),
          const SizedBox(height: 4),
          Text(trf('Signed in with Google as {0}', [widget.email]), style: TextStyle(color: ZColors.muted)),
          const SizedBox(height: 22),
          TextField(controller: _name, textCapitalization: TextCapitalization.words, decoration: InputDecoration(labelText: tr('First name'), prefixIcon: Icon(Icons.person_outline))),
          const SizedBox(height: 20),
          Text(tr('I am'), style: label),
          const SizedBox(height: 8),
          _chips(s.assocOption('gender'), _gender, (v) => _gender = v),
          const SizedBox(height: 18),
          Text(tr('I want to meet'), style: label),
          const SizedBox(height: 8),
          _chips(s.assocOption('looking_for'), _lookingFor, (v) => _lookingFor = v),
          const SizedBox(height: 18),
          Material(
            color: ZColors.card,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: ZColors.line)),
            child: Column(children: [
              ListTile(
                leading: const Icon(Icons.cake_outlined),
                title: Text(_dob == null ? tr('Birthday') : DateFormat('d MMMM y').format(_dob!), style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(tr('You must be 18 or older')),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: _pickDob,
              ),
              Divider(height: 1, color: ZColors.line),
              ListTile(
                leading: const Icon(Icons.public_rounded),
                title: Text(_country ?? tr('Country'), style: const TextStyle(fontWeight: FontWeight.w600)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () async {
                  final c = await pickFromList(context, tr('Country'), s.countries, current: _country);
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
            title: Text(tr('I am 18 or older and I accept the Terms of Service and Privacy Policy.')),
          ),
          const SizedBox(height: 14),
          GradientButton(label: tr('Create my account'), icon: Icons.favorite_rounded, loading: _busy, onPressed: _submit),
        ]),
      ),
    );
  }
}
