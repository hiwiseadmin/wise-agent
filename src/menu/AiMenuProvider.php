<?php
declare(strict_types=1);

namespace wise\agent\menu;

use wise\support\contracts\MenuItemProvider;
use wise\support\menu\MenuMount;

/**
 * wise-agent 后台菜单声明（ExtPoints::MENU_ITEM）—— 启动台形态
 *
 * 统一承载本包全部后台入口（合并原 AiApprovalMenuProvider / TaskMenuProvider /
 * AiPortalMenuProvider 三个声明）：
 *
 *   AI 助手(入口, 启动台, 可钉选)
 *     ├── 对话与设置(1000) → AI 对话 / AI 设置
 *     ├── 能力审批(1010)   → AI 能力审批
 *     └── 观测治理(1020)   → 用量仪表盘 / AI 任务中心(tasks.enabled 门控)
 *
 * 菜单不硬编码 INSERT，由宿主 app\admin\service\MenuItemSync 扫描扩展点幂等落地
 * （含菜单派生权限联动）。升级时改这里再执行 `php think menu:sync` 即可。
 *
 * 形态约定（与框架菜单提供者契约一致）：
 *   - 入口容器 `mount = MenuMount::LAUNCHER`：整包在「应用启动台」只出**一条**，可钉选；
 *   - 业务分组 `anchor = 'launcher'` 挂到入口下，彼此同级（层级 ≤ 3）。
 *
 * 派生的权限标识（path → lower(str_replace('/', '.', snake(path)))）：
 *   admin.ai_chat.* / admin.ai_config.* / admin.ai.billing.* /
 *   admin.ai_approval.* / admin.ai_task.* / admin.ai_session.* / admin.ai_execution_log.*
 *   以及对话/配置页共享的 API 权限：admin.ai.providers / admin.ai.models /
 *   admin.ai.tools / admin.ai.workflow-nodes / admin.ai.adapters / admin.ai.config.* 等
 */
class AiMenuProvider implements MenuItemProvider
{
    public function ident(): string
    {
        return 'wise-agent';
    }

    public function containers(): array
    {
        return [
            [
                'key'   => 'entry',
                'name'  => 'AI 助手',
                'icon'  => 'bi bi-robot',
                'sort'  => 1000,
                'mount' => MenuMount::LAUNCHER,
            ],

            [
                'key'    => 'chat',
                'name'   => '对话与设置',
                'icon'   => 'bi bi-chat-dots',
                'anchor' => 'launcher',
                'sort'   => 1000,
            ],
            [
                'key'    => 'approval',
                'name'   => '能力审批',
                'icon'   => 'bi bi-shield-check',
                'anchor' => 'launcher',
                'sort'   => 1010,
            ],
            [
                'key'    => 'insight',
                'name'   => '观测治理',
                'icon'   => 'bi bi-graph-up',
                'anchor' => 'launcher',
                'sort'   => 1020,
            ],
        ];
    }

    public function items(): array
    {
        $items = [
            [
                'container'   => 'chat',
                'name'        => 'AI 对话',
                'icon'        => 'bi bi-chat-dots',
                'path'        => '/admin/ai_chat/index',
                'sort'        => 10,
                'type'        => 'menu',
                'status'      => 1,
                'description' => 'AI 助手三栏聊天界面',
                'child'       => [
                    ['name' => '我的会话列表', 'path' => '/admin/ai/sessions', 'type' => 'button'],
                    ['name' => '会话消息详情', 'path' => '/admin/ai/session/detail', 'type' => 'button'],
                    ['name' => '创建会话', 'path' => '/admin/ai/session/create', 'type' => 'button'],
                    ['name' => '重命名会话', 'path' => '/admin/ai/session/rename', 'type' => 'button'],
                    ['name' => '清空会话', 'path' => '/admin/ai/session/clear', 'type' => 'button'],
                    ['name' => '会话中断状态', 'path' => '/admin/ai/session/interrupted-status', 'type' => 'button'],
                    ['name' => '流式对话', 'path' => '/admin/ai/chat/stream', 'type' => 'button'],
                    ['name' => '停止对话', 'path' => '/admin/ai/chat/stop', 'type' => 'button'],
                    ['name' => '恢复对话', 'path' => '/admin/ai/chat/resume', 'type' => 'button'],
                    ['name' => '异步任务状态', 'path' => '/admin/ai/task/status', 'type' => 'button'],
                    ['name' => '我的审批单', 'path' => '/admin/ai/approval/pending', 'type' => 'button'],
                    ['name' => '处理审批单', 'path' => '/admin/ai/approval/decide', 'type' => 'button'],
                    ['name' => '挂件配置', 'path' => '/admin/ai/widget/config', 'type' => 'button'],
                ],
            ],
            [
                'container'   => 'chat',
                'name'        => 'AI 设置',
                'icon'        => 'bi bi-sliders',
                'path'        => '/admin/ai_config/index',
                'sort'        => 20,
                'type'        => 'menu',
                'status'      => 1,
                'description' => 'AI 模型提供商配置',
                'child'       => [
                    ['name' => '读取 AI 配置', 'path' => '/admin/ai/config', 'type' => 'button'],
                    ['name' => '保存 AI 配置', 'path' => '/admin/ai/config/save', 'type' => 'button'],
                    ['name' => '测试 AI 连接', 'path' => '/admin/ai/config/test', 'type' => 'button'],
                    ['name' => '可用 Provider 列表', 'path' => '/admin/ai/providers', 'type' => 'button'],
                    ['name' => '可用模型列表', 'path' => '/admin/ai/models', 'type' => 'button'],
                    ['name' => '可用工具列表', 'path' => '/admin/ai/tools', 'type' => 'button'],
                    ['name' => '工作流节点列表', 'path' => '/admin/ai/workflow-nodes', 'type' => 'button'],
                    ['name' => '模型适配器列表', 'path' => '/admin/ai/adapters', 'type' => 'button'],
                    ['name' => '手动调用工具', 'path' => '/admin/ai/tool/call', 'type' => 'button'],
                ],
            ],

            [
                'container'   => 'approval',
                'name'        => 'AI 能力审批',
                'icon'        => 'bi bi-shield-check',
                'path'        => '/admin/ai_approval/index',
                'sort'        => 10,
                'type'        => 'menu',
                'status'      => 1,
                'description' => 'AI 工具 / 技能调用的确认与审批单管理',
                'child'       => [
                    ['name' => '审批列表', 'path' => '/admin/ai_approval/getlist', 'type' => 'button'],
                    ['name' => '审批预览', 'path' => '/admin/ai_approval/preview', 'type' => 'button'],
                    ['name' => '批准申请', 'path' => '/admin/ai_approval/approve', 'type' => 'button'],
                    ['name' => '驳回申请', 'path' => '/admin/ai_approval/reject',  'type' => 'button'],
                    ['name' => '撤回申请', 'path' => '/admin/ai_approval/cancel',  'type' => 'button'],
                    ['name' => '审批统计', 'path' => '/admin/ai_approval/stat',    'type' => 'button'],
                    ['name' => '清理过期', 'path' => '/admin/ai_approval/expire',  'type' => 'button'],
                ],
            ],

            [
                'container'   => 'insight',
                'name'        => '用量仪表盘',
                'icon'        => 'bi bi-graph-up',
                'path'        => '/admin/ai/billing/index',
                'sort'        => 10,
                'type'        => 'menu',
                'status'      => 1,
                'description' => 'AI 用量与成本估算仪表盘',
                'child'       => [
                    ['name' => '用量汇总查询', 'path' => '/admin/ai/billing/summary', 'type' => 'button'],
                ],
            ],
            [
                'container'   => 'insight',
                'name'        => 'AI 会话管理',
                'icon'        => 'bi bi-chat-square-text',
                'path'        => '/admin/ai_session/index',
                'sort'        => 30,
                'type'        => 'menu',
                'status'      => 1,
                'description' => '按会话查看与 AI 的完整对话记录',
                'child'       => [
                    ['name' => '会话列表', 'path' => '/admin/ai/session/list', 'type' => 'button'],
                    ['name' => '会话详情', 'path' => '/admin/ai/session/get', 'type' => 'button'],
                    ['name' => '删除会话', 'path' => '/admin/ai/session/delete', 'type' => 'button'],
                    ['name' => '会话详情页', 'path' => '/admin/ai_session/detail', 'type' => 'button'],
                ],
            ],
            [
                'container'   => 'insight',
                'name'        => 'AI 执行日志',
                'icon'        => 'bi bi-journal-text',
                'path'        => '/admin/ai_execution_log/index',
                'sort'        => 40,
                'type'        => 'menu',
                'status'      => 1,
                'description' => '每一次工具调用的入口、能力、判决结果与耗时',
                'child'       => [
                    ['name' => '日志列表', 'path' => '/admin/ai/execution-log/list', 'type' => 'button'],
                    ['name' => '日志详情', 'path' => '/admin/ai/execution-log/get', 'type' => 'button'],
                    ['name' => '日志统计', 'path' => '/admin/ai/execution-log/stat', 'type' => 'button'],
                    ['name' => '执行日志详情页', 'path' => '/admin/ai_execution_log/detail', 'type' => 'button'],
                ],
            ],
        ];

        if ((bool) config('wise-agent.tasks.enabled', false)) {
            $items[] = [
                'container'   => 'insight',
                'name'        => 'AI 任务中心',
                'icon'        => 'bi bi-list-task',
                'path'        => '/admin/ai_task/index',
                'sort'        => 20,
                'type'        => 'menu',
                'status'      => 1,
                'description' => 'AI 任务执行轨迹、状态与用量统计',
                'child'       => [
                    ['name' => '任务列表', 'path' => '/admin/ai/task/list', 'type' => 'button'],
                    ['name' => '任务详情', 'path' => '/admin/ai/task/get', 'type' => 'button'],
                    ['name' => '任务统计', 'path' => '/admin/ai/task/stat', 'type' => 'button'],
                    ['name' => '任务详情页', 'path' => '/admin/ai_task/detail', 'type' => 'button'],
                ],
            ];
        }

        return $items;
    }
}
