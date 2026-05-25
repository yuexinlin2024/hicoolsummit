<?php
/**
 * HTTP 统一入口
 *
 * 所有 API 请求经此文件路由：?service=Group_Api.action（缺省命名空间 App）。
 * 例：?service=App.Health.index → \App\Api\Health::index()
 *     ?service=Auth_Login.signin → \App\Api\Auth\Login::signin()（下划线映射为子命名空间）
 *
 * 统一异常处理：PhalApi 在 response() 内捕获框架/业务异常并归一为 {ret,data,msg}；
 * 此处再兜底捕获不可控异常，避免向客户端泄露堆栈（仅记录到统一日志）。
 */

use PhalApi\PhalApi;

use function PhalApi\DI;

$di = require_once dirname(__DIR__) . '/src/bootstrap.php';

try {
    $api = new PhalApi();
    $response = $api->response();
    $response->output();
} catch (\Throwable $ex) {
    // 不可控异常兜底：记录详细上下文到服务端日志，对外仅返回统一封装的 500
    DI()->logger->error('uncaught_exception', strval($ex));

    $response = DI()->response;
    $response->setRet(500);
    $response->setData(array());
    $response->setMsg('Internal Server Error');
    $response->output();
}
