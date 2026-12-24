<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { DatePicker } from '@/components/app/date-picker'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { announcementsApi, type RoleOption } from '@/modules/notifications/pages/notificationsAdmin'

/*
 * Send an announcement (prototype NotificationsPage, its dialog): one message to everyone or to chosen roles, in the
 * app and by the channels picked (quiet hours apply), now or at a set time. Everyone is every role of the organization.
 */
const props = defineProps<{ open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; sent: [scheduled: boolean, reach: string] }>()
const { t } = useI18n()

const roles = ref<RoleOption[]>([])
onMounted(() => void announcementsApi.roles().then((r) => (roles.value = r)).catch(() => undefined))
const A = reactive({ title: '', message: '', to: 'everyone' as 'everyone' | 'roles', picked: [] as number[], when: 'now' as 'now' | 'later', day: '', time: '09:00', email: true, sms: false, push: false })
const busy = ref(false)
/** Writing one waits for approval: once approved it is a draft in the list, sent from there. */
const auth = useAuthStore()
const waits = computed(() => auth.waits('Announcements.create'))
const error = ref('')
watch(
  () => props.open,
  (v) => {
    if (v) Object.assign(A, { title: '', message: '', to: 'everyone', picked: [], when: 'now', day: '', time: '09:00', email: true, sms: false, push: false })
    error.value = ''
  },
)
const TIMES = Array.from({ length: 48 }, (_, i) => `${String(Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`).map((v) => ({ value: v, label: v }))
const today = new Date().toISOString().slice(0, 10)
/** The chosen moment, in the user's own time zone. */
const at = computed(() => (A.day ? new Date(`${A.day}T${A.time}:00`).getTime() : 0))
const toggle = (id: number) => (A.picked = A.picked.includes(id) ? A.picked.filter((x) => x !== id) : [...A.picked, id])
const chosen = computed(() => (A.to === 'everyone' ? roles.value.map((r) => r.id) : A.picked))
const ready = computed(() => !!A.title.trim() && !!A.message.trim() && chosen.value.length > 0 && (A.when === 'now' || (!!A.day && at.value > Date.now())))

async function send() {
  if (!ready.value || busy.value) return
  busy.value = true
  error.value = ''
  try {
    await announcementsApi.send({
      title: A.title.trim(),
      message: A.message.trim(),
      roles: chosen.value,
      channels: [A.email && 'email', A.sms && 'sms', A.push && 'push'].filter(Boolean) as string[],
      at: A.when === 'later' ? new Date(at.value).toISOString() : null,
    })
    const reach = A.to === 'everyone' ? t('notifications.announce.everyone') : roles.value.filter((r) => A.picked.includes(r.id)).map((r) => r.name).join(', ')
    emit('sent', A.when === 'later', reach)
    emit('update:open', false)
  } catch (e) {
    if (e instanceof NotSavedYet) return void (e.sent && emit('update:open', false)) // the request holds it
    error.value = e instanceof ApiError && e.message ? e.message : t('notifications.failed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppDialog :open="open" :title="t('notifications.announce.title')" :description="t('notifications.announce.body')" @update:open="emit('update:open', $event)">
    <div class="grid gap-1.5"><Label for="an-t">{{ t('notifications.announce.titleLabel') }}</Label><Input id="an-t" v-model="A.title" :placeholder="t('notifications.announce.titleHint')" /></div>
    <div class="grid gap-1.5"><Label for="an-m">{{ t('notifications.announce.message') }}</Label><Textarea id="an-m" v-model="A.message" :rows="4" :placeholder="t('notifications.announce.messageHint')" /></div>
    <div class="grid gap-1.5">
      <Label>{{ t('notifications.announce.who') }}</Label>
      <div class="flex gap-2" role="radiogroup" :aria-label="t('notifications.announce.who')">
        <Button size="sm" role="radio" :aria-checked="A.to === 'everyone'" :variant="A.to === 'everyone' ? 'default' : 'outline'" @click="A.to = 'everyone'">{{ t('notifications.announce.everyone') }}</Button>
        <Button size="sm" role="radio" :aria-checked="A.to === 'roles'" :variant="A.to === 'roles' ? 'default' : 'outline'" @click="A.to = 'roles'">{{ t('notifications.announce.byRole') }}</Button>
      </div>
      <div v-if="A.to === 'roles'" class="flex flex-wrap gap-1.5">
        <button v-for="r in roles" :key="r.id" type="button" :aria-pressed="A.picked.includes(r.id)" :class="['h-8 rounded-md border px-2.5 text-xs font-medium', A.picked.includes(r.id) ? 'border-primary bg-primary/10 text-primary' : 'text-muted-foreground']" @click="toggle(r.id)">{{ r.name }}</button>
      </div>
    </div>
    <div class="grid gap-1.5">
      <Label>{{ t('notifications.announce.also') }}</Label>
      <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
        <label class="flex items-center gap-2"><Switch v-model="A.email" :aria-label="t('notifications.channels.email')" />{{ t('notifications.channels.email') }}</label>
        <label class="flex items-center gap-2"><Switch v-model="A.sms" :aria-label="t('notifications.channels.sms')" />{{ t('notifications.channels.sms') }}</label>
        <label class="flex items-center gap-2"><Switch v-model="A.push" :aria-label="t('notifications.channels.push')" />{{ t('notifications.channels.push') }}</label>
      </div>
      <p class="text-xs text-muted-foreground">{{ t('notifications.announce.inApp') }}</p>
    </div>
    <div v-if="!waits" class="grid gap-1.5">
      <Label>{{ t('notifications.announce.when') }}</Label>
      <div class="flex flex-wrap items-center gap-2">
        <Button size="sm" :variant="A.when === 'now' ? 'default' : 'outline'" :aria-pressed="A.when === 'now'" @click="A.when = 'now'">{{ t('notifications.announce.now') }}</Button>
        <Button size="sm" :variant="A.when === 'later' ? 'default' : 'outline'" :aria-pressed="A.when === 'later'" @click="A.when = 'later'">{{ t('notifications.announce.later') }}</Button>
        <template v-if="A.when === 'later'">
          <div class="w-40"><DatePicker v-model="A.day" size="sm" :min="today" :label="t('notifications.announce.day')" /></div>
          <div class="w-24"><Select v-model="A.time" size="sm" :options="TIMES" :aria-label="t('notifications.announce.at')" /></div>
        </template>
      </div>
    </div>
    <p v-if="waits" class="text-xs text-muted-foreground">{{ t('notifications.announce.waits') }}</p>
    <p v-if="error" class="flex items-start gap-2 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ error }}</p>
    <template #footer>
      <Button :disabled="!ready || busy" @click="send"><Icon :name="busy ? 'LoaderCircle' : waits ? 'Stamp' : 'Megaphone'" :size="15" :class="busy && 'animate-spin'" />{{ waits ? t('forms.requestCreate') : A.when === 'later' ? t('notifications.announce.schedule') : t('notifications.announce.send') }}</Button>
    </template>
  </AppDialog>
</template>
