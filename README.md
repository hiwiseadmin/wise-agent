# wise-agent

> 适用：WiseAdmin 1.0+ / PHP 8.1+ / ThinkPHP 8
> 状态：稳定
> 可独立使用：核心 Agent 库可独立使用（ThinkPHP 8 服务/命令层）；后台页面控制器继承 WiseAdmin 宿主 `app\admin\controller\BaseController`（WiseAdmin 专属适配层，其他框架不能直接复用）；`/admin/ai` 接口控制器为自包含 JSON/SSE 控制器
> 直接依赖：`topthink/framework`、`topthink/think-orm`、`topthink/think-queue`、`wiseadmin/wise-support`
> 可选依赖：`wiseadmin/wise-auth`、`wiseadmin/wise-operation-log`、`wiseadmin/wise-notification`、`wiseadmin/wise-webhook`、`wiseadmin/wise-form-schema`、`wiseadmin/wise-mcp`、`wiseadmin/wise-workflow`、`topthink/think-migration`
> 生态入口：[WiseAdmin 框架](https://www.wiseadmin.top/) · [文档](https://docs.wiseadmin.top/) · Demo：`composer create-project wiseadmin/framework`

WiseAdmin AI Agent —— 基于大语言模型的智能代理系统，支持 OpenAI / DeepSeek / 自定义 Provider 接入、对话记忆、工具调用、技能编排、流水线、自治计划、能力审批、业务闭环、任务/账单/会话/执行日志观测与 AI 插件桥接。

---

## 特性

- **多模型接入**：内置 `OpenAiClient` / `DeepSeekClient`，通过 `AiClientFactory` 统一创建；后台「AI 设置」写入 `ai_config` 表的配置会优先于配置文件生效。
- **Agent 循环**：`AgentManager` + `BaseAgent`（默认 `SimpleAgent`），支持步数/耗时/工具执行次数上限、流式输出（SSE）、异步队列派发与配额守门。
- **工具系统**：`ToolRegistry` 统一管理内置工具、插件工具、Schema 自动生成工具与业务动作工具；`ToolInterface` 标准化 Schema、权限、访问类型与风险等级。
- **安全与审批**：`CapabilityAuthorizer`（事件策略 + wise-auth RBAC）与 `ApprovalManager`（确认/审批单、原子消费、冷却期、会签）解耦；审批单按「申请人 + 能力类型 + 能力名 + 权限」匹配，不同能力不会复用同一张审批单。
- **技能与流水线**：`SkillManager` / `SkillRegistry`（PHP 类 / SKILL.md）、`PipelineEngine` / `PipelineRegistry`（声明式多步骤编排、变量映射、重试）。
- **自治计划**：`PlanPlanner` / `PlanExecutor` / `plan_run` / `plan_status` / `plan_resume`，写步骤继承既有工具权限与审批链。
- **业务闭环**：`ClosureEventFactory` / `ClosureDispatcher` / 连接器（审计、站内通知、Webhook）与重试/补投命令。
- **扩展能力面**：菜单动作工具、表单 Schema 工具、自然语言列表查询、框架命令工具；默认关闭，统一复用人工同款中间件权限链（缺认证护栏时 fail-closed）。
- **可观测治理**：任务中心、用量仪表盘、会话管理、执行日志、工具健康检查与自动降级。
- **后台管理界面**：`/admin/ai_chat/*`、`/admin/ai_config/*`、`/admin/ai_approval/*`、`/admin/ai/billing/*`、`/admin/ai_task/*`、`/admin/ai_session/*`、`/admin/ai_execution_log/*`。
- **常驻运行时支持**：请求级状态通过 `RequestStateRegistry` 重置（`WiseAgentStateResetter`）；SSE 支持注册协程流式写入器。

---

## 安装

```bash
composer require wiseadmin/wise-agent
php think migrate:run
php think wise:agent:discover
php think menu:sync
php think wise:agent:permissions
```

- 配置文件：`vendor/wiseadmin/wise-agent/config/wise-agent.php`（可通过 `php think vendor:publish` 发布到宿主 `config/wise-agent.php` 覆盖）。
- 静态资源发布路径：`public/statics/plugins/wise-agent`。
- 环境变量（安装时由 `envSeeds()` 生成/提示）：

| 键 | 类型 | 说明 |
|---|---|---|
| `AI_ENCRYPT_KEY` | secret（自动随机生成） | 加密后台保存的 Provider API Key（`ai_config` 表） |
| `OPENAI_API_KEY` | external | OpenAI API Key（可选，也可在后台保存） |
| `DEEPSEEK_API_KEY` | external | DeepSeek API Key（可选，也可在后台保存） |

### 可选依赖

| 包 | 用途 |
|---|---|
| `wiseadmin/wise-auth` | RBAC 权限判定、路由权限匹配、后台鉴权（后台权限与扩展能力面必需） |
| `wiseadmin/wise-operation-log` | AI 动作审计与操作日志 |
| `wiseadmin/wise-notification` | 审批通知与结果回执 |
| `wiseadmin/wise-webhook` | 闭环事件 Webhook 投递 |
| `wiseadmin/wise-form-schema` | 表单 Schema 工具 |
| `wiseadmin/wise-mcp` | MCP 能力聚合与外部工具导入 |
| `ext-redis` | Redis 记忆存储 / 配额计数 |

---

## 快速开始

```php
use wise\agent\agent\SimpleAgent;

$agent = new SimpleAgent();
$answer = $agent->run('总结当前系统的 AI 能力');
echo $answer;

// 通过全局助手
$answer = wise_agent()->chat('你好');
$answer = wise_agent_chat('你好', 'deepseek');
```

后台对话接口：`POST /admin/ai/chat/stream`（SSE，事件 `token` / `tool_call` / `tool_result` / `usage` / `error` / `done`）。

---

## 核心概念

| 概念 | 类 / 位置 | 说明 |
|---|---|---|
| Agent | `agent/AgentManager`、`agent/BaseAgent`、`agent/SimpleAgent` | Run Loop、工具调用、记忆注入、流式输出 |
| 工具 | `tool/ToolRegistry`、`tool/BaseTool`、`contract/ToolInterface` | 工具注册、Schema、权限与风险元数据 |
| 技能 | `skill/SkillManager`、`skill/SkillRegistry` | PHP 类或 `SKILL.md` 声明式技能 |
| 流水线 | `pipeline/PipelineEngine`、`pipeline/PipelineRegistry` | 多步骤编排与异步执行 |
| 计划 | `plan/PlanPlanner`、`plan/PlanExecutor` | 目标拆解为受校验步骤，写操作走既有审批 |
| 审批 | `security/ApprovalManager`、`security/ApprovalPolicy` | 审批单生命周期、会签、冷却期、原子消费 |
| 权限 | `security/CapabilityAuthorizer`、`security/AccessResolver` | 事件策略 + wise-auth RBAC |
| 闭环 | `closure/ClosureDispatcher` | 审批/执行事件 → 通知/Webhook/审计 |
| 能力发现 | `bridge/PluginAiDiscovery`、`schema/PluginSchemaDiscovery` | 插件能力与 Schema 自动发现 |
| 观测 | `execution/ExecutionTracker`、`task/TaskQueryService` | 任务追踪、查询与统计 |

---

## 配置参考

完整逐键说明与默认值见 `vendor/wiseadmin/wise-agent/config/wise-agent.php`。主要配置段：

### 基础与 Provider

| 键 | 默认值 | 说明 |
|---|---|---|
| `default` | `deepseek` | 默认 Provider |
| `version` | `1.9.1` | 前端入口资源版本号 |
| `providers.openai` | `OpenAiClient` | `api_key` / `base_url` / `model` / `timeout` / `max_retry` |
| `providers.deepseek` | `DeepSeekClient` | 同上 |
| `circuit` | 见配置 | 熔断配置 |
| `bridge.cache_driver` | `file` | Provider 元数据缓存驱动（`file` / `redis`） |
| `bridge.cache_redis_key` | `wise:agent:provider_cache` | Redis 缓存键 |
| `bridge.cache_ttl` | `3600` | 缓存 TTL（秒） |

### Agent / 记忆 / 工具 / 技能

| 键 | 默认值 | 说明 |
|---|---|---|
| `agent.max_steps` | `10` | 单次运行最大步数 |
| `agent.max_tokens_per_step` | `4096` | 单步 token 上限 |
| `agent.temperature` | `0.7` | 采样温度 |
| `agent.default_type` | `simple` | 默认 Agent 类型 |
| `agent.system_prompt` | 内置提示词 | 系统提示词 |
| `agent.enable_memory` | `true` | 是否启用记忆 |
| `agent.session_ttl` | `86400` | 会话保留秒数 |
| `memory.default` | `database` | 记忆存储驱动 |
| `memory.stores` | `database` / `redis` | 存储类与参数 |
| `tools.*` | 见配置 | 内置工具开关（`file_read` / `file_write` / `db_query` / `http_request` 默认关闭，`orchestrate_step` 默认开启） |
| `skills.enabled` | `true` | Skill 系统总开关 |
| `skills.dir` | `''` | 额外 SKILL.md 目录 |
| `skills.builtin` | 内置技能映射 | PHP 类技能 |
| `skills.defaults` | `temperature=0.7, max_tokens=4096, max_steps=5, enable_memory=false` | 技能默认执行参数 |

### 上下文 / 流水线 / 调度 / 反馈

| 键 | 默认值 | 说明 |
|---|---|---|
| `context.enabled` | `true` | 上下文注入开关 |
| `context.builtin` | System / User Provider | 内置上下文提供者 |
| `pipeline.enabled` | `true` | 流水线总开关 |
| `pipeline.default_retries` | `0` | 步骤未声明重试时的默认重试次数 |
| `pipeline.definitions` | `[]` | 声明式流水线定义 |
| `schedule.enabled` | `true` | 定时调度总开关 |
| `schedule.tasks` | `[]` | 预定义定时任务 |
| `feedback.enabled` | `false` | 反馈收集开关 |
| `feedback.health` | `window_calls=50, fail_threshold=3, low_score=3.5, failure_rate_threshold=0.5` | 工具健康与降级阈值 |
| `feedback.few_shot` | `enabled=false, max_shots=5` | few-shot 注入 |

### 安全 / 审批 / 权限

| 键 | 默认值 | 说明 |
|---|---|---|
| `security.max_tool_executions_per_step` | `5` | 单步工具调用上限 |
| `security.max_tool_execution_time` | `30` | 单工具执行超时（秒） |
| `security.max_agent_duration` | `300` | Agent 总时长上限（秒） |
| `security.tool_permission_check` | `true` | 工具权限校验总开关 |
| `security.skill_permission_check` | `true` | 技能权限校验总开关 |
| `security.trust_console_context` | `true` | CLI/系统定时任务显式系统身份放行；队列用户任务需随载荷恢复身份 |
| `security.allow_private_provider_url` | `false` | 后台保存/测试 Provider 地址是否允许内网地址 |
| `security.tool_authorize.allow` / `deny` | `[]` | 声明式授权策略 |
| `security.tool_authorize.allow_anonymous` | `false` | 是否允许匿名授权 |
| `security.tool_permissions.*` | 见配置 | 权限树生成选项与声明式补充 |
| `security.approval.enabled` | `true` | 审批总开关 |
| `security.approval.default` | `none` | 兜底模式：`none` / `confirm` / `workflow` |
| `security.approval.rules.risk` | `high => confirm` | 按风险等级规则 |
| `security.approval.rules.access` | `admin => confirm` | 按访问类型规则 |
| `security.approval.rules.capabilities` | `[]` | 按能力标识例外 |
| `security.approval.request.ttl` | `900` | 审批单有效期（秒，0=永不过期） |
| `security.approval.request.max_uses` | `1` | 单张审批单可用次数 |
| `security.approval.request.scope` | `capability` | 匹配范围：`capability` / `arguments` |
| `security.approval.request.reject_cooldown` | `300` | 驳回冷静期（秒） |
| `security.approval.notify_user_ids` | `[]` | 审批通知接收人 |
| `security.approval.workflow.enabled` | `true` | wise-workflow 桥接开关 |
| `security.approval.workflow.approvers` | `[]` | 会签审批人 |
| `security.approval.workflow.policy` | `any` | 会签策略：`any` / `all` |

### 扩展能力面与工具约束

| 键 | 默认值 | 说明 |
|---|---|---|
| `menu_actions.enabled` | `false` | 菜单动作工具总开关 |
| `menu_actions.allow_unauthenticated` | `false` | 中间件链缺少 RbacMiddleware 时是否放行（默认 fail-closed） |
| `menu_actions.require_ai_permission` | `false` | 是否叠加 `menu.action.*` 权限 |
| `menu_actions.read_only` | `true` | 写动作降级为只读预演 |
| `menu_actions.preview_rows` | `5` | 预演抽样条数 |
| `menu_actions.excluded_fields` / `excluded_suffixes` | 敏感字段清单 | 字段目录与预演样本脱敏规则 |
| `list_query.enabled` | `false` | 自然语言列表查询总开关 |
| `list_query.owner_scope` | `enabled=false, field=admin_id` | 行级隔离（默认与人工一致） |
| `form_schema.enabled` | `false` | 表单 Schema 工具总开关 |
| `form_schema.allow_http_lint` | `false` | HTTP 路径是否同步执行 `php -l` |
| `console.enabled` | `false` | 框架命令工具总开关 |
| `console.allow_http_introspect` | `false` | HTTP 路径是否同步子进程内省命令 |
| `plan.enabled` | `false` | 自治计划工具开关 |
| `plan.require_user_context_for_writes` | `true` | 含写步骤的计划必须有登录用户上下文 |
| `db_query.allowed_tables` | `[]` | 数据库查询表白名单（空=允许全部表，建议仅限可信角色） |
| `db_query.max_rows` | `500` | 单次查询返回行数硬上限（最大 1000） |

### 观测 / 治理 / 其它

| 键 | 默认值 | 说明 |
|---|---|---|
| `log.enabled` | `true` | 日志开关 |
| `log.channel` | `ai` | 日志通道 |
| `queue.connection` | `database` | 队列连接 |
| `queue.job` | `AiAgentJob` | 异步 Agent Job 类 |
| `queue.pipeline_job` | `PipelineJob` | 异步流水线 Job 类 |
| `tasks.enabled` | `false` | 任务中心开关（控制路由、页面与菜单） |
| `tasks.stale_seconds` | 见配置 | 任务心跳过期阈值 |
| `billing.enabled` | `false` | 成本估算开关 |
| `billing.pricing` | 见配置 | 定价表 |
| `billing.rollup.retain_days` | `730` | 日汇总保留天数 |
| `billing.quota` | 见配置 | 配额守门（用户/模型/角色/插件维度） |
| `sandbox.enabled` | `false` | 只读沙箱开关 |
| `sandbox.mode` | `new_only` | `off` / `new_only` / `all_writes` |
| `gray.enabled` | `false` | 灰度放量开关 |
| `gray.rules` | `[]` | 灰度规则 |
| `knowledge.enabled` | `false` | 知识检索开关 |
| `widget.enabled` | `false` | 前端挂件注入开关 |
| `prompts` | `[]` | Prompt 模板覆盖 |
| `mcp.import_external` | `false` | 是否导入 `wise-mcp.clients` 外部工具 |
| `web.enable` | `true` | 路由总开关 |
| `web.prefix` | `admin/ai` | 默认路由前缀 |
| `web.groups.*` | 见配置 | 分组前缀与中间件 |

---

## 公共 API

### AgentManager

| 方法 | 说明 |
|---|---|
| `register(string $type, string $agentClass)` | 注册 Agent 类型 |
| `create(?string $type = null, array $options = [])` | 创建 Agent 实例 |
| `chat(string $message, ?string $provider = null, array $options = [])` | 单轮快速对话 |
| `run(AgentInterface $agent, string $task, array $context = [])` | 同步 Run Loop |
| `resume(AgentInterface $agent, string $task)` | 恢复中断任务 |
| `runStream(BaseAgent $agent, string $message, array $options = [])` | 流式运行（Generator） |
| `preview(AgentInterface $agent, string $task, array $context = [])` | 预演请求（不调用模型） |
| `dispatchAsync(AgentInterface $agent, string $task, array $options = [])` | 入队异步执行（返回 tracking_id） |
| `getUserContext()` | 获取用户上下文 |

### BaseAgent / SimpleAgent

`getSessionId` / `getType` / `getProviderName` / `setProviderName` / `getSystemPrompt` / `setSystemPrompt` / `getTools` / `setToolRegistry` / `addTool` / `getToolNames` / `withTools` / `withMemory` / `getClient` / `setClient` / `getConversation` / `setConversation` / `run` / `dispatchAsync`。

### 全局助手（`src/helper.php`）

`wise_agent()`、`wise_agent_chat()`、`wise_agent_tool()`、`wise_agent_memory()`、`wise_agent_recall()`、`wise_agent_session()`、`wise_agent_skill()`、`wise_agent_skill_execute()`、`wise_agent_skills()`、`wise_agent_pipeline()`、`wise_agent_pipeline_run()`、`wise_agent_feedback()`、`wise_agent_schedule()`、`wise_agent_schema_discover()`、`wise_agent_schema_discover_all()`、`wise_agent_schema_get()`、`wise_agent_schema_dump()`、`wise_agent_frontend_entry()`。

---

## 事件

`AgentStart`、`AgentConfigure`、`AgentStep`、`AgentComplete`、`AgentError`、`AiRequest`、`AiResponse`、`ToolExecute`（BEFORE/AFTER）、`ToolAuthorize`、`SkillAuthorize`、`CapabilityAuthorize`、`ApprovalRequested`、`ApprovalDecided`，以及 `PluginInstall` / `PluginUninstall` 生命周期事件。

监听器：
- `AiLogger`：生命周期日志；
- `ToolSecurityCheck`：权限 + 审批闸门；
- `SandboxGuard`：只读沙箱 / 灰度；
- `CapabilityAuthorizePolicy`：声明式 allow/deny；
- `ClosureListener`：业务闭环事件派发。

---

## Web 路由

前缀 `admin/ai`（后台页面及独立分组见下），由 `RouteRegistrar` 注册。`wise-agent` 包级权限 provider 会声明全部 action 级路由权限（`type=route`，`php think wise:agent:permissions` 同步）。

| 方法 | 路径 | 控制器@动作 | 路由权限标识 |
|---|---|---|---|
| GET | `/admin/ai/config` | `AiController@config` | `admin.ai.config` |
| POST | `/admin/ai/config/save` | `AiController@saveConfig` | `admin.ai.config.save` |
| POST | `/admin/ai/config/test` | `AiController@testConnection` | `admin.ai.config.test` |
| GET | `/admin/ai/providers` | `AiController@getProviders` | `admin.ai.providers` |
| GET | `/admin/ai/models` | `AiController@getModels` | `admin.ai.models` |
| GET | `/admin/ai/sessions` | `AiController@sessions` | 登录即可（属主校验） |
| GET | `/admin/ai/session/detail` | `AiController@sessionDetail` | 登录即可（属主校验） |
| POST | `/admin/ai/session/create` | `AiController@createSession` | 登录即可 |
| POST | `/admin/ai/session/rename` | `AiController@renameSession` | 登录即可（属主校验） |
| POST | `/admin/ai/session/delete` | `AiController@deleteSession` | 属主校验，或具备 `admin.ai.session.delete` 的管理员 |
| POST | `/admin/ai/session/clear` | `AiController@clearSession` | 登录即可（属主校验） |
| POST | `/admin/ai/chat/stream` | `AiController@chatStream` | 登录即可 |
| POST | `/admin/ai/chat/stop` | `AiController@stopChat` | 登录即可（属主校验） |
| POST | `/admin/ai/chat/resume` | `AiController@resumeChat` | 登录即可（属主校验） |
| GET | `/admin/ai/task/status` | `AiController@taskStatus` | 登录即可（属主校验） |
| GET | `/admin/ai/session/interrupted-status` | `AiController@interruptedStatus` | 登录即可（属主校验） |
| GET | `/admin/ai/task/list` | `TaskController@getList` | `admin.ai.task.list` |
| GET | `/admin/ai/task/get` | `TaskController@get` | `admin.ai.task.get` |
| GET | `/admin/ai/task/stat` | `TaskController@stat` | `admin.ai.task.stat` |
| GET | `/admin/ai/billing/summary` | `BillingController@summary` | `admin.ai.billing.summary` |
| GET | `/admin/ai/billing/index` | `AiBillingController@index` | `admin.ai.billing.index` |
| GET | `/admin/ai/session/list` | `SessionController@getList` | `admin.ai.session.list` |
| GET | `/admin/ai/session/get` | `SessionController@get` | `admin.ai.session.get` |
| GET | `/admin/ai/execution-log/list` | `ExecutionLogController@getList` | `admin.ai.execution-log.list` |
| GET | `/admin/ai/execution-log/get` | `ExecutionLogController@get` | `admin.ai.execution-log.get` |
| GET | `/admin/ai/execution-log/stat` | `ExecutionLogController@stat` | `admin.ai.execution-log.stat` |
| GET | `/admin/ai/widget/config` | `WidgetController@config` | 登录即可 |
| GET | `/admin/ai/approval/pending` | `ApprovalController@pending` | 登录即可（控制器内审批权判定） |
| POST | `/admin/ai/approval/decide` | `ApprovalController@decide` | 登录即可（控制器内审批权判定） |
| GET | `/admin/ai/tools` | `AiController@getTools` | `admin.ai.tools` |
| GET | `/admin/ai/workflow-nodes` | `AiController@getWorkflowNodes` | `admin.ai.workflow-nodes` |
| GET | `/admin/ai/adapters` | `AiController@getAdapters` | `admin.ai.adapters` |
| POST | `/admin/ai/tool/call` | `AiController@callTool` | `admin.ai.tool.call` |
| GET | `/admin/ai_approval/index` | `AiApprovalController@index` | `admin.ai_approval.index` |
| GET | `/admin/ai_approval/getList` | `AiApprovalController@getList` | `admin.ai_approval.getlist` |
| GET | `/admin/ai_approval/preview` | `AiApprovalController@preview` | `admin.ai_approval.preview` |
| GET | `/admin/ai_approval/stat` | `AiApprovalController@stat` | `admin.ai_approval.stat` |
| POST | `/admin/ai_approval/approve` | `AiApprovalController@approve` | `admin.ai_approval.approve` |
| POST | `/admin/ai_approval/reject` | `AiApprovalController@reject` | `admin.ai_approval.reject` |
| POST | `/admin/ai_approval/cancel` | `AiApprovalController@cancel` | `admin.ai_approval.cancel` |
| POST | `/admin/ai_approval/expire` | `AiApprovalController@expire` | `admin.ai_approval.expire` |
| GET | `/admin/ai_task/index` | `AiTaskController@index` | `admin.ai_task.index` |
| GET | `/admin/ai_task/detail` | `AiTaskController@detail` | `admin.ai_task.detail` |
| GET | `/admin/ai_chat/index` | `AiChatController@index` | `admin.ai_chat.index` |
| GET | `/admin/ai_config/index` | `AiConfigController@index` | `admin.ai_config.index` |
| GET | `/admin/ai_session/index` | `AiSessionController@index` | `admin.ai_session.index` |
| GET | `/admin/ai_session/detail` | `AiSessionController@detail` | `admin.ai_session.detail` |
| GET | `/admin/ai_execution_log/index` | `AiExecutionLogController@index` | `admin.ai_execution_log.index` |
| GET | `/admin/ai_execution_log/detail` | `AiExecutionLogController@detail` | `admin.ai_execution_log.detail` |

后台页面控制器（审批中心、任务中心、AI 对话/设置/会话/执行日志页，位于 `src/controller/`）继承 WiseAdmin 宿主 `app\admin\controller\BaseController`（WiseAdmin 适配层，其他框架不能直接复用）；`/admin/ai` 下的 JSON/SSE 接口控制器位于 `src/controller/api/`（命名空间 `wise\agent\controller\api`），为自包含实现（不继承 HTML 页面基类，使用 `JsonResponse` + 控制器内 fail-closed 权限校验）；请求路由 URL/前缀/中间件保持不变，脱离宿主时仅不注册页面路由。

---

## 控制台命令

| 命令 | 说明 |
|---|---|
| `ai:capabilities` | 列出系统可用的 AI 能力目录 |
| `wise:agent:chat` | 命令行对话（`--real` / `--memory` / `--tools` / `--file` / `--raw` / `--interactive` / `--dry-run`） |
| `wise:agent:discover` | 重建插件能力缓存（`--force` / `--schema-only` / `--dump` / `--dump-md` / `--bootstrap` / `--materialize`） |
| `wise:agent:permissions` | 同步 AI 能力 + 后台路由权限到 `auth_permissions` |
| `wise:agent:console-dump` | 导出 `php think` 命令元数据为 JSON（供 `console` 工具缓存预热） |
| `wise:agent:approvals` | 审批单列表/批准/驳回/撤回/清理过期 |
| `wise:agent:plan-materialize` | 将计划物化为流水线节点配置 |
| `wise:agent:closure` | 闭环事件查询/补投/清理（`list` / `retry` / `prune`） |
| `wise:agent:run-due-tasks` | 执行到期定时 AI 任务（flock 单机锁） |
| `wise:agent:usage-rollup` | 按日汇总 `ai_agent_logs` 到 `ai_usage_daily` |
| `wise:agent:scan-timeouts` | 扫描/回收超时或心跳过期的任务 |
| `wise:agent:fake-demo` | 使用 FakeClient 演示流程（不访问真实模型） |
| `wise:agent:mcp` | MCP stdio 传输服务（存在 wise-mcp 时自动委托） |

---

## 数据库迁移与表

本包提供 16 个迁移（迁移文件位于 `vendor/wiseadmin/wise-agent/database/migrations`）：

| 迁移 | 表 |
|---|---|
| `20251002090100_create_ai_sessions_table.php` | `ai_sessions` |
| `20251002090200_create_ai_messages_table.php` | `ai_messages` |
| `20251002090300_create_ai_memories_table.php` | `ai_memories` |
| `20251002090400_create_ai_tools_table.php` | `ai_tools` |
| `20251002090500_create_ai_agent_logs_table.php` | `ai_agent_logs`（含工具级审计列） |
| `20251002090600_create_ai_config_table.php` | `ai_config` |
| `20251002090700_create_ai_skills_table.php` | `ai_skills` |
| `20251002090800_create_ai_pipeline_runs_table.php` | `ai_pipeline_runs` |
| `20251002090900_create_ai_feedback_table.php` | `ai_feedback` |
| `20251002091000_create_ai_tasks_table.php` | `ai_tasks` |
| `20251002091200_create_ai_approvals_table.php` | `ai_approvals` |
| `20261016090100_create_ai_plan_runs_table.php` | `ai_plan_runs` |
| `20261016090200_create_ai_plan_steps_table.php` | `ai_plan_steps` |
| `20261016090300_create_ai_closure_events_table.php` | `ai_closure_events` |
| `20261016090400_create_ai_closure_deliveries_table.php` | `ai_closure_deliveries` |
| `20261017090100_create_ai_usage_daily_table.php` | `ai_usage_daily` |

> 命名口径：全部迁移统一为 14 位完整时间戳（`YYYYMMDDHHMMSS_snake.php`），且均为 `create_` 建表迁移；后续新增迁移使用 `migrate:create` 生成。

表结构以迁移文件为准；主要字段约定：
- `ai_sessions`：`session_id, user_type, user_id, agent_type, title, status, message_count, total_tokens, metadata, create_time, update_time`；
- `ai_messages`：会话消息（含 `session_id, role, content, tool_name, usage, create_time`）；
- `ai_approvals`：审批单（`ident, capability_kind, capability_name, permission, access, risk, mode, rule, arguments, arguments_hash, requester_id, requester_type, status, uses_total, uses_left, expire_time, workflow_subject` 等）；
- `ai_agent_logs`：任务与工具调用轨迹（`tracking_id, job_type, tool_name, capability, entry_source, status, error, duration, user_type, user_id, approval_id, arguments_digest` 等）；
- `ai_config`：后台 Provider 配置（`provider, api_key（加密）, api_base, model, max_tokens, temperature, is_active`）；
- 其余表详见对应迁移文件。

---

## 与其他 wise-* 包协作

- **wise-auth**：RBAC 路由权限判定与后台鉴权；`ToolPermissionRegistrar` 通过 `PERMISSION_SYNC_PROVIDER` 扩展点同步 AI 能力与后台路由权限。
- **wise-support**：上下文、日志、Runtime、HTTP、配置检查与 `RequestStateRegistry`。
- **wise-operation-log / wise-login**：菜单动作/表单/查询复用人工同款中间件链（`MenuActionPipeline`）；链缺少 `RbacMiddleware` 时默认 fail-closed。
- **wise-notification / wise-webhook**：审批通知与闭环投递（缺失时静默降级）。
- **wise-workflow**：审批单可建立会签实例（可选）。
- **wise-mcp**：工具聚合与外部工具导入（`mcp.import_external`）。
- **插件**：通过 `manifest.json` 的 `ai_providers` / `ai_actions` / `ai_triggers` / `ai_schema` 声明能力，`php think wise:agent:discover` 发现。

---

## 安全说明

- **后台权限**：全部后台 API 在路由层声明 `type=route` 权限；`AiController`、`SessionController`、`ExecutionLogController`、`BillingController`、`TaskController`、`ApprovalController` 在控制器层再次 fail-closed 校验。
- **审批隔离**：审批单匹配维度为「申请人 + 能力类型 + 能力名 + 权限（+ 可选参数指纹）」；批准 A 能力不能放行 B 能力。
- **队列身份**：异步任务载荷携带 `user_id/user_type/system`，worker 通过 `UserContextScope` 恢复身份；用户任务的权限与审批链与 HTTP 一致，身份缺失时 fail-closed；定时任务显式标记系统身份。
- **SSE**：`SseResponse` 不再清空宿主输出缓冲；常驻运行时可通过 `SseResponse::setWriter()`、协程上下文 `sse_writer` 或容器绑定 `wise-agent.sse_writer` 注入流式写入器。
- **出网与工具**：`HttpRequestTool` 仅允许 http/https，拒绝私网/回环/IPv4-mapped IPv6，重定向逐跳校验并固定解析 IP；`DbQuery` 拦截 UNION/多语句/危险函数并支持表白名单与行数硬上限；`FileWriteTool` 校验目标文件与符号链接；后台 Provider 地址默认禁止内网（`security.allow_private_provider_url`）。
- **预览脱敏**：只读沙箱预演样本剔除敏感字段并截断长文本。
- **RedisMemory 限制**：`getAll()` 抛异常、`forget(null)` 仅记录警告并依赖 TTL；需要完整枚举/清空请使用 `DatabaseMemory`。
- **DB 配置加密**：后台保存 API Key 需配置 `AI_ENCRYPT_KEY`；缺失时保存返回可读错误，运行时优雅回退到配置文件。

---

## 目录结构（安装期视图）

```
vendor/wiseadmin/wise-agent/
├── config/wise-agent.php
├── database/migrations/          # 17 个迁移
├── public/statics/plugins/wise-agent/css|js
├── skills/                       # 内置 SKILL.md
├── src/
│   ├── AgentServiceProvider.php
│   ├── RouteRegistrar.php
│   ├── helper.php
│   ├── action/ agent/ attribute/ bridge/ capability/ checker/ client/ closure/
│   ├── command/ config/ console/ context/ contract/ cost/ dto/
│   ├── controller/               # 后台页面控制器（继承 app\admin\controller\BaseController）
│   ├── controller/api/           # /admin/ai JSON/SSE 接口控制器（自包含）
│   ├── event/ exception/ execution/ feedback/ form/ framework/ http/ job/
│   ├── listener/ mcp/ memory/ menu/ model/ pipeline/ plan/ prompt/ query/
│   ├── schedule/ schema/ security/ skill/ support/ task/ tool/ trigger/
│   ├── RequestState/ widget/ workflow/
├── view/                         # 包内后台视图
├── README.md
├── CHANGELOG.md
└── LICENSE
```

---

## 依赖关系

| 依赖 | 约束 | 是否必需 | 说明 |
|---|---|---|---|
| `php` | `>=8.1` | 必需 | |
| `topthink/framework` | `^8.0` | 必需 | ThinkPHP 8 |
| `topthink/think-orm` | `^3.0` | 必需 | ORM |
| `topthink/think-queue` | `^3.0` | 必需 | 队列 |
| `wiseadmin/wise-support` | `1.0.*` | 必需 | 公共基座 |
| `ext-curl` / `ext-json` / `ext-openssl` | `*` | 必需 | HTTP / JSON / 配置加密 |
| `wiseadmin/wise-auth` | `1.0.*` | 建议 | 后台权限与路由权限 |
| `wiseadmin/wise-operation-log` | `1.0.*` | 建议 | 审计/操作日志 |
| `wiseadmin/wise-notification` | `1.0.*` | 可选 | 审批通知 |
| `wiseadmin/wise-webhook` | `1.0.*` | 可选 | 闭环 Webhook |
| `wiseadmin/wise-form-schema` | `1.0.*` | 可选 | 表单 Schema 工具 |
| `wiseadmin/wise-mcp` | `1.0.*` | 可选 | MCP 集成 |
| `wiseadmin/wise-workflow` | `1.0.*` | 可选 | AI 审批单复用工作流引擎（class_exists 守卫） |
| `topthink/think-migration` | `^3.0` | 可选 | 执行包内 database/migrations 迁移 |
| `ext-redis` | `*` | 可选 | Redis 记忆/配额 |

---

## 许可证

Apache-2.0，详见 `LICENSE`。
