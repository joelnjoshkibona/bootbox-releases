<script setup lang="ts">
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { RadioGroupItem } from '@/components/ui/radio-group'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Grant popup (prototype GrantDialog): give a role or a user the permissions they are missing. Role first
 * (recommended: everyone with the role gets it, easier to audit), "Give only this user" as the exception with a
 * reason that goes to the audit log. The dialog only collects the choice; the page makes the calls (the role's
 * permission set, POST /users/{uuid}/direct-grants) and shows the toast.
 */
export interface GrantPermission {
  /** Module.action */
  name: string
  /** Human label ("List locations"). */
  label?: string
  /** Names of the roles that already hold it. */
  heldBy?: string[]
}
export interface GrantConfirm {
  target: 'role' | 'user'
  permissions: string[]
  reason: string
}

const props = defineProps<{
  open?: boolean
  /** What the user tried to open: "Give access to {title}". */
  title: string
  /** Who is missing the permissions (a role or a user). */
  subjectName: string
  permissions: GrantPermission[]
  /** The role the permissions would be added to: the checked role, or the user's main role. */
  role?: { name: string; holders?: number | null; locked?: boolean } | null
  /** Set when the subject is a user: offers "Give only {name}". */
  user?: { name: string } | null
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [value: GrantConfirm] }>()
const { t } = useI18n()

const picked = ref<string[]>([])
const target = ref<'role' | 'user'>('role')
const reason = ref('')
const ownerLocked = computed(() => !!props.role?.locked)
watch(
  () => props.open,
  (open) => {
    if (!open) return
    picked.value = props.permissions.map((p) => p.name)
    // Recommended first; a locked role (the Owner) can only be bypassed with a direct grant.
    target.value = ownerLocked.value && props.user ? 'user' : 'role'
    reason.value = ''
  },
  { immediate: true },
)

const toggle = (name: string) => (picked.value = picked.value.includes(name) ? picked.value.filter((p) => p !== name) : [...picked.value, name])
const holders = computed(() => props.role?.holders ?? null)
const canConfirm = computed(() => picked.value.length > 0 && !(target.value === 'role' && (ownerLocked.value || !props.role)))
const confirm = () => canConfirm.value && emit('confirm', { target: target.value, permissions: picked.value, reason: target.value === 'user' ? reason.value.trim() : '' })
</script>

<template>
  <AppDialog :open="open" :title="t('grantDialog.title', { title })" :description="t(permissions.length === 1 ? 'grantDialog.bodyOne' : 'grantDialog.bodyMany', { name: subjectName })" @update:open="emit('update:open', $event)">
    <ul class="grid gap-1.5">
      <li v-for="p in permissions" :key="p.name">
        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-2.5 hover:bg-muted/50">
          <Checkbox :model-value="picked.includes(p.name)" class="mt-0.5" @update:model-value="toggle(p.name)" />
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-medium">{{ p.label ?? p.name }}</span>
            <span class="block font-mono text-xs text-muted-foreground">{{ p.name }}</span>
            <span class="mt-1 block text-[11px] text-muted-foreground">{{ t('grantDialog.alreadyIn', { roles: p.heldBy?.length ? p.heldBy.join(', ') : t('grantDialog.noRole') }) }}</span>
          </span>
        </label>
      </li>
    </ul>
    <div class="grid gap-2" role="radiogroup" :aria-label="t('grantDialog.where')">
      <p class="text-sm font-medium">{{ t(picked.length === 1 ? 'grantDialog.whereOne' : 'grantDialog.whereMany') }}</p>
      <label :class="['flex cursor-pointer items-start gap-3 rounded-lg border p-3', target === 'role' ? 'border-primary bg-primary/5 ring-1 ring-primary' : '', (ownerLocked || !role) && 'opacity-50']">
        <RadioGroupItem :checked="target === 'role'" :disabled="ownerLocked || !role" class="mt-0.5" @select="target = 'role'" />
        <span class="min-w-0">
          <span class="flex items-center gap-2 text-sm font-medium">{{ t('grantDialog.addToRole', { role: role?.name ?? '' }) }}<Badge v-if="!ownerLocked" variant="secondary">{{ t('grantDialog.recommended') }}</Badge></span>
          <span class="mt-0.5 block text-xs text-muted-foreground">{{ ownerLocked ? t('grantDialog.locked', { role: role?.name ?? '' }) : t('grantDialog.everyone') }}<template v-if="!ownerLocked && holders !== null"> ({{ t('grantDialog.users', { n: holders }, holders) }})</template>{{ ownerLocked ? '' : ` ${t('grantDialog.audit')}` }}</span>
        </span>
      </label>
      <label v-if="user" :class="['flex cursor-pointer items-start gap-3 rounded-lg border p-3', target === 'user' ? 'border-warning bg-warning/5 ring-1 ring-warning' : '']">
        <RadioGroupItem :checked="target === 'user'" class="mt-0.5" @select="target = 'user'" />
        <span class="min-w-0 flex-1">
          <span class="block text-sm font-medium">{{ t('grantDialog.onlyUser', { name: user.name }) }}</span>
          <span class="mt-0.5 block text-xs text-muted-foreground">{{ t('grantDialog.exception') }}</span>
          <Input v-if="target === 'user'" v-model="reason" class="mt-2" :placeholder="t('grantDialog.reasonPlaceholder')" :aria-label="t('grantDialog.reason')" />
        </span>
      </label>
    </div>
    <template #footer>
      <Button :disabled="!canConfirm" @click="confirm"><Icon name="KeyRound" :size="14" />{{ t('grantDialog.grant', { n: picked.length }, picked.length) }}</Button>
    </template>
  </AppDialog>
</template>
