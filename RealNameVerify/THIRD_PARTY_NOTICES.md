# Third-party notices

## Whale-Theme portal identity and appearance reference

- Project: [fishyu-yu/Whale-Theme](https://github.com/fishyu-yu/Whale-Theme), version 2.1.6.
- Inspected source commit: `9443a0a8318df92fdf626e28ab98d091db5de48d`.
- Original logo source: `ez-theme-r/src/assets/images/whale-logo.svg`; copied to `resources/assets/whale-logo.svg`. Its fixed stroke is changed to `currentColor`, with accessibility-only attributes added. The two original path geometries are unchanged.
- Copyright: Copyright (c) 2026 Whale Network Theme contributors.
- License: MIT; the complete license is retained at `ThirdParty/WhaleTheme/LICENSE`. This license remains applicable to the copied logo regardless of the repository's proprietary license.
- The independent certification page follows the current portal's palette, 1240px layout, capsule controls, and 24px cards. Its small appearance controller interoperates with `whale-appearance = system | light | dark` and does not embed Vue, the original theme bundle, or third-party Elegant reference artwork. No theme source files are modified.

## Didit PHP SDK — private webhook verification subset

- Project: [didit-protocol/sdk-php](https://github.com/didit-protocol/sdk-php)
- Pinned upstream commit: `c8a1a23162dd07415ab9f06679e3e98e7cf8e2ef`
- Source: <https://github.com/didit-protocol/sdk-php/tree/c8a1a23162dd07415ab9f06679e3e98e7cf8e2ef>
- Copyright: Copyright (c) 2026 Didit
- License: MIT; the complete, unmodified license and copyright notice are retained in `ThirdParty/Didit/LICENSE`.

This plugin vendors 233 PHP source files under `ThirdParty/Didit/`, preserving upstream source apart from a namespace-only relocation: every `Didit\` prefix is replaced with `Plugin\RealNameVerify\ThirdParty\Didit\`. The plugin-private prefix prevents collisions with an application's independently installed Didit SDK. No upstream signature, timestamp, canonical JSON, float formatting, event hydration, or exception behavior has been changed. No upstream build scripts, package manager, generated artifacts, network client, or Composer installation is used at runtime.

The subset contains:

- `Webhooks/Webhook.php` and `Webhooks/CanonicalJson.php`: strong raw-body and V2 HMAC verification, constant-time comparisons, previous-signature rotation headers, integer body timestamps, optional header/body timestamp binding, and the lossless Python-compatible canonical JSON implementation.
- `Webhooks/Event.php`, `Webhooks/EventType.php`, and the `SessionEvent`, `StatusUpdatedEvent`, `DataUpdatedEvent`, and `UnknownEvent` event classes.
- `Exception/DiditException.php`, `Exception/ConfigurationException.php`, and `Exception/WebhookVerificationException.php`.
- `Core/BaseModel.php`, `Core/Hydrate.php`, and 220 generated `Types/` models transitively required when the upstream session event hydrates its optional `decision`. Keeping these dependencies avoids modifying upstream behavior or replacing the audited verifier with a home-grown implementation. These are passive, in-memory data models; they do not perform network requests or persist payloads. Unused HTTP-response types and other webhook event branches are not included.

The plugin adapter accepts only the `status.updated` and `data.updated` event types before dispatching to the upstream typed-event factory. It passes the original HTTP body to `Webhook::verify()` with a 300-second tolerance and `allowSimple: false`. Deprecated Simple signatures alone are never accepted. Signed test/non-live events do not alter production verification state. A signed event is only a request to synchronize the associated current session; approval comes exclusively from the fixed-origin retrieve-decision API and the plugin's live-environment, ID/liveness/face-match checks. No webhook payload or complete decision is stored or logged.
