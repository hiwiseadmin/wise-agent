<?php
declare(strict_types=1);

namespace wise\agent\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use wise\agent\schedule\AiTaskScheduler;

/**
 * 执行到期的定时 AI 任务
 *
 * 用法：
 *   php think wise:agent:run-due-tasks
 *   （建议 cron 每 1 分钟执行一次）
 *
 * 单机锁：使用独占文件锁（flock LOCK_EX | LOCK_NB）防并发，TTL 由进程退出释放，
 * 避免依赖缓存驱动的原子写入能力；锁不可用时 fail-open 继续执行（业务侧幂等兜底）。
 */
class RunDueTasks extends Command
{
    /** @var resource|null */
    private $lockHandle = null;

    protected function configure(): void
    {
        $this->setName('wise:agent:run-due-tasks')
            ->setDescription('Execute due scheduled AI tasks (single-instance locked)');
    }

    protected function execute(Input $input, Output $output): int
    {
        if (!$this->acquireLock()) {
            $output->writeln('<comment>Another run-due-tasks is in progress, skip.</comment>');
            return 0;
        }

        try {
            $scheduler = app(AiTaskScheduler::class);
            $results   = $scheduler->runDueTasks();

            if ($results === []) {
                $output->writeln('<info>No due tasks.</info>');
                return 0;
            }

            foreach ($results as $id => $result) {
                if (is_array($result) && isset($result['error'])) {
                    $output->writeln("<error>Task [{$id}] failed: {$result['error']}</error>");
                } else {
                    $output->writeln("<info>Task [{$id}] executed.</info>");
                }
            }

            return 0;
        } finally {
            $this->releaseLock();
        }
    }

    private function acquireLock(): bool
    {
        try {
            $dir = function_exists('runtime_path') ? runtime_path() : sys_get_temp_dir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }

            $file = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'wise_agent_run_due_tasks.lock';
            $handle = @fopen($file, 'c');

            if ($handle === false) {
                return true;
            }

            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                fclose($handle);

                return false;
            }

            ftruncate($handle, 0);
            fwrite($handle, (string) getmypid());
            fflush($handle);
            $this->lockHandle = $handle;

            return true;
        } catch (\Throwable) {
            return true;
        }
    }

    private function releaseLock(): void
    {
        if (is_resource($this->lockHandle)) {
            try {
                flock($this->lockHandle, LOCK_UN);
                fclose($this->lockHandle);
            } catch (\Throwable) {
            }

            $this->lockHandle = null;
        }
    }
}
