<script setup lang="ts">
import Btn from '@/components/ui/Btn.vue'
import { Icon } from '@/components/ui/icon'
import { beginUpdate, checkAppVersionSoon, updateAvailable, updateInfo, updater } from '@/app/lib/appUpdate'
import { appBundle, downloadBundle, restartIntoBundle } from '@/app/lib/appBundle'
import { APP_VERSION } from '@/app/lib/native'
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * a newer version on the sign-in screens. They ask at once (no 8 s wait: a signed-out phone has no reads of its own
 * to make), and a newer version shows here with Update now, which downloads and opens Android's installer in place: the
 * update page needs a signed-in organization. Later is not asked here; a version below the minimum is AppUpdateRequired's,
 * over everything. A bundle update (appBundle.ts) shows here too: Download, its progress, then Restart now.
 */
const { t } = useI18n()
const product = () => t('shell.brand')
onMounted(() => void checkAppVersionSoon())
</script>

<template>
  <div v-if="updateAvailable" class="mb-5 rounded-xl border border-primary/30 bg-primary/5 p-4" role="status" data-testid="login-update">
    <div class="flex items-start gap-3">
      <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary text-primary-foreground"><Icon name="Download" :size="18" /></span>
      <div class="min-w-0 flex-1">
        <p class="text-sm font-semibold">{{ t('phoneApp.updateReadyV', { v: updateInfo.version, product: product() }) }}</p>
        <p v-if="updateInfo.summary" class="mt-0.5 text-xs text-muted-foreground">{{ updateInfo.summary }}</p>
        <p v-if="updateInfo.mb" class="mt-0.5 text-xs text-muted-foreground">{{ t('phoneApp.readyBody', { n: updateInfo.mb }) }}</p>
      </div>
    </div>
    <div v-if="updater.phase === 'downloading'" class="mt-3" role="progressbar" :aria-valuenow="updater.percent" aria-valuemin="0" aria-valuemax="100">
      <p class="text-xs font-medium tnum">{{ t('phoneApp.downloading', { n: updater.percent }) }}</p>
      <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-primary/15"><div class="h-full rounded-full bg-primary transition-[width]" :style="{ width: `${updater.percent}%` }" /></div>
    </div>
    <template v-else>
      <p v-if="updater.phase === 'failed'" class="mt-3 text-xs text-destructive" role="alert">{{ t(`phoneApp.failed.${updater.error === 'install' || updater.error === 'checksum' ? updater.error : 'download'}`) }}</p>
      <p v-else-if="updater.phase === 'permission'" class="mt-3 text-xs text-muted-foreground">{{ t('phoneApp.permission', { product: product() }) }} {{ t('phoneApp.permissionBody') }}</p>
      <p v-else-if="!updater.allowed" class="mt-3 text-xs text-muted-foreground">{{ t('phoneApp.allowOnce', { product: product() }) }}</p>
      <Btn full class="mt-3" data-testid="login-update-go" :disabled="updater.phase === 'installing'" @click="beginUpdate">
        <Icon name="Download" :size="16" />{{ updater.phase === 'ready' || updater.phase === 'permission' || updater.phase === 'installing' ? t('phoneApp.install') : updater.phase === 'failed' ? t('phoneApp.tryAgain') : t('phoneApp.updateNow') }}
      </Btn>
    </template>
  </div>
  <div v-else-if="appBundle.offer && ['available', 'downloading', 'failed'].includes(appBundle.phase)" class="mb-5 rounded-xl border border-primary/30 bg-primary/5 p-4" role="status" data-testid="login-bundle-offer">
    <p class="text-sm font-semibold">{{ t('phoneApp.bundle.availableN', { n: appBundle.offer.number }) }}</p>
    <p class="mt-0.5 text-xs text-muted-foreground">{{ t('phoneApp.bundle.availableBody') }}</p>
    <div v-if="appBundle.phase === 'downloading'" class="mt-3" role="progressbar" :aria-valuenow="appBundle.percent" aria-valuemin="0" aria-valuemax="100">
      <p class="text-xs font-medium tnum">{{ t('phoneApp.downloading', { n: appBundle.percent }) }}</p>
      <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-primary/15"><div class="h-full rounded-full bg-primary transition-[width]" :style="{ width: `${appBundle.percent}%` }" /></div>
    </div>
    <template v-else>
      <p v-if="appBundle.phase === 'failed'" class="mt-3 text-xs text-destructive" role="alert">{{ t('phoneApp.bundle.failed') }}</p>
      <Btn full class="mt-3" data-testid="login-bundle-download" @click="downloadBundle"><Icon name="Download" :size="16" />{{ appBundle.phase === 'failed' ? t('phoneApp.tryAgain') : t('phoneApp.bundle.download') }}</Btn>
    </template>
  </div>
  <div v-else-if="appBundle.phase === 'ready'" class="mb-5 rounded-xl border border-primary/30 bg-primary/5 p-4" role="status" data-testid="login-bundle">
    <p class="text-sm font-semibold">{{ appBundle.rollback ? t('phoneApp.bundle.rollbackTitle') : t('phoneApp.updateReadyV', { v: APP_VERSION, product: product() }) }}</p>
    <p class="mt-0.5 text-xs text-muted-foreground">{{ t('phoneApp.bundle.body') }}</p>
    <Btn full class="mt-3" data-testid="login-bundle-restart" @click="restartIntoBundle"><Icon name="RotateCw" :size="16" />{{ t('phoneApp.bundle.restart') }}</Btn>
  </div>
</template>
