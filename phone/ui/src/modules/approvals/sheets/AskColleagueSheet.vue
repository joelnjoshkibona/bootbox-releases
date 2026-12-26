<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { selectRows } from '@/app/lib/selectRows'
import { INPUT } from '@/app/lib/systemInput'
import { useMe } from '@/app/lib/session'
import { avatarOf } from '@/components/ui/avatar'
import { approvalsApi, type Delegation } from '@/modules/approvals/pages/approvals'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import Av from '@/components/ui/Av.vue'
import Btn from '@/components/ui/Btn.vue'
import DateField from '@/components/ui/DateField.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Label from '@/components/ui/Label.vue'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * Ask a colleague (prototype Delegations sheet): who approves for you, from and until, and a note. The colleague answers
 * in their own Waiting for you; until then it is Asked. For every workflow (the website also offers some only).
 * POST /approval-delegations/create; the server checks who may be asked and the dates.
 */
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: []; asked: [d: Delegation] }>()
const { t } = useI18n()
const { auth } = useMe()

const today = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
const N = reactive({ to: '', starts: today(), ends: '' as string | null, reason: '', tried: false })
const who = ref<{ value: string; label: string; sub?: string }[]>([])
const sending = ref(false)
const failure = ref('')
const errors = ref<Record<string, string>>({})

watch(() => props.open, async (o) => {
  if (!o) return
  Object.assign(N, { to: '', starts: today(), ends: '', reason: '', tried: false })
  failure.value = ''
  errors.value = {}
  try {
    who.value = (await selectRows('Users')).filter((r) => r.value !== auth.user?.uuid)
  } catch {
    who.value = []
  }
})
const errs = computed(() => ({
  to: !N.to ? t('phone.usersAndApprovals.ask.errTo') : '',
  ends: !N.ends ? t('phone.usersAndApprovals.ask.errEnds') : N.ends < N.starts ? t('phone.usersAndApprovals.ask.errOrder') : '',
}))
const pickedName = computed(() => who.value.find((w) => w.value === N.to)?.label ?? '')

async function send() {
  N.tried = true
  if (errs.value.to || errs.value.ends || sending.value) return
  sending.value = true
  failure.value = ''
  errors.value = {}
  try {
    const d = await approvalsApi.createDelegation({ to_uuid: N.to, type_uuids: [], starts: N.starts, ends: N.ends!, reason: N.reason.trim() })
    emit('asked', d)
    emit('close')
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && Object.keys(e.errors ?? {}).length) errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, String(Array.isArray(v) ? v[0] : v)]))
    else failure.value = e instanceof ApiError ? e.message : t('phone.usersAndApprovals.delegations.failed')
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <Sheet :open="open" :title="t('phone.usersAndApprovals.ask.title')" :sub="t('phone.usersAndApprovals.ask.sub')" tall @close="emit('close')">
    <div class="grid gap-3 px-4 pb-4" data-testid="ask-form">
      <div>
        <Label>{{ t('phone.usersAndApprovals.ask.who') }}</Label>
        <div class="space-y-2">
          <button v-for="u in who" :key="u.value" type="button" :aria-pressed="N.to === u.value" :data-user="u.value" :class="['press flex w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left', N.to === u.value ? 'border-primary bg-primary/10' : '']" @click="N.to = u.value">
            <Av :c="avatarOf({ name: u.label, uuid: u.value })" :size="32" />
            <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ u.label }}</span><span v-if="u.sub" class="block break-words text-xs text-muted-foreground">{{ u.sub }}</span></span>
            <Icon v-if="N.to === u.value" name="CircleCheck" :size="20" class="text-primary" />
          </button>
        </div>
        <ErrorLine :show="(N.tried && !!errs.to) || !!errors.to_uuid">{{ errors.to_uuid || errs.to }}</ErrorLine>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div><Label>{{ t('phone.usersAndApprovals.ask.from') }}</Label><DateField :model-value="N.starts" :label="t('phone.usersAndApprovals.ask.from')" testid="ask-from" @update:model-value="N.starts = $event ?? today()" /><ErrorLine :show="!!errors.starts">{{ errors.starts }}</ErrorLine></div>
        <div><Label>{{ t('phone.usersAndApprovals.ask.until') }}</Label><DateField :model-value="N.ends" :label="t('phone.usersAndApprovals.ask.until')" testid="ask-until" @update:model-value="N.ends = $event" /><ErrorLine :show="(N.tried && !!errs.ends) || !!errors.ends">{{ errors.ends || errs.ends }}</ErrorLine></div>
      </div>
      <div>
        <Label>{{ t('phone.usersAndApprovals.ask.note') }}</Label>
        <input v-model="N.reason" type="text" maxlength="500" :placeholder="t('phone.usersAndApprovals.ask.notePh')" :aria-label="t('phone.usersAndApprovals.ask.note')" :class="INPUT" />
        <ErrorLine :show="!!errors.reason">{{ errors.reason }}</ErrorLine>
      </div>
      <ErrorLine :show="!!failure">{{ failure }}</ErrorLine>
    </div>
    <template #footer>
      <Btn full :disabled="sending" data-testid="ask-send" @click="send"><Icon name="Forward" :size="16" />{{ pickedName ? t('phone.usersAndApprovals.ask.askName', { name: pickedName.split(' ')[0] }) : t('phone.usersAndApprovals.ask.ask') }}</Btn>
    </template>
  </Sheet>
</template>
