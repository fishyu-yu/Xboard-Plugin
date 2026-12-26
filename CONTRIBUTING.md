# 授权维护与 Git 规范

## 授权边界

本仓库仅供获得权利人明确授权的维护者协作，适用根目录 [LICENSE](LICENSE)。源码可见、取得仓库访问权限或提交 Issue / PR，不等于获得使用、修改或再分发授权。只提交自己有权提供、且在既有授权范围内的材料。

提交本身不构成著作权转让，也不视为签署 CLA；需要额外授权时，由权利人与贡献者另行明确约定。第三方代码、图标与测试夹具仍遵守各自许可证，必须保留 `THIRD_PARTY_NOTICES.md`、相关第三方许可证及 `tests/fixtures/xboard/LICENSE`，不得用本仓库专有许可覆盖它们。

## 分支与提交

- `main` 始终保持可发布；开发从 `main` 建立短期 `feat/`、`fix/`、`docs/` 或 `chore/` 分支，例如 `fix/realname-callback`，不要直接向 `main` 推送未审阅变更。
- 一次 PR 聚焦一个目的，说明受影响插件、兼容性、验证结果和未覆盖项，经人工审阅及检查通过后合并；不启用自动合并。
- 使用 Conventional Commits：`type(scope): 简短中文摘要`。常用 type 为 `feat`、`fix`、`docs`、`chore`、`test`、`refactor`、`build`；scope 使用插件目录名或 `repo`。
- 示例：`fix(RealNameVerify): 拒绝过期认证回调`、`docs(repo): 补充授权维护与发布规范`。
- 不强制推送（包括 `--force-with-lease`），不改写已发布历史；修正通过新提交完成。合并完成后删除已合并的短期分支。

## 独立版本与标签

各插件独立采用 SemVer：不兼容变更升主版本，兼容功能升次版本，兼容修复升补丁版本。仅变更某个插件时，只为该插件发布新版；仓库工具或文档变更不要求所有插件一起升版。

本次专有许可切换会改变四个安装包，约定以下补丁版本；这是发布目标，不代表标签已经创建：

| 插件 | 版本 | 标签 |
| --- | --- | --- |
| SubscriptionPage | 1.0.14 | `SubscriptionPage/v1.0.14` |
| TelegramCheckin | 1.0.1 | `TelegramCheckin/v1.0.1` |
| RenewalBilling | 1.0.1 | `RenewalBilling/v1.0.1` |
| RealNameVerify | 1.0.1 | `RealNameVerify/v1.0.1` |

后续标签沿用 `<插件目录名>/v<版本>`。发布前核对该插件 `config.json`、README、ZIP 文件名、发布说明和标签版本一致。已发布标签不得移动、删除后重打或覆盖；发现问题发布新的独立补丁，不替换旧版制品。

## 本地验证

需要 PHP 8.2+、Composer 2、PDO SQLite，以及满足 `package.json` 要求的 Node.js / npm（建议使用受支持的 LTS）。打包还需 PHP `ZipArchive`。从仓库根目录运行，保留并使用两份锁文件；除非有意升级依赖，不运行 `composer update` 或改写锁文件。

```bash
composer install
```

```bash
npm ci
```

```bash
composer test:all
```

```bash
npm test
```

- `composer test:all` 按独立进程运行订阅展示、Telegram 签到、续费账单、实名认证、订阅拦截及 Whale 在线设备聚合六组 PHP 测试，再运行隔离的打包回归。单组入口为 `composer test:subscription`、`composer test:telegram`、`composer test:billing`、`composer test:realname`、`composer test:subscription-guard`、`composer test:whale-devices` 和 `composer test:package`。
- 两个 Whale 插件的 ZIP 集成测试需使用未修改的官方 Xboard 与它自己的锁定依赖，不纳入上述六组测试。交付对应插件前必须对实际安装包运行 `composer test:whale-devices:integration -- <Xboard源码目录> <Xboard的vendor/autoload.php> <插件ZIP>` 或 `composer test:whale-login-devices -- <Xboard源码目录> <Xboard的vendor/autoload.php> <插件ZIP>`，见[在线设备](README.md#whale-在线设备集成测试)和[登录设备](README.md#whale-登录设备集成测试)复现说明。
- **`composer test` 保留旧语义，仅运行订阅展示测试，不能当作全量验证。**
- `npm test` 运行实名认证 JavaScript 单元测试，与 `npm run test:realname:js` 等价，不包含浏览器回归。
- 页面或交互变更还须按[根 README](README.md)及[实名认证测试说明](tests/realname/README.md)启动本机预览，再运行 `npm run test:browser`、`npm run test:realname:browser`。前者需 Playwright Chromium（`npx playwright install chromium`），后者默认使用已安装的 Edge，可通过 `BROWSER_CHANNEL` 选择 Chrome。
- Snell 集成测试需使用未修改的官方 Xboard 与其锁定依赖以及已验证的三个 ZIP，见 [Snell 集成测试](README.md#snell-集成测试)。
- 测试使用虚构数据、SQLite 与模拟 HTTP，不能声称已完成生产 Xboard、真实 Didit、支付、邮件、节点同步或数据库并发验收；在 PR 中列明仍需站点核对的项目。

## 打包与发布检查

1. 从已审阅、通过验证的提交使用全新干净检出打包，不在运行中的面板或放过真实配置的工作区发布。检查 `git status --porcelain`；忽略文件不出现在输出中，仍需独立审查。
2. 安装锁定依赖并运行上述测试。只打包本次需要发布的插件；例如：

   ```bash
   php tools/package.php SubscriptionPage
   ```

   ```bash
   php tools/package.php SubscriptionPage --check
   ```

   将 `SubscriptionPage` 替换为目标插件名。构建会核对完整清单、内容与 SHA-256；`--check` 只校验已有 ZIP 与当前源码、LICENSE、第三方通知及校验文件一致，不重新打包。

3. **`.gitignore` 不是 ZIP 过滤器，也不是安全边界。** 新增或移除插件发行文件时，同步审阅 `tools/package-files.json` 的显式清单；该清单包含运行依赖及第三方声明，不能仅删除缺失文件对应行来跳过检查。用 ZIP 工具独立列出并审阅完整条目与内容：仅有目标插件顶层目录和必要源码、资源、README、LICENSE、第三方通知 / 许可证；无其他插件、开发依赖、`.claude`、测试输出、环境文件、有效凭据、证件 / 用户数据、数据库、备份、日志或其他运行文件。检查上传结构及 `config.json`，不要仅凭打包脚本成功判断安全。
4. 独立复核 `dist/` 中 ZIP 的 SHA-256 与对应 `.zip.sha256` 一致；在 Git Bash / Linux 可运行：

   ```bash
   (cd dist && sha256sum -c *.sha256)
   ```

5. 经人工确认后，以已验证的同一提交创建对应插件的版本标签与 GitHub Release，说明变更、授权和兼容边界。**标记为 Latest 的发布必须同时包含全部插件的现行 ZIP 及对应 `.zip.sha256`**；无版本变化的插件复用已验证制品。上传后复核所有附件与校验值；不自动合并、不强制推送、不覆盖已发布标签或制品。

## 提交前排查

- 检查暂存内容与 `git diff --check`；新文件、未跟踪及忽略文件也要人工检查，避免把本机工具或真实配置强行加入 Git。
- 使用 UTF-8、LF 和 `.editorconfig`；保留 Markdown 有意使用的行尾空格，不把格式调整混入无关修复。
- `.env.example` / `.env.<用途>.example` 仅可存放脱敏占位示例；真实密钥、订阅 token、认证资料、数据库和运行输出不得提交或随 ZIP 分发。发现泄露先撤销或轮换凭据，并联系维护者，不以删除文件代替处置。
- 依赖、夹具及图标来源变更须保留原始声明并检查许可；不删除第三方声明，也不把测试夹具许可证误当作本仓库授权。
