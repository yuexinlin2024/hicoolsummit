<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\IntentionRepository;

use function PhalApi\DI;

/**
 * 交流意向数据访问（NotORM / MySQL · hc_intention 表）
 *
 * {@see IntentionRepository} 的生产实现，沿用 {@see UserModel} / {@see InviteModel} 既有范式：
 *  - 经 `DI()->notorm->intention` 访问 hc_intention（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 提交者信息为单语言纯文本，无 JSON 列需编解码；
 *  - 交流意向为「表单提交—进处理池」单向写入，无业务唯一键可回查 → create 直接返回写入属性
 *    （调用方仅需确认未抛出；dbs `key=id` 与本表 PK `intention_id` 不一致，insert 自增键不可靠，不依赖）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class IntentionModel implements IntentionRepository
{
    public function create(array $attributes): array
    {
        DI()->notorm->intention->insert($attributes);

        // 无业务唯一键可回查（intention_id 自增、dbs key 配置与本表 PK 不一致 → 自增键不可靠），
        // 交流意向写入后调用方只需确认成功，故返回写入属性即可（不依赖自增 id）。
        return $attributes;
    }
}
