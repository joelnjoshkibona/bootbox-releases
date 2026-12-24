import type { RouteRecordRaw } from 'vue-router'
import { homeTarget } from './home'

/** The signed-in user's own page, under /:org (the avatar menu opens it). */
export const routes: RouteRecordRaw[] = [
  { path: 'profile', name: 'profile', component: () => import('@/modules/auth/pages/ProfilePage.vue'), meta: { label: 'auth.profile.title' } },
]

/** The sign-in screens share one layout (brand panel, theme toggle) and fade between steps (outside the frame). */
export const rootRoutes: RouteRecordRaw[] = [
  {
    path: '',
    component: () => import('@/modules/auth/pages/AuthLayout.vue'),
    meta: { area: 'auth' },
    children: [
      // "/" goes wherever the user belongs: their start organization, else the chooser; sign in first.
      { path: '', name: 'home', component: { render: () => null }, beforeEnter: homeTarget },
      { path: 'login', name: 'login', component: () => import('@/modules/auth/pages/LoginPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.login' } },
      { path: 'login/2fa', name: 'twofa', component: () => import('@/modules/auth/pages/TwoFactorPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.login' } },
      // back from a sign-in method's provider (Google): /login/google#code=…
      { path: 'login/:method([a-z][a-z0-9-]*)', name: 'sign-in-method', component: () => import('@/modules/auth/pages/SignInMethodPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.login' } },
      { path: 'login/forgot', name: 'forgot', component: () => import('@/modules/auth/pages/ForgotPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.login' } },
      // The link in the member invitation email; reachable signed in or not.
      { path: 'accept-invitation', name: 'accept-invitation', component: () => import('@/modules/auth/pages/AcceptInvitationPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.invitation' } },
      // The sign-in email's two links, signed in or not: it asks before signing a device out.
      { path: 'sign-in-alert', name: 'sign-in-alert', component: () => import('@/modules/auth/pages/SignInAlertPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.signInAlert' } },
      // The emailed link to set a new password (an administrator's reset, or "It wasn't me"), signed in or not.
      { path: 'new-password', name: 'new-password', component: () => import('@/modules/auth/pages/NewPasswordPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.newPassword' } },
      // The phone app's download page, signed in or not; the app's update banner opens it.
      { path: 'app', name: 'get-app', component: () => import('@/modules/auth/pages/GetAppPage.vue'), meta: { public: true, area: 'auth', label: 'curtain.pages.getApp' } },
      { path: 'orgs', name: 'orgs', component: () => import('@/modules/auth/pages/OrgPickerPage.vue'), meta: { area: 'auth', label: 'curtain.pages.orgs' } },
      // An organization that asks every user to use an authenticator app shows this first, outside the frame, to a
      // user who has none yet (guards.ts); the organization's other pages wait until it is done.
      { path: ':org/two-step', name: 'two-step-required', component: () => import('@/modules/auth/pages/TwoStepRequiredPage.vue'), meta: { org: true, area: 'auth', label: 'curtain.pages.twoStep' } },
    ],
  },
]
