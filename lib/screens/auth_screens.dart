import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../core/config.dart';
import '../ui/google_button.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../core/i18n.dart';

class WelcomeScreen extends StatelessWidget {
  const WelcomeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final features = [
      [Icons.bolt_rounded, tr('Daily Spark'), tr('One question a day. Answer to unlock everyone else’s.')],
      [Icons.science_rounded, tr('Values DNA'), tr('See how much you share before you swipe.')],
      [Icons.wb_sunny_rounded, tr('Golden Hours'), tr('Know when you are both awake, across any time zone.')],
      [Icons.shield_rounded, tr('Scam Shield & photo screening'), tr('Risky messages flagged. Nude photos never get through.')],
    ];
    return Scaffold(
      body: Container(
        decoration: BoxDecoration(gradient: zNightGradient),
        child: SafeArea(
          child: SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(26, 30, 26, 24),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                ClipRRect(borderRadius: BorderRadius.circular(14), child: Image.asset('assets/images/logo.png', width: 46, height: 46)),
                SizedBox(width: 12),
                Text(tr('ZAVENTRA'), style: TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w900, letterSpacing: 3)),
              ]),
              SizedBox(height: 30),
              GoogleSignInButton(onDone: () => Navigator.of(context).popUntil((r) => r.isFirst)),
              SizedBox(height: 12),
              GradientButton(label: tr('Create free account'), icon: Icons.favorite_rounded, onPressed: () => push(context, RegisterScreen())),
              SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                height: 54,
                child: OutlinedButton(
                  style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: BorderSide(color: Colors.white.withValues(alpha: .5), width: 1.5)),
                  onPressed: () => push(context, LoginScreen()),
                  child: Text(tr('Log in'), style: TextStyle(fontWeight: FontWeight.w700)),
                ),
              ),
              SizedBox(height: 10),
              Center(
                child: Text(tr('18+ only · Free to join'), style: TextStyle(color: Colors.white.withValues(alpha: .6), fontSize: 12.5)),
              ),
              SizedBox(height: 34),
              Text(tr('Meet someone\nworth meeting.'), style: TextStyle(color: Colors.white, fontSize: 40, height: 1.08, fontWeight: FontWeight.w900)),
              SizedBox(height: 14),
              Text(tr('Real, verified singles from every corner of the world — matched on values, not just looks.'),
                  style: TextStyle(color: Colors.white.withValues(alpha: .85), fontSize: 16, height: 1.45)),
              SizedBox(height: 32),
              ...features.map((f) => Padding(
                    padding: EdgeInsets.only(bottom: 16),
                    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Container(
                        width: 44,
                        height: 44,
                        decoration: BoxDecoration(color: Colors.white.withValues(alpha: .14), borderRadius: BorderRadius.circular(14)),
                        child: Icon(f[0] as IconData, color: Colors.white),
                      ),
                      SizedBox(width: 14),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(f[1] as String, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15.5)),
                          SizedBox(height: 2),
                          Text(f[2] as String, style: TextStyle(color: Colors.white.withValues(alpha: .75), fontSize: 13.5, height: 1.35)),
                        ]),
                      ),
                    ]),
                  )),
            ]),
          ),
        ),
      ),
    );
  }
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _pass = TextEditingController();
  bool _busy = false;
  bool _hide = true;

  Future<void> _login() async {
    if (_email.text.trim().isEmpty || _pass.text.isEmpty) {
      showSnack(context, tr('Enter your email and password.'), error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await context.read<AppState>().login(_email.text, _pass.text);
      if (!mounted) return;
      Navigator.of(context).popUntil((r) => r.isFirst);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(),
      body: SafeArea(
        child: ListView(padding: EdgeInsets.fromLTRB(24, 8, 24, 24), children: [
          Text(tr('Welcome back 👋'), style: TextStyle(fontSize: 30, fontWeight: FontWeight.w900)),
          SizedBox(height: 6),
          Text(tr('Log in to see your matches and messages.'), style: TextStyle(color: ZColors.muted, fontSize: 15)),
          SizedBox(height: 30),
          TextField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              autofillHints: [AutofillHints.email],
              decoration: InputDecoration(labelText: tr('Email'), prefixIcon: Icon(Icons.mail_outline))),
          SizedBox(height: 14),
          TextField(
            controller: _pass,
            obscureText: _hide,
            autofillHints: [AutofillHints.password],
            onSubmitted: (_) => _login(),
            decoration: InputDecoration(
              labelText: tr('Password'),
              prefixIcon: Icon(Icons.lock_outline),
              suffixIcon: IconButton(icon: Icon(_hide ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _hide = !_hide)),
            ),
          ),
          Align(
            alignment: Alignment.centerRight,
            child: TextButton(onPressed: () => push(context, ForgotScreen()), child: Text(tr('Forgot password?'))),
          ),
          SizedBox(height: 8),
          GradientButton(label: tr('Log in'), loading: _busy, onPressed: _login),
          if (asStr(context.watch<AppState>().config['google_client_id']) != null) ...[
            SizedBox(height: 16),
            Row(children: [
              Expanded(child: Divider(color: ZColors.line)),
              Padding(padding: EdgeInsets.symmetric(horizontal: 12), child: Text('or', style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600))),
              Expanded(child: Divider(color: ZColors.line)),
            ]),
            SizedBox(height: 16),
            GoogleSignInButton(onDone: () => Navigator.of(context).popUntil((r) => r.isFirst)),
          ],
          SizedBox(height: 18),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Text(tr('New here?'), style: TextStyle(color: ZColors.muted)),
            TextButton(onPressed: () => Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => RegisterScreen())), child: Text(tr('Create an account'))),
          ]),
        ]),
      ),
    );
  }
}

class ForgotScreen extends StatefulWidget {
  const ForgotScreen({super.key});
  @override
  State<ForgotScreen> createState() => _ForgotScreenState();
}

class _ForgotScreenState extends State<ForgotScreen> {
  final _email = TextEditingController();
  bool _busy = false;

  Future<void> _send() async {
    setState(() => _busy = true);
    try {
      final r = await Api.post('auth/forgot', {'email': _email.text.trim()});
      if (!mounted) return;
      showSnack(context, r['message']?.toString() ?? tr('Check your email.'));
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(tr('Reset password'))),
      body: ListView(padding: EdgeInsets.all(24), children: [
        Text(tr('Enter the email you signed up with and we will send you a secure link to choose a new password.'), style: TextStyle(color: ZColors.muted, height: 1.4)),
        SizedBox(height: 22),
        TextField(controller: _email, keyboardType: TextInputType.emailAddress, decoration: InputDecoration(labelText: tr('Email'), prefixIcon: Icon(Icons.mail_outline))),
        SizedBox(height: 20),
        GradientButton(label: tr('Send reset link'), loading: _busy, onPressed: _send),
      ]),
    );
  }
}

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});
  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _page = PageController();
  int _step = 0;
  final _name = TextEditingController();
  final _city = TextEditingController();
  final _email = TextEditingController();
  final _pass = TextEditingController();
  DateTime? _dob;
  String? _gender;
  String? _lookingFor;
  String? _country;
  bool _agree = false;
  bool _busy = false;
  bool _hide = true;

  static final _titles = ['What’s your first name?', tr('Who are you looking for?'), tr('Where in the world are you?'), tr('Secure your account')];

  bool _valid() {
    switch (_step) {
      case 0:
        if (_name.text.trim().length < 2) return _err(tr('Please enter your first name.'));
        if (_dob == null) return _err(tr('Please choose your date of birth.'));
        return true;
      case 1:
        if (_gender == null || _lookingFor == null) return _err(tr('Please choose both options.'));
        return true;
      case 2:
        if (_country == null) return _err(tr('Please choose your country.'));
        return true;
      default:
        if (!_email.text.contains('@')) return _err(tr('Please enter a valid email.'));
        if (_pass.text.length < 8) return _err(tr('Password must be at least 8 characters.'));
        if (!_agree) return _err(tr('Please confirm you are 18+ and accept the Terms.'));
        return true;
    }
  }

  bool _err(String m) {
    showSnack(context, m, error: true);
    return false;
  }

  Future<void> _next() async {
    if (!_valid()) return;
    if (_step < 3) {
      setState(() => _step++);
      _page.animateToPage(_step, duration: Duration(milliseconds: 280), curve: Curves.easeOut);
      return;
    }
    setState(() => _busy = true);
    try {
      await context.read<AppState>().register({
        'name': _name.text.trim(),
        'dob': DateFormat('yyyy-MM-dd').format(_dob!),
        'gender': _gender,
        'looking_for': _lookingFor,
        'country': _country,
        'city': _city.text.trim(),
        'email': _email.text.trim(),
        'password': _pass.text,
      });
      if (!mounted) return;
      Navigator.of(context).popUntil((r) => r.isFirst);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _back() {
    if (_step == 0) {
      Navigator.pop(context);
      return;
    }
    setState(() => _step--);
    _page.animateToPage(_step, duration: Duration(milliseconds: 280), curve: Curves.easeOut);
  }

  Future<void> _pickDob() async {
    final now = DateTime.now();
    final latest = DateTime(now.year - 18, now.month, now.day);
    final d = await showDatePicker(
      context: context,
      initialDate: _dob ?? DateTime(now.year - 25, 1, 1),
      firstDate: DateTime(now.year - 100),
      lastDate: latest,
      helpText: tr('Your date of birth'),
    );
    if (d != null) setState(() => _dob = d);
  }

  Widget _choice(String label, bool selected, VoidCallback onTap, {IconData? icon}) {
    return Padding(
      padding: EdgeInsets.only(bottom: 10),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: AnimatedContainer(
          duration: Duration(milliseconds: 180),
          padding: EdgeInsets.symmetric(horizontal: 18, vertical: 16),
          decoration: BoxDecoration(
            color: selected ? ZColors.soft : ZColors.card,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: selected ? ZColors.brand : ZColors.line, width: selected ? 2 : 1.5),
          ),
          child: Row(children: [
            if (icon != null) ...[Icon(icon, color: selected ? ZColors.brand : ZColors.muted), SizedBox(width: 12)],
            Expanded(child: Text(label, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16, color: selected ? ZColors.brand : ZColors.ink))),
            if (selected) Icon(Icons.check_circle, color: ZColors.brand),
          ]),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final genders = s.assocOption('gender');
    final looking = s.assocOption('looking_for');
    return Scaffold(
      appBar: AppBar(
        leading: IconButton(icon: Icon(Icons.arrow_back), onPressed: _back),
        title: ClipRRect(
          borderRadius: BorderRadius.circular(10),
          child: LinearProgressIndicator(value: (_step + 1) / 4, minHeight: 8, backgroundColor: ZColors.line, color: ZColors.brand),
        ),
      ),
      body: SafeArea(
        child: Column(children: [
          Expanded(
            child: PageView(
              controller: _page,
              physics: NeverScrollableScrollPhysics(),
              children: [
                _stepView(0, [
                  if (asStr(s.config['google_client_id']) != null) ...[
                    GoogleSignInButton(onDone: () => Navigator.of(context).popUntil((r) => r.isFirst)),
                    SizedBox(height: 14),
                    Row(children: [
                      Expanded(child: Divider(color: ZColors.line)),
                      Padding(padding: EdgeInsets.symmetric(horizontal: 12), child: Text(tr('or sign up with email'), style: TextStyle(color: ZColors.muted, fontWeight: FontWeight.w600))),
                      Expanded(child: Divider(color: ZColors.line)),
                    ]),
                    SizedBox(height: 14),
                  ],
                  TextField(controller: _name, textCapitalization: TextCapitalization.words, decoration: InputDecoration(labelText: tr('First name'))),
                  SizedBox(height: 14),
                  InkWell(
                    onTap: _pickDob,
                    borderRadius: BorderRadius.circular(16),
                    child: InputDecorator(
                      decoration: InputDecoration(labelText: tr('Date of birth'), prefixIcon: Icon(Icons.cake_outlined)),
                      child: Text(_dob == null ? tr('Tap to choose') : DateFormat('d MMMM yyyy').format(_dob!), style: TextStyle(fontSize: 16)),
                    ),
                  ),
                  SizedBox(height: 10),
                  Text(tr('You must be 18 or older. Your exact birthday is never shown.'), style: TextStyle(color: ZColors.muted, fontSize: 13)),
                ]),
                _stepView(1, [
                  Text(tr('I am a'), style: TextStyle(fontWeight: FontWeight.w800, color: ZColors.muted)),
                  SizedBox(height: 10),
                  ...genders.entries.map((e) => _choice(e.value, _gender == e.key, () => setState(() => _gender = e.key))),
                  SizedBox(height: 14),
                  Text(tr('Show me'), style: TextStyle(fontWeight: FontWeight.w800, color: ZColors.muted)),
                  SizedBox(height: 10),
                  ...looking.entries.map((e) => _choice(e.value, _lookingFor == e.key, () => setState(() => _lookingFor = e.key))),
                ]),
                _stepView(2, [
                  InkWell(
                    borderRadius: BorderRadius.circular(16),
                    onTap: () async {
                      final c = await pickFromList(context, tr('Your country'), s.countries, current: _country);
                      if (c != null && c.isNotEmpty) setState(() => _country = c);
                    },
                    child: InputDecorator(
                      decoration: InputDecoration(labelText: tr('Country'), prefixIcon: Icon(Icons.public)),
                      child: Text(_country ?? tr('Tap to choose'), style: TextStyle(fontSize: 16)),
                    ),
                  ),
                  SizedBox(height: 14),
                  TextField(controller: _city, textCapitalization: TextCapitalization.words, decoration: InputDecoration(labelText: tr('City (optional)'), prefixIcon: Icon(Icons.location_city))),
                ]),
                _stepView(3, [
                  TextField(controller: _email, keyboardType: TextInputType.emailAddress, decoration: InputDecoration(labelText: tr('Email'), prefixIcon: Icon(Icons.mail_outline))),
                  SizedBox(height: 14),
                  TextField(
                    controller: _pass,
                    obscureText: _hide,
                    decoration: InputDecoration(
                      labelText: tr('Password (8+ characters)'),
                      prefixIcon: Icon(Icons.lock_outline),
                      suffixIcon: IconButton(icon: Icon(_hide ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _hide = !_hide)),
                    ),
                  ),
                  SizedBox(height: 12),
                  CheckboxListTile(
                    value: _agree,
                    onChanged: (v) => setState(() => _agree = v ?? false),
                    contentPadding: EdgeInsets.zero,
                    controlAffinity: ListTileControlAffinity.leading,
                    title: Text(tr('I am 18 or older and I accept the Terms of Service and Privacy Policy.'), style: TextStyle(fontSize: 14)),
                  ),
                  Wrap(spacing: 4, children: [
                    TextButton(onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=terms'), mode: LaunchMode.externalApplication), child: Text(tr('Read Terms'))),
                    TextButton(onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}?page=privacy'), mode: LaunchMode.externalApplication), child: Text(tr('Read Privacy Policy'))),
                  ]),
                ]),
              ],
            ),
          ),
          Padding(
            padding: EdgeInsets.fromLTRB(24, 8, 24, 16),
            child: GradientButton(label: _step == 3 ? tr('Create my account') : tr('Continue'), loading: _busy, onPressed: _next),
          ),
        ]),
      ),
    );
  }

  Widget _stepView(int i, List<Widget> children) {
    return ListView(padding: EdgeInsets.fromLTRB(24, 16, 24, 16), children: [
      Text(_titles[i], style: TextStyle(fontSize: 28, fontWeight: FontWeight.w900, height: 1.15)),
      SizedBox(height: 24),
      ...children,
    ]);
  }
}
