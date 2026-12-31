<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { selectRows } from '@/app/lib/selectRows'
import { ApiError, api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { useMainRoles } from '@/modules/users/pages/mainRoles'
import type { InviteResult, MainRoleKey } from '@/modules/users/pages/types'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDraft } from '@/app/draft/useDraft'
import { INPUT } from '@/app/lib/systemInput'
import { DraftBanner } from '@/components/app/phone-app'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Label from '@/components/ui/Label.vue'
import Seg from '@/components/ui/Seg.vue'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * Invite someone (prototype Users, Invite someone): one "Email or phone" field, the main role and where they work
 * (the first location picked is their primary one). POST /users/invite. With no SMS sender the answer carries the link,
 * which is shown to copy instead of the toast. Only an owner can invite an owner.
 */
const props = defineProps<{ open: boolean; isOwner: boolean }>()
const emit = defineEmits<{ close: []; invited: [r: InviteResult] }>()
const { t } = useI18n()

const contact = ref('')
const { load, offered, starting, nameOf } = useMainRoles()
const role = ref<MainRoleKey>(starting.value)
const places = ref<{ value: string; label: string }[]>([])
const picked = ref<string[]>([])
const sending = ref(false)
const failure = ref('')
const errors = ref<Record<string, string>>({})
const link = ref('')
const copied = ref(false)

const tabs = computed(() => offered(props.isOwner).map((r) => ({ id: r.key, label: nameOf(r) })))
/* the server's list arrives after the sheet opens: it moves only a role nobody picked, or one no longer offered */
watch([starting, tabs], ([start], [was]) => {
  if (role.value === was || !tabs.value.some((r) => r.id === role.value)) role.value = start
})
const canSend = computed(() => contact.value.trim() !== '' && picked.value.length > 0 && !sending.value)

watch(() => props.open, async (o) => {
  if (!o) return
  contact.value = ''
  role.value = starting.value
  void load()
  failure.value = ''
  errors.value = {}
  link.value = ''
  copied.value = false
  try {
    places.value = (await selectRows('Locations')).map((r) => ({ value: r.value, label: r.label }))
  } catch {
    places.value = []
  }
  picked.value = places.value.length === 1 ? [places.value[0].value] : []
})
/** B5: what is typed here survives the app being killed (only the contact and the role: the places are asked for again). */
const draft = useDraft({
  key: () => 'users.invite',
  open: () => props.open,
  get: () => ({ contact: contact.value, role: role.value }),
  apply: (p) => {
    contact.value = p.contact
    role.value = p.role
  },
  isEmpty: (p) => p.contact.trim() === '',
})
const toggle = (v: string) => (picked.value = picked.value.includes(v) ? picked.value.filter((x) => x !== v) : [...picked.value, v])

async function send() {
  if (!canSend.value) return
  sending.value = true
  failure.value = ''
  errors.value = {}
  try {
    const res = payload<InviteResult>(await api('/users/invite', { method: 'POST', body: { contact: contact.value.trim(), main_role: role.value, locations: picked.value } }))
    emit('invited', res)
    await draft.done()
    if (res.delivery === 'link' && res.invite_link) link.value = res.invite_link
    else {
      toast(t('users.inviteDialog.sent'), t('users.inviteDialog.sentBody'), 'Send')
      emit('close')
    }
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && e.errors) {
      errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, Array.isArray(v) ? String(v[0]) : String(v)]))
      if (!Object.keys(errors.value).length) failure.value = e.message
    } else failure.value = t('users.inviteDialog.failed')
  } finally {
    sending.value = false
  }
}
async function copy() {
  try {
    await navigator.clipboard.writeText(link.value)
    copied.value = true
    toast(t('users.inviteDialog.copied'), '', 'Copy')
  } catch {
    /* clipboard blocked: the link stays selectable in the field */
  }
}
</script>

<template>
  <Sheet :open="open" :title="link ? t('users.inviteDialog.linkTitle') : t('phone.users.inviteTitle')" :sub="link ? t('users.inviteDialog.linkBody', { contact: contact.trim() }) : t('phone.users.inviteSub')" @close="emit('close')">
    <DraftBanner v-if="!link" :draft="draft" />
    <div v-if="link" class="px-4 pb-4">
      <input :value="link" readonly :class="[INPUT, 'text-xs']" :aria-label="t('users.inviteDialog.linkLabel')" @focus="($event.target as HTMLInputElement).select()" />
    </div>
    <div v-else class="space-y-3 px-4 pb-4">
      <div>
        <input v-model="contact" type="text" autocomplete="off" autocapitalize="off" inputmode="email" :placeholder="t('phone.users.contactPh')" :aria-label="t('users.inviteDialog.contact')" :class="INPUT" />
        <ErrorLine :show="!!errors.contact">{{ errors.contact }}</ErrorLine>
      </div>
      <Seg v-if="tabs.length <= 4" v-model="role" :tabs="tabs" />
      <!-- a product with more roles: they wrap, so each name stays whole -->
      <div v-else class="flex flex-wrap gap-2" role="radiogroup" :aria-label="t('users.panel.mainRole')"><button v-for="r in tabs" :key="r.id" type="button" role="radio" :aria-checked="role === r.id" :class="['press h-9 rounded-md px-4 text-sm font-medium', role === r.id ? 'bg-primary text-primary-foreground' : 'border bg-background']" @click="role = r.id">{{ r.label }}</button></div>
      <ErrorLine :show="!!errors.main_role">{{ errors.main_role }}</ErrorLine>
      <p class="text-xs text-muted-foreground">{{ t('users.inviteDialog.roleHelp') }}</p>
      <div v-if="places.length > 1">
        <Label>{{ t('users.inviteDialog.locations') }}</Label>
        <div class="flex flex-wrap gap-2"><button v-for="p in places" :key="p.value" type="button" role="checkbox" :aria-checked="picked.includes(p.value)" :class="['press h-9 rounded-md px-4 text-sm font-medium', picked.includes(p.value) ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground']" @click="toggle(p.value)">{{ p.label }}</button></div>
        <p class="mt-1.5 text-xs text-muted-foreground">{{ t('phone.users.locationsHelp') }}</p>
        <ErrorLine :show="!!errors.locations">{{ errors.locations }}</ErrorLine>
      </div>
      <ErrorLine :show="!!failure">{{ failure }}</ErrorLine>
    </div>
    <template #footer>
      <div v-if="link" class="grid grid-cols-[1fr_1fr] gap-2">
        <Btn v="outline" @click="copy">{{ copied ? t('users.inviteDialog.copied') : t('users.inviteDialog.copy') }}</Btn>
        <Btn @click="emit('close')">{{ t('users.inviteDialog.done') }}</Btn>
      </div>
      <Btn v-else full :disabled="!canSend" @click="send">{{ sending ? t('users.inviteDialog.sending') : t('users.inviteDialog.send') }}</Btn>
    </template>
  </Sheet>
</template>
