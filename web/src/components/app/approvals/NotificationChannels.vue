<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { Switch } from '@/components/ui/switch'
import { useI18n } from 'vue-i18n'
import { CHANNELS, toggleChannel, withInApp, type Channel } from '@/components/app/approvals/types'

/**
 * Channel chips (prototype workflow editor → Notifications and step overrides). In-app is always included and
 * locked. `size="sm"` is the step-override variant; `showRequired` adds the step-level "Required" switch, which makes
 * the step ignore personal opt-outs.
 */
const props = withDefaults(defineProps<{ channels?: Channel[]; required?: boolean; showRequired?: boolean; size?: 'default' | 'sm'; label?: string }>(), {
  channels: () => ['in_app', 'email'],
  required: false,
  showRequired: false,
  size: 'default',
})
const emit = defineEmits<{ 'update:channels': [channels: Channel[]]; 'update:required': [value: boolean] }>()

const { t } = useI18n()
const on = (k: Channel) => k === 'in_app' || props.channels.includes(k)
const toggle = (k: Channel) => emit('update:channels', toggleChannel(withInApp(props.channels), k))
</script>

<template>
  <div class="grid gap-2">
    <div class="flex flex-wrap gap-1.5" role="group" :aria-label="label || t('approvals.channels.label')">
      <button v-for="c in CHANNELS" :key="c.key" type="button" :disabled="c.key === 'in_app'" :aria-pressed="on(c.key)" :title="c.key === 'in_app' ? t('approvals.channels.inAppLocked') : undefined" :class="['inline-flex items-center gap-1.5 rounded-full border text-xs font-medium transition-colors disabled:cursor-default', size === 'sm' ? 'h-7 px-2.5' : 'h-8 px-3', on(c.key) ? 'border-primary bg-primary/10 text-foreground' : 'text-muted-foreground hover:bg-accent']" @click="toggle(c.key)">
        <Icon :name="on(c.key) ? 'Check' : c.icon" :size="size === 'sm' ? 12 : 13" />{{ t(`approvals.channels.${c.key}`) }}<Icon v-if="c.key === 'in_app' && size !== 'sm'" name="Lock" :size="11" class="text-muted-foreground" />
      </button>
    </div>
    <label v-if="showRequired" class="flex items-center gap-2 text-xs"><Switch :model-value="required" :aria-label="t('approvals.channels.requiredAria')" @update:model-value="emit('update:required', $event)" /><span>{{ t('approvals.channels.required') }}</span></label>
  </div>
</template>
