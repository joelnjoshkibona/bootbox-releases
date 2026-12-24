<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { api, API_URL } from '@/app/lib/api'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

// The other ways to sign in the server is set up for (Google first), under the sign-in form and on an invitation.
// None set up: nothing shows. The browser leaves for the provider and comes back to /login/<method>.
interface Method { key: string; label: string }

const props = defineProps<{ disabled?: boolean }>()
const { t } = useI18n()
const route = useRoute()
const methods = ref<Method[]>([])

onMounted(async () => {
  try {
    methods.value = (await api<{ data: Method[] }>('/auth/methods')).data ?? []
  } catch {
    methods.value = [] // the password form still works
  }
})

function go(m: Method) {
  const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : ''
  window.location.assign(`${API_URL}/auth/${m.key}/redirect${redirect ? `?redirect=${encodeURIComponent(redirect)}` : ''}`)
}
</script>

<template>
  <template v-if="methods.length">
    <div class="flex items-center gap-3 text-xs text-muted-foreground"><span class="h-px flex-1 bg-border" />{{ t('auth.methods.or') }}<span class="h-px flex-1 bg-border" /></div>
    <Button v-for="m in methods" :key="m.key" type="button" variant="outline" class="!h-11" :disabled="props.disabled" :data-method="m.key" @click="go(m)">
      <svg v-if="m.key === 'google'" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="#4285F4" d="M22.6 12.3c0-.8-.1-1.5-.2-2.3H12v4.3h6c-.3 1.4-1 2.5-2.2 3.3v2.8h3.6c2.1-1.9 3.2-4.8 3.2-8.1z" /><path fill="#34A853" d="M12 23c3 0 5.5-1 7.4-2.7l-3.6-2.8c-1 .7-2.3 1.1-3.8 1.1-2.9 0-5.4-2-6.3-4.6H2v2.9C3.8 20.5 7.6 23 12 23z" /><path fill="#FBBC05" d="M5.7 14c-.2-.7-.4-1.4-.4-2s.1-1.4.4-2V7.1H2C1.4 8.6 1 10.2 1 12s.4 3.4 1 4.9L5.7 14z" /><path fill="#EA4335" d="M12 5.4c1.6 0 3.1.6 4.3 1.7l3.2-3.2C17.5 2 15 1 12 1 7.6 1 3.8 3.5 2 7.1L5.7 10c.9-2.6 3.4-4.6 6.3-4.6z" /></svg>
      {{ m.key === 'google' ? t('auth.methods.google') : m.label }}
    </Button>
  </template>
</template>
