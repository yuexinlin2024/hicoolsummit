/** 活动 service（activity 接口组：日程/详情/报名/我的日程/议程/分舞台）。 */
import { http } from '@/utils/request'
import type {
  ActivityDetail,
  ActivityEditInput,
  ActivityOwnerOption,
  AgendaCategory,
  AgendaEditInput,
  CheckinInfo,
  CheckinRefresh,
  EditableActivity,
  ImportAnalyzeResult,
  ImportConfirmInput,
  ImportConfirmResult,
  ManagedActivity,
  ManagedAgenda,
  ManagedSpeaker,
  MyScheduleResult,
  ScheduleDay,
  ScheduleQuery,
  SignupParams,
  SignupResult,
  SpeakerEditInput,
  Stage,
} from '@/types'
import {
  activityDetailMock,
  activityOwnerOptionsMock,
  agendaCategoriesMock,
  analyzeImportDocMock,
  confirmImportDocMock,
  createAgendaMock,
  checkinInfoMock,
  createSpeakerMock,
  deleteAgendaMock,
  deleteSpeakerMock,
  editableActivityMock,
  editableAgendaMock,
  editableSpeakerMock,
  managedActivityMock,
  myActivityAgendasMock,
  myActivitySpeakersMock,
  myScheduleMock,
  refreshCheckinCodeMock,
  reorderSpeakersMock,
  scheduleListMock,
  stagesMock,
  submitSignupMock,
  toggleManagedActivityOpenMock,
  updateActivityMock,
  updateAgendaMock,
  updateSpeakerMock,
} from '@/mock/activity.mock'

/** 分舞台列表（已启用，按 sortOrder）。 */
export function getStages(): Promise<Stage[]> {
  return http<Stage[]>({ url: '/activity/stages', mock: () => stagesMock() })
}

/** 议程分类库。 */
export function getAgendaCategories(): Promise<AgendaCategory[]> {
  return http<AgendaCategory[]>({ url: '/activity/agenda-categories', mock: () => agendaCategoriesMock() })
}

/** 日程列表（按日聚合，可按分舞台筛选）。 */
export function getScheduleList(query?: ScheduleQuery): Promise<ScheduleDay[]> {
  return http<ScheduleDay[]>({
    url: '/activity/schedule',
    data: query ? { ...query } : undefined,
    mock: () => scheduleListMock(query),
  })
}

/** 我的日程（已报名）+ 后台显示开关（§3.3.2，关闭时页面不可达）。 */
export function getMySchedule(): Promise<MyScheduleResult> {
  return http<MyScheduleResult>({ url: '/activity/my-schedule', mock: () => myScheduleMock() })
}

/** 活动详情（基础信息 + 议程 + 嘉宾 + 报名观众）。进入即累计 PV，前台不展示。 */
export function getActivityDetail(id: string): Promise<ActivityDetail> {
  return http<ActivityDetail>({
    url: '/activity/detail',
    data: { id },
    mock: () => activityDetailMock(id),
  })
}

/** 报名提交（先校验购票状态；needPurchase=true 需跳购票页）。 */
export function submitSignup(params: SignupParams): Promise<SignupResult> {
  return http<SignupResult>({
    url: '/activity/signup',
    method: 'POST',
    data: { ...params },
    loading: true,
    mock: () => submitSignupMock(params),
  })
}

/**
 * 我负责的活动（活动管理首页 US-076）。
 * 仅【活动负责人】可见；非负责人后端返回 null（页面渲染门控态）。
 */
export function getManagedActivity(id?: string): Promise<ManagedActivity | null> {
  return http<ManagedActivity | null>({
    url: '/activity/managed',
    data: id ? { id } : undefined,
    mock: () => managedActivityMock(id),
  })
}

/** 活动开启/关闭（报名开关 US-076）。关闭后观众无法查看和报名。 */
export function toggleManagedActivityOpen(id: string, open: boolean): Promise<{ open: boolean }> {
  return http<{ open: boolean }>({
    url: '/activity/managed/toggle',
    method: 'POST',
    data: { id, open },
    mock: () => toggleManagedActivityOpenMock(id, open),
  })
}

/**
 * 活动签到码信息（活动签到码页 US-081）。
 * 仅【活动负责人】可见；非负责人后端返回 null（页面渲染门控态，同 getManagedActivity）。
 */
export function getCheckinInfo(id?: string): Promise<CheckinInfo | null> {
  return http<CheckinInfo | null>({
    url: '/activity/checkin',
    data: id ? { id } : undefined,
    mock: () => checkinInfoMock(id),
  })
}

/** 刷新签到码（轮换二维码 + 最新签到统计 US-081）。 */
export function refreshCheckinCode(id: string): Promise<CheckinRefresh> {
  return http<CheckinRefresh>({
    url: '/activity/checkin/refresh',
    method: 'POST',
    data: { id },
    mock: () => refreshCheckinCodeMock(id),
  })
}

/** 活动负责人候选列表（编辑活动页「负责人」多选用户列表 US-077）。 */
export function getActivityOwnerOptions(): Promise<ActivityOwnerOption[]> {
  return http<ActivityOwnerOption[]>({
    url: '/activity/owner-options',
    mock: () => activityOwnerOptionsMock(),
  })
}

/** 可编辑活动详情（编辑活动页 US-077 回填，含直播配置/人数基数等管理字段）。 */
export function getEditableActivity(id?: string): Promise<EditableActivity> {
  return http<EditableActivity>({
    url: '/activity/editable',
    data: id ? { id } : undefined,
    mock: () => editableActivityMock(id),
  })
}

/** 保存活动编辑（US-077）。归属活动以 id 定位，单语输入由服务端包装多语言。 */
export function updateActivity(id: string, input: ActivityEditInput): Promise<{ id: string }> {
  return http<{ id: string }>({
    url: '/activity/update',
    method: 'POST',
    data: { id, ...input },
    mock: () => updateActivityMock(id, input),
  })
}

// ─────────────────────────────────────────────────────────────────────────────
// 活动嘉宾管理（嘉宾列表与编辑页，移动 US-078）：列表 + 排序 + 增删改。
// 管理 mock 与前台分离（ManagedSpeaker 全字段 vs 前台 Speaker）；归属活动以 activityId 定位。
// ─────────────────────────────────────────────────────────────────────────────

/** 当前活动的嘉宾列表（管理视图，按 sortWeight 升序，US-078）。 */
export function getMyActivitySpeakers(activityId?: string): Promise<ManagedSpeaker[]> {
  return http<ManagedSpeaker[]>({
    url: '/activity/speakers',
    data: activityId ? { activityId } : undefined,
    mock: () => myActivitySpeakersMock(activityId),
  })
}

/** 可编辑嘉宾回填（编辑嘉宾页 US-078，新增模式不调用）。 */
export function getEditableSpeaker(id: string): Promise<ManagedSpeaker> {
  return http<ManagedSpeaker>({
    url: '/activity/speaker/editable',
    data: { id },
    mock: () => editableSpeakerMock(id),
  })
}

/** 新增嘉宾（US-078）。归属当前活动以 activityId 定位，单语输入由服务端包装多语言。 */
export function createSpeaker(
  activityId: string,
  input: SpeakerEditInput,
): Promise<{ id: string }> {
  return http<{ id: string }>({
    url: '/activity/speaker/create',
    method: 'POST',
    data: { activityId, ...input },
    mock: () => createSpeakerMock(activityId, input),
  })
}

/** 保存嘉宾编辑（US-078）。归属嘉宾以 id 定位，单语输入由服务端包装多语言。 */
export function updateSpeaker(id: string, input: SpeakerEditInput): Promise<{ id: string }> {
  return http<{ id: string }>({
    url: '/activity/speaker/update',
    method: 'POST',
    data: { id, ...input },
    mock: () => updateSpeakerMock(id, input),
  })
}

/** 删除嘉宾（US-078，破坏性操作页面侧二次确认）。 */
export function deleteSpeaker(id: string): Promise<{ deleted: boolean }> {
  return http<{ deleted: boolean }>({
    url: '/activity/speaker/delete',
    method: 'POST',
    data: { id },
    mock: () => deleteSpeakerMock(id),
  })
}

/** 嘉宾拖动排序后持久化新顺序（US-078）。orderedIds 为拖动后的完整 id 序列。 */
export function reorderSpeakers(
  activityId: string,
  orderedIds: string[],
): Promise<{ success: boolean }> {
  return http<{ success: boolean }>({
    url: '/activity/speaker/reorder',
    method: 'POST',
    data: { activityId, orderedIds },
    mock: () => reorderSpeakersMock(activityId, orderedIds),
  })
}

// ─────────────────────────────────────────────────────────────────────────────
// 活动议程管理（议程列表与编辑页，移动 US-079）：列表 + 增删改。
// 议程恒按 startTime 升序（时间轴），无拖动排序（区别 US-078 嘉宾）；归属活动以 activityId 定位。
// ─────────────────────────────────────────────────────────────────────────────

/** 当前活动的议程列表（管理视图，按 startTime 升序，US-079）。 */
export function getMyActivityAgendas(activityId?: string): Promise<ManagedAgenda[]> {
  return http<ManagedAgenda[]>({
    url: '/activity/agendas',
    data: activityId ? { activityId } : undefined,
    mock: () => myActivityAgendasMock(activityId),
  })
}

/** 可编辑议程回填（编辑议程页 US-079，新增模式不调用）。 */
export function getEditableAgenda(id: string): Promise<ManagedAgenda> {
  return http<ManagedAgenda>({
    url: '/activity/agenda/editable',
    data: { id },
    mock: () => editableAgendaMock(id),
  })
}

/** 新增议程（US-079）。归属当前活动以 activityId 定位，单语输入由服务端包装多语言。 */
export function createAgenda(
  activityId: string,
  input: AgendaEditInput,
): Promise<{ id: string }> {
  return http<{ id: string }>({
    url: '/activity/agenda/create',
    method: 'POST',
    data: { activityId, ...input },
    mock: () => createAgendaMock(activityId, input),
  })
}

/** 保存议程编辑（US-079）。归属议程以 id 定位，单语输入由服务端包装多语言。 */
export function updateAgenda(id: string, input: AgendaEditInput): Promise<{ id: string }> {
  return http<{ id: string }>({
    url: '/activity/agenda/update',
    method: 'POST',
    data: { id, ...input },
    mock: () => updateAgendaMock(id, input),
  })
}

/** 删除议程（US-079，破坏性操作页面侧二次确认）。 */
export function deleteAgenda(id: string): Promise<{ deleted: boolean }> {
  return http<{ deleted: boolean }>({
    url: '/activity/agenda/delete',
    method: 'POST',
    data: { id },
    mock: () => deleteAgendaMock(id),
  })
}

// ─────────────────────────────────────────────────────────────────────────────
// AI 智能导入（移动 US-080）：文档分析（识别嘉宾+议程初稿）+ 确认导入（落库）。
// 归属当前活动以 activityId 定位；识别为草稿，人工校对后再确认导入。
// ─────────────────────────────────────────────────────────────────────────────

/** AI 文档分析（US-080）：上传文档 → 识别 嘉宾/议程初稿（进人工校对态）。 */
export function analyzeImportDoc(activityId: string, fileName: string): Promise<ImportAnalyzeResult> {
  return http<ImportAnalyzeResult>({
    url: '/activity/ai-import/analyze',
    method: 'POST',
    data: { activityId, fileName },
    mock: () => analyzeImportDocMock(activityId, fileName),
  })
}

/** 确认导入（US-080）：校对后的嘉宾/议程草稿落库（嘉宾按联系方式建账号、议程待补分类/关联嘉宾/排序）。 */
export function confirmImport(
  activityId: string,
  input: ImportConfirmInput,
): Promise<ImportConfirmResult> {
  return http<ImportConfirmResult>({
    url: '/activity/ai-import/confirm',
    method: 'POST',
    data: { activityId, ...input },
    mock: () => confirmImportDocMock(activityId, input),
  })
}
