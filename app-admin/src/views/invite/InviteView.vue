<script setup lang="ts">
/**
 * 观众邀请管理（US-095 起）。一组 NTabs 容纳邀请域各管理面板：
 *  - 员工账号关联（US-095）：维护内部员工与前台账号关联（姓名 / 部门 / 工号 / 手机 / user_id / 状态 / 备注），
 *    手机号过渡键唯一、user_id 回写键唯一；关联控制 app 端观众邀请入口显隐与归因。
 *  - 邀请记录（US-096）：后续在此追加 NTabPane（全量记录筛选 / 导出）。
 * 页头展示当前配置版本号；面板保存成功后刷新版本展示。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getInviteMeta } from '@/api/invite'
import StaffRelationsPanel from './StaffRelationsPanel.vue'
import InviteRecordsPanel from './InviteRecordsPanel.vue'

type InviteTab = 'staff' | 'records'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<InviteTab>('staff')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getInviteMeta()
    version.value = meta.version
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

function onSaved(newVersion: string): void {
  // 面板回传新版本号则即时更新；写操作不直接回传版本（saveStaffRelation 仅返 {id}）→ 交 loadMeta 异步刷新。
  if (newVersion) version.value = newVersion
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="invite__title">{{ t('invite.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('invite.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="invite__desc">{{ t('invite.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="staff" :tab="t('invite.tab.staff')">
          <StaffRelationsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="records" :tab="t('invite.tab.records')">
          <InviteRecordsPanel />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.invite__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.invite__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
