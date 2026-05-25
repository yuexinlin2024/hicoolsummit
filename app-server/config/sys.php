<?php
/**
 * 系统级配置（PhalApi 框架行为）
 *
 * - response.structure_map：统一响应封装的字段映射。本项目保持 PhalApi 默认
 *   {ret, data, msg}，前后端契约一致（前端 ret 0/200 视为成功）。
 * - 其余系统项（缓存/加密等）本期沿用框架默认，待引入第三方能力时再补。
 */

return array(
    'response' => array(
        // 统一响应结构：{ret, data, msg}（留空映射即保持默认键名）
        'structure_map' => array(
            'ret'  => 'ret',
            'data' => 'data',
            'msg'  => 'msg',
        ),
    ),
);
