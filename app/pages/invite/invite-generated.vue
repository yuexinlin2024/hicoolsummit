<!--
  HICOOL 2026 · 生成邀请码页（US-047）

  原型基线：E:\AI\summit_html_codex\invite-generated.html（逐区块/控件/状态/文案 1:1 还原）。
  - 顶部品牌渐变标题栏「观众邀请」（非 tab 页，自「观众邀请」设置页 navigateTo 进入，保留返回箭头）；
    原型右侧的「i」装饰图标无功能 → 不渲染（沿用「不臆造无功能控件」口径）；
    原型底部 4 项假底栏不渲染（非 tab 页，同登录/详情/US-046 口径）。
  - 当前设置标签行：页面类型 / 页面语种 / 跳转页面 三枚标签 + 「修改设置」（返回上一页设置页）；
  - 二维码卡片：二维码（内容 = 邀请链接）+ 主副标题文案；
  - 邀请链接区：链接图标 + 链接（省略号）+ 复制；
  - 底部双按钮：分享邀请 + 保存图片。

  业务行为（以 PRD/AC 为准）：
  - 生成邀请链接 + 二维码（二维码内容 = 邀请链接，QrCode 由 qrContent 派生确定性矩阵，四端稳）；
    生成走 invite service generateInvite（翻 VITE_USE_MOCK=false 即接真后端，签名不变）。
  - 生成参数来自上游「观众邀请」设置页的 query（pageType/lang/targetPage）；缺省回退默认（H5/中文/报名页面），
    便于直达 / dev 预览（?pageType=mp&lang=en&targetPage=...）。
  - 复制走 uni.setClipboardData；分享、保存图片属端能力 / 第三方能力（真实 saveImageToPhotosAlbum 需 canvas 快照、
    系统/微信分享需端能力），本期 comingSoon Toast 降级（同保利威/导航/US-041 保存图片口径）。
  - 与 US-046 关系：US-046 audience-invite.vue 在【设置页内联】展示生成结果（1:1 原型 audience-invite.html）；
    本页是原型独立页 invite-generated.html 的 1:1 还原（区别：底部为「保存图片」而非「重新生成」、二维码带副标题、链接前置链接图标），
    两者是同一「生成邀请」能力的两种原型渲染，均消费 generateInvite + QrCode + 复制/分享降级——有意决策（同 register-success 备用页可达不强链口径）。
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useI18n } from 'vue-i18n'
import { generateInvite } from '@/services/invite'
import { pickText } from '@/utils/lang'
import {
  DEFAULT_LANG,
  DEFAULT_PAGE_TYPE,
  DEFAULT_TARGET_PAGE,
  langLabel,
  pageTypeLabel,
  targetPageLabel,
} from '@/data/invite'
import type { InviteParams, InvitePageType, InviteResult, Lang } from '@/types'

const { t, locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

// 生成参数（来自上游设置页 query；缺省回退默认，便于直达 / 预览）。本页不在此改设置——「修改设置」回上一页。
const params = reactive<InviteParams>({
  pageType: DEFAULT_PAGE_TYPE,
  lang: DEFAULT_LANG,
  targetPage: DEFAULT_TARGET_PAGE,
})

const loading = ref(true)
const loadError = ref(false)
const result = ref<InviteResult | null>(null)

async function load(): Promise<void> {
  loading.value = true
  loadError.value = false
  try {
    result.value = await generateInvite({ ...params })
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

// 当前设置标签（读 params；本页 params 来自上游一次性传入，不在本页改）。
const tagPageType = computed(() => pickText(pageTypeLabel(params.pageType), lang.value))
const tagLang = computed(() => pickText(langLabel(params.lang), lang.value))
const tagTargetPage = computed(() => pickText(targetPageLabel(params.targetPage), lang.value))

// 轻提示（瞬时反馈，非表单错误）。
const toast = reactive({ show: false, msg: '' })
function showToast(msg: string): void {
  toast.msg = msg
  toast.show = true
}

function onCopy(): void {
  const link = result.value?.link
  if (!link) return
  uni.setClipboardData({
    data: link,
    success: () => showToast(t('audienceInvite.copied')),
    fail: () => showToast(t('audienceInvite.copyError')),
  })
}

function onShare(): void {
  showToast(t('audienceInvite.shareComingSoon'))
}

function onSaveImage(): void {
  showToast(t('audienceInvite.saveImageComingSoon'))
}

/** 修改设置：返回上一页（观众邀请设置页），无上一页则跳转过去。 */
function onEditSettings(): void {
  uni.navigateBack({
    delta: 1,
    fail: () => {
      uni.navigateTo({ url: '/pages/invite/audience-invite' })
    },
  })
}

onLoad((query) => {
  if (query?.pageType) params.pageType = String(query.pageType) as InvitePageType
  if (query?.lang) params.lang = query.lang === 'en' ? 'en' : 'zh'
  if (query?.targetPage) params.targetPage = decodeURIComponent(String(query.targetPage))
  load()
})
</script>

<template>
  <view class="gen">
    <!-- 顶部品牌标题栏（非 tab 页：保留返回箭头；原型「i」装饰图标不渲染） -->
    <AppNavBar :title="t('audienceInvite.navTitle')" />

    <!-- 加载：骨架屏 -->
    <view v-if="loading" class="gen__loading">
      <Skeleton variant="card" :count="2" />
    </view>

    <!-- 生成失败：可重试 -->
    <ErrorState
      v-else-if="loadError"
      :text="t('audienceInvite.generateError')"
      :retry-text="t('common.retry')"
      @retry="load"
    />

    <!-- 正常：生成结果 -->
    <template v-else-if="result">
      <!-- 当前设置标签行 -->
      <view class="tags-row">
        <text class="tags-row__chip">{{ tagPageType }}</text>
        <text class="tags-row__chip">{{ tagLang }}</text>
        <text class="tags-row__chip">{{ tagTargetPage }}</text>
        <view class="tags-row__spacer" />
        <text class="tags-row__modify" @tap="onEditSettings">{{
          t('audienceInvite.editSettings')
        }}</text>
      </view>

      <!-- 二维码卡片（二维码内容 = 邀请链接） -->
      <view class="qr-card">
        <view class="qr-card__frame">
          <QrCode :content="result.qrContent" :size="180" />
        </view>
        <text class="qr-card__caption">{{ t('audienceInvite.qrHint') }}</text>
        <text class="qr-card__sub">{{ t('audienceInvite.qrSub') }}</text>
      </view>

      <!-- 邀请链接区 -->
      <view class="link-section">
        <text class="link-section__label">{{ t('audienceInvite.linkLabel') }}</text>
        <view class="link-row">
          <view class="link-row__icon">
            <Icon name="link" :size="16" color="#9ca3af" />
          </view>
          <text class="link-row__url">{{ result.link }}</text>
          <view
            class="link-row__copy"
            hover-class="link-row__copy--press"
            :hover-stay-time="80"
            @tap="onCopy"
          >
            <text class="link-row__copy-text">{{ t('audienceInvite.copy') }}</text>
          </view>
        </view>
      </view>

      <!-- 底部双按钮（分享邀请 flex 1.5 / 保存图片 flex 1） -->
      <view class="actions">
        <view class="actions__share">
          <AppButton type="primary" size="lg" block gradient @click="onShare">
            {{ t('audienceInvite.share') }}
          </AppButton>
        </view>
        <view class="actions__save">
          <AppButton type="ghost" size="lg" block @click="onSaveImage">
            {{ t('audienceInvite.saveImage') }}
          </AppButton>
        </view>
      </view>
    </template>

    <Toast v-model:visible="toast.show" :message="toast.msg" />
  </view>
</template>

<style lang="scss" scoped>
.gen {
  min-height: 100vh;
  background: $color-bg-page;
  padding-bottom: calc(env(safe-area-inset-bottom) + #{$space-10});

  &__loading {
    padding: $space-4 rpx(14) 0;
  }
}

/* 当前设置标签行 */
.tags-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: $space-2;
  padding: $space-3 rpx(14);

  &__chip {
    padding: rpx(4) $space-3;
    border-radius: $radius-pill;
    border: $hairline;
    background: $color-surface;
    @include text($fs-caption, 1.4, $fw-regular, $color-text-secondary);
  }

  &__spacer {
    flex: 1;
  }

  &__modify {
    @include text($fs-caption, 1.4, $fw-medium, $color-brand-primary);
  }
}

/* 二维码卡片 */
.qr-card {
  margin: 0 rpx(14);
  padding: $space-6 $space-4;
  border-radius: $radius-lg;
  background: $color-surface;
  box-shadow: $elev-1;
  display: flex;
  flex-direction: column;
  align-items: center;

  &__frame {
    padding: $space-3;
    border-radius: $radius-md;
    background: $color-surface;
  }

  &__caption {
    margin-top: $space-4;
    text-align: center;
    @include text($fs-body, 1.4, $fw-bold, $color-brand-primary);
  }

  &__sub {
    margin-top: $space-1;
    text-align: center;
    @include text($fs-caption, $lh-caption, $fw-regular, $color-text-tertiary);
  }
}

/* 邀请链接区 */
.link-section {
  margin: $space-3 rpx(14) 0;

  &__label {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-caption, 1, $fw-regular, $color-text-secondary);
  }
}

.link-row {
  display: flex;
  align-items: center;
  gap: $space-2;
  padding: rpx(10) rpx(14);
  border-radius: $radius-md;
  background: $color-surface;
  box-shadow: $elev-1;

  &__icon {
    flex-shrink: 0;
    display: flex;
    align-items: center;
  }

  &__url {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    @include text($fs-caption, 1.4, $fw-regular, $color-brand-primary);
  }

  &__copy {
    flex-shrink: 0;
    padding: $space-2 $space-4;
    border-radius: $radius-sm;
    background: $gradient-brand;
    transition: opacity $motion-fast $ease-standard;

    &--press {
      opacity: 0.9;
    }
  }

  &__copy-text {
    @include text($fs-caption, 1, $fw-semibold, $color-text-inverse);
  }
}

/* 底部双按钮 */
.actions {
  display: flex;
  gap: $space-3;
  margin: $space-4 rpx(14) 0;

  &__share {
    flex: 1.5;
  }

  &__save {
    flex: 1;
  }
}
</style>
