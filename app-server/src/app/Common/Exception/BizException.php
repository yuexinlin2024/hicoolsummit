<?php

declare(strict_types=1);

namespace App\Common\Exception;

use App\Common\Code;
use PhalApi\Exception;

/**
 * 业务异常
 *
 * 继承 PhalApi\Exception，可被框架在 PhalApi::response() 内统一捕获，
 * 归一为 {ret: code, data: {}, msg: message}，无需各接口自行 try/catch。
 *
 * 用法：throw new BizException('门票不存在', Code::NOT_FOUND);
 */
class BizException extends Exception
{
    public function __construct(string $message, int $code = Code::BIZ_ERROR)
    {
        parent::__construct($message, $code);
    }
}
