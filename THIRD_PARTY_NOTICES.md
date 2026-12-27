# 第三方材料与许可边界

根 [LICENSE](LICENSE) 仅适用于有权以其授权的项目原创部分，不将整个仓库或安装包中的第三方材料重新授权为专有软件。本清单不是第三方权利转让、商标许可或法律效力保证；各材料的原始许可证、有效授权及依法保留的权利优先适用。

安装包内本文件名为 `REPOSITORY_THIRD_PARTY_NOTICES.md`。下述范围区分完整开发仓库与单个插件 ZIP；某组件列于此处不表示它被打入所有安装包。

## 1. 随仓库提供的 Xboard 测试快照

- 路径：`tests/fixtures/xboard/`。
- 来源：[cedar2025/Xboard](https://github.com/cedar2025/Xboard)，来源日期、固定提交与逐文件 Git blob SHA 见该目录 `README.md`。
- 许可：MIT，`Copyright (c) 2019 Tokumeikoi`；完整原文保留于 `tests/fixtures/xboard/LICENSE`。
- 用途：仅用于开发测试插件基类、钩子与异常约定。测试替身、SQLite / HTTP fakes 不等于完整的生产 Xboard 环境。
- 分发范围：随源码仓库提供，不进入插件安装 ZIP。不得覆盖或删除其原始 MIT 版权和许可声明。

## 2. 随实名认证插件提供的 Didit SDK 子集

- 路径：`RealNameVerify/ThirdParty/Didit/`。
- 来源：[didit-protocol/sdk-php](https://github.com/didit-protocol/sdk-php/tree/c8a1a23162dd07415ab9f06679e3e98e7cf8e2ef)，固定提交 `c8a1a23162dd07415ab9f06679e3e98e7cf8e2ef`。
- 许可：MIT，`Copyright (c) 2026 Didit`；完整原文保留于 `RealNameVerify/ThirdParty/Didit/LICENSE`。
- 变更：233 份 PHP 文件仅将 `Didit\` 命名空间前缀隔离为 `Plugin\RealNameVerify\ThirdParty\Didit\`；未将验签、时间戳、规范 JSON、浮点格式化或类型水合逻辑重新实现为原创代码。
- 分发范围：仅进入 `RealNameVerify` 安装包，连同原始 LICENSE 与该插件 `THIRD_PARTY_NOTICES.md`。其他三个插件不捆绑此 SDK。
- API、收费、隐私与服务条款由 Didit 独立提供；包含 SDK 不表示 Didit 对本项目背书，不表示获得免费或无限的服务配额。

## 3. 订阅客户端标识与素材

客户端名称和商标属于各自权利人，展示兼容客户端名称不表示合作或背书，也不授予使用其商标的权利。

现有图标的固定来源、上游 Git blob SHA、裁切 / 缩放与 CSS mask 使用情况见 `SubscriptionPage/THIRD_PARTY_NOTICES.md`；原始上游许可和 Clash Party 字标另保留于 `SubscriptionPage/third-party-licenses/`。Hiddify 的保留条款包含非商业及其他限制，Orz 的公开说明仅涉及远程引用，不能统一称为宽松开源图标。发布方已确认本次保留图标所需的独立授权；私有授权凭据不随仓库或 ZIP 公开，也不自动扩大下载者的权限。**来源可追溯不等于自动取得本地打包、商业使用或再分发授权。** 各素材不受项目原创代码的专有许可覆盖，原许可、商标权及适用的独立授权仍须分别遵守。

## 4. 仅开发使用的 Composer / npm 依赖

- PHP 开发依赖及准确版本、来源与声明许可列于 `composer.lock`，原始 LICENSE / NOTICE 由 `composer install` 保存在 `vendor/`。
- JavaScript / 浏览器测试依赖及准确版本、平台条件与声明许可列于 `package-lock.json`，原始 LICENSE / NOTICE 由 `npm ci` 保存在 `node_modules/`。
- 依赖包括 MIT、BSD、Apache、ISC，以及某些平台 sharp / libvips 原生包的 LGPL 等条款，不能统一改成专有许可。锁文件中第三方包的 `license` 字段不因根项目许可改变而被全局替换。
- `vendor/`、`node_modules/`、本地 PHP / Composer / 浏览器工具与缓存不进入 Git，也不进入插件 ZIP。当前不提供含完整依赖的离线开发包；若以后重新分发这些工具或二进制，必须按实际清单另行履行其通知、源码与其他义务。

## 5. 宿主依赖、既有授权与维护

SnellVless（原 SurgeVless）中的 Surge 模板字段和订阅信息布局改编自 Xboard 的 Surge 导出器。源提交及原始 MIT 许可保留在 [SnellVless 第三方声明](SnellVless/THIRD_PARTY_NOTICES.md)，并随该插件安装包提供。SnellManager 仅对站点已有的 [Xboard 管理端构建](https://github.com/cedar2025/xboard-admin-dist/tree/ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7) 做运行时兼容处理，不捆绑管理端构建、节点程序或任何客户端。

Xboard 与二维码等运行依赖由部署站点自身提供，其许可由相应项目独立决定。本仓库不是完整 Xboard 发行版；仅调用宿主接口也不是对任意部署组合的许可兼容性保证。

本次项目原创部分的专有许可从 LICENSE 列明的版本起适用，不追溯撤销此前合法提供的 MIT 或其他许可。新引入代码、素材、SDK 或依赖时，维护者须记录来源、版本、原始版权、许可证与修改情况；发现不明确的授权先核对，不以“版权归原作者”代替许可。
