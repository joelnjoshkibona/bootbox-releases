import { orgPath } from '@/app/lib/menus'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/** The user's language for the guide and the links inside the organization's frame. */
export function useHelpNav() {
  const route = useRoute()
  const router = useRouter()
  const { locale } = useI18n()
  const slug = computed(() => String(route.params.org))
  const lang = computed(() => String(locale.value).slice(0, 2))
  const helpPath = (id: string) => router.resolve(orgPath(slug.value, `/help/${id}`)).href
  const openArticle = (id: string) => router.push(orgPath(slug.value, `/help/${id}`))
  const openAll = () => router.push(orgPath(slug.value, '/help'))
  return { slug, lang, helpPath, openArticle, openAll }
}
