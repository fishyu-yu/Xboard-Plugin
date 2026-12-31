# 随包保留的上游许可与图像源文件

这些文件是第三方声明，不受项目原创代码的专有许可证重新授权。仅借此记录相关仓库许可，不声称仓库许可必然涵盖全部图标、商标或特定商业用途；有效的独立授权及原条款分别适用。发布方已确认持有本次保留图标所需的独立授权，其私有授权凭据不随仓库或安装包公开，也不自动延伸为下载者的任意再分发权。

## 页面组件与标志

- [OpenClaudeUI-LICENSE.txt](OpenClaudeUI-LICENSE.txt)：[Caho1/open-claude-ui](https://github.com/Caho1/open-claude-ui/blob/c89e1b38cfe49412964b567f762ced95b82ab3a7/LICENSE) 的 MIT 许可；适配的组件和范围见[第三方声明](../THIRD_PARTY_NOTICES.md)。
- [WhaleTheme-LICENSE.txt](WhaleTheme-LICENSE.txt)：默认站点标志的 MIT 许可。

## 原始许可文件

| 随包文件 | 适用来源记录 | 上游固定许可文件 |
| --- | --- | --- |
| [GPL-3.0.txt](GPL-3.0.txt) | FlClash、Clash Party、Clash Verge Rev 的相同 GPLv3 原文；另供 sing-box 原声明引用 | [FlClash](https://github.com/chen08209/FlClash/blob/a4fc067a4cd634677777d35eb55c9e394ee7f934/LICENSE)、[Clash Party](https://github.com/mihomo-party-org/clash-party/blob/f8057746e403dc3e25ef27e7346adfeb6ded5c7f/LICENSE)、[Clash Verge Rev](https://github.com/clash-verge-rev/clash-verge-rev/blob/224c65438ff00b243c713827bfa2409c70b65324/LICENSE)；三份上游文本 blob 同为 `f288702d2fa16d3cdf0035b15a9fcbc552cd88e7` |
| [SingBox-LICENSE.txt](SingBox-LICENSE.txt) | sing-box 的 GPL-3.0-or-later 版权及附加名称 / 关联限制原文 | [固定许可](https://github.com/SagerNet/sing-box/blob/73e9ff81de08b87baa1fba5e3a6acb7dbf3ca44f/LICENSE)，blob `175f35038fd936eb50439a4eb12d64501feb830c` |
| [V2rayNG-LICENSE.txt](V2rayNG-LICENSE.txt) | v2rayNG 的 GPLv3 原文 | [固定许可](https://github.com/2dust/v2rayNG/blob/a4833506ae65d1925e695cb3746325f355ba4046/LICENSE)，blob `94a9ed024d3859793618152ea559a168bbcbb5e2` |
| [Hiddify-LICENSE.md](Hiddify-LICENSE.md) | Hiddify Extended GPLv3 原文，包含非商业、署名、变更、fork 与发行条件；不是普通 GPLv3 | [固定许可](https://github.com/hiddify/hiddify-app/blob/0f6b15057f626016fcd7a0c075f1c8c2f606110a/LICENSE.md)，blob `da93c72f9ec52b71e9d25c4f3bb9eb2f4b1b2680` |

以上许可文件未经内容改写。一般 GPL 文本的版权属于 Free Software Foundation，并非图标版权归属证明。保留这些原文不等于改变项目原创代码的专有许可，也不代表可以忽略适用的附加条款或独立授权范围。

## 图像源形态与修改说明

- 原 SVG / 透明 PNG 位于 `../resources/assets/clients/`，除末尾文本换行、CSS 遮罩显示及下述 Clash Party 裁切外，未重绘这些轮廓；详细逐文件来源和 blob SHA 见 [素材声明](../THIRD_PARTY_NOTICES.md)。
- Clash Party 的两个完整原始水平字标另保留于 [sources/clash-party-wordmark-black.png](sources/clash-party-wordmark-black.png) 和 [sources/clash-party-wordmark-white.png](sources/clash-party-wordmark-white.png)。它们来自提交 `f8057746e403dc3e25ef27e7346adfeb6ded5c7f`，分别对应 blob `d0d968b161b98683b9aeab6ba9077f22e7c29229`、`2530729813bdeafe0331a39819edfd4ea85bcc18`。
- 插件显示的 Clash Party 图像在 2026-11-02 从上述字标裁切并缩放，未重绘；本次 2026-11-13 发布保留原有视觉，并补充源图与许可文件。透明通知标志使用 CSS / SVG mask 着色的展示变更亦见素材声明。
- Orz-3 社区的 Surge、Stash、Quantumult X 透明 PNG 来源保留在素材声明中。固定 [README](https://github.com/Orz-3/mini/blob/0e2bab71d8dbe512db9b5e7a9000a5661dd0e327/README.md) 说明的是远程引用用途，未发现公开 LICENSE；本项目不会把这段说明写作通用本地再分发许可。保留这些图像以发布方确认的独立授权为依据，需另行使用或分发者应核实自身权限。
