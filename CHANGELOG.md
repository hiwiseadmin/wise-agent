# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.0.4] - 2026-12-26

### 安全修复
- 审批单匹配加入 `capability_name`，不同能力不再复用同一张审批单；审批决策改为条件更新，过期审批单决策不再触发未定义方法。
- 异步队列任务恢复发起人身份，用户任务保留权限与审批链，身份缺失时 fail-closed；定时任务显式标记系统身份。
- 后台 AI 路由补齐 action 级权限声明，统一控制器权限标识；核心控制器增加登录/权限 fail-closed 兜底，中间件链缺少 `RbacMiddleware` 时默认拒绝访问（新增 `menu_actions.allow_unauthenticated` 显式开关）。
- 后台「AI 设置」保存的 Provider 配置接入运行时读取并支持配置指纹缓存；保存与测试校验 Provider URL，加密密钥缺失返回可读错误。
- 工具护栏加固：`db_query` 拦截 UNION/多语句/锁定读并支持表白名单与行数硬上限；`http_request` 补齐 IPv4-mapped IPv6、重定向全链路校验、协议限制、IP 固定与响应截断；`file_write` 校验符号链接与目标 realpath；只读沙箱预演样本脱敏。
- 前端任务/审批页统一转义，修复存储型 XSS。

### 变更
- `db_query`、`http_request`、`FormDraftWriter` 在 HTTP 路径默认不 spawn 子进程（可配置显式开启）。
- `SseResponse` 不再清空宿主输出缓冲，支持注册协程流式写入器并保证异常时发送 error/done 终止帧。
- `AgentManager::dispatchAsync()` 序列化工具白名单；清理配置重复键并补齐 `bridge` / `db_query` 等默认段。

### 修复
- 修复异步流水线调用 `PipelineResult::getOutput()`、库存回退调用未定义方法、`RunDueTasks` 使用不存在的 `Cache::add()` 等运行期致命/失效缺陷。
- 会话删除同时清理 `ai_sessions`；`AiTaskScheduler::nextCronTime()` 支持步长分钟等常用 cron 表达式。
- `PluginSchemaDiscovery` 校验插件标识字符集；请求级状态注册到 `RequestStateRegistry`，`boot()` 幂等，插件安装/卸载重置内省内存缓存。

## [1.0.3] - 2026-12-01

### Fixed
- 命令内省缓存（`runtime/wise-agent/console_commands.json`）改用 `wise-support` 的 `RuntimeFile` 写入：原先 `@mkdir` + `@file_put_contents` 在文件被别的用户（典型 root）创建后会静默失败，导致缓存永不命中、每次网页对话都重新 spawn 内省子进程。

## [1.0.2] - 2026-11-25

### Added
- 新增两段式工具面（默认关闭）：只下发 `cmd_search` / `cmd_run`，降低工具 schema token 占用。
- 工具可注册但不下发；`wise:agent:chat` 新增 `--dry-run`、`--file`、`--interactive`。

### Changed
- AI 助手入口收敛到顶栏弹窗，移除右下角浮标；后台菜单改为挂靠已有目录。

### Fixed
- 修复历史会话/新建会话按钮一次点击触发两次的问题。

## [1.0.0] - 2024-01-01

- Initial release

[1.0.0]: https://github.com/hiwiseadmin/wise-agent/releases/tag/v1.0.0

[1.0.2]: https://github.com/hiwiseadmin/wise-agent/releases/tag/v1.0.2

[1.0.3]: https://github.com/hiwiseadmin/wise-agent/releases/tag/v1.0.3

[Unreleased]: https://github.com/hiwiseadmin/wise-agent/compare/v1.0.4...HEAD
[1.0.4]: https://github.com/hiwiseadmin/wise-agent/releases/tag/v1.0.4
