<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * 首页配置仓储契约（hc_home_config · 单活动 singleton）
 *
 * 首页配置是【单活动配置】：config_key UNIQUE（默认 'default'）锁一行，整份 modules
 * （每模块含基础 data + overrides[stage] 阶段覆盖）与 bottom_nav 各存一个 JSON 列，
 * current_stage 标当前生效阶段，version 控前端缓存失效（HomeConfig.lang 是请求参数，不入库）。
 *
 * 与 {@see \App\Domain\User\UserRepository} 同口径：契约层只承诺「行形态」（关联数组、
 * 列名 snake_case、JSON 列已解码为 PHP 数组），怎么连库由实现（{@see \App\Model\HomeConfigModel}）负责，
 * 业务/展示层永远拿到数组、不碰 JSON 字符串。便于以内存替身在单测中替换。
 */
interface HomeConfigRepository
{
    /**
     * 按配置键读取首页配置行。
     *
     * @param string $configKey 配置键（单活动默认 'default'）
     * @return array<string, mixed>|null 配置行（含 version/current_stage 与已解码的 modules/bottom_nav 数组），不存在返回 null
     */
    public function find(string $configKey): ?array;

    /**
     * 写入（upsert）首页配置行并回查（US-023 保存配置）。
     *
     * 单活动 singleton：按 config_key 唯一键存在则更新、不存在则插入。入参 `$row` 的
     * modules/bottom_nav 为【已是 PHP 数组】的形态（与 find 返回口径一致），JSON 编码由实现
     * 在边界完成（参 {@see \App\Model\UserModel} encodeRow）；业务/展示层不碰 JSON 字符串。
     *
     * @param string               $configKey 配置键（单活动默认 'default'）
     * @param array<string, mixed> $row       待写入列：version/current_stage/modules/bottom_nav
     * @return array<string, mixed> 写入后回查的完整行（modules/bottom_nav 为已解码数组）
     */
    public function save(string $configKey, array $row): array;
}
