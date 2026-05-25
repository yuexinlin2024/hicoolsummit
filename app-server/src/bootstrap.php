<?php
/**
 * 应用引导文件
 *
 * 统一的 DI 服务注册入口，被 public/index.php（HTTP 入口）、CLI 脚本
 * （migrations/migrate.php）以及测试共享，确保各场景拿到一致的依赖装配。
 *
 * 注册的服务：
 *  - loader  ：PhalApi 类加载器（兜底，App\ 命名空间主要由 Composer PSR-4 加载）
 *  - config  ：文件配置（config/*.php）
 *  - debug   ：调试开关（来自 config/app.php）
 *  - logger  ：统一文件日志（runtime/log）
 *  - response：统一 JSON 响应（{ret,data,msg}，保留中文不转义）
 *  - notorm  ：MySQL（NotORM）—— 延时加载，仅在访问数据库时建立连接
 *  - thirdParty：第三方适配层统一入口（feature flag + Mock 兜底，延时加载）
 *
 * request / tracer 由 PhalApi DI 默认提供，无需重复注册。
 *
 * @return \PhalApi\DependenceInjection 装配完成的 DI 容器
 */

use PhalApi\Loader;
use PhalApi\Config\FileConfig;
use PhalApi\Logger;
use PhalApi\Logger\FileLogger;
use PhalApi\Response\JsonResponse;
use PhalApi\Database\NotORMDatabase;

use App\Common\Adapter\FeatureFlags;
use App\Common\Adapter\PhalApiAdapterLogger;
use App\Common\Adapter\ThirdPartyManager;
use App\Domain\Auth\ArrayVerificationCodeStore;
use App\Model\ActivityModel;
use App\Model\AdapterNotificationPushSender;
use App\Model\AudienceCardModel;
use App\Model\BusinessConnectionStatsModel;
use App\Model\ConfigModel;
use App\Model\CooperationAdminModel;
use App\Model\CooperationModel;
use App\Model\ExhibitorAdminModel;
use App\Model\ExhibitorModel;
use App\Model\FavoriteModel;
use App\Model\HomeConfigModel;
use App\Model\IntentionModel;
use App\Model\InteractionEventModel;
use App\Model\InviteAdminModel;
use App\Model\InviteModel;
use App\Model\MessageModel;
use App\Model\NoticeModel;
use App\Model\OperationStatsModel;
use App\Model\SocialAdminModel;
use App\Model\TicketAdminModel;
use App\Model\TicketModel;
use App\Model\UserModel;
use App\Model\VenueAdminModel;
use App\Model\VenueModel;

use function PhalApi\DI;

// PhalApi 2.23 在 PHP 8.x 下会触发 ArrayAccess 返回类型等 E_DEPRECATED 提示，
// 屏蔽框架级弃用提示以保证 JSON 响应纯净（保留真实错误/警告可见）。须在加载框架前设置。
error_reporting(E_ALL & ~E_DEPRECATED);

// app-server/ 根目录
defined('API_ROOT') || define('API_ROOT', dirname(__DIR__));
// 运行模式：dev / test / prod（影响 config 的 *_<mode>.php 本地覆盖）
defined('API_MODE') || define('API_MODE', getenv('API_MODE') ?: 'dev');

require_once API_ROOT . '/vendor/autoload.php';

date_default_timezone_set('Asia/Shanghai');

$di = DI();

// 兜底类加载器（Composer PSR-4 已覆盖 App\，此处加载非 PSR-4 的散类）
$di->loader = new Loader(API_ROOT . '/src');

// 文件配置
$di->config = new FileConfig(API_ROOT . '/config');

// 调试开关（统一来源：config/app.php，可被 APP_DEBUG 环境变量覆盖）
$di->debug = (bool) $di->config->get('app.debug', false);

// 统一文件日志：runtime/log/{debug,info,error}_log/
$logFolder = API_ROOT . '/runtime/log';
if (!is_dir($logFolder)) {
    @mkdir($logFolder, 0755, true);
}
$di->logger = new FileLogger(
    $logFolder,
    Logger::LOG_LEVEL_DEBUG | Logger::LOG_LEVEL_INFO | Logger::LOG_LEVEL_ERROR
);

// 统一响应封装：JSON {ret,data,msg}，中文不转义（适配 {zh,en} 多语言文本）
$di->response = static function () {
    return new JsonResponse(JSON_UNESCAPED_UNICODE);
};

// MySQL（NotORM）—— 延时加载，未访问数据库时不连接，健康检查不依赖 DB
$di->notorm = static function () {
    return new NotORMDatabase(DI()->config->get('dbs'), DI()->debug);
};

// 第三方适配层统一入口 —— 延时加载：开关/凭据取自 config/thirdparty.php（环境变量注入、默认关闭），
// 日志桥接到框架统一文件日志。各域 API 经 DI()->thirdParty 取适配器，未配置即走 Mock 兜底降级。
$di->thirdParty = static function () {
    $flags = new FeatureFlags((array) (DI()->config->get('thirdparty') ?: array()));

    return new ThirdPartyManager($flags, new PhalApiAdapterLogger(DI()->logger));
};

// 验证码存储 —— 当前为进程内内存实现（配合开发期固定验证码旁路即可走通发码→校验链路）。
// 生产需跨请求持久化时，另接 DB / 缓存实现 VerificationCodeStore 后在此替换（DI 单例，全请求共享）。
$di->verificationCodeStore = static function () {
    return new ArrayVerificationCodeStore();
};

// 用户账号仓储 —— NotORM/MySQL 实现（hc_user）。延时使用：方法内才经 DI()->notorm 连库，
// 构造期不触碰数据库。注册（US-015）等业务经 DI()->userRepository 注入，与第三方/验证码同口径。
$di->userRepository = static function () {
    return new UserModel();
};

// 名片配置仓储 —— NotORM/MySQL 实现（hc_audience_card）。延时使用，构造期不触碰数据库。
// 资料更新（US-104）的嘉宾「公开我的名片」开关经 DI()->audienceCardRepository 注入，与 userRepository 同口径。
$di->audienceCardRepository = static function () {
    return new AudienceCardModel();
};

// 首页配置仓储 —— NotORM/MySQL 实现（hc_home_config，单活动 singleton）。延时使用，构造期不触碰数据库。
// 首页配置读取（US-022）经 DI()->homeConfigRepository 注入，与 userRepository 同口径；缺失按基础配置兜底。
$di->homeConfigRepository = static function () {
    return new HomeConfigModel();
};

// 活动域仓储 —— NotORM/MySQL 实现（hc_stage / hc_activity / hc_activity_signup）。延时使用，构造期不触碰 DB。
// 日程读取（US-030）经 DI()->activityRepository 注入，与 userRepository 同口径。
$di->activityRepository = static function () {
    return new ActivityModel();
};

// 配置域仓储 —— NotORM/MySQL 实现（hc_stage / hc_agenda_category 后台管理 CRUD）。延时使用，构造期不触碰 DB。
// 后台分舞台 / 议程分类管理（US-105 / admin US-086）经 DI()->configRepository 注入，与 activityRepository 同口径；
// 与 activityRepository（C 端读已启用项）读同一批表、职责不同（本仓储全量含停用 + 增删改 + 引用计数）。
$di->configRepository = static function () {
    return new ConfigModel();
};

// 票务域仓储 —— NotORM/MySQL 实现（hc_user_ticket_relation 等）。延时使用，构造期不触碰 DB。
// 报名购票校验（US-032）经 DI()->ticketRepository 注入，与 activityRepository 同口径；票务 API（US-038/039）复用扩展。
$di->ticketRepository = static function () {
    return new TicketModel();
};

// 票务域【后台管理】仓储 —— NotORM/MySQL 实现（hc_ticket_type 配置写 + hc_ticket_supplier_map 供应商映射）。延时使用，构造期不触碰 DB。
// 后台票种配置 CRUD + 供应商映射 / 异常映射查询（US-106 / admin US-087）经 DI()->ticketAdminRepository 注入，
// 与 configRepository 同口径；与 ticketRepository（C 端读已启用票种）读 / 写同一张 hc_ticket_type、职责不同。
$di->ticketAdminRepository = static function () {
    return new TicketAdminModel();
};

// 邀请域仓储 —— NotORM/MySQL 实现（hc_staff_account_relation 读 / hc_invite_record 写）。延时使用，构造期不触碰 DB。
// 员工关联状态查询 + 邀请生成（US-044）经 DI()->inviteRepository 注入，与 userRepository 同口径。
$di->inviteRepository = static function () {
    return new InviteModel();
};

// 邀请域【后台运营】仓储 —— NotORM/MySQL 实现（hc_staff_account_relation 关联写 / hc_invite_record 全量查询）。延时使用，构造期不触碰 DB。
// 内部员工账号关联管理 + 邀请记录全量查询 / 导出（US-110 / admin US-095/096）经 DI()->inviteAdminRepository 注入，
// 与 cooperationAdminRepository 同口径；与 inviteRepository（C 端读关联状态 / 生成邀请）读 / 写同一批表、职责不同。
$di->inviteAdminRepository = static function () {
    return new InviteAdminModel();
};

// 交流意向仓储 —— NotORM/MySQL 实现（hc_intention 写）。延时使用，构造期不触碰 DB。
// 交流意向提交（US-049）经 DI()->intentionRepository 注入，与 userRepository 同口径。
$di->intentionRepository = static function () {
    return new IntentionModel();
};

// 收藏仓储 —— NotORM/MySQL 实现（hc_favorite upsert）。延时使用，构造期不触碰 DB。
// 收藏 / 取消收藏（US-049）经 DI()->favoriteRepository 注入；US-102 扩展展商收藏 + KPI 复用本仓储。
$di->favoriteRepository = static function () {
    return new FavoriteModel();
};

// 展商主体仓储 —— NotORM/MySQL 实现（hc_exhibitor）。延时使用，构造期不触碰 DB。
// 收藏展商前的目标存在性校验（US-102）经 DI()->exhibitorRepository 注入；US-058/107 展商读写在本仓储扩方法。
$di->exhibitorRepository = static function () {
    return new ExhibitorModel();
};

// 展商域【后台运营】仓储 —— NotORM/MySQL 实现（hc_exhibitor 全量读写 / hc_exhibitor_application 审核 /
// hc_exhibitor_activity 审核 / hc_exhibitor_sync_log 同步日志）。延时使用，构造期不触碰 DB。
// 后台展商主体编辑 / 申请审核 + 账号绑定 / 活动审核 / 一键同步（US-107 / admin US-088~091）经
// DI()->exhibitorAdminRepository 注入，与 ticketAdminRepository 同口径；与 exhibitorRepository（C 端读写）
// 读 / 写同一批表、职责不同（本仓储后台全量 + 审核 / 同步 / 绑定）。
$di->exhibitorAdminRepository = static function () {
    return new ExhibitorAdminModel();
};

// 互动埋点事件仓储 —— NotORM/MySQL 实现（hc_interaction_event 写 / 去重 / 计数）。延时使用，构造期不触碰 DB。
// 名片曝光 / 发邮件点击 / 收藏埋点（US-102）经 DI()->interactionEventRepository 注入，与 favoriteRepository 同口径。
$di->interactionEventRepository = static function () {
    return new InteractionEventModel();
};

// 商务连接 KPI 统计仓储 —— NotORM/MySQL 跨域只读聚合（事件/收藏/意向/名片交换）。延时使用，构造期不触碰 DB。
// 数据看板 KPI（US-102 → US-099）经 DI()->businessConnectionStatsRepository 注入，与 favoriteRepository 同口径。
$di->businessConnectionStatsRepository = static function () {
    return new BusinessConnectionStatsModel();
};

// 运营数据统计仓储 —— NotORM/MySQL 跨域只读聚合（活动统计 + 邀请转化）。延时使用，构造期不触碰 DB。
// 数据看板活动统计 / 邀请转化（US-113 → US-099）经 DI()->operationStatsRepository 注入，与 businessConnectionStatsRepository 同口径。
$di->operationStatsRepository = static function () {
    return new OperationStatsModel();
};

// 通知仓储 —— NotORM/MySQL 实现（hc_notice 读 / 标记已读 / 未读计数）。延时使用，构造期不触碰 DB。
// 通知列表 / 详情 / 统一角标计数（US-055）经 DI()->noticeRepository 注入，与 userRepository 同口径。
$di->noticeRepository = static function () {
    return new NoticeModel();
};

// 联系记录仓储 —— NotORM/MySQL 实现（hc_message 读 / 标记已读 / 待处理计数）。延时使用，构造期不触碰 DB。
// 联系记录列表 / 详情 / 统一角标计数（US-055）经 DI()->messageRepository 注入，与 userRepository 同口径。
$di->messageRepository = static function () {
    return new MessageModel();
};

// 通知外部推送投递 —— 经第三方适配层（App Push / 微信订阅消息 / 短信）走 feature flag + Mock 兜底。
// 通知创建 / 发送（US-101）经 DI()->notificationPushSender 注入到 NotificationService，未配置即降级不阻塞站内通知。
$di->notificationPushSender = static function () {
    return new AdapterNotificationPushSender(DI()->thirdParty);
};

// 合作域仓储 —— NotORM/MySQL 实现（hc_cooperation_entry_config 读 / hc_cooperation_application 写）。延时使用，构造期不触碰 DB。
// 合作入口配置读取 + 四类申请统一提交（US-064）经 DI()->cooperationRepository 注入，与 userRepository 同口径。
$di->cooperationRepository = static function () {
    return new CooperationModel();
};

// 合作域【后台运营】仓储 —— NotORM/MySQL 实现（hc_cooperation_application 处理写 / hc_cooperation_follow_log 时间线 /
// hc_cooperation_entry_config 配置写）。延时使用，构造期不触碰 DB。
// 合作申请处理（审核/分配/跟进/操作日志）+ 入口配置写（US-108 / admin US-092）经 DI()->cooperationAdminRepository 注入，
// 与 ticketAdminRepository 同口径；与 cooperationRepository（C 端读写）读 / 写同一批表、职责不同。
$di->cooperationAdminRepository = static function () {
    return new CooperationAdminModel();
};

// 社交域【后台运营】仓储 —— NotORM/MySQL 实现（hc_intention 处理写 / hc_audience_card 联系能力配置写）。延时使用，构造期不触碰 DB。
// 交流意向处理池（分配/转达/完成/关闭）+ 联系能力统一配置写（US-109 / admin US-093）经 DI()->socialAdminRepository 注入，
// 与 cooperationAdminRepository 同口径；与 intentionRepository / audienceCardRepository（C 端读写）读 / 写同一批表、职责不同。
$di->socialAdminRepository = static function () {
    return new SocialAdminModel();
};

// 场馆域仓储 —— NotORM/MySQL 实现（hc_venue_facility / hc_venue_dining / hc_venue_hotel 只读）。延时使用，构造期不触碰 DB。
// 场馆整体配置读取（US-068）经 DI()->venueRepository 注入，与 cooperationRepository 同口径。
$di->venueRepository = static function () {
    return new VenueModel();
};

// 场馆域【后台运营】仓储 —— NotORM/MySQL 实现（hc_venue_facility / hc_venue_dining / hc_venue_hotel 全量读 + 写）。延时使用，构造期不触碰 DB。
// 后台场馆配置写（馆区/楼层/底图/点位/图例/排序 + 餐饮/酒店）（US-111 / admin US-098）经 DI()->venueAdminRepository 注入，
// 与 cooperationAdminRepository 同口径；与 venueRepository（C 端只读启用项）读 / 写同一批表、职责不同（本仓储后台全量含停用 + 增删改）。
$di->venueAdminRepository = static function () {
    return new VenueAdminModel();
};

return $di;
