/**
 * 场馆服务页（US-070 venue-service.html）状态 composable。
 *
 * 一次拉 getVenueConfig，复用 dining / hotels / services（与 US-069 venue-nav 同源 CMS 配置）。
 * loading / loadError / isEmpty 三态（餐饮 + 酒店 + 服务全空才算空）。
 * 翻 VITE_USE_MOCK=false 即接真后端，签名不变。
 */
import { ref, computed } from 'vue'
import { getVenueConfig } from '@/services/venue'
import type { VenueConfig, VenueDining, VenueHotel, VenueService } from '@/types'

export function useVenueService() {
  const loading = ref(true)
  const loadError = ref(false)
  const config = ref<VenueConfig | null>(null)

  const dining = computed<VenueDining[]>(() => config.value?.dining ?? [])
  const hotels = computed<VenueHotel[]>(() => config.value?.hotels ?? [])
  const services = computed<VenueService[]>(() => config.value?.services ?? [])
  const isEmpty = computed(
    () => dining.value.length === 0 && hotels.value.length === 0 && services.value.length === 0,
  )

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = false
    try {
      config.value = await getVenueConfig()
    } catch {
      loadError.value = true
      config.value = null
    } finally {
      loading.value = false
    }
  }

  return { loading, loadError, config, dining, hotels, services, isEmpty, load }
}
