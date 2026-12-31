# open-claude-ui

The Blade views and embedded CSS/JavaScript adapt selected tokens and interaction patterns from [Caho1/open-claude-ui, revision c89e1b3](https://github.com/Caho1/open-claude-ui/tree/c89e1b38cfe49412964b567f762ced95b82ab3a7/code-examples): `cds-theme.css`, `ClaudeDesktopHeader`, `CdsButton`, `StatusIndicators`, `ModelSwitcherWithTokenGauge`, `ChatComposer`, `SegmentedControl`, `ConfirmationDialog`, `CdsMotionEngine`, `ClaudeMotionPresets` and `ReasoningAmbientGlow`. Adaptations include a traffic meter, a read-only address toolbar, native button groups, a native QR dialog, staggered reveals, a status pulse and an SVG route sweep. No upstream React runtime, proprietary fonts or Claude marks are bundled. Copyright (c) 2026 Caho1. See [MIT license](third-party-licenses/OpenClaudeUI-LICENSE.txt).

# Whale-Theme

The fallback mark embedded in `resources/views/page.blade.php` uses the Whale-Theme logo from [whale-logo.svg](https://github.com/fishyu-yu/Whale-Theme/blob/9443a0a8318df92fdf626e28ab98d091db5de48d/ez-theme-r/src/assets/images/whale-logo.svg) with currentColor and presentation attributes. Copyright (c) 2026 Whale Network Theme contributors. See [MIT license](third-party-licenses/WhaleTheme-LICENSE.txt).

# Third-party application marks

These assets identify their respective third-party applications. The artwork and associated trademarks remain the property of their respective rights holders; they are excluded from the plugin's proprietary license and are not relicensed by this project. Source attribution is not, by itself, evidence of redistribution or trademark permission; any applicable upstream license and additional permissions must be respected.

The 1.0.7 asset set was sourced on 2026-10-25; the Clash Party assets were added on 2026-11-02. It replaces the earlier low-resolution / app-tile PNG collection with native transparent artwork. No bitmap background removal or tracing was performed. SVG files retain the upstream artwork. Transparent Alpha / notification PNGs are used as alpha masks and colored by CSS; their silhouettes are unchanged. Clash Verge and Clash Party use their official separate light/dark artwork. Clash Party's mark is cropped from the official horizontal wordmark and scaled, without redrawing. All assets are bundled locally and embedded in HTML.

| Application | Local file | Source | Upstream Git blob SHA |
| --- | --- | --- | --- |
| FlClash | flclash.svg | [Original SVG](https://github.com/chen08209/FlClash/blob/a4fc067a4cd634677777d35eb55c9e394ee7f934/assets_source/images/icon/glyph.svg) | df819c2f310a86d715cb01459444c24089cd5b05 |
| sing-box | sing-box.svg | [Original SVG](https://github.com/SagerNet/sing-box/blob/73e9ff81de08b87baa1fba5e3a6acb7dbf3ca44f/docs/assets/icon.svg) | 1fbb11cf33e5b9c82370da433d9c579033e12694 |
| Clash Party (light) | clash-party.png | [Original PNG wordmark](https://github.com/mihomo-party-org/clash-party/blob/f8057746e403dc3e25ef27e7346adfeb6ded5c7f/images/icon-black.png) | d0d968b161b98683b9aeab6ba9077f22e7c29229 |
| Clash Party (dark) | clash-party-dark.png | [Original PNG wordmark](https://github.com/mihomo-party-org/clash-party/blob/f8057746e403dc3e25ef27e7346adfeb6ded5c7f/images/icon-white.png) | 2530729813bdeafe0331a39819edfd4ea85bcc18 |
| Clash Verge Rev (light) | clash-verge.svg | [Original SVG](https://github.com/clash-verge-rev/clash-verge-rev/blob/224c65438ff00b243c713827bfa2409c70b65324/src/assets/image/icon_light.svg) | 0951115797495665be22a53a4695b8955e794db3 |
| Clash Verge Rev (dark) | clash-verge-dark.svg | [Original SVG](https://github.com/clash-verge-rev/clash-verge-rev/blob/224c65438ff00b243c713827bfa2409c70b65324/src/assets/image/icon_dark.svg) | bd1371bd286852b28b26d177c84d9a8d4e33dc9b |
| Hiddify | hiddify.svg | [Original SVG](https://github.com/hiddify/hiddify-app/blob/4f7479f612404a79c8c1822f0099ec2694179823/assets/images/logo.svg) | 37718223d587f5d5e0e68a0ce78fcec427eefe86 |
| v2rayNG | v2rayng.png | [Original transparent PNG](https://github.com/2dust/v2rayNG/blob/a4833506ae65d1925e695cb3746325f355ba4046/V2rayNG/app/src/main/res/drawable-xxxhdpi/ic_stat_name_black.png) | a18be25c0ad4402cfe15ea781f7520851b31133f |
| Surge | surge.png | [Original transparent PNG](https://github.com/Orz-3/mini/blob/0e2bab71d8dbe512db9b5e7a9000a5661dd0e327/Alpha/surge.png) | 7b663461619fc534353fbff4ee7974e22c6ad0f0 |
| Stash | stash.png | [Original transparent PNG](https://github.com/Orz-3/mini/blob/0e2bab71d8dbe512db9b5e7a9000a5661dd0e327/Alpha/stash.png) | bcfccc11c8c4fffc5311f1316e6ab44b2463e9c3 |
| Quantumult X | quantumult-x.png | [Original transparent PNG](https://github.com/Orz-3/mini/blob/0e2bab71d8dbe512db9b5e7a9000a5661dd0e327/Alpha/quanX.png) | 36772d99baef7928217f56cd8134a6741d40c6af |

The transparent Surge, Stash and Quantumult X marks are community artwork by [Orz-3/mini](https://github.com/Orz-3/mini), not official client-published assets. The author documents the Alpha collection in the repository README. Their existing transparency is used as provided, without tracing, background extraction or cropping.

## Retained upstream licenses and separate permissions

Unmodified upstream license texts and the original Clash Party wordmarks are retained in [third-party-licenses/](third-party-licenses/README.md). FlClash, Clash Party, Clash Verge Rev and v2rayNG repositories use GPLv3; sing-box retains its GPL-3.0-or-later copyright and additional name/association wording. Hiddify's retained license is **Hiddify Extended GPLv3**, including noncommercial and other additional conditions, not plain GPLv3. These are verified repository-license records, not a blanket statement that every logo or trademark has the same grant.

The pinned Orz README describes remote references and does not provide a public license for bundled redistribution. For this release the publisher has confirmed separate permission covering the retained artwork and intended use. Private authorization documents are not published here; no independent permission is automatically granted to downstream recipients. Attribution, these source links, and the project's proprietary LICENSE do not replace any applicable third-party license or required authorization. Do not redistribute or commercially reuse these marks merely because they are present in this package.

The 2026-11-13 release preserves the existing artwork and UI, adds upstream license records and full original Party wordmarks, and corrects mutable source links to immutable commits. Party's 2026-11-02 crop/scale and CSS-mask presentation changes remain documented above.
