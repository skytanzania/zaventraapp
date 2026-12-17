import 'dart:io';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../core/api.dart';
import '../core/app_state.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

class EditProfileScreen extends StatefulWidget {
  final bool focusPrefs;
  const EditProfileScreen({super.key, this.focusPrefs = false});
  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _scroll = ScrollController();
  final _prefsKey = GlobalKey();
  late final Map<String, TextEditingController> _t;
  final Map<String, String?> _sel = {};
  final List<String> _interests = [];
  DateTime? _dob;
  String? _country;
  String? _prefCountry;
  RangeValues _ages = const RangeValues(18, 60);
  bool _saving = false;
  bool _uploading = false;
  bool _locating = false;

  static const _selectKeys = ['relationship_goal', 'education', 'body_type', 'marital_status', 'children', 'religion', 'smoking', 'drinking'];
  static const _selectLabels = {
    'relationship_goal': 'Looking for',
    'education': 'Education',
    'body_type': 'Body type',
    'marital_status': 'Relationship status',
    'children': 'Children',
    'religion': 'Religion',
    'smoking': 'Smoking',
    'drinking': 'Drinking',
  };
  static const _suggest = ['Travel', 'Music', 'Movies', 'Cooking', 'Fitness', 'Reading', 'Football', 'Dancing', 'Photography', 'Art', 'Gaming', 'Nature', 'Fashion', 'Tech', 'Faith', 'Business', 'Coffee', 'Beach', 'Yoga', 'Pets'];

  @override
  void initState() {
    super.initState();
    final u = context.read<AppState>().user ?? {};
    _t = {
      for (final k in ['name', 'headline', 'bio', 'city', 'occupation', 'height_cm', 'languages']) k: TextEditingController(text: asStr(u[k]) ?? ''),
    };
    for (final k in _selectKeys) {
      _sel[k] = asStr(u[k]);
    }
    _sel['gender'] = asStr(u['gender']);
    _sel['looking_for'] = asStr(u['looking_for']);
    _interests.addAll(asStrList(u['interests']));
    _dob = DateTime.tryParse(asStr(u['dob']) ?? '');
    _country = asStr(u['country']);
    _prefCountry = asStr(u['pref_country']);
    final mn = (asInt(u['pref_age_min']) ?? 18).clamp(18, 99).toDouble();
    final mx = (asInt(u['pref_age_max']) ?? 60).clamp(18, 99).toDouble();
    _ages = RangeValues(mn, mx < mn ? mn : mx);
    if (widget.focusPrefs) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final ctx = _prefsKey.currentContext;
        if (ctx != null) Scrollable.ensureVisible(ctx, duration: const Duration(milliseconds: 400));
      });
    }
  }

  @override
  void dispose() {
    for (final c in _t.values) {
      c.dispose();
    }
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (_t['name']!.text.trim().length < 2) {
      showSnack(context, 'Please enter your name.', error: true);
      return;
    }
    setState(() => _saving = true);
    final body = <String, dynamic>{
      for (final e in _t.entries) e.key: e.value.text.trim(),
      for (final k in _selectKeys) k: _sel[k] ?? '',
      'gender': _sel['gender'],
      'looking_for': _sel['looking_for'],
      'interests': _interests.join(', '),
      'pref_age_min': _ages.start.round(),
      'pref_age_max': _ages.end.round(),
      'pref_country': _prefCountry ?? '',
    };
    if (_country != null) body['country'] = _country;
    if (_dob != null) body['dob'] = DateFormat('yyyy-MM-dd').format(_dob!);
    try {
      final r = await Api.post('me/update', body);
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      showSnack(context, 'Profile saved ✓');
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _addPhoto() async {
    final x = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 88);
    if (x == null) return;
    setState(() => _uploading = true);
    try {
      final r = await Api.upload('me/photos', 'photo', File(x.path));
      if (!mounted) return;
      context.read<AppState>().setUser(r['user']);
      final approved = r['status'] == 'approved';
      showSnack(context, r['message']?.toString() ?? (approved ? 'Photo added!' : 'Photo is under review.'));
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'nsfw') {
        await showDialog(
          context: context,
          builder: (c) => AlertDialog(
            icon: const Icon(Icons.shield_rounded, color: ZColors.red, size: 40),
            title: const Text('Photo not accepted'),
            content: Text(e.message),
            actions: [FilledButton(onPressed: () => Navigator.pop(c), child: const Text('OK'))],
          ),
        );
      } else {
        showSnack(context, e.message, error: true);
      }
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _photoMenu(Map<String, dynamic> p) async {
    final approved = asStr(p['status']) == 'approved';
    final primary = asBool(p['primary']);
    final action = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      builder: (c) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          if (!approved)
            ListTile(
              leading: const Icon(Icons.hourglass_top_rounded, color: ZColors.gold),
              title: const Text('Under review'),
              subtitle: Text(asStr(p['note']) ?? 'Our moderators check every photo before it goes public.'),
            ),
          if (approved && !primary) ListTile(leading: const Icon(Icons.star_rounded), title: const Text('Make main photo'), onTap: () => Navigator.pop(c, 'primary')),
          ListTile(leading: const Icon(Icons.delete_outline, color: ZColors.red), title: const Text('Delete photo'), onTap: () => Navigator.pop(c, 'delete')),
        ]),
      ),
    );
    if (action == null) return;
    try {
      final r = await Api.post(action == 'primary' ? 'me/photos/primary' : 'me/photos/delete', {'id': asInt(p['id'])});
      if (mounted) context.read<AppState>().setUser(r['user']);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _locate() async {
    setState(() => _locating = true);
    try {
      if (!await Geolocator.isLocationServiceEnabled()) throw ApiException('Turn on location services first.');
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) perm = await Geolocator.requestPermission();
      if (perm == LocationPermission.denied || perm == LocationPermission.deniedForever) throw ApiException('Location permission was denied.');
      final pos = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.low));
      await Api.post('me/location', {'lat': pos.latitude, 'lng': pos.longitude});
      if (!mounted) return;
      await context.read<AppState>().refreshMe();
      if (mounted) showSnack(context, 'Location saved — distances will now show 📍');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } catch (_) {
      if (mounted) showSnack(context, 'Could not get your location.', error: true);
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final photos = asMapList(s.user?['photos']);
    final genders = s.assocOption('gender');
    final looking = s.assocOption('looking_for');
    return Scaffold(
      appBar: AppBar(
        title: const Text('Edit profile'),
        actions: [TextButton(onPressed: _saving ? null : _save, child: const Text('Save', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)))],
      ),
      body: ListView(controller: _scroll, padding: const EdgeInsets.fromLTRB(16, 4, 16, 40), children: [
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            SectionTitle('Photos (${photos.length}/9)', icon: Icons.photo_library_outlined),
            GridView.count(
              crossAxisCount: 3,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              mainAxisSpacing: 10,
              crossAxisSpacing: 10,
              childAspectRatio: .8,
              children: [
                ...photos.map((p) {
                  final st = asStr(p['status']) ?? 'approved';
                  return GestureDetector(
                    onTap: () => _photoMenu(p),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(16),
                      child: Stack(fit: StackFit.expand, children: [
                        NetImg(url: asStr(p['url'])),
                        if (st != 'approved') Container(color: Colors.black.withValues(alpha: .45)),
                        if (asBool(p['primary'])) const Positioned(top: 6, left: 6, child: Pill('Main', color: Colors.white, bg: ZColors.brand, fontSize: 11)),
                        if (st != 'approved')
                          const Center(child: Pill('Under review', icon: Icons.hourglass_top_rounded, color: Colors.white, bg: ZColors.gold, fontSize: 11)),
                      ]),
                    ),
                  );
                }),
                if (photos.length < 9)
                  GestureDetector(
                    onTap: _uploading ? null : _addPhoto,
                    child: Container(
                      decoration: BoxDecoration(
                        color: const Color(0xFFFBF8FD),
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: const Color(0xFFDCCBEA), width: 2),
                      ),
                      child: _uploading
                          ? const Center(child: CircularProgressIndicator(color: ZColors.brand))
                          : const Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                              Icon(Icons.add_a_photo_outlined, color: ZColors.brand, size: 30),
                              SizedBox(height: 6),
                              Text('Add photo', style: TextStyle(color: ZColors.brand, fontWeight: FontWeight.w700)),
                            ]),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(color: const Color(0xFFE7F8EE), borderRadius: BorderRadius.circular(12)),
              child: const Row(children: [
                Icon(Icons.shield_rounded, color: Color(0xFF166534), size: 20),
                SizedBox(width: 8),
                Expanded(
                  child: Text('Every photo is screened before anyone sees it. Nudity, sexual or graphic photos are never allowed.',
                      style: TextStyle(color: Color(0xFF166534), fontSize: 12.5, fontWeight: FontWeight.w600)),
                ),
              ]),
            ),
          ]),
        ),
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const SectionTitle('The basics', icon: Icons.badge_outlined),
            TextField(controller: _t['name'], textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'First name')),
            const SizedBox(height: 12),
            InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () async {
                final now = DateTime.now();
                final d = await showDatePicker(
                  context: context,
                  initialDate: _dob ?? DateTime(now.year - 25),
                  firstDate: DateTime(now.year - 100),
                  lastDate: DateTime(now.year - 18, now.month, now.day),
                );
                if (d != null) setState(() => _dob = d);
              },
              child: InputDecorator(
                decoration: const InputDecoration(labelText: 'Date of birth'),
                child: Text(_dob == null ? 'Choose' : DateFormat('d MMMM yyyy').format(_dob!)),
              ),
            ),
            const SizedBox(height: 12),
            _dropdown('I am a', _sel['gender'], genders, (v) => setState(() => _sel['gender'] = v)),
            const SizedBox(height: 12),
            _dropdown('Interested in', _sel['looking_for'], looking, (v) => setState(() => _sel['looking_for'] = v)),
            const SizedBox(height: 12),
            InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () async {
                final c = await pickFromList(context, 'Country', s.countries, current: _country);
                if (c != null && c.isNotEmpty) setState(() => _country = c);
              },
              child: InputDecorator(decoration: const InputDecoration(labelText: 'Country'), child: Text(_country ?? 'Choose')),
            ),
            const SizedBox(height: 12),
            TextField(controller: _t['city'], textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'City')),
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: _locating ? null : _locate,
              icon: _locating ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.my_location_rounded),
              label: Text(asBool(s.user?['has_location']) ? 'Update my location' : 'Use my location for distance'),
            ),
          ]),
        ),
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const SectionTitle('About you', icon: Icons.edit_note_rounded),
            TextField(controller: _t['headline'], maxLength: 120, decoration: const InputDecoration(labelText: 'Headline', hintText: 'Coffee lover, weekend hiker…')),
            const SizedBox(height: 6),
            TextField(controller: _t['bio'], maxLength: 2000, maxLines: 6, minLines: 3, decoration: const InputDecoration(labelText: 'Bio', alignLabelWithHint: true)),
            const SizedBox(height: 6),
            const Text('Interests', style: TextStyle(fontWeight: FontWeight.w700, color: ZColors.muted)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              ..._suggest.map((t) {
                final on = _interests.any((x) => x.toLowerCase() == t.toLowerCase());
                return FilterChip(
                  label: Text(t),
                  selected: on,
                  onSelected: (v) => setState(() {
                    if (v && _interests.length < 15) {
                      _interests.add(t);
                    } else {
                      _interests.removeWhere((x) => x.toLowerCase() == t.toLowerCase());
                    }
                  }),
                );
              }),
              ..._interests.where((i) => !_suggest.any((t) => t.toLowerCase() == i.toLowerCase())).map((i) => InputChip(label: Text(i), onDeleted: () => setState(() => _interests.remove(i)))),
              ActionChip(
                avatar: const Icon(Icons.add, size: 18),
                label: const Text('Other'),
                onPressed: () async {
                  final c = TextEditingController();
                  final v = await showDialog<String>(
                    context: context,
                    builder: (d) => AlertDialog(
                      title: const Text('Add interest'),
                      content: TextField(controller: c, autofocus: true, maxLength: 30),
                      actions: [FilledButton(onPressed: () => Navigator.pop(d, c.text.trim()), child: const Text('Add'))],
                    ),
                  );
                  if (v != null && v.isNotEmpty && _interests.length < 15) setState(() => _interests.add(v));
                },
              ),
            ]),
            const SizedBox(height: 14),
            TextField(controller: _t['languages'], decoration: const InputDecoration(labelText: 'Languages', hintText: 'English, Swahili, French')),
          ]),
        ),
        ZCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const SectionTitle('Details', icon: Icons.list_alt_rounded),
            TextField(controller: _t['occupation'], decoration: const InputDecoration(labelText: 'Work / occupation')),
            const SizedBox(height: 12),
            TextField(controller: _t['height_cm'], keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Height (cm)')),
            ..._selectKeys.map((k) {
              final opts = s.listOption(k);
              return Padding(
                padding: const EdgeInsets.only(top: 12),
                child: _dropdown(_selectLabels[k]!, _sel[k], {for (final o in opts) o: o}, (v) => setState(() => _sel[k] = v), allowEmpty: true),
              );
            }),
          ]),
        ),
        ZCard(
          key: _prefsKey,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const SectionTitle('Match preferences', icon: Icons.tune_rounded),
            Text('Ages ${_ages.start.round()} – ${_ages.end.round()}', style: const TextStyle(fontWeight: FontWeight.w700)),
            RangeSlider(
              values: _ages,
              min: 18,
              max: 99,
              divisions: 81,
              labels: RangeLabels('${_ages.start.round()}', '${_ages.end.round()}'),
              onChanged: (v) => setState(() => _ages = v),
            ),
            InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () async {
                final c = await pickFromList(context, 'Show people from', s.countries, current: _prefCountry, clearLabel: 'Worldwide');
                if (c != null) setState(() => _prefCountry = c.isEmpty ? null : c);
              },
              child: InputDecorator(decoration: const InputDecoration(labelText: 'Show people from'), child: Text(_prefCountry ?? 'Worldwide 🌍')),
            ),
          ]),
        ),
        GradientButton(label: 'Save profile', icon: Icons.check_rounded, loading: _saving, onPressed: _save),
      ]),
    );
  }

  Widget _dropdown(String label, String? value, Map<String, String> items, ValueChanged<String?> onChanged, {bool allowEmpty = false}) {
    final v = (value != null && items.containsKey(value)) ? value : null;
    return DropdownButtonFormField<String>(
      value: v,
      isExpanded: true,
      decoration: InputDecoration(labelText: label),
      items: [
        if (allowEmpty) const DropdownMenuItem<String>(value: null, child: Text('—')),
        ...items.entries.map((e) => DropdownMenuItem<String>(value: e.key, child: Text(e.value))),
      ],
      onChanged: onChanged,
    );
  }
}
