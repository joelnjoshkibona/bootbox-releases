import type { RouteRecordRaw } from 'vue-router'
import { TWO_STEP_SETUP } from '@/app/lib/twoStepOwed'

/** Signing in, outside the organization's frame. */
export const rootRoutes: RouteRecordRaw[] = [
  { path: '/login', name: 'login', component: () => import('@/modules/auth/screens/SignIn.vue'), meta: { public: true } },
  { path: '/login/2fa', name: 'twofa', component: () => import('@/modules/auth/screens/TwoStep.vue'), meta: { public: true } },
  // back from a sign-in method (Google) on the app's deep link: <scheme>://login/<method>?code=…
  { path: '/login/:method', name: 'login-method', component: () => import('@/modules/auth/screens/SignInMethod.vue'), meta: { public: true } },
  { path: '/login/forgot', name: 'forgot', component: () => import('@/modules/auth/screens/Forgot.vue'), meta: { public: true } },
  { path: '/orgs', name: 'orgs', component: () => import('@/modules/auth/screens/OrgPicker.vue') },
  // an organization that requires an authenticator app the user has not set up: the step, before anything of it
  { path: '/setup-two-step/:org', name: TWO_STEP_SETUP, component: () => import('@/modules/auth/screens/TwoStepRequired.vue') },
  { path: '/ended', name: 'ended', component: () => import('@/modules/auth/screens/SessionEnded.vue'), meta: { public: true } },
]

/** The user's own account under /:org, opened from Profile (Your details and Password are sheets on Profile itself). */
export const routes: RouteRecordRaw[] = [
  { path: 'profile/two-step', name: 'two-step', component: () => import('@/modules/auth/screens/TwoStepPage.vue') },
  { path: 'profile/trusted-devices', name: 'trusted-devices', component: () => import('@/modules/auth/screens/TrustedDevicesPage.vue') },
]
