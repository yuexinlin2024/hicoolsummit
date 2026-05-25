<!--
  HICOOL 2026 · 编辑资料页 —— US-072
  1:1 还原 E:\AI\summit_html_codex\my-profile-edit.html：
    品牌渐变顶栏（返回 + 标题「我的资料」）→ 头像编辑区（头像 + 相机角标 + 「修改头像」）
    → 表单卡（身份选择 / 姓名 / 单位 / 职务 / 手机 / 邮箱 / 简介 / 嘉宾「公开我的名片」开关）→ 固定保存栏。
  数据走 useMyProfile（getProfile + getIdentityTags）回填表单，提交走 updateProfile（VITE_USE_MOCK 下命中 mock）。

  有意取舍（业务规则看 PRD、布局交互看原型，见进度日志）：
   - 身份【选择集合】走 getIdentityTags() §5.1.2 标准 8 项（创业者/投资机构/政府/大企业/媒体/高校/观众/其他），
     不用原型下拉里的「嘉宾/大机构/大学」（嘉宾是角色非身份标签，大机构/大学按标准集归一）；选择 UI 复用既有
     IdentitySheet 底部面板（行 + 下拉箭头布局 1:1 原型，控件用本工程既定身份选择范式而非 inline dropdown）。
   - 「公开我的名片」开关仅【嘉宾角色】(isGuest=effectiveRoleCode==='guest') 显示（AC#3）；原型把它绑在身份下拉
     「嘉宾」项是把角色当身份，本页按角色门控，与身份标签选择无关。
   - 手机（脱敏）/邮箱为账号级标识字段：手机改需短信验证、邮箱属账号标识，ProfileUpdate 契约不含二者 →
     本页【只读展示】，可编辑字段=头像/身份/姓名/单位/职务/简介/(嘉宾)公开名片。
   - 原型顶栏右侧两枚装饰图标（more/info）无功能、底部 4 项假底栏（脚手架）→ 均不渲染（同既有口径）。
  dev 预览：?role=audience|exhibitor|staff（放 hash 段）覆盖角色，验证开关按角色显隐（真实由后端 effectiveRoleCode 驱动）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { useMyProfile } from '@/composables/useMyProfile'
import { updateProfile } from '@/services/user'
import { ApiError } from '@/utils/request'
import { pickText } from '@/utils/lang'
import type { IdentityTagCode, Lang, ProfileUpdate, RoleCode } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const { loading, loadError, profile, tags, previewRole, isGuest, load } = useMyProfile()

const saving = ref(false)
const sheetVisible = ref(false)
const otherText = ref('')

const form = reactive({
  avatar: '',
  identity: 'entrepreneur' as IdentityTagCode,
  name: '',
  company: '',
  title: '',
  bio: '',
})
/** 仅嘉宾：「公开我的名片」开关值。 */
const cardPublic = ref(true)

/** 身份选择面板选项（§5.1.2 归一 8 项）。 */
const identityOptions = computed(() =>
  tags.value.map((tag) => ({ value: tag.code, label: pickText(tag.label, lang.value) })),
)
/** 当前选中身份展示文案。 */
const identityLabel = computed(() => {
  const found = tags.value.find((tag) => tag.code === form.identity)
  return found ? pickText(found.label, lang.value) : ''
})

const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

/** 加载资料并回填表单。 */
async function init(): Promise<void> {
  await load()
  const p = profile.value
  if (!p) return
  form.avatar = p.avatar || ''
  form.identity = p.identityTags?.[0] || 'entrepreneur'
  form.name = p.name || ''
  form.company = p.company || ''
  form.title = p.title || ''
  form.bio = p.bio || ''
  cardPublic.value = p.cardPublic ?? true
}

function openIdentitySheet(): void {
  sheetVisible.value = true
}
function onIdentityChange(value: string): void {
  form.identity = value as IdentityTagCode
}

/** 头像上传：选图后本地预览；真实上传走 US-100，此处先回填临时路径（同 profile-setup）。 */
function onChooseAvatar(): void {
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: (res) => {
      const paths = (res.tempFilePaths as string[]) || []
      if (paths.length) form.avatar = paths[0]
    },
    fail: () => {
      /* 用户取消选择不提示 */
    },
  })
}

function toggleCardPublic(): void {
  cardPublic.value = !cardPublic.value
}

async function onSave(): Promise<void> {
  if (saving.value || loading.value) return
  saving.value = true
  try {
    const patch: ProfileUpdate = {
      avatar: form.avatar,
      name: form.name.trim(),
      company: form.company.trim(),
      title: form.title.trim(),
      bio: form.bio.trim(),
      identityTags: [form.identity],
    }
    // 仅嘉宾携带「公开我的名片」（非嘉宾无此开关）。
    if (isGuest.value) patch.cardPublic = cardPublic.value
    await updateProfile(patch)
    showToast(t('myProfile.saved'))
    setTimeout(() => {
      uni.navigateBack({ delta: 1, fail: () => uni.switchTab({ url: '/pages/mine/mine' }) })
    }, 900)
  } catch (err: unknown) {
    showToast(err instanceof ApiError ? err.message : t('common.networkError'))
  } finally {
    saving.value = false
  }
}

onLoad((query) => {
  const r = query?.role
  const roles: RoleCode[] = ['audience', 'guest', 'exhibitor', 'staff']
  if (typeof r === 'string' && (roles as string[]).includes(r)) previewRole.value = r as RoleCode
  init()
})
</script>

<template>
  <view class="profile-edit">
    <AppNavBar :title="t('myProfile.navTitle')" />

    <!-- 加载骨架 -->
    <view v-if="loading" class="profile-edit__loading">
      <Skeleton :count="6" :rows="1" avatar />
    </view>

    <!-- 加载失败可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('myProfile.loadFailed')"
      :retry-text="t('common.retry')"
      @retry="init"
    />

    <template v-else>
      <!-- 头像编辑区 -->
      <view class="avatar-edit">
        <view class="avatar-edit__wrapper" hover-class="is-pressed" :hover-stay-time="80" @tap="onChooseAvatar">
          <Avatar :src="form.avatar" :name="form.name" :size="72" />
          <view class="avatar-edit__badge">
            <Icon name="edit" :size="12" color="#ffffff" />
          </view>
        </view>
        <text class="avatar-edit__text" @tap="onChooseAvatar">{{ t('myProfile.editAvatar') }}</text>
      </view>

      <!-- 表单卡 -->
      <view class="form-card">
        <!-- 身份选择行 -->
        <view
          class="identity-row"
          hover-class="is-pressed"
          :hover-stay-time="80"
          @tap="openIdentitySheet"
        >
          <text class="identity-row__label">{{ t('myProfile.keyIdentity') }}</text>
          <view class="identity-row__right">
            <text class="identity-row__value">{{ identityLabel }}</text>
            <view class="identity-row__arrow" :class="{ 'is-open': sheetVisible }">
              <Icon name="arrowDown" :size="16" color="#9ca3af" />
            </view>
          </view>
        </view>

        <!-- 姓名 -->
        <view class="form-field">
          <text class="form-field__label">{{ t('myProfile.keyName') }}</text>
          <input
            v-model="form.name"
            class="form-field__input"
            type="text"
            :placeholder="t('myProfile.namePlaceholder')"
            placeholder-class="form-field__ph"
          />
        </view>

        <!-- 单位 -->
        <view class="form-field">
          <text class="form-field__label">{{ t('myProfile.keyCompany') }}</text>
          <input
            v-model="form.company"
            class="form-field__input"
            type="text"
            :placeholder="t('myProfile.companyPlaceholder')"
            placeholder-class="form-field__ph"
          />
        </view>

        <!-- 职务 -->
        <view class="form-field">
          <text class="form-field__label">{{ t('myProfile.keyTitle') }}</text>
          <input
            v-model="form.title"
            class="form-field__input"
            type="text"
            :placeholder="t('myProfile.titlePlaceholder')"
            placeholder-class="form-field__ph"
          />
        </view>

        <!-- 手机（账号标识·只读展示） -->
        <view class="form-field">
          <text class="form-field__label">{{ t('myProfile.keyMobile') }}</text>
          <input
            class="form-field__input form-field__input--readonly"
            type="text"
            :value="profile?.mobile || ''"
            :disabled="true"
          />
        </view>

        <!-- 邮箱（账号标识·只读展示） -->
        <view class="form-field">
          <text class="form-field__label">{{ t('myProfile.keyEmail') }}</text>
          <input
            class="form-field__input form-field__input--readonly"
            type="text"
            :value="profile?.email || ''"
            :disabled="true"
          />
        </view>

        <!-- 简介 -->
        <view class="form-field">
          <text class="form-field__label">{{ t('myProfile.keyBio') }}</text>
          <textarea
            v-model="form.bio"
            class="form-field__textarea"
            :placeholder="t('myProfile.bioPlaceholder')"
            placeholder-class="form-field__ph"
            :auto-height="false"
          />
        </view>

        <!-- 嘉宾：公开我的名片开关（AC#3，仅嘉宾角色） -->
        <view v-if="isGuest" class="switch-field">
          <view class="switch-field__info">
            <text class="switch-field__title">{{ t('myProfile.cardPublicTitle') }}</text>
            <text class="switch-field__desc">{{ t('myProfile.cardPublicDesc') }}</text>
          </view>
          <view
            class="switch-toggle"
            :class="{ 'is-on': cardPublic }"
            hover-class="is-pressed"
            :hover-stay-time="80"
            @tap="toggleCardPublic"
          >
            <view class="switch-toggle__thumb" />
          </view>
        </view>
      </view>
    </template>

    <!-- 固定保存栏 -->
    <view class="save-bar">
      <AppButton
        type="primary"
        size="lg"
        block
        gradient
        :loading="saving"
        :disabled="loading || loadError"
        @click="onSave"
      >
        {{ t('myProfile.saveBtn') }}
      </AppButton>
    </view>

    <!-- 身份选择面板 -->
    <IdentitySheet
      v-model:visible="sheetVisible"
      :model-value="form.identity"
      v-model:other-text="otherText"
      :options="identityOptions"
      :title="t('myProfile.identitySheetTitle')"
      :other-placeholder="t('myProfile.identityOtherPlaceholder')"
      @update:model-value="onIdentityChange"
    />

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.profile-edit {
  min-height: 100vh;
  background: $color-bg-page;
  // 留出固定保存栏空间（按钮 + 上下内边距 + 安全区）
  padding-bottom: calc(env(safe-area-inset-bottom) + #{rpx(96)});

  &__loading {
    padding: $space-3 $space-4;
  }
}

/* ── 头像编辑区 ── */
.avatar-edit {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: rpx(24) 0 rpx(20);
  background: $color-surface;

  &__wrapper {
    position: relative;
    line-height: 0;

    &.is-pressed {
      opacity: 0.85;
    }
  }

  &__badge {
    position: absolute;
    right: rpx(-2);
    bottom: rpx(-2);
    display: flex;
    align-items: center;
    justify-content: center;
    width: rpx(22);
    height: rpx(22);
    border-radius: $radius-pill;
    background: $color-brand-primary;
    border: rpx(2) solid $color-surface;
  }

  &__text {
    margin-top: $space-2;
    @include text($fs-caption, 1.4, $fw-regular, $color-brand-primary);
  }
}

/* ── 表单卡 ── */
.form-card {
  margin: $space-3 rpx(14) 0;
  border-radius: $radius-md;
  background: $color-surface;
}

/* 身份选择行 */
.identity-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: rpx(14) $space-4;
  border-bottom: $border-width solid #f3f4f6;
  border-radius: $radius-md $radius-md 0 0;

  &.is-pressed {
    background: $color-bg-subtle;
  }

  &__label {
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
  }

  &__right {
    display: flex;
    align-items: center;
    gap: rpx(6);
  }

  &__value {
    @include text($fs-body, 1.5, $fw-medium, $color-text-title);
  }

  &__arrow {
    display: flex;
    align-items: center;
    transition: transform $motion-base $ease-standard;

    &.is-open {
      transform: rotate(180deg);
    }
  }
}

/* 表单字段（label 在上 + 底部下划线输入） */
.form-field {
  padding: 0 $space-4;
  border-top: $border-width solid #f3f4f6;

  &__label {
    display: block;
    padding-top: rpx(14);
    @include text($fs-caption, 1.5, $fw-regular, $color-text-tertiary);
  }

  &__input {
    width: 100%;
    // uni-app H5 把 <input> 编译成 <uni-input>：内层 .uni-input-input 的 height:100%
    // 会对父级 content-height 求值。仅用 padding 撑高时父级 content-height=0 → 内层塌缩为 0
    // 并 overflow:clip 裁掉文本（绑定值/输入均不可见）。须设【显式 height】打破该循环依赖，
    // 让内层有空间渲染（沿用登录页 .login__input height:rpx(48) 已生效的范式）。
    height: rpx(44);
    margin-top: rpx(4);
    box-sizing: border-box;
    padding: 0;
    border-bottom: rpx(2) solid #d1d5db;
    background: transparent;
    @include text($fs-body, 1.5, $fw-regular, $color-text-title);

    &--readonly {
      color: $color-text-tertiary;
    }
  }

  &__textarea {
    width: 100%;
    min-height: rpx(80);
    padding: rpx(10) 0 rpx(12);
    border-bottom: rpx(2) solid #d1d5db;
    background: transparent;
    box-sizing: border-box;
    @include text($fs-body, 1.5, $fw-regular, $color-text-title);
  }

  &__ph {
    color: $color-text-tertiary;
  }
}

/* 嘉宾：公开我的名片开关 */
.switch-field {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: $space-3;
  padding: rpx(14) $space-4;
  border-top: $border-width solid #f3f4f6;

  &__info {
    flex: 1;
    min-width: 0;
  }

  &__title {
    display: block;
    @include text($fs-body, 1.5, $fw-semibold, $color-text-title);
  }

  &__desc {
    display: block;
    margin-top: $space-1;
    @include text($fs-caption, 1.6, $fw-regular, $color-text-tertiary);
  }
}

.switch-toggle {
  position: relative;
  flex-shrink: 0;
  width: rpx(48);
  height: rpx(28);
  border-radius: $radius-pill;
  background: #d1d5db;
  transition: background $motion-base $ease-standard;

  &.is-on {
    background: $color-brand-primary;
  }

  &.is-pressed {
    opacity: 0.9;
  }

  &__thumb {
    position: absolute;
    top: rpx(3);
    left: rpx(3);
    width: rpx(22);
    height: rpx(22);
    border-radius: $radius-pill;
    background: $color-surface;
    box-shadow: 0 rpx(1) rpx(4) rgba(0, 0, 0, 0.15);
    transition: transform $motion-base $ease-standard;
  }

  &.is-on .switch-toggle__thumb {
    transform: translateX(#{rpx(20)});
  }
}

/* ── 固定保存栏 ── */
.save-bar {
  position: fixed;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: $z-sticky;
  width: 100%;
  max-width: $page-max-width;
  padding: $space-3 $space-4;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-3});
  background: $color-surface;
  border-top: $hairline;
  box-sizing: border-box;
}
</style>
