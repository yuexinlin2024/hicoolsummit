<?php

declare(strict_types=1);

namespace App\Common\Adapter;

use Throwable;

/**
 * Mock 适配器基类：统一「调用日志 + 异常记录 + 降级返回」（AC#2 / AC#3）
 *
 * 各集成的 Mock 实现继承本类并经 {@see run()} 执行业务，从而：
 *  - 每次调用前写 info 日志（含集成 key、动作、是否启用）；
 *  - 业务回调抛出时记 error 日志并返回 {@see AdapterResult::failure()}（绝不向上抛，不阻塞主链路）；
 *  - 正常路径返回回调产出的 {@see AdapterResult}（Mock 通常产出 degraded 结果，表明数据为兜底）。
 *
 * 通过构造注入 logger / enabled / settings；子类仅需实现 key() 与各接口方法。
 */
abstract class AbstractMockAdapter
{
    /**
     * @param array<string, mixed> $settings 该集成的配置子数组（Mock 不真正消费，仅透出供观测）
     */
    public function __construct(
        protected readonly AdapterLoggerInterface $logger,
        protected readonly bool $enabled = false,
        protected readonly array $settings = array()
    ) {
    }

    /** 集成 key（对应 {@see FeatureFlags} 常量），用于日志归类。 */
    abstract protected function key(): string;

    /**
     * 执行一次适配调用：记录日志、捕获异常、保证返回 {@see AdapterResult}。
     *
     * @param callable():AdapterResult $fn 业务回调（返回 AdapterResult）
     */
    protected function run(string $action, callable $fn): AdapterResult
    {
        $this->logger->info('thirdparty.call', array(
            'adapter' => $this->key(),
            'action'  => $action,
            'enabled' => $this->enabled,
            'impl'    => 'mock',
        ));

        try {
            return $fn();
        } catch (Throwable $e) {
            $this->logger->error('thirdparty.error', array(
                'adapter' => $this->key(),
                'action'  => $action,
                'error'   => $e->getMessage(),
            ));

            return AdapterResult::failure('第三方调用异常已降级：' . $e->getMessage());
        }
    }
}
