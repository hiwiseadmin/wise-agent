<?php
declare(strict_types=1);

namespace wise\agent\job;

use wise\support\context\ContextualLogger;
use think\queue\Job;
use wise\agent\agent\AgentManager;
use wise\agent\execution\ExecutionTracker;
use wise\agent\security\UserContextScope;
use wise\agent\task\DeadLetterNotifier;

/**
 * AI Agent 异步队列任务
 *
 * 通过 think-queue 处理异步 Agent 执行。
 * 接收任务数据（session_id、agent_type、provider、task、options、tracking_id）
 * 并执行 AgentManager::run()。
 *
 * 身份恢复：载荷携带 user_id / user_type / system，worker 执行期间绑定到
 * UserContextScope，使权限与审批按真实发起人判定（缺失身份时 fail-closed）。
 */
class AiAgentJob
{
    /**
     * 执行任务（由 think-queue worker 调用）
     *
     * @param Job   $job  队列任务实例
     * @param array $data 任务负载数据
     */
    public function fire(Job $job, array $data): void
    {
        $sessionId  = $data['session_id'] ?? '';
        $trackingId = $data['tracking_id'] ?? '';
        $task       = $data['task'] ?? '';

        $userId   = (int) ($data['user_id'] ?? 0);
        $userType = (string) ($data['user_type'] ?? 'admin');
        $system   = (bool) ($data['system'] ?? false);

        try {
            $agentType  = $data['agent_type'] ?? 'simple';
            $provider   = $data['provider'] ?? null;
            $options    = $data['options'] ?? [];
            $toolNames  = $data['tool_names'] ?? [];

            if (empty($sessionId) || empty($task)) {
                ContextualLogger::error('[WiseAgent Async] Invalid job data: missing session_id or task');

                if ($trackingId) {
                    ExecutionTracker::finish($trackingId, null, 'Invalid job data: missing session_id or task', []);
                }

                $job->delete();
                return;
            }

            if ($trackingId) {
                ExecutionTracker::update($trackingId, ExecutionTracker::STATUS_RUNNING, []);
            }

            $result = UserContextScope::run($userId, $userType, $system, function () use (
                $agentType,
                $provider,
                $options,
                $toolNames,
                $sessionId,
                $task
            ): string {
                $manager = app()->make(AgentManager::class);

                $agent = $manager->create($agentType, $options);

                if ($provider && method_exists($agent, 'setProviderName')) {
                    $agent->setProviderName($provider);
                }

                if (!empty($toolNames) && method_exists($agent, 'withTools')) {
                    $agent->withTools($toolNames);
                }

                $reflector = new \ReflectionClass($agent);
                $sessionProp = $reflector->getProperty('sessionId');
                $sessionProp->setAccessible(true);
                $sessionProp->setValue($agent, $sessionId);

                return $manager->run($agent, $task, $options);
            });

            ContextualLogger::info("[WiseAgent Async] Job completed: {$sessionId}", [
                'result_length' => strlen($result),
            ]);

            $job->delete();
        } catch (\Throwable $e) {
            ContextualLogger::error("[WiseAgent Async] Job failed: {$e->getMessage()}", [
                'session_id' => $sessionId ?: 'unknown',
                'trace'      => $e->getTraceAsString(),
            ]);

            if ($job->attempts() > 3) {
                if ($trackingId) {
                    ExecutionTracker::finish(
                        $trackingId,
                        null,
                        "Max retries exceeded (3): {$e->getMessage()}",
                        []
                    );
                } elseif ($sessionId) {
                    ExecutionTracker::start('agent', [
                        'session_id' => $sessionId,
                        'task'       => $task,
                        'user_id'    => $userId,
                        'user_type'  => $userType,
                    ], ExecutionTracker::STATUS_FAILED);
                }

                DeadLetterNotifier::notify([
                    'tracking_id' => $trackingId,
                    'session_id'  => $sessionId,
                    'user_id'     => $userId,
                    'user_type'   => $userType,
                    'job_type'    => 'agent',
                    'attempts'    => $job->attempts(),
                    'last_error'  => $e->getMessage(),
                    'reason'      => "Max retries exceeded (3): {$e->getMessage()}",
                ]);

                ContextualLogger::warning("[WiseAgent Async] Max retries exceeded for session {$sessionId}, recorded as failed");
                $job->delete();
                return;
            }

            $job->release(10);
        }
    }
}
