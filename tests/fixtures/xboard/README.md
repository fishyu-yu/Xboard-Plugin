# Xboard 接口测试快照

这些 MIT 许可文件用于在不启动 Xboard 数据库的情况下，测试真实的插件基类、钩子注册、拦截异常。来源为 [cedar2025/Xboard master](https://github.com/cedar2025/Xboard)，读取日期为 2026-10-25。

| 文件 | Git blob SHA |
| --- | --- |
| AbstractPlugin.php | 23da9a33d72fec698a9847f61a38cf129f0f827d |
| HookManager.php | 5b6e9af5e18c8abed1d5565bf9850f2843a7d4f3 |
| InterceptResponseException.php | 298d8d32a80beb4f2b8d539b762ff49d76f3f9b3 |
| ApiException.php | 374f35489d60041f4b99c8110b43165755d21951 |

`ApiException.php` 于 2026-11-13 从 `cedar2025/Xboard` 提交 `d826a3b32f73bde24acce2a3ab033c6538ce121d` 补充，用于实名认证订单拦截测试；其余三份快照同时核对，逻辑未变。

`tests/support/UserService.php` 和 `ServerService.php` 仅替代需要数据库的流量重置日期与权限内节点列表服务。测试不包含真实 Xboard 数据库、反向代理、管理后台上传和最终协议生成；上线前需用实际站点核对这些环节。
