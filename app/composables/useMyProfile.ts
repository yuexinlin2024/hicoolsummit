/**
 * useMyProfile —— 个人资料读取（US-072；my-profile.html 查看页 + my-profile-edit.html 编辑页共用）。
 *
 * 拉取当前用户资料(getProfile)与身份标签字典(getIdentityTags)，管理 loading/loadError 两态
 * （资料为单对象，无「全量空」）。查看页只读 profile/tags；编辑页据此初始化表单并调 updateProfile 提交。
 * isGuest = effectiveRoleCode === 'guest'：仅嘉宾在编辑页展示「公开我的名片」开关（AC#3）。
 *   注意「嘉宾」是【角色】非身份标签（§5.1.2 身份标签已归一为 8 项、不含嘉宾），故开关显隐按角色判定，
 *   与身份标签选择无关——原型 my-profile-edit.html 把开关绑在身份下拉「嘉宾」项是错的，按角色门控。
 * dev 预览：previewRole（?role= 覆盖）仅用于验证开关按角色显隐，真实由后端 effectiveRoleCode 驱动。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变（mock 见 user.mock.ts）。
 */
import { computed, ref } from 'vue'
import { getIdentityTags, getProfile } from '@/services/user'
import type { IdentityTag, RoleCode, User } from '@/types'

export function useMyProfile() {
  const loading = ref(true)
  const loadError = ref(false)
  const profile = ref<User | null>(null)
  /** 后台身份字典（§5.1.2）：身份行/编辑选择取双语 label。 */
  const tags = ref<IdentityTag[]>([])
  /** dev 预览：?role= 覆盖角色（仅验证开关显隐）。 */
  const previewRole = ref<RoleCode | null>(null)

  /** 是否嘉宾（角色，非身份标签）：决定编辑页「公开我的名片」开关显隐（AC#3）。 */
  const isGuest = computed<boolean>(() => {
    const role = previewRole.value || profile.value?.effectiveRoleCode
    return role === 'guest'
  })

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      const [me, dict] = await Promise.all([getProfile(), getIdentityTags()])
      profile.value = me
      tags.value = dict
    } catch {
      loadError.value = true
    } finally {
      loading.value = false
    }
  }

  return { loading, loadError, profile, tags, previewRole, isGuest, load }
}
