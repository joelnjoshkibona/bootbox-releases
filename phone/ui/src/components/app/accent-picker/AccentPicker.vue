<script setup lang="ts">
import { computed, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { ACCENTS, ACCENT_KEYS, DEFAULT_ACCENT, accentChecks, accentChip, hslToHex, isHexAccent, tokensOf } from '@/components/app/accent-swatches'

/*
 * Accent picker: the six kit presets plus any color. The owner picks one color, the light-theme primary; the
 * dark shade, button text and the curtain pair are derived and checked, and a color that fails is darkened (shown as
 * "Adjusted for readability"), never refused. `update:modelValue` fires on every valid value (live preview);
 * `change` on a deliberate pick (a swatch, a suggested color, Enter or leaving the hex field) — save on that.
 */
const props = withDefaults(defineProps<{ modelValue?: string | null; compact?: boolean; idPrefix?: string; disabled?: boolean }>(), {
  modelValue: null,
  compact: false,
  idPrefix: 'acc',
  disabled: false,
})
const emit = defineEmits<{ 'update:modelValue': [value: string]; change: [value: string] }>()
const { t } = useI18n()

/** Twelve suggested colors that cover the wheel and all pass (kit ACC_MORE). */
const MORE = ['#166445', '#15803d', '#0e7490', '#0369a1', '#4338ca', '#a21caf', '#be185d', '#b91c1c', '#c2410c', '#4d7c0f', '#78350f', '#1f2937']

const P = reactive({ open: false, hex: isHexAccent(props.modelValue) ? String(props.modelValue) : '' })
watch(
  () => props.modelValue,
  (v) => {
    if (isHexAccent(v) && String(v).toLowerCase() !== P.hex.toLowerCase()) P.hex = String(v)
  },
)

const value = computed(() => props.modelValue ?? DEFAULT_ACCENT)
const isCustom = computed(() => isHexAccent(value.value))
const tokens = computed(() => tokensOf(value.value))
const checks = computed(() => accentChecks(tokens.value))
const draftOk = computed(() => isHexAccent(P.hex))
const name = computed(() => (ACCENTS[value.value] ? t(`accentSwatches.${value.value}`) : isCustom.value ? t('accentPicker.customName', { hex: value.value.toUpperCase() }) : ''))

function pick(v: string) {
  emit('update:modelValue', v)
  emit('change', v)
}
function custom() {
  P.open = true
  if (!P.hex) P.hex = hslToHex(tokens.value.l)
  pick(P.hex.toLowerCase())
}
function onHex(raw: string) {
  let x = raw.trim()
  if (x && x[0] !== '#') x = '#' + x
  P.hex = x.slice(0, 7)
  if (isHexAccent(P.hex)) emit('update:modelValue', P.hex.toLowerCase())
}
function commitHex() {
  if (isHexAccent(P.hex)) emit('change', P.hex.toLowerCase())
}
function setHex(h: string) {
  P.hex = h
  P.open = true
  pick(h)
}

/* The preview paints each theme on its own page colors, whatever theme the app is in. */
const PAGE = {
  light: { background: '#ffffff', color: 'hsl(240 10% 3.9%)', borderColor: 'hsl(240 5.9% 90%)' },
  dark: { background: 'hsl(240 10% 3.9%)', color: 'hsl(0 0% 96%)', borderColor: 'hsl(240 3.7% 16%)' },
}
const tok = (th: 'light' | 'dark') => {
  const x = tokens.value
  return th === 'light' ? { p: x.l, fg: x.lfg, c: x.cl, cfg: x.clfg } : { p: x.d, fg: x.dfg, c: x.cd, cfg: x.cdfg }
}
const passColor = (th: 'light' | 'dark', pass: boolean) => (pass ? (th === 'light' ? 'hsl(152 64% 28%)' : 'hsl(152 52% 52%)') : 'hsl(0 72% 48%)')
</script>

<template>
  <div class="grid gap-3" data-testid="accent-picker">
    <div role="radiogroup" :aria-label="t('accentPicker.label')" class="flex flex-wrap items-center gap-2.5">
      <button
        v-for="k in ACCENT_KEYS"
        :key="k"
        type="button"
        role="radio"
        :disabled="disabled"
        :aria-checked="value === k"
        :aria-label="t(`accentSwatches.${k}`)"
        :title="t(`accentSwatches.${k}`)"
        :data-accent="k"
        :class="['form-theme grid h-9 w-9 place-items-center rounded-full bg-fa ring-offset-2 ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50', value === k ? 'ring-2 ring-foreground' : '']"
        :style="accentChip(k)"
        @click="pick(k)"
      >
        <Icon v-if="value === k" name="Check" :size="16" class="text-fa-fg" />
      </button>
      <button
        type="button"
        role="radio"
        :disabled="disabled"
        :aria-checked="isCustom"
        :aria-label="t('accentPicker.custom')"
        :title="t('accentPicker.custom')"
        data-accent="custom"
        :class="[
          'grid h-9 w-9 place-items-center rounded-full ring-offset-2 ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50',
          isCustom ? 'form-theme bg-fa ring-2 ring-foreground' : 'border border-dashed text-muted-foreground hover:bg-accent',
        ]"
        :style="isCustom ? accentChip(value) : undefined"
        @click="custom"
      >
        <Icon :name="isCustom ? 'Check' : 'Pipette'" :size="15" :class="isCustom && 'text-fa-fg'" />
      </button>
      <span class="text-sm text-muted-foreground" data-testid="accent-name">{{ name }}</span>
    </div>

    <div v-if="isCustom || P.open" class="grid gap-2">
      <label :for="`${idPrefix}-hex`" class="text-sm font-medium">{{ t('accentPicker.custom') }}</label>
      <div class="flex flex-wrap items-center gap-2">
        <div :class="['flex h-9 w-36 items-center gap-2 rounded-md border px-2 shadow-sm focus-within:ring-1 focus-within:ring-ring', P.hex && !draftOk ? 'border-destructive' : 'border-input']">
          <span class="form-theme h-5 w-5 shrink-0 rounded bg-fa" :style="accentChip(draftOk ? P.hex : value)" aria-hidden="true"></span>
          <input
            :id="`${idPrefix}-hex`"
            :value="P.hex"
            :disabled="disabled"
            maxlength="7"
            spellcheck="false"
            autocomplete="off"
            placeholder="#166445"
            :aria-invalid="!!P.hex && !draftOk"
            class="h-full min-w-0 flex-1 bg-transparent font-mono text-sm uppercase outline-none"
            @input="onHex(($event.target as HTMLInputElement).value)"
            @change="commitHex"
            @keydown.enter.prevent="commitHex"
          />
        </div>
        <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('accentPicker.more')">
          <button
            v-for="h in MORE"
            :key="h"
            type="button"
            :disabled="disabled"
            :aria-label="h.toUpperCase()"
            :aria-pressed="value === h"
            :class="['h-6 w-6 rounded-full ring-offset-1 ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring', value === h ? 'ring-2 ring-foreground' : '']"
            :style="{ background: h }"
            @click="setHex(h)"
          ></button>
        </div>
      </div>
      <p v-if="P.hex && !draftOk" class="text-xs text-destructive">{{ t('accentPicker.hexInvalid') }}</p>
      <p v-else class="text-xs text-muted-foreground">{{ t('accentPicker.hexHelp') }}</p>
    </div>

    <p v-if="tokens.adjusted" class="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm" role="status" data-testid="accent-adjusted">
      <Icon name="Contrast" :size="16" class="mt-0.5 shrink-0 text-warning" />
      <span>
        <span class="font-medium">{{ t('accentPicker.adjusted') }}</span>
        {{ ' ' }}
        <span class="inline-flex items-center gap-1 align-middle font-mono text-xs">
          <span class="h-3.5 w-3.5 rounded-sm border" :style="{ background: tokens.adjusted.from }"></span>{{ tokens.adjusted.from.toUpperCase() }}
          <Icon name="ArrowRight" :size="12" />
          <span class="h-3.5 w-3.5 rounded-sm border" :style="{ background: tokens.adjusted.to }"></span>{{ tokens.adjusted.to.toUpperCase() }}
        </span>
        {{ ' ' }}{{ t('accentPicker.adjustedBody') }}
      </span>
    </p>

    <div v-if="!compact" class="grid gap-3 sm:grid-cols-2">
      <div v-for="th in ['light', 'dark'] as const" :key="th" class="grid min-w-0 gap-3 rounded-lg border p-3" :style="PAGE[th]" :data-preview="th">
        <p class="text-xs font-medium opacity-70">{{ t(`accentPicker.${th}`) }}</p>
        <div class="flex flex-wrap items-center gap-3">
          <span class="inline-flex h-8 items-center gap-1.5 rounded-md px-3 text-sm font-medium" :style="{ background: `hsl(${tok(th).p})`, color: `hsl(${tok(th).fg})` }"><Icon name="Check" :size="14" />{{ t('accentPicker.save') }}</span>
          <span class="text-sm font-medium" :style="{ color: `hsl(${tok(th).p})` }">{{ t('accentPicker.link') }}</span>
          <span class="h-8 w-20 rounded-md border" :style="{ borderColor: `hsl(${tok(th).p})`, boxShadow: `0 0 0 2px hsl(${tok(th).p} / .35)` }" aria-hidden="true"></span>
        </div>
        <div class="grid h-12 place-items-center rounded-md text-xs font-medium" :style="{ background: `hsl(${tok(th).c})`, color: `hsl(${tok(th).cfg})` }">{{ t('accentPicker.loading', { name: t('shell.brand') }) }}</div>
        <ul class="grid gap-1 text-xs">
          <li v-for="c in checks.filter((x) => x.theme === th)" :key="c.what" class="flex items-center gap-1.5" :data-check="`${th}-${c.what}`">
            <Icon :name="c.pass ? 'CircleCheck' : 'CircleAlert'" :size="13" :style="{ color: passColor(th, c.pass) }" />
            <span class="min-w-0 flex-1 opacity-80">{{ t(`accentPicker.checks.${c.what}`) }}</span>
            <span class="font-medium tabular-nums">{{ c.ratio.toFixed(1) }}:1</span>
            <span class="w-14 text-right tabular-nums opacity-60">{{ t('accentPicker.min', { min: c.min }) }}</span>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
