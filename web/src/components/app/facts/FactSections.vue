<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Card } from '@/components/ui/card'
import { MediaValue } from '@/components/app/media'
import { RecordLink } from '@/components/app/record-link'
import { cn } from '@/app/lib/utils'
import { compactSections, isFullRow, shownSections, type Fact, type FactSection } from './types'

/*
 * A record's Overview as cards of related fields,
 * read like a statement: a faint label and a brighter value on one line, a hairline under every row. How a card lays its
 * rows out is decided by the card's own width (container queries, so the same card works beside another, on a tablet or
 * on a phone): very wide, three or four columns; wide, two columns of label-left rows; medium, one column; narrow, the label on top and the value under it.
 * A short value (a date, a phone, a code, an amount, a link) never wraps mid-word; long text keeps its label on top on a
 * full row. On a wide page the record's links (the Links card) stand in a column beside the rest.
 *
 * An empty optional field is left out, and so is a card with nothing to show; "–" only for a required field that is
 * empty. Every generated details page draws its Overview with this.
 */
const props = defineProps<{ sections: FactSection[] }>()
const { t } = useI18n()
const shown = computed(() => compactSections(shownSections(props.sections), t('facts.details')))
const aside = computed(() => shown.value.find((s) => s.key === 'links' && shown.value.length > 1) ?? null)
const main = computed(() => shown.value.filter((s) => s !== aside.value))
const delay = (s: FactSection) => `${shown.value.indexOf(s) * 60}ms`
const plain = (f: Fact) => (f.value == null ? '' : String(f.value))
</script>

<template>
  <div class="overview" data-testid="overview-sections">
    <!-- one grid in the page's order; on a wide page the Links card moves to a column of its own beside the rest -->
    <div :class="cn('overview-grid grid gap-4', aside && 'has-aside')" :style="aside ? { '--rows': main.length } : undefined">
      <Card v-for="s in shown" :key="s.key" :class="cn('facts-card kpi min-w-0 overflow-hidden', s === aside && 'is-aside')" :style="{ animationDelay: delay(s) }" :data-testid="`overview-${s.key}`">
        <div class="px-4 pt-4">
          <h3 class="text-sm font-semibold">{{ s.title }}</h3>
          <dl :class="cn('facts mt-2', s.facts.length === 1 && 'single')">
            <div v-for="f in s.facts" :key="f.label" :class="cn('fact', isFullRow(f) && 'full', f.media && 'has-media')" :data-testid="f.picture ? 'overview-picture' : undefined">
              <dt class="fact-label">{{ f.label }}</dt>
              <dd :class="cn('fact-value', f.long && 'long', f.mono && 'font-mono text-xs', f.num && 'tnum')" :title="!f.long && plain(f) ? plain(f) : undefined">
                <template v-if="f.picture">
                  <div v-if="f.media" class="w-full max-w-[9rem]"><MediaValue :uuid="f.media" fill :named="false" /></div>
                  <div v-else class="grid aspect-[4/3] w-full max-w-[9rem] place-items-center rounded-lg border border-dashed text-xs font-normal text-muted-foreground" data-testid="no-picture">{{ t('facts.noPicture') }}</div>
                </template>
                <RecordLink v-else-if="f.link" :module="f.link.module" :value="f.link.value" />
                <span v-else-if="f.pill" :class="['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium', f.pill.cls ?? 'bg-muted text-muted-foreground']"><span :class="['h-1.5 w-1.5 rounded-full', f.pill.dot ?? 'bg-muted-foreground']"></span>{{ f.pill.label }}</span>
                <MediaValue v-else-if="f.media" :uuid="f.media" />
                <span v-else-if="f.value == null || f.value === ''" class="font-normal text-muted-foreground">–</span>
                <template v-else>{{ f.value }}</template>
              </dd>
            </div>
          </dl>
        </div>
      </Card>
    </div>
  </div>
</template>

<style scoped>
/* The page decides whether the links stand beside the rest; each card decides how its own rows sit. */
.overview {
  container: overview / inline-size;
}
.facts-card {
  container-type: inline-size;
}

/* narrow (a phone): one column, the faint label on top, the value under it, a hairline between fields */
.facts {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  column-gap: 2rem;
  /* the last row's hairline falls on the card's edge and is clipped: one line, not two */
  margin-bottom: -1px;
}
.fact {
  display: grid;
  gap: 0.125rem;
  min-width: 0;
  padding: 0.625rem 0;
  border-bottom: 1px solid hsl(var(--border));
}
.fact-label {
  font-size: 0.875rem;
  line-height: 1.25rem;
  color: hsl(var(--muted-foreground));
}
.fact-value {
  min-width: 0;
  font-size: 0.875rem;
  line-height: 1.25rem;
  font-weight: 500;
  color: hsl(var(--foreground));
  /* a short value stays whole: cut with … and shown in full on hover, never broken mid-word */
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
/* a link in a fact keeps its 32px tap target as an invisible margin, not as height: a taller box pushed its row about
   4px below the rows beside it (2026-11-25 review, "Took" and "Project" out of line) */
.fact-value :deep(a[data-opens]) {
  position: relative;
  min-height: 0;
}
.fact-value :deep(a[data-opens])::before {
  content: '';
  position: absolute;
  inset: -6px -4px;
}
.fact-value.long {
  white-space: pre-line;
  overflow-wrap: anywhere;
  font-weight: 400;
}

/* medium (a tablet, not a phone): one column, the label left and the value right; the label as wide as it needs, at most 45% */
@container (min-width: 26rem) {
  .fact:not(.full) {
    grid-template-columns: fit-content(45%) minmax(0, 1fr);
    align-items: baseline;
    gap: 1rem;
  }
  .fact:not(.full) .fact-value {
    text-align: right;
  }
  /* a file's thumbnail is taller than a line: its label sits at the top, beside the thumbnail's top */
  .fact.has-media:not(.full) {
    align-items: start;
  }
  .fact.has-media:not(.full) .fact-value > * {
    justify-content: flex-end;
  }
}

/* wide: two columns of label-left rows; a field spanning 3–4 quarters, long text and the picture take a full row */
@container (min-width: 36rem) {
  .facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .fact.full {
    grid-column: 1 / -1;
  }
  /* a card of one field: one row across the card, not half a card beside an empty half */
  .facts.single {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* very wide (a large screen): three, then four columns, so a label and its value stay within reach of each other
   (2026-11-25 review: at 2560 two columns put the value about 750px from its label) */
@container (min-width: 60rem) {
  .facts:not(.single) {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
@container (min-width: 84rem) {
  .facts:not(.single) {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
}

/* a wide page: the links in a column of their own */
@container overview (min-width: 56rem) {
  .overview-grid.has-aside {
    grid-template-columns: minmax(0, 1fr) 18rem;
    align-items: start;
  }
  .overview-grid.has-aside > .facts-card {
    grid-column: 1;
  }
  .overview-grid.has-aside > .facts-card.is-aside {
    grid-column: 2;
    grid-row: 1 / span var(--rows);
  }
}
</style>
