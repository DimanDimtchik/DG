import 'package:flutter/material.dart';

import 'app_locale.dart';

/// Sprachwahl Deutsch und Englisch. Die Wahl bleibt am Gerät.
class LanguageChoice extends StatelessWidget {
  const LanguageChoice({super.key});

  @override
  Widget build(BuildContext context) {
    final locale = AppLocaleScope.maybeOf(context);
    if (locale == null) {
      return const SizedBox.shrink();
    }
    final label = locale.t('language.label');
    final german = locale.t('language.de');
    final english = locale.t('language.en');
    return DropdownButtonFormField<String>(
      key: ValueKey<String>('language-${locale.language}'),
      initialValue: locale.language == appLanguageEn ? appLanguageEn : appLanguageDe,
      decoration: InputDecoration(
        labelText: label.isEmpty ? null : label,
      ),
      items: [
        DropdownMenuItem(
          value: appLanguageDe,
          child: Text(german.isEmpty ? 'Deutsch' : german),
        ),
        DropdownMenuItem(
          value: appLanguageEn,
          child: Text(english.isEmpty ? 'English' : english),
        ),
      ],
      onChanged: (value) {
        if (value == null) {
          return;
        }
        locale.choose(value);
      },
    );
  }
}
