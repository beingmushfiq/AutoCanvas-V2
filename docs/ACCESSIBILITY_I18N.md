# Accessibility, Internationalization & Localization

## 1. Accessibility target

Target WCAG 2.2 AA for core web journeys, with progressive testing as controls and features are added. Accessibility is required for public marketing pages, authentication, dashboard, feed, content editor, calendar, approval, billing and settings.

## 2. Interaction requirements

- All functions are keyboard operable with visible focus and logical tab order.
- Use semantic landmarks, heading hierarchy, labels, descriptions and button/link semantics.
- Dialogs manage focus, trap it when modal, close appropriately and restore focus to the trigger.
- Do not communicate status using color alone. Provide text/icon equivalents.
- Respect `prefers-reduced-motion`; theme transitions and animations must be reducible/disabled.
- Provide sufficient contrast for text, controls, focus rings and disabled states.
- Feed cards, charts and media controls need meaningful accessible names/alternative summaries.
- Toasts and live updates use restrained ARIA live regions and must not steal focus.
- Ensure zoom/reflow and mobile touch targets remain usable.

## 3. Theme and visual behavior

Default theme follows system preference. User can override with Light, Dark or System. Persist choice per user. Theme toggle uses a smooth rounded transition, but transition is suppressed under reduced motion. Contrast must pass in both themes; semantic colors are tokenized rather than manually selected per component.

## 4. Localization model

- Store timestamps in UTC; render in the user's selected IANA timezone.
- Store locale per user and optional content locale per brand/campaign.
- Use locale-aware date, time, number, plural and currency formatting.
- Keep canonical language tag (BCP 47) on content and source metadata.
- Support RTL layout architecture even if initial launch focuses on English and Bangla.
- Never concatenate translated fragments to make sentences; use complete translation messages with variables.
- Keep user-authored text, brand names and provider content unchanged unless translation is explicitly requested.

## 5. Language capabilities

Initial product interface target: English. Content generation target includes English, Bangla and Banglish, with additional locales added through language packs and evaluated models. Banglish must be treated as a user-selected style, not automatically normalized into Bangla or English.

For generated content, capture output language, locale, script, regional tone and transliteration preferences. Allow side-by-side source and translation editing. Human review remains available for dialect-sensitive/cultural content.

## 6. Content localization

- Brand profile may define market, country, region, holidays, currencies, spelling and tone.
- A campaign may have one master concept and localized variants.
- Calendar uses brand/account timezone and highlights daylight/time conversion where relevant.
- Do not assume religious or national holidays from locale alone; allow workspace curation and source provenance.

## 7. Accessibility and localization acceptance

- Critical journey passes keyboard-only test.
- Automated accessibility scan has no critical/serious violations on supported templates; manual screen-reader review on core journeys.
- Theme switch works through system/user settings and persists.
- Content remains usable at 200% zoom and on narrow screens.
- English and Bangla resource files pass missing-key detection; Bangla font shaping and line wrapping are visually reviewed.
- Date/time examples, daylight-saving transitions and user-selected time zones pass tests.
